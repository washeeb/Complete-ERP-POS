<?php

namespace Modules\Logistics\Http;

use App\Domain\Org\ArchiveService;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Branch;
use App\Models\Supplier;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Logistics\Domain\FleetService;
use Modules\Logistics\Domain\RoutePlanner;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\VehiclePaper;
use Modules\Logistics\Office\FleetScreen;
use Modules\Logistics\Office\LogisticsScreen;

/** Logistics in the back office: the vehicles with their papers and fuel, outside couriers, and the order of a run's stops. */
class FleetController extends Controller
{
    use ActsOnAccess;

    private const AMOUNT = 'regex:/^\d{1,9}(\.\d{1,3})?$/';

    public function __construct(private readonly FleetService $fleet) {}

    private function screen(Request $r, bool $change = false): FleetScreen
    {
        $this->allowed($change ? FleetScreen::canChange() : FleetScreen::canView());

        return new FleetScreen($r->user());
    }

    public function vehicles(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->vehicleList($request->query()));
    }

    public function vehicle(Request $request, string $id): JsonResponse
    {
        $screen = $this->screen($request);

        return response()->json($screen->detail($screen->vehicles()->with('branch', 'papers', 'asset')->findOrFail($id), $request->query()));
    }

    public function vehicleSave(Request $request, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, true);
        $d = $request->validate(['branch_id' => ['required', 'uuid'], 'reg_no' => ['required', 'string', 'max:30'], 'name' => ['nullable', 'string', 'max:80'], 'kind' => ['required', Rule::in(array_keys(DeliveryVehicle::KINDS))],
            'fuel' => ['required', Rule::in(array_keys(DeliveryVehicle::FUELS))], 'asset_id' => ['nullable', 'uuid'], 'odometer_km' => ['nullable', 'integer', 'min:0', 'max:9999999']],
            ['branch_id.*' => 'Choose the branch.', 'reg_no.*' => 'Enter the registration number (at most 30 letters and numbers).', 'kind.*' => 'Choose what it is.', 'fuel.*' => 'Choose what it runs on.', 'odometer_km.*' => 'Enter the kilometres on the clock as a whole number.']);
        $v = $id ? $screen->vehicles()->findOrFail($id) : new DeliveryVehicle;
        $branch = Branch::findOrFail($v->branch_id ?? $d['branch_id']); // it stays at its branch: its runs and costs are there

        return $this->act(fn (Actor $actor) => ['id' => $this->fleet->saveVehicle($actor, $v, $branch, $d)->id, 'message' => 'Saved.']);
    }

    public function paperSave(Request $request, string $id, ?string $paper = null): JsonResponse
    {
        $v = $this->screen($request, true)->vehicles()->with('branch')->findOrFail($id);
        $d = $request->validate(['kind' => ['required', Rule::in(array_keys(VehiclePaper::KINDS))], 'number' => ['nullable', 'string', 'max:80'], 'starts_on' => ['required', 'date_format:Y-m-d'], 'expires_on' => ['required', 'date_format:Y-m-d'],
            'cost' => ['nullable', self::AMOUNT]], ['kind.*' => 'Choose which paper it is.', 'starts_on.*' => 'Enter the day it starts.', 'expires_on.*' => 'Enter the day it ends.', 'cost.*' => 'Enter what it cost as an amount, such as 350.']);
        $d['cost_minor'] = $this->minor($request, $d['cost'] ?? null);
        $p = $paper ? $v->papers()->findOrFail($paper) : new VehiclePaper;

        return $this->act(fn (Actor $actor) => ['id' => $this->fleet->savePaper($actor, $v, $p, $d)->id, 'message' => 'Saved.']);
    }

    public function fuelSave(Request $request, string $id): JsonResponse
    {
        $v = $this->screen($request)->vehicles()->with('branch')->findOrFail($id);
        $d = $request->validate(['filled_on' => ['required', 'date_format:Y-m-d'], 'litres' => ['required', 'numeric', 'gt:0', 'max:9999'], 'amount' => ['required', self::AMOUNT], 'odometer_km' => ['required', 'integer', 'min:1', 'max:9999999'],
            'own_money' => ['boolean'], 'note' => ['nullable', 'string', 'max:255']],
            ['filled_on.*' => 'Enter the day.', 'litres.*' => 'Enter the litres.', 'amount.*' => 'Enter the amount, such as 150 or 150.00.', 'odometer_km.*' => 'Enter the kilometres on the clock.']);
        $d['amount_minor'] = $this->minor($request, $d['amount']);

        return $this->act(fn (Actor $actor) => ['id' => ($log = $this->fleet->fuel($actor, $v, $d))->id, 'message' => $log->expense_claim_id ? 'Saved. It is also an expense claim, to be approved and paid back.' : 'Saved.']);
    }

    public function couriers(Request $request): JsonResponse
    {
        return response()->json($this->screen($request)->courierList($request->query()));
    }

    public function courierSave(Request $request, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, true);
        $d = $request->validate(['branch_id' => ['required', 'uuid'], 'name' => ['required', 'string', 'max:120'], 'phone' => ['nullable', 'string', 'max:30'], 'charge' => ['nullable', self::AMOUNT], 'supplier_id' => ['nullable', 'uuid', function ($a, $x, $fail) {
            Supplier::whereKey($x)->exists() || $fail('Choose a supplier from the list.');
        }]], ['branch_id.*' => 'Choose the branch.', 'name.*' => 'Name the courier.', 'charge.*' => 'Enter the charge as an amount, such as 25.']);
        $c = $id ? $screen->couriers()->findOrFail($id) : new DeliveryCourier;
        $branch = Branch::findOrFail($c->branch_id ?? $d['branch_id']);
        $d['charge_minor'] = $this->minor($request, $d['charge'] ?? null);

        return $this->act(fn (Actor $actor) => ['id' => $this->fleet->saveCourier($actor, $c, $branch, $d)->id, 'message' => 'Saved.']);
    }

    public function suppliers(Request $request): JsonResponse
    {
        return response()->json(['results' => $this->screen($request, true)->suppliers(mb_substr((string) $request->query('q'), 0, 60))]);
    }

    /** vehicles or couriers: archive with a reason, or restore */
    public function archive(Request $request, string $what, string $id, ArchiveService $svc): JsonResponse
    {
        $screen = $this->screen($request, true);
        /** @var Model $row */
        $row = ($what === 'vehicles' ? $screen->vehicles() : $screen->couriers())->findOrFail($id);
        $d = $request->validate(['restore' => ['boolean'], 'reason' => ['required_unless:restore,true', 'nullable', 'string', 'min:3', 'max:255']], ['reason.*' => 'Say why (at least 3 letters).']);
        $restore = $d['restore'] ?? false;

        return $this->act(function (Actor $actor) use ($svc, $row, $restore, $d) {
            $restore ? $svc->restore($actor, $row) : $svc->archive($actor, $row, $d['reason']);

            return ['message' => $restore ? 'Restored.' : 'Archived.'];
        });
    }

    /** A suggested order for the stops of a run being planned; nothing is saved. */
    public function route(Request $request, RoutePlanner $planner): JsonResponse
    {
        $this->allowed(LogisticsScreen::canView());
        $ids = $request->validate(['job_ids' => ['required', 'array', 'min:2', 'max:100'], 'job_ids.*' => ['uuid']], ['job_ids.*' => 'Choose at least two deliveries.'])['job_ids'];
        $jobs = (new LogisticsScreen($request->user()))->jobs('logistics.dispatch')->whereIn('id', $ids)->get()->sortBy(fn (DeliveryJob $j) => array_search($j->id, $ids, true))->values()->all();

        return response()->json($planner->order($jobs));
    }

    private function minor(Request $request, ?string $amount): int
    {
        return Money::toMinor($amount ?: '0', $request->user()->tenant?->currency_code ?? 'GHS');
    }
}
