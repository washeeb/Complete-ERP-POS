<?php

namespace Modules\Logistics\Office;

use App\Domain\Modules\ModuleService;
use App\Domain\Office\CompanyScreen;
use App\Models\MaintenanceAsset;
use App\Models\Supplier;
use App\Models\User;
use App\Support\Erp;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Modules\Logistics\Domain\FleetService;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\FuelLog;
use Modules\Logistics\Models\VehiclePaper;
use Throwable;

/** What the vehicles' and couriers' pages show, for the branches the person sends deliveries from. */
final class FleetScreen
{
    private readonly LogisticsScreen $base;

    public function __construct(private readonly User $user)
    {
        $this->base = new LogisticsScreen($user);
    }

    public static function canView(): bool
    {
        return Erp::canAnywhere('logistics.dispatch') && ModuleService::enabledAnywhere('logistics');
    }

    public static function canChange(): bool
    {
        return self::canView() && Erp::canAnywhere('logistics.setup');
    }

    public function vehicles(): Builder
    {
        return $this->base->mine(DeliveryVehicle::query(), 'logistics.dispatch');
    }

    public function couriers(): Builder
    {
        return $this->base->mine(DeliveryCourier::query(), 'logistics.dispatch');
    }

    /** @param  array<string, mixed>  $p */
    public function vehicleList(array $p): array
    {
        [$from, $to] = self::period($p);
        $fleet = app(FleetService::class);
        $archive = new CompanyScreen($this->user);
        $rows = self::shown($this->vehicles()->with('branch', 'papers'), $p)->orderBy('reg_no')->get();

        return $this->top($from, $to) + ['kinds' => LogisticsScreen::choices(DeliveryVehicle::KINDS), 'fuels' => LogisticsScreen::choices(DeliveryVehicle::FUELS), 'assets' => $this->assets(),
            'rows' => $rows->map(fn (DeliveryVehicle $v) => $this->vehicle($v) + ['cost' => $fleet->cost($v, $from, $to)] + $archive->archiveOf($v))->all()];
    }

    /** @param  array<string, mixed>  $p */
    public function detail(DeliveryVehicle $v, array $p): array
    {
        [$from, $to] = self::period($p);
        $c = $this->base->m()['currency'];

        return $this->top($from, $to) + $this->vehicle($v) + (new CompanyScreen($this->user))->archiveOf($v) + [
            'kinds' => LogisticsScreen::choices(DeliveryVehicle::KINDS), 'fuels' => LogisticsScreen::choices(DeliveryVehicle::FUELS), 'assets' => $this->assets(),
            'paper_kinds' => LogisticsScreen::choices(VehiclePaper::KINDS), 'cost' => app(FleetService::class)->cost($v, $from, $to),
            'asset' => $v->asset ? ['name' => $v->asset->name, 'number' => $v->asset->number] : null,
            'papers' => $v->papers->sortByDesc('expires_on')->values()->map(fn (VehiclePaper $x) => ['id' => $x->id, 'kind' => $x->kind, 'kind_label' => VehiclePaper::KINDS[$x->kind], 'number' => $x->number,
                'starts' => $x->starts_on->toDateString(), 'expires' => $x->expires_on->toDateString(), 'cost' => $x->cost_minor, 'cost_text' => $x->cost_minor ? str_replace(',', '', Money::format($x->cost_minor, $c)) : '', 'state' => $this->paperState($v, $x)])->all(),
            'logs' => FuelLog::where('vehicle_id', $v->id)->whereBetween('filled_on', [$from->toDateString(), $to->toDateString()])->orderByDesc('filled_on')->orderByDesc('odometer_km')->limit(200)->get()
                ->map(fn (FuelLog $l) => ['id' => $l->id, 'day' => $l->filled_on->toDateString(), 'litres' => (float) $l->litres, 'amount' => $l->amount_minor, 'km' => $l->odometer_km, 'by' => $l->by_name, 'own' => $l->expense_claim_id !== null, 'note' => $l->note])->all()];
    }

    /** @param  array<string, mixed>  $p */
    public function courierList(array $p): array
    {
        [$from, $to] = self::period($p);
        $archive = new CompanyScreen($this->user);
        $c = $this->base->m()['currency'];
        $rows = self::shown($this->couriers()->with('branch', 'supplier'), $p)->orderBy('name')->get();
        $runs = DeliveryRun::whereIn('courier_id', $rows->modelKeys())->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->withCount(['jobs as sent', 'jobs as done' => fn ($q) => $q->where('status', 'delivered')])->get()->groupBy('courier_id');

        return $this->top($from, $to) + ['rows' => $rows->map(function (DeliveryCourier $x) use ($runs, $archive, $c) {
            $mine = $runs[$x->id] ?? collect();

            return ['id' => $x->id, 'name' => $x->name, 'branch' => $x->branch->name, 'supplier' => $x->supplier?->name, 'runs' => $mine->count(), 'sent' => $mine->sum('sent'), 'delivered' => $mine->sum('done'),
                'charges' => $mine->sum('courier_charge_minor'), 'values' => ['branch_id' => $x->branch_id, 'name' => $x->name, 'phone' => $x->phone ?? '', 'supplier_id' => $x->supplier_id ?? '',
                    'charge' => $x->charge_minor ? str_replace(',', '', Money::format($x->charge_minor, $c)) : '']] + $archive->archiveOf($x);
        })->all()];
    }

    public function suppliers(string $q): array
    {
        $like = '%'.addcslashes($q, '%_\\').'%';

        return Supplier::whereNull('archived_at')->where('name', 'ilike', $like)->orderBy('name')->limit(20)->get()->map(fn ($s) => ['id' => $s->id, 'label' => $s->name])->all();
    }

    /** For planning a run: the branch's vehicles, and those whose papers have ended. */
    public static function forBoard(string $branchId): array
    {
        return DeliveryVehicle::with('papers')->where('branch_id', $branchId)->whereNull('archived_at')->orderBy('reg_no')->get()
            ->map(fn (DeliveryVehicle $v) => ['id' => $v->id, 'label' => $v->name ? "{$v->reg_no} ({$v->name})" : $v->reg_no, 'expired' => array_map(fn ($x) => VehiclePaper::KINDS[$x->kind], $v->lapsed())])->all();
    }

    private function vehicle(DeliveryVehicle $v): array
    {
        $next = $v->current()->sortBy('expires_on')->first();

        return ['id' => $v->id, 'reg_no' => $v->reg_no, 'name' => $v->name, 'branch' => $v->branch->name, 'kind_label' => DeliveryVehicle::KINDS[$v->kind], 'fuel_label' => DeliveryVehicle::FUELS[$v->fuel], 'km' => $v->odometer_km,
            'next_paper' => $next ? ['label' => VehiclePaper::KINDS[$next->kind], 'on' => $next->expires_on->toDateString(), 'state' => $this->paperState($v, $next)] : null,
            'values' => ['branch_id' => $v->branch_id, 'reg_no' => $v->reg_no, 'name' => $v->name ?? '', 'kind' => $v->kind, 'fuel' => $v->fuel, 'asset_id' => $v->asset_id ?? '', 'odometer_km' => (string) ($v->odometer_km ?? '')]];
    }

    /** @return string old (a later one is on file) · expired · soon · ok */
    private function paperState(DeliveryVehicle $v, VehiclePaper $p): string
    {
        return match (true) {
            ! $v->current()->contains('id', $p->id) => 'old', $p->expires_on->lt(today()) => 'expired',
            $p->expires_on->lte(today()->addDays(FleetService::WARN_DAYS)) => 'soon', default => 'ok'
        };
    }

    /** Vehicles on the service desk's equipment list, to take the servicing and its cost from. */
    private function assets(): array
    {
        return LogisticsScreen::choices(MaintenanceAsset::where('owner', 'own')->where('category', 'vehicle')->where('status', '<>', 'retired')->whereIn('branch_id', array_keys($this->base->branches('logistics.dispatch')))
            ->orderBy('name')->get()->mapWithKeys(fn ($a) => [$a->id => "{$a->name} ({$a->number})"])->all());
    }

    private function top(Carbon $from, Carbon $to): array
    {
        return $this->base->m() + ['can_change' => self::canChange(), 'branches' => LogisticsScreen::choices($this->base->branches('logistics.setup')), 'from' => $from->toDateString(), 'to' => $to->toDateString()];
    }

    private static function shown(Builder $q, array $p): Builder
    {
        return match ($p['show'] ?? '') {
            'archived' => $q->whereNotNull('archived_at'), 'both' => $q, default => $q->whereNull('archived_at')
        };
    }

    /** @return array{0: Carbon, 1: Carbon} this month unless other days are asked for */
    private static function period(array $p): array
    {
        $day = function (string $k, Carbon $else) use ($p) {
            try {
                return is_string($p[$k] ?? null) && preg_match('/^\d{4}-\d\d-\d\d$/', $p[$k]) ? Carbon::parse($p[$k]) : $else;
            } catch (Throwable) {
                return $else;
            }
        };
        [$from, $to] = [$day('from', today()->startOfMonth()), $day('to', today())];

        return $from->gt($to) ? [$to, $from] : [$from, $to];
    }
}
