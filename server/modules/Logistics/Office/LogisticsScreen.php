<?php

namespace Modules\Logistics\Office;

use App\Domain\Modules\ModuleService;
use App\Domain\Office\CompanyScreen;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Delivery;
use App\Models\RoleAssignment;
use App\Models\SalesOrder;
use App\Models\User;
use App\Security\Authorizer;
use App\Support\Erp;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Modules\Logistics\Domain\DeliveryService;
use Modules\Logistics\Domain\HomeDelivery;
use Modules\Logistics\Domain\Tracking;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliverySlot;
use Modules\Logistics\Models\DeliveryZone;

/**
 * What Logistics' back-office pages show: the dispatch board, deliveries, runs and zones, for the branches the person
 * may see. The expected cash of a run not counted yet is never sent: whoever counts it must really count.
 */
final class LogisticsScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public const JOB_TONE = ['waiting' => 'warning', 'planned' => 'informative', 'out' => 'brand', 'delivered' => 'success', 'failed' => 'danger', 'cancelled' => 'subtle'];

    public const RUN_TONE = ['planned' => 'informative', 'out' => 'brand', 'back' => 'warning', 'closed' => 'success', 'cancelled' => 'subtle'];

    public function __construct(private readonly User $user) {}

    public static function canView(): bool
    {
        return Erp::canAnywhere('logistics.view') && ModuleService::enabledAnywhere('logistics');
    }

    public static function canZones(): bool
    {
        return Erp::canAnywhere('logistics.setup') && ModuleService::enabledAnywhere('logistics');
    }

    public function jobs(string $permission = 'logistics.view'): Builder
    {
        return $this->mine(DeliveryJob::query(), $permission);
    }

    public function runs(string $permission = 'logistics.view'): Builder
    {
        return $this->mine(DeliveryRun::query(), $permission);
    }

    public function zones(): Builder
    {
        return $this->mine(DeliveryZone::query(), 'logistics.setup');
    }

    public function slots(): Builder
    {
        return $this->mine(DeliverySlot::query(), 'logistics.setup');
    }

    /** Fees are sold as a product; without it the shop cannot take a delivery order that has a fee. */
    private function feeReady(): bool
    {
        try {
            return (bool) app(HomeDelivery::class)->feeUnit($this->user->tenant_id);
        } catch (DomainException) {
            return false;
        }
    }

    /** Where the board begins when no branch was chosen: the first with something to send or a run under way, else the first. @param list<string> $ids */
    private function busiest(array $ids): string
    {
        $busy = DeliveryJob::whereIn('branch_id', $ids)->where('status', 'waiting')->distinct()->pluck('branch_id')
            ->merge(DeliveryRun::whereIn('branch_id', $ids)->whereIn('status', ['planned', 'out', 'back'])->distinct()->pluck('branch_id'))
            ->merge(SalesOrder::whereIn('branch_id', $ids)->where('fulfilment', 'delivery')->whereIn('status', ['confirmed', 'ready'])->distinct()->pluck('branch_id'))->all();

        return (string) (collect($ids)->first(fn ($id) => in_array($id, $busy, true)) ?? ($ids[0] ?? ''));
    }

    /** @param  array<string, mixed>  $p */
    public function board(array $p): array
    {
        $branches = $this->branches('logistics.view');
        $id = isset($branches[$p['branch'] ?? '']) ? $p['branch'] : $this->busiest(array_keys($branches));
        $branch = Branch::find($id);
        if (! $branch) {
            return $this->m() + ['branch' => '', 'branches' => [], 'riders' => [], 'couriers' => [], 'vehicles' => [], 'can' => ['dispatch' => false, 'cash' => false], 'late' => 0, 'out' => 0, 'cash' => 0, 'orders' => [], 'waiting' => [], 'runs' => []];
        }
        $waiting = DeliveryJob::with('zone')->where('branch_id', $id)->where('status', 'waiting')->orderByRaw('promised_at NULLS LAST')->orderBy('created_at')->limit(200)->get();
        $runs = DeliveryRun::with('jobs.zone')->where('branch_id', $id)->whereIn('status', ['planned', 'out', 'back'])->orderBy('created_at')->get();
        $orders = SalesOrder::where('branch_id', $id)->where('fulfilment', 'delivery')->whereIn('status', ['confirmed', 'ready'])
            ->whereNotIn('id', DeliveryJob::where('source_type', 'sales_order')->whereNotNull('source_id')->where('status', '<>', 'cancelled')->select('source_id'))
            ->orderBy('placed_at')->limit(200)->get();

        return $this->m() + ['branch' => $id, 'branches' => self::choices($branches), 'riders' => self::choices($this->riders($branch)),
            'couriers' => self::choices(DeliveryCourier::where('branch_id', $id)->whereNull('archived_at')->orderBy('name')->pluck('name', 'id')->all()), 'vehicles' => FleetScreen::forBoard($id),
            'can' => ['dispatch' => $this->may('logistics.dispatch', $branch), 'cash' => $this->may('logistics.cash', $branch)],
            'late' => DeliveryJob::where('branch_id', $id)->whereIn('status', ['waiting', 'planned', 'out'])->where('promised_at', '<', now())->count(),
            'out' => DeliveryJob::where('branch_id', $id)->where('status', 'out')->count(), 'cash' => $runs->where('status', 'back')->count(),
            'orders' => $orders->map(fn (SalesOrder $o) => ['id' => $o->id, 'number' => $o->number, 'customer' => $o->customer_name, 'phone' => $o->customer_phone,
                'address' => DeliveryService::addressOf($o), 'total' => (int) $o->total_minor, 'paid' => $o->payment_status === 'paid', 'placed' => $o->placed_at?->toIso8601String()])->all(),
            'waiting' => $waiting->map(fn ($j) => $this->job($j))->all(), 'runs' => $runs->map(fn ($r) => $this->run($r))->all()];
    }

    /** @param  array<string, mixed>  $p */
    public function jobList(array $p): array
    {
        $q = $this->jobs();
        if (($s = mb_substr(trim((string) ($p['q'] ?? '')), 0, 60)) !== '') {
            $like = '%'.addcslashes($s, '%_\\').'%';
            $q->where(fn ($w) => collect(['number', 'source_number', 'contact_name', 'contact_phone', 'address'])->each(fn ($c) => $w->orWhere($c, 'ilike', $like)));
        }
        if (isset(DeliveryJob::STATUSES[$p['status'] ?? ''])) {
            $q->where('status', $p['status']);
        }
        if (isset($this->seenRiders()[$p['rider'] ?? ''])) {
            $q->whereIn('run_id', DeliveryRun::whereRaw('coalesce(rider_id, courier_id) = ?', [$p['rider']])->select('id'));
        }

        return $this->listOf($q->with('zone', 'run'), $p, DeliveryJob::STATUSES, fn ($j) => $this->job($j));
    }

    /** @param  array<string, mixed>  $p */
    public function runList(array $p): array
    {
        $q = $this->runs();
        if (isset(DeliveryRun::STATUSES[$p['status'] ?? ''])) {
            $q->where('status', $p['status']);
        }
        if (isset($this->seenRiders()[$p['rider'] ?? ''])) {
            $q->whereRaw('coalesce(rider_id, courier_id) = ?', [$p['rider']]);
        }

        return $this->listOf($q->with('jobs.zone'), $p, DeliveryRun::STATUSES, fn ($r) => $this->run($r));
    }

    public function detail(DeliveryJob $j): array
    {
        $dispatch = $this->may('logistics.dispatch', $j->branch);
        $link = ['sales_order' => '/office/online/orders/', 'delivery' => '/office/deliveries/'][$j->source_type] ?? null;

        return $this->m() + $this->job($j) + ['phone' => $j->contact_phone, 'landmark' => $j->landmark, 'note' => $j->note, 'packages' => $j->packages, 'run' => $j->run?->number,
            'source_label' => DeliveryJob::SOURCES[$j->source_type], 'source_link' => $link && $j->source_id ? $link.$j->source_id : null, 'items' => $j->items, 'received_by' => $j->received_by,
            'code_ok' => $j->code_ok, 'paid_label' => DeliveryService::PAID[$j->paid_method] ?? null, 'paid_reference' => $j->paid_reference, 'reason' => $j->reason,
            'map' => $j->lat !== null && $j->lng !== null ? "https://www.openstreetmap.org/?mlat={$j->lat}&mlon={$j->lng}#map=17/{$j->lat}/{$j->lng}" : null,
            'photo' => $j->photo_path ? "/office-api/logistics/jobs/{$j->id}/proof/photo" : null, 'signature' => $j->signature_path ? "/office-api/logistics/jobs/{$j->id}/proof/signature" : null,
            'track' => in_array($j->status, ['waiting', 'planned', 'out'], true) ? Tracking::url($j) : null, 'methods' => self::choices(DeliveryService::PAID),
            'actions' => ['deliver' => $dispatch && $j->status === 'out', 'fail' => $dispatch && $j->status === 'out', 'retry' => $dispatch && $j->status === 'failed',
                'cancel' => $dispatch && in_array($j->status, ['waiting', 'failed'], true), 'code' => $dispatch && $j->code !== null && $j->status !== 'cancelled']];
    }

    /** @param  array<string, mixed>  $p */
    public function zoneList(array $p): array
    {
        $q = $this->zones()->with('branch');
        match ($p['show'] ?? '') {
            'archived' => $q->whereNotNull('archived_at'), 'both' => null, default => $q->whereNull('archived_at')
        };
        $archive = new CompanyScreen($this->user);

        $c = $this->m()['currency'];
        $n = fn (int $m) => str_replace(',', '', Money::format($m, $c));

        return $this->m() + ['can_create' => true, 'branches' => self::choices($this->branches('logistics.setup')),
            'days' => self::choices(DeliverySlot::DAYS), 'fee_ready' => $this->feeReady(),
            'slots' => $this->slots()->with('branch')->orderBy('starts_at')->get()->map(fn (DeliverySlot $s) => ['id' => $s->id, 'branch' => $s->branch->name,
                'days' => implode(', ', array_map(fn ($d) => DeliverySlot::DAYS[$d], $s->days)), 'values' => ['branch_id' => $s->branch_id, 'days' => array_map('strval', $s->days), 'starts_at' => $s->starts_at, 'ends_at' => $s->ends_at,
                    'cutoff_minutes' => (string) $s->cutoff_minutes, 'capacity' => (string) ($s->capacity ?? ''), 'is_active' => $s->is_active]])->all(),
            'rows' => $q->orderBy('name')->get()->map(fn (DeliveryZone $z) => ['id' => $z->id, 'name' => $z->name, 'branch' => $z->branch->name,
                'values' => ['branch_id' => $z->branch_id, 'name' => $z->name, 'areas' => $z->areas, 'minutes' => (string) ($z->minutes ?? ''),
                    'fee' => $z->fee_minor ? $n($z->fee_minor) : '', 'free_over' => $z->free_over_minor ? $n($z->free_over_minor) : '']] + $archive->archiveOf($z))->all()];
    }

    /** Delivery notes that have no delivery yet, by number or customer. */
    public function notes(string $q): array
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return $this->mine(Delivery::query(), 'logistics.dispatch')->with('customer')
            ->where(fn ($w) => $w->where('number', 'ilike', $like)->orWhereHas('customer', fn ($c) => $c->where('name', 'ilike', $like)))
            ->whereNotIn('id', DeliveryJob::where('source_type', 'delivery')->whereNotNull('source_id')->where('status', '<>', 'cancelled')->select('source_id'))
            ->orderByDesc('created_at')->limit(20)->get()
            ->map(fn (Delivery $d) => ['id' => $d->id, 'label' => "{$d->number} · {$d->customer->name}", 'detail' => $d->customer->address])->all();
    }

    /** @return array<string, string> branches with Logistics on where the person holds this permission */
    public function branches(string $permission): array
    {
        $ids = Erp::branchIds($permission);
        $modules = app(ModuleService::class);

        return Branch::whereNull('archived_at')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->get()
            ->filter(fn ($b) => $modules->isEnabled($b, 'logistics'))->pluck('name', 'id')->all();
    }

    /** @return array<string, string> */
    private function riders(Branch $branch): array
    {
        $authz = app(Authorizer::class);
        $holders = RoleAssignment::whereNull('revoked_at')->whereHas('role.permissions', fn ($q) => $q->where('key', 'logistics.ride'))->select('user_id');

        return User::where('is_active', true)->whereIn('id', $holders)->orderBy('name')->get()->filter(fn ($u) => $authz->allows($u, 'logistics.ride', $branch))->pluck('name', 'id')->all();
    }

    /** @return array<string, string> everyone who has had a run the person may see, outside couriers too */
    private function seenRiders(): array
    {
        return $this->seen ??= $this->runs()->selectRaw('distinct coalesce(rider_id, courier_id) as who, rider_name')->orderBy('rider_name')->pluck('rider_name', 'who')->all();
    }

    private ?array $seen = null;

    private function job(DeliveryJob $j): array
    {
        $open = in_array($j->status, ['waiting', 'planned', 'out'], true);

        return ['id' => $j->id, 'number' => $j->number, 'source' => $j->source_number, 'contact' => $j->contact_name, 'address' => $j->address, 'zone' => $j->zone?->name,
            'rider' => $j->run_id ? $j->run?->rider_name : null, 'collect' => $j->collect_minor, 'collected' => $j->collected_minor, 'promised' => $j->promised_at?->toIso8601String(),
            'done' => $j->done_at?->toIso8601String(), 'late' => $open && $j->promised_at?->isPast() === true, 'attempts' => $j->attempts, 'status' => $j->status,
            'status_label' => DeliveryJob::STATUSES[$j->status], 'tone' => self::JOB_TONE[$j->status]];
    }

    private function run(DeliveryRun $r): array
    {
        $r->jobs->each->setRelation('run', $r);

        return ['id' => $r->id, 'number' => $r->number, 'rider_id' => $r->rider_id, 'rider' => $r->rider_name, 'courier_id' => $r->courier_id, 'charge' => $r->courier_charge_minor, 'vehicle_id' => $r->vehicle_id, 'vehicle' => $r->vehicle_no, 'note' => $r->note, 'status' => $r->status,
            'status_label' => DeliveryRun::STATUSES[$r->status], 'tone' => self::RUN_TONE[$r->status], 'started' => $r->started_at?->toIso8601String(), 'finished' => $r->finished_at?->toIso8601String(),
            'stops' => $r->jobs->count(), 'delivered' => $r->jobs->where('status', 'delivered')->count(), 'cash_expected' => $r->status === 'closed' ? $r->cash_expected_minor : null,
            'cash_counted' => $r->cash_counted_minor, 'settled_by' => $r->settled_by_name,
            'can_settle' => $r->status === 'back' && $r->rider_id !== $this->user->id && $this->may('logistics.cash', $r->branch), 'jobs' => $r->jobs->map(fn ($j) => $this->job($j))->all()];
    }

    private function listOf(Builder $q, array $p, array $statuses, callable $row): array
    {
        $per = in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));

        return $this->m() + ['total' => (clone $q)->count(), 'page' => $page, 'per' => $per, 'statuses' => self::choices($statuses), 'riders' => self::choices($this->seenRiders()),
            'rows' => $q->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $per)->get()->map($row)->all()];
    }

    public function mine(Builder $q, string $permission): Builder
    {
        $ids = Erp::branchIds($permission);

        return $q->when($ids !== null, fn ($w) => $w->whereIn('branch_id', $ids));
    }

    private function may(string $permission, Branch $branch): bool
    {
        return app(Authorizer::class)->allows($this->user, $permission, $branch);
    }

    public function m(): array
    {
        $c = $this->user->tenant?->currency_code ?? 'GHS';

        return ['currency' => $c, 'exponent' => Money::exponent($c)];
    }

    public static function choices(array $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }
}
