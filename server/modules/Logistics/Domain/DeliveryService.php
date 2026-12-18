<?php

namespace Modules\Logistics\Domain;

use App\Domain\Channels\OnlineOrderService;
use App\Domain\Customers\CustomerService;
use App\Domain\Modules\ModuleService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\SalesOrder;
use App\Security\Authorizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliverySlot;
use Modules\Logistics\Models\DeliveryZone;
use Throwable;

/**
 * Deliveries: one address each, for an online order, a delivery note or an errand. The goods of an online order leave
 * the stock when it is delivered, through OnlineOrderService, so nothing is issued or charged twice; a delivery note has
 * already issued its goods. A delivery that fails waits for another try, or is cancelled.
 */
final class DeliveryService
{
    /** Wrong delivery codes before the office has to help (a four-digit code must not be guessable at the door). */
    public const CODE_TRIES = 5;

    public const PAID = ['cash' => 'Cash', 'momo' => 'Mobile money'];

    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly DocumentNumbers $numbers,
        private readonly OnlineOrderService $orders,
        private readonly ModuleService $modules,
    ) {}

    /** @param  array{name?: string, areas?: list<string>, minutes?: ?int}  $data */
    /** A time customers can choose in the online shop. Orders already placed keep the time they chose. */
    public function saveSlot(Actor $actor, DeliverySlot $slot, Branch $branch, array $data): DeliverySlot
    {
        $this->require($actor, 'logistics.setup', $branch);
        $days = array_values(array_unique(array_intersect(array_map('intval', (array) ($data['days'] ?? [])), array_keys(DeliverySlot::DAYS))));
        sort($days);
        if (! $days) {
            throw new DomainException('Choose at least one day.');
        }
        if ($data['ends_at'] <= $data['starts_at']) {
            throw new DomainException('The end must be after the start.');
        }
        $slot->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch->id, 'days' => $days, 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'],
            'cutoff_minutes' => max(0, (int) ($data['cutoff_minutes'] ?? 60)), 'capacity' => ($data['capacity'] ?? null) ? (int) $data['capacity'] : null, 'is_active' => (bool) ($data['is_active'] ?? true)]);

        return $this->recorder->save($actor, $slot, $slot->exists ? 'delivery_slot.updated' : 'delivery_slot.created', branchId: $branch->id);
    }

    public function saveZone(Actor $actor, DeliveryZone $zone, Branch $branch, array $data): DeliveryZone
    {
        $this->require($actor, 'logistics.setup', $branch);
        $name = trim((string) ($data['name'] ?? $zone->name));
        if ($name === '') {
            throw new DomainException('Name the zone.');
        }
        if (DeliveryZone::where('branch_id', $branch->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($zone->exists, fn ($q) => $q->whereKeyNot($zone->id))->exists()) {
            throw new DomainException("{$branch->name} already has a zone called {$name}.");
        }
        $areas = array_values(array_unique(array_filter(array_map(fn ($a) => mb_substr(trim((string) $a), 0, 80), (array) ($data['areas'] ?? $zone->areas ?? [])))));
        $zone->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch->id, 'name' => $name, 'areas' => $areas,
            'minutes' => ($data['minutes'] ?? null) ? max(1, (int) $data['minutes']) : null,
            'fee_minor' => max(0, (int) ($data['fee_minor'] ?? $zone->fee_minor ?? 0)), 'free_over_minor' => ($data['free_over_minor'] ?? 0) > 0 ? (int) $data['free_over_minor'] : null]);

        return $this->recorder->save($actor, $zone, $zone->exists ? 'delivery_zone.updated' : 'delivery_zone.created', branchId: $branch->id);
    }

    /**
     * @param  array{branch_id?: string, contact_name?: ?string, contact_phone?: ?string, address?: ?string, landmark?: ?string, zone_id?: ?string,
     *   packages?: ?int, promised_at?: ?string, note?: ?string}  $data  what is empty comes from the document
     */
    public function create(Actor $actor, string $sourceType, ?string $sourceId, array $data = []): DeliveryJob
    {
        [$branch, $from] = $this->source($sourceType, $sourceId, $data);
        $this->require($actor, 'logistics.dispatch', $branch);
        if (! $this->modules->isEnabled($branch, 'logistics')) {
            throw new DomainException("Logistics is not on at {$branch->name}.", 'module_disabled');
        }
        $s = fn (string $k, int $max) => mb_substr(trim((string) ($data[$k] ?? '')), 0, $max) ?: ($from[$k] ?? null);
        $name = $s('contact_name', 120);
        $address = $s('address', 255);
        if (! $name || ! $address) {
            throw new DomainException($name ? 'Give the address to deliver to.' : 'Give the name of the person to deliver to.');
        }
        $phone = $s('contact_phone', 30);
        $zone = ($data['zone_id'] ?? null) ? DeliveryZone::where('branch_id', $branch->id)->findOrFail($data['zone_id'])
            : (($from['zone_id'] ?? null) ? DeliveryZone::where('branch_id', $branch->id)->find($from['zone_id']) : null) ?? self::zoneFor($branch, $address.' '.$s('landmark', 255));
        $slot = isset($from['slot_start'], $from['slot_end']) ? [Carbon::parse($from['slot_start']), Carbon::parse($from['slot_end'])] : [null, null];

        return $this->recorder->transaction(function () use ($actor, $sourceType, $sourceId, $branch, $from, $s, $name, $address, $phone, $zone, $slot, $data) {
            if ($sourceId && DeliveryJob::where('source_type', $sourceType)->where('source_id', $sourceId)->where('status', '<>', 'cancelled')->lockForUpdate()->exists()) {
                throw new DomainException('This already has a delivery.', 'already_sent');
            }
            $job = (new DeliveryJob)->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch->id, 'number' => $this->numbers->next($actor->tenantId, 'delivery_job'),
                'source_type' => $sourceType, 'source_id' => $sourceId, 'source_number' => $from['number'] ?? null, 'contact_name' => $name,
                'contact_phone' => $phone ? (CustomerService::normalisePhone($phone) ?? $phone) : null, 'address' => $address, 'landmark' => $s('landmark', 255),
                'zone_id' => $zone?->id, 'items' => $from['items'] ?? [], 'packages' => max(1, (int) ($data['packages'] ?? 1)), 'collect_minor' => $from['collect'] ?? 0,
                'promised_at' => ($data['promised_at'] ?? null) ? Carbon::parse($data['promised_at']) : ($slot[1] ?? ($zone?->minutes ? now()->addMinutes($zone->minutes) : null)),
                'slot_start' => $slot[0], 'slot_end' => $slot[1], 'track_token' => Str::random(20),
                'note' => $s('note', 500), 'status' => 'waiting', 'code' => str_pad((string) random_int(0, 9999), 4, '0', STR_PAD_LEFT), 'created_by_name' => $actor->name]);

            return $this->recorder->save($actor, $job, 'delivery_job.created', branchId: $branch->id);
        });
    }

    /**
     * Handed over: by the rider of the run, or the office. Sent twice (a phone that did not hear back) it is taken once.
     *
     * @param  array{received_by?: ?string, code?: ?string, photo?: ?string, signature?: ?string, paid_method?: ?string, paid_reference?: ?string,
     *   lat?: ?float, lng?: ?float, at?: ?string}  $p  photo and signature: the picture's bytes
     */
    public function deliver(Actor $actor, DeliveryJob $job, array $p): DeliveryJob
    {
        $this->requireRiderOr($actor, $job);
        if ($job->fresh()->status === 'delivered') {
            return $job->fresh();
        }
        $given = trim((string) ($p['code'] ?? ''));
        if ($given !== '') {
            $this->checkCode($actor, $job, $given); // a wrong one is counted even though nothing is delivered
        }
        $by = mb_substr(trim((string) ($p['received_by'] ?? '')), 0, 120);
        if ($by === '') {
            throw new DomainException('Give the name of the person who received it.');
        }
        if ($given === '' && empty($p['photo']) && empty($p['signature'])) {
            throw new DomainException('Add proof: the customer’s code, a photo or a signature.', 'proof_needed');
        }
        $method = $p['paid_method'] ?? null;
        $reference = trim((string) ($p['paid_reference'] ?? '')) ?: null;
        $files = [];
        try {
            foreach (['photo' => '.jpg', 'signature' => '.png'] as $k => $ext) {
                if (! empty($p[$k])) {
                    $files[$k] = 'delivery-proof/'.Str::uuid7().$ext;
                    Storage::disk('local')->put($files[$k], $p[$k]);
                }
            }

            return $this->recorder->transaction(function () use ($actor, $job, $p, $by, $given, $method, $reference, $files) {
                $job = DeliveryJob::lockForUpdate()->findOrFail($job->id);
                if ($job->status !== 'out') {
                    throw new DomainException($job->status === 'delivered' ? 'This has been delivered.' : 'This delivery is not on the road.');
                }
                $order = $job->source_type === 'sales_order' ? SalesOrder::with('lines')->lockForUpdate()->findOrFail($job->source_id) : null;
                $done = $order?->status === 'fulfilled'; // someone completed it on the orders page: its goods and money are already in
                $due = $order && ! $done && $order->payment_status !== 'paid' ? (int) $order->total_minor : 0; // paid online since it left: nothing to take
                if ($due > 0 && ! isset(self::PAID[$method])) {
                    throw new DomainException('Say how the customer paid: cash or mobile money.');
                }
                if ($due > 0 && $method === 'momo' && strlen((string) $reference) < 4) {
                    throw new DomainException('Enter the mobile money transaction ID.');
                }
                if ($order && ! $done) {
                    $this->orders->handOver($actor, $order, $due > 0 ? ($method === 'cash' ? 'rider' : 'momo') : null, $reference);
                }
                $job->forceFill(['status' => 'delivered', 'done_at' => isset($p['at']) ? Carbon::parse($p['at'])->min(now()) : now(), 'received_by' => $by,
                    'photo_path' => $files['photo'] ?? null, 'signature_path' => $files['signature'] ?? null, 'code_ok' => $given !== '', 'code' => null,
                    'lat' => $p['lat'] ?? null, 'lng' => $p['lng'] ?? null, 'collected_minor' => $due,
                    'paid_method' => $due > 0 ? $method : null, 'paid_reference' => $due > 0 ? $reference : null, 'reason' => null]);
                $this->recorder->save($actor, $job, 'delivery_job.delivered', branchId: $job->branch_id);
                $this->runDone($actor, $job->run_id);

                return $job;
            });
        } catch (Throwable $e) {
            Storage::disk('local')->delete(array_values($files));
            throw $e;
        }
    }

    /** Nobody home, refused, wrong address: the goods come back. */
    public function fail(Actor $actor, DeliveryJob $job, string $reason, array $p = []): DeliveryJob
    {
        $this->requireRiderOr($actor, $job);
        if (trim($reason) === '') {
            throw new DomainException('Say why it was not delivered.');
        }

        return $this->recorder->transaction(function () use ($actor, $job, $reason, $p) {
            $job = DeliveryJob::lockForUpdate()->findOrFail($job->id);
            if ($job->status === 'failed') {
                return $job;
            }
            if ($job->status !== 'out') {
                throw new DomainException('This delivery is not on the road.');
            }
            $job->forceFill(['status' => 'failed', 'done_at' => isset($p['at']) ? Carbon::parse($p['at'])->min(now()) : now(), 'reason' => mb_substr(trim($reason), 0, 255),
                'lat' => $p['lat'] ?? null, 'lng' => $p['lng'] ?? null]);
            $this->recorder->save($actor, $job, 'delivery_job.failed', $reason, $job->branch_id);
            $this->runDone($actor, $job->run_id);

            return $job;
        });
    }

    /** The goods came back: send them again on another run. */
    public function retry(Actor $actor, DeliveryJob $job): DeliveryJob
    {
        $this->require($actor, 'logistics.dispatch', $job->branch);

        return $this->recorder->transaction(function () use ($actor, $job) {
            $job = DeliveryJob::lockForUpdate()->findOrFail($job->id);
            if ($job->status !== 'failed') {
                throw new DomainException('Only a delivery that failed can be tried again.');
            }
            $job->forceFill(['status' => 'waiting', 'run_id' => null, 'sequence' => null, 'out_at' => null, 'done_at' => null, 'code_tries' => 0]);

            return $this->recorder->save($actor, $job, 'delivery_job.retried', branchId: $job->branch_id);
        });
    }

    public function cancel(Actor $actor, DeliveryJob $job, string $reason): DeliveryJob
    {
        $this->require($actor, 'logistics.dispatch', $job->branch);
        if (trim($reason) === '') {
            throw new DomainException('Give the reason.');
        }

        return $this->recorder->transaction(function () use ($actor, $job, $reason) {
            $job = DeliveryJob::lockForUpdate()->findOrFail($job->id);
            if (! in_array($job->status, ['waiting', 'failed'], true)) {
                throw new DomainException($job->status === 'planned' ? 'Take it off the run first.' : 'Only a delivery that has not left, or that failed, can be cancelled.');
            }
            $job->forceFill(['status' => 'cancelled', 'reason' => mb_substr(trim($reason), 0, 255), 'code' => null]);

            return $this->recorder->save($actor, $job, 'delivery_job.cancelled', $reason, $job->branch_id);
        });
    }

    /** The zone whose places the address names; the longest name wins (East Legon Hills before East Legon). */
    public static function zoneFor(Branch $branch, string $address): ?DeliveryZone
    {
        $best = null;
        $length = 0;
        foreach (DeliveryZone::where('branch_id', $branch->id)->where('is_active', true)->whereNull('archived_at')->orderBy('name')->get() as $zone) {
            foreach ([$zone->name, ...$zone->areas] as $place) {
                if (mb_strlen($place) > $length && preg_match('/(?<![\p{L}\p{N}])'.preg_quote($place, '/').'(?![\p{L}\p{N}])/iu', $address)) {
                    [$best, $length] = [$zone, mb_strlen($place)];
                }
            }
        }

        return $best;
    }

    /** An online order's address on one line; shops send it in different shapes. */
    public static function addressOf(SalesOrder $order): string
    {
        $parts = array_filter(array_map(fn ($v) => trim((string) $v), array_filter(array_diff_key((array) $order->delivery_address, array_flip(['zone_id', 'zone', 'landmark', 'slot_start', 'slot_end'])), 'is_scalar')));

        return mb_substr(implode(', ', $parts), 0, 255);
    }

    /** The customer's code, to read out to them on the phone. Who looked is on the audit log. */
    public function showCode(Actor $actor, DeliveryJob $job): string
    {
        $this->require($actor, 'logistics.dispatch', $job->branch);
        if ($job->code === null) {
            throw new DomainException('This delivery no longer has a code.');
        }
        $this->recorder->transaction(fn () => $this->recorder->audit->record($actor, 'delivery_job.code_shown', $job, branchId: $job->branch_id));

        return $job->code;
    }

    /** @return array{0: Branch, 1: array<string, mixed>} */
    private function source(string $type, ?string $id, array $data): array
    {
        $items = fn ($lines) => $lines->map(fn ($l) => ['name' => $l->name, 'qty' => rtrim(rtrim((string) $l->qty, '0'), '.'), 'unit' => $l->uom_code])->all();
        if ($type === 'errand') {
            return [Branch::findOrFail($data['branch_id'] ?? null), []];
        }
        if ($type === 'sales_order') {
            $o = SalesOrder::with('lines', 'branch')->findOrFail($id);
            if ($o->fulfilment === 'pickup') {
                throw new DomainException('The customer collects this order.');
            }
            if (! in_array($o->status, ['confirmed', 'ready'], true)) {
                throw new DomainException($o->status === 'pending' ? 'This order has not been accepted yet.' : 'This order is not open.');
            }

            $chosen = (array) $o->delivery_address; // in our own shop the customer chose the area and the time

            return [$o->branch, ['number' => $o->number, 'contact_name' => $o->customer_name, 'contact_phone' => $o->customer_phone, 'note' => $o->note,
                'address' => self::addressOf($o), 'landmark' => $chosen['landmark'] ?? null, 'zone_id' => $chosen['zone_id'] ?? null, 'slot_start' => $chosen['slot_start'] ?? null, 'slot_end' => $chosen['slot_end'] ?? null, 'collect' => $o->payment_status === 'paid' ? 0 : (int) $o->total_minor, 'items' => $items($o->lines)]];
        }
        if ($type === 'delivery') {
            $d = Delivery::with('lines', 'branch', 'customer')->findOrFail($id);

            return [$d->branch, ['number' => $d->number, 'contact_name' => $d->customer->name, 'contact_phone' => $d->customer->phone, 'address' => $d->customer->address, 'items' => $items($d->lines)]];
        }
        throw new DomainException('Choose what is being delivered.');
    }

    /** Right, or refused and counted: the count is kept although the delivery is not. */
    private function checkCode(Actor $actor, DeliveryJob $job, string $given): void
    {
        $ok = $this->recorder->transaction(function () use ($actor, $job, $given) {
            $job = DeliveryJob::lockForUpdate()->findOrFail($job->id);
            if ($job->code_tries >= self::CODE_TRIES) {
                throw new DomainException('Too many wrong codes. Take a photo or a signature instead.', 'code_locked');
            }
            if ($job->code !== null && hash_equals($job->code, $given)) {
                return true;
            }
            $job->code_tries++;
            $this->recorder->save($actor, $job, 'delivery_job.wrong_code', branchId: $job->branch_id);

            return false;
        });
        if (! $ok) {
            throw new DomainException('That is not this delivery’s code.', 'wrong_code');
        }
    }

    /** The last delivery of a run is done: the rider is on the way back, with cash to hand in or nothing. */
    private function runDone(Actor $actor, ?string $runId): void
    {
        $run = $runId ? DeliveryRun::lockForUpdate()->find($runId) : null;
        if (! $run || $run->status !== 'out') {
            return;
        }
        $run->cash_expected_minor = (int) DeliveryJob::where('run_id', $run->id)->where('paid_method', 'cash')->sum('collected_minor');
        if (! DeliveryJob::where('run_id', $run->id)->where('status', 'out')->exists()) {
            $run->forceFill(['status' => $run->cash_expected_minor > 0 ? 'back' : 'closed', 'finished_at' => now()]);
        }
        $this->recorder->save($actor, $run, $run->status === 'out' ? 'delivery_run.updated' : 'delivery_run.finished', branchId: $run->branch_id);
    }

    private function requireRiderOr(Actor $actor, DeliveryJob $job): void
    {
        $mine = $actor->user && $job->run && $job->run->rider_id === $actor->user->id && $this->authz->allows($actor->user, 'logistics.ride', $job->branch);
        if (! $mine) {
            $this->require($actor, 'logistics.dispatch', $job->branch);
        }
    }

    private function require(Actor $actor, string $permission, Branch $branch): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission, $branch)) {
            throw new AccessDenied;
        }
    }
}
