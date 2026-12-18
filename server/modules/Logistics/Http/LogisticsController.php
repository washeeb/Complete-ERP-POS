<?php

namespace Modules\Logistics\Http;

use App\Domain\Org\ArchiveService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Branch;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Modules\Logistics\Domain\DeliveryService;
use Modules\Logistics\Domain\RunService;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliverySlot;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\DeliveryZone;
use Modules\Logistics\Office\LogisticsScreen;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Logistics in the back office: the dispatch board, deliveries, runs, the riders' cash and the zones. */
class LogisticsController extends Controller
{
    use ActsOnAccess;

    private function screen(Request $r, ?bool $can = null): LogisticsScreen
    {
        $this->allowed($can ?? LogisticsScreen::canView());

        return new LogisticsScreen($r->user());
    }

    public function board(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->board($request->query()));
    }

    // -------------------------------------------------------------------------------------------- Deliveries

    public function jobs(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->jobList($request->query()));
    }

    public function notes(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->screen($request)->notes(mb_substr(trim((string) $request->query('q', '')), 0, 60))]);
    }

    public function job(Request $request, string $id): JsonResponse
    {
        $screen = $this->screen($request);

        return response()->json($screen->detail($screen->jobs()->with('zone', 'run', 'branch')->findOrFail($id)));
    }

    /** The photo or signature: only for people who may see this branch's deliveries, never public. */
    public function proof(Request $request, string $id, string $kind): StreamedResponse
    {
        $path = $this->screen($request)->jobs()->findOrFail($id)->{$kind.'_path'};
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return Storage::disk('local')->response($path, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function jobSave(Request $request, DeliveryService $svc): JsonResponse
    {
        $this->screen($request);
        $d = $request->validate(['source_type' => ['required', Rule::in(array_keys(DeliveryJob::SOURCES))], 'source_id' => ['required_unless:source_type,errand', 'nullable', 'uuid'],
            'branch_id' => ['required_if:source_type,errand', 'nullable', 'uuid'], 'contact_name' => ['nullable', 'string', 'max:120'], 'contact_phone' => ['nullable', 'string', 'max:30'],
            'address' => ['nullable', 'string', 'max:255'], 'landmark' => ['nullable', 'string', 'max:255'], 'zone_id' => ['nullable', 'uuid'], 'packages' => ['nullable', 'integer', 'min:1', 'max:1000'],
            'note' => ['nullable', 'string', 'max:500']], ['source_id.*' => 'Choose what is being delivered.', 'branch_id.*' => 'Choose the branch.', 'packages.*' => 'Enter how many packages.']);

        return $this->act(function (Actor $actor) use ($svc, $d) {
            $job = $svc->create($actor, $d['source_type'], $d['source_type'] === 'errand' ? null : $d['source_id'], $d);

            return ['id' => $job->id, 'message' => "{$job->number} added".($job->zone ? " ({$job->zone->name})" : '').'.'];
        });
    }

    /** deliver · fail (reason) · retry · cancel (reason) · code (shows the customer's code, recorded) */
    public function jobAction(Request $request, string $id, DeliveryService $svc): JsonResponse
    {
        $job = $this->screen($request)->jobs()->with('run', 'branch')->findOrFail($id);
        $reason = fn () => $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.*' => 'Give the reason.'])['reason'];
        switch ((string) $request->input('action')) {
            case 'deliver':
                $d = $request->validate(['received_by' => ['required', 'string', 'max:120'], 'code' => ['required', 'string', 'max:6'], 'paid_method' => ['nullable', Rule::in(array_keys(DeliveryService::PAID))],
                    'paid_reference' => ['nullable', 'string', 'max:80']], ['received_by.*' => 'Give the name of the person who received it.', 'code.*' => 'Enter the customer’s code.']);
                // Not in act(): its transaction would also take back the count of wrong codes, and the code could be guessed.
                try {
                    $svc->deliver(Actor::user($request->user(), 'web'), $job, $d);
                } catch (AccessDenied $e) {
                    return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage() ?: 'You may not do this here.'], 403);
                } catch (DomainException $e) {
                    return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()], 422);
                }

                return response()->json(['message' => 'Delivered.']);
            case 'fail':
                $why = $reason();

                return $this->act(fn (Actor $actor) => ['message' => $svc->fail($actor, $job, $why) ? 'Saved. Send it again or cancel it.' : '']);
            case 'retry':
                return $this->act(fn (Actor $actor) => ['message' => $svc->retry($actor, $job) ? 'Back on the list to send.' : '']);
            case 'cancel':
                $why = $reason();

                return $this->act(fn (Actor $actor) => ['message' => $svc->cancel($actor, $job, $why) ? 'Cancelled.' : '']);
            case 'code':
                return $this->act(fn (Actor $actor) => ['message' => '', 'code' => $svc->showCode($actor, $job)]);
        }
        abort(422, 'Unknown action.');
    }

    // -------------------------------------------------------------------------------------------- Runs

    public function runs(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->runList($request->query()));
    }

    public function runSave(Request $request, RunService $svc, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request);
        $d = $request->validate(['branch_id' => [$id ? 'nullable' : 'required', 'uuid'], 'rider_id' => ['required_without:courier_id', 'nullable', 'uuid'], 'courier_id' => ['nullable', 'uuid'], 'vehicle_id' => ['nullable', 'uuid'], 'vehicle_no' => ['nullable', 'string', 'max:30'], 'note' => ['nullable', 'string', 'max:500'],
            'job_ids' => ['required', 'array', 'min:1', 'max:100'], 'job_ids.*' => ['uuid']],
            ['branch_id.*' => 'Choose the branch.', 'rider_id.*' => 'Choose the rider.', 'job_ids.*' => 'Put at least one delivery on the run.']);
        $rider = ($d['courier_id'] ?? null) ? DeliveryCourier::findOrFail($d['courier_id']) : User::findOrFail($d['rider_id']);
        $more = [$rider, $d['job_ids'], ($d['vehicle_id'] ?? null) ? DeliveryVehicle::findOrFail($d['vehicle_id']) : ($d['vehicle_no'] ?? null), $d['note'] ?? null];
        if ($id) {
            $run = $screen->runs()->findOrFail($id);

            return $this->act(fn (Actor $actor) => ['id' => $svc->change($actor, $run, ...$more)->id, 'message' => 'Run changed.']);
        }
        $branch = Branch::findOrFail($d['branch_id']);

        return $this->act(function (Actor $actor) use ($svc, $branch, $more) {
            $run = $svc->plan($actor, $branch, ...$more);

            return ['id' => $run->id, 'message' => "Run {$run->number} planned for {$run->rider_name}."];
        });
    }

    /** start · cancel (reason) · settle (counted_minor, note) */
    public function runAction(Request $request, string $id, RunService $svc): JsonResponse
    {
        $run = $this->screen($request)->runs()->with('branch')->findOrFail($id);
        switch ((string) $request->input('action')) {
            case 'start':
                return $this->act(fn (Actor $actor) => ['message' => "{$svc->start($actor, $run)->rider_name} is on the road."]);
            case 'cancel':
                $why = $request->validate(['reason' => ['required', 'string', 'max:255']], ['reason.*' => 'Give the reason.'])['reason'];

                return $this->act(fn (Actor $actor) => ['message' => $svc->cancel($actor, $run, $why) ? 'Run cancelled; its deliveries are back on the list.' : '']);
            case 'settle':
                $d = $request->validate(['counted_minor' => ['required', 'integer', 'min:0'], 'note' => ['nullable', 'string', 'max:500']], ['counted_minor.*' => 'Enter the cash counted.']);

                return $this->act(fn (Actor $actor) => ['message' => $svc->settle($actor, $run, (int) $d['counted_minor'], $d['note'] ?? null) ? 'Cash counted in.' : '']);
        }
        abort(422, 'Unknown action.');
    }

    // -------------------------------------------------------------------------------------------- Zones

    public function zones(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, LogisticsScreen::canZones())->zoneList($request->query()));
    }

    public function zoneSave(Request $request, DeliveryService $svc, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, LogisticsScreen::canZones());
        $d = $request->validate(['branch_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:80'], 'areas' => ['array', 'max:100'], 'areas.*' => ['string', 'max:80'],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:10080'], 'fee' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,3})?$/'], 'free_over' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,3})?$/']],
            ['fee.*' => 'Enter the fee as an amount, such as 20 or 20.00.', 'free_over.*' => 'Enter an amount, such as 200, or leave it empty.', 'branch_id.*' => 'Choose the branch.', 'name.*' => 'Name the zone.', 'minutes.*' => 'Enter the usual time in minutes.']);
        $zone = $id ? $screen->zones()->findOrFail($id) : new DeliveryZone;
        $branch = Branch::findOrFail($zone->branch_id ?? $d['branch_id']); // a zone stays at its branch
        $c = $request->user()->tenant?->currency_code ?? 'GHS';
        $d['fee_minor'] = Money::toMinor($d['fee'] ?? '0', $c);
        $d['free_over_minor'] = Money::toMinor($d['free_over'] ?? '0', $c);

        return $this->act(fn (Actor $actor) => ['id' => $svc->saveZone($actor, $zone, $branch, $d)->id, 'message' => 'Saved.']);
    }

    public function slotSave(Request $request, DeliveryService $svc, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, LogisticsScreen::canZones());
        $d = $request->validate(['branch_id' => ['required', 'uuid'], 'days' => ['required', 'array'], 'days.*' => ['integer', 'between:1,7'], 'starts_at' => ['required', 'date_format:H:i'], 'ends_at' => ['required', 'date_format:H:i'],
            'cutoff_minutes' => ['nullable', 'integer', 'min:0', 'max:10080'], 'capacity' => ['nullable', 'integer', 'min:1', 'max:10000'], 'is_active' => ['boolean']],
            ['branch_id.*' => 'Choose the branch.', 'days.*' => 'Choose at least one day.', 'starts_at.*' => 'Enter when it starts.', 'ends_at.*' => 'Enter when it ends.', 'cutoff_minutes.*' => 'Enter how long before, in minutes.', 'capacity.*' => 'Enter how many deliveries fit, or leave it empty.']);
        $slot = $id ? $screen->slots()->findOrFail($id) : new DeliverySlot;
        $branch = Branch::findOrFail($slot->branch_id ?? $d['branch_id']);

        return $this->act(fn (Actor $actor) => ['id' => $svc->saveSlot($actor, $slot, $branch, $d)->id, 'message' => 'Saved.']);
    }

    public function zoneArchive(Request $request, string $id, ArchiveService $svc): JsonResponse
    {
        $zone = $this->screen($request, LogisticsScreen::canZones())->zones()->findOrFail($id);
        $d = $request->validate(['restore' => ['boolean'], 'reason' => ['required_unless:restore,true', 'nullable', 'string', 'min:3', 'max:255']], ['reason.*' => 'Say why (at least 3 letters).']);
        $restore = $d['restore'] ?? false;

        return $this->act(function (Actor $actor) use ($svc, $zone, $restore, $d) {
            $restore ? $svc->restore($actor, $zone) : $svc->archive($actor, $zone, $d['reason']);

            return ['message' => $restore ? 'Restored.' : 'Archived.'];
        });
    }
}
