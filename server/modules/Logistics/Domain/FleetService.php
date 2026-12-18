<?php

namespace Modules\Logistics\Domain;

use App\Domain\Expenses\ExpenseService;
use App\Domain\Messaging\Notifier;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Account;
use App\Models\Branch;
use App\Models\MaintenanceAsset;
use App\Models\MaintenanceOrder;
use App\Security\Authorizer;
use Illuminate\Support\Carbon;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\FuelLog;
use Modules\Logistics\Models\VehiclePaper;

/**
 * The vehicles that deliver: their papers and reminders, fuel, and what a kilometre costs. Money goes through what
 * already posts it: fuel from someone's own pocket is an expense claim, servicing is a work order in the service desk.
 * A fuel entry by itself never posts, so fuel bought on the company's account is not counted twice in the books.
 */
final class FleetService
{
    public const WARN_DAYS = 30;

    public const FUEL_ACCOUNT = '6500'; // Transport and fuel

    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly ExpenseService $expenses,
        private readonly Notifier $notifier,
    ) {}

    public function saveVehicle(Actor $actor, DeliveryVehicle $v, Branch $branch, array $d): DeliveryVehicle
    {
        $this->require($actor, 'logistics.setup', $branch);
        $reg = mb_strtoupper(preg_replace('/\s+/', ' ', trim((string) ($d['reg_no'] ?? $v->reg_no))));
        if ($reg === '') {
            throw new DomainException('Enter the registration number (for a bicycle, a name of your own).');
        }
        if (DeliveryVehicle::where('reg_no', $reg)->when($v->exists, fn ($q) => $q->whereKeyNot($v->id))->exists()) {
            throw new DomainException("{$reg} is already registered.");
        }
        $asset = ($d['asset_id'] ?? null) ? MaintenanceAsset::where('owner', 'own')->where('category', 'vehicle')->find($d['asset_id']) ?? throw new DomainException('Choose a vehicle from the equipment list.') : null;
        $v->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch->id, 'reg_no' => mb_substr($reg, 0, 30), 'name' => mb_substr(trim((string) ($d['name'] ?? '')), 0, 80) ?: null,
            'kind' => isset(DeliveryVehicle::KINDS[$d['kind'] ?? '']) ? $d['kind'] : ($v->kind ?? 'motorbike'), 'fuel' => isset(DeliveryVehicle::FUELS[$d['fuel'] ?? '']) ? $d['fuel'] : ($v->fuel ?? 'petrol'), 'asset_id' => $asset?->id]);

        return $this->recorder->transaction(function () use ($actor, $v, $branch, $d) {
            $this->recorder->save($actor, $v, $v->exists ? 'delivery_vehicle.updated' : 'delivery_vehicle.created', branchId: $branch->id);
            if (($d['odometer_km'] ?? null) !== null && $d['odometer_km'] !== '') {
                $this->reading($actor, $v, (int) $d['odometer_km']);
            }

            return $v;
        });
    }

    public function savePaper(Actor $actor, DeliveryVehicle $v, VehiclePaper $p, array $d): VehiclePaper
    {
        $this->require($actor, 'logistics.setup', $v->branch);
        if (! isset(VehiclePaper::KINDS[$d['kind'] ?? ''])) {
            throw new DomainException('Choose which paper it is.');
        }
        [$from, $to] = [Carbon::parse($d['starts_on']), Carbon::parse($d['expires_on'])];
        if ($to->lte($from)) {
            throw new DomainException('It must end after it starts.');
        }
        $p->forceFill(['tenant_id' => $actor->tenantId, 'vehicle_id' => $v->id, 'kind' => $d['kind'], 'number' => trim((string) ($d['number'] ?? '')) ?: null,
            'starts_on' => $from->toDateString(), 'expires_on' => $to->toDateString(), 'cost_minor' => max(0, (int) ($d['cost_minor'] ?? 0)), 'alerted' => null]);

        return $this->recorder->save($actor, $p, $p->exists ? 'vehicle_paper.updated' : 'vehicle_paper.added', branchId: $v->branch_id);
    }

    /** Fuel put in: by the office, or by a rider for a vehicle of their branch. */
    public function fuel(Actor $actor, DeliveryVehicle $v, array $d): FuelLog
    {
        $may = $actor->user && ($this->authz->allows($actor->user, 'logistics.ride', $v->branch) || $this->authz->allows($actor->user, 'logistics.dispatch', $v->branch));
        if (! $may) {
            throw new AccessDenied;
        }
        [$litres, $amount, $km] = [round((float) ($d['litres'] ?? 0), 2), (int) ($d['amount_minor'] ?? 0), (int) ($d['odometer_km'] ?? 0)];
        if ($litres <= 0 || $amount <= 0 || $km <= 0) {
            throw new DomainException('Enter the litres, the amount and the kilometres on the clock.');
        }
        $day = Carbon::parse($d['filled_on'] ?? now()->toDateString());
        if ($day->isAfter(now()->endOfDay())) {
            throw new DomainException('The date cannot be in the future.');
        }

        return $this->recorder->transaction(function () use ($actor, $v, $d, $litres, $amount, $km, $day) {
            $v = DeliveryVehicle::lockForUpdate()->findOrFail($v->id);
            $near = fn (string $op, string $dir) => FuelLog::where('vehicle_id', $v->id)->where('filled_on', $op, $day->toDateString())->orderBy('odometer_km', $dir)->value('odometer_km');
            if (($before = $near('<', 'desc')) && $km < $before || ($after = $near('>', 'asc')) && $km > $after) {
                throw new DomainException('The kilometres do not fit the other fuel entries of '.$v->reg_no.'. Check the clock and the date.');
            }
            $claim = null;
            if ($d['own_money'] ?? false) {
                $account = Account::where('code', self::FUEL_ACCOUNT)->first() ?? throw new DomainException('The account for transport and fuel is missing from the chart of accounts.');
                $claim = $this->expenses->submit($actor, $v->branch, ['spent_on' => $day->toDateString(), 'account_id' => $account->id, 'amount_minor' => $amount, 'description' => "Fuel for {$v->reg_no}: {$litres} litres at {$km} km"]);
            }
            $log = (new FuelLog)->forceFill((isset($d['id']) ? ['id' => $d['id']] : []) + ['tenant_id' => $actor->tenantId, 'vehicle_id' => $v->id, 'filled_on' => $day->toDateString(), 'litres' => $litres, 'amount_minor' => $amount, 'odometer_km' => $km,
                'expense_claim_id' => $claim?->id, 'note' => mb_substr(trim((string) ($d['note'] ?? '')), 0, 255) ?: null, 'by_name' => $actor->name]);
            $this->recorder->save($actor, $log, 'fuel_log.added', branchId: $v->branch_id);
            if ($km > (int) $v->odometer_km) {
                $this->reading($actor, $v, $km);
            }

            return $log;
        });
    }

    public function saveCourier(Actor $actor, DeliveryCourier $c, Branch $branch, array $d): DeliveryCourier
    {
        $this->require($actor, 'logistics.setup', $branch);
        if (trim((string) ($d['name'] ?? '')) === '') {
            throw new DomainException('Name the courier.');
        }
        $c->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch->id, 'name' => mb_substr(trim($d['name']), 0, 120), 'phone' => mb_substr(trim((string) ($d['phone'] ?? '')), 0, 30) ?: null,
            'charge_minor' => max(0, (int) ($d['charge_minor'] ?? 0)), 'supplier_id' => ($d['supplier_id'] ?? null) ?: null]);

        return $this->recorder->save($actor, $c, $c->exists ? 'delivery_courier.updated' : 'delivery_courier.created', branchId: $branch->id);
    }

    /**
     * What a vehicle cost between two days, and per kilometre. The distance is between the first and the last reading,
     * counting the last one before the period, so a vehicle with one reading has no cost per km yet rather than a wrong one.
     *
     * @return array{km: int, litres: float, fuel: int, papers: int, service: int, total: int, per_km: ?int, per_100: ?float, deliveries: int}
     */
    public function cost(DeliveryVehicle $v, Carbon $from, Carbon $to): array
    {
        $logs = FuelLog::where('vehicle_id', $v->id)->whereBetween('filled_on', [$from->toDateString(), $to->toDateString()])->orderBy('odometer_km')->get();
        $before = FuelLog::where('vehicle_id', $v->id)->where('filled_on', '<', $from->toDateString())->max('odometer_km');
        $km = $logs->isEmpty() ? 0 : (int) $logs->last()->odometer_km - (int) ($before ?? $logs->first()->odometer_km);
        // Without an earlier reading the first tank was used before the distance starts: it counts neither in the consumption nor per kilometre.
        $used = $before !== null ? $logs : $logs->slice(1);
        $papers = 0;
        foreach (VehiclePaper::where('vehicle_id', $v->id)->where('starts_on', '<=', $to->toDateString())->where('expires_on', '>=', $from->toDateString())->get() as $p) {
            $all = max(1, $p->starts_on->diffInDays($p->expires_on));
            $in = max(0, ($p->starts_on->gt($from) ? $p->starts_on : $from->copy()->startOfDay())->diffInDays($p->expires_on->lt($to) ? $p->expires_on : $to->copy()->startOfDay()));
            $papers += (int) round($p->cost_minor * min(1, $in / $all));
        }
        $service = ! $v->asset_id ? 0 : (int) MaintenanceOrder::where('asset_id', $v->asset_id)->where('status', 'done')->whereBetween('done_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->selectRaw('coalesce(sum(parts_minor + outside_minor), 0) as c')->value('c');
        $fuel = (int) $logs->sum('amount_minor');
        $total = $fuel + $papers + $service;
        $litres = (float) $used->sum('litres');

        return ['km' => $km, 'litres' => (float) $logs->sum('litres'), 'fuel' => $fuel, 'papers' => $papers, 'service' => $service, 'total' => $total,
            'per_km' => $km > 0 ? (int) round(($total - $fuel + (int) $used->sum('amount_minor')) / $km) : null, 'per_100' => $km > 0 && $litres > 0 ? round($litres * 100 / $km, 1) : null,
            'deliveries' => DeliveryRun::where('vehicle_id', $v->id)->whereBetween('started_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->withCount(['jobs as done' => fn ($q) => $q->where('status', 'delivered')])->get()->sum('done')];
    }

    /** Daily: papers that end soon, and those that have ended, once each. A renewed paper (a later one of its kind) is left alone. */
    public function remind(string $tenantId): int
    {
        $n = 0;
        $papers = VehiclePaper::withoutGlobalScopes()->where('tenant_id', $tenantId)->where('expires_on', '<=', now()->addDays(self::WARN_DAYS)->toDateString())
            ->whereHas('vehicle', fn ($q) => $q->whereNull('archived_at'))->with('vehicle')->get();
        foreach ($papers as $p) {
            $stage = $p->expires_on->lt(today()) ? 'expired' : 'soon';
            if ($p->alerted === $stage || VehiclePaper::withoutGlobalScopes()->where('vehicle_id', $p->vehicle_id)->where('kind', $p->kind)->where('expires_on', '>', $p->expires_on)->exists()) {
                continue;
            }
            $what = VehiclePaper::KINDS[$p->kind];
            $this->notifier->toPermission($tenantId, 'logistics.setup', $p->vehicle->branch_id, ($stage === 'expired' ? 'Expired: ' : 'Expires soon: ')."{$what}, {$p->vehicle->reg_no}",
                ($stage === 'expired' ? 'It ended on ' : 'It ends on ').$p->expires_on->format('j M Y').'. Renew it, then add the new one on the vehicle’s page.', "/office/logistics/vehicles/{$p->vehicle_id}");
            $p->forceFill(['alerted' => $stage])->saveQuietly();
            $n++;
        }

        return $n;
    }

    /** A higher reading, also on its equipment record, so servicing by kilometres comes due. */
    private function reading(Actor $actor, DeliveryVehicle $v, int $km): void
    {
        if ($km < (int) $v->odometer_km) {
            throw new DomainException("The clock of {$v->reg_no} already showed {$v->odometer_km} km.");
        }
        $v->odometer_km = $km;
        $this->recorder->save($actor, $v, 'delivery_vehicle.reading', branchId: $v->branch_id);
        $a = $v->asset_id ? MaintenanceAsset::lockForUpdate()->find($v->asset_id) : null;
        if ($a && $a->meter_unit === 'km' && $km > (float) $a->meter_reading) {
            $a->meter_reading = $km;
            $this->recorder->save($actor, $a, 'asset.meter', (string) $km, $a->branch_id);
        }
    }

    private function require(Actor $actor, string $permission, Branch $branch): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission, $branch)) {
            throw new AccessDenied;
        }
    }
}
