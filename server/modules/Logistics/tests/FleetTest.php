<?php

use App\Domain\Support\DomainException;
use App\Models\ExpenseClaim;
use App\Models\MaintenanceAsset;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;
use Modules\Logistics\Domain\DeliveryService;
use Modules\Logistics\Domain\FleetService;
use Modules\Logistics\Domain\RoutePlanner;
use Modules\Logistics\Domain\RunService;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\VehiclePaper;

// Logistics part 4 (2026-12-18): vehicles and their papers, fuel and cost per km, outside couriers, the order of the stops.

beforeEach(function () {
    $this->travelTo(now()->setDate(2027, 3, 31)->setTime(9, 0));
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    enableModule($this->owner, $this->hq, 'logistics');
    $this->me = actorFor($this->owner);
    $this->fleet = app(FleetService::class);
    $this->bike = fn (array $d = []) => $this->fleet->saveVehicle($this->me, new DeliveryVehicle, $this->hq, $d + ['reg_no' => 'm-24 gr 1001', 'kind' => 'motorbike', 'odometer_km' => 1000]);
    $this->job = fn (string $address) => app(DeliveryService::class)->create($this->me, 'errand', null, ['branch_id' => $this->hq->id, 'contact_name' => 'Ama', 'contact_phone' => '0241234567', 'address' => $address]);
});

it('registers a vehicle once, and refuses a clock that runs backwards', function () {
    $v = ($this->bike)();
    expect($v->reg_no)->toBe('M-24 GR 1001')->and(fn () => ($this->bike)())->toThrow(DomainException::class, 'already registered')
        ->and(fn () => $this->fleet->saveVehicle($this->me, $v, $this->hq, ['odometer_km' => 900]))->toThrow(DomainException::class, 'already showed 1000 km');
});

it('works out the cost per kilometre from fuel, papers and servicing', function () {
    $v = ($this->bike)();
    $fill = fn (string $day, float $l, int $amount, int $km) => $this->fleet->fuel($this->me, $v, ['filled_on' => $day, 'litres' => $l, 'amount_minor' => $amount, 'odometer_km' => $km]);
    $fill('2027-02-27', 8, 12000, 1000);
    expect($this->fleet->cost($v, now()->startOfMonth(), now())['per_km'])->toBeNull(); // one reading: no distance yet
    $fill('2027-03-10', 10, 15000, 1400);
    $fill('2027-03-25', 10, 15000, 1800);
    $this->fleet->savePaper($this->me, $v, new VehiclePaper, ['kind' => 'insurance', 'starts_on' => '2027-03-01', 'expires_on' => '2027-03-31', 'cost_minor' => 10000]);
    $c = $this->fleet->cost($v, now()->startOfMonth(), now());
    expect($c['km'])->toBe(800)->and($c['fuel'])->toBe(30000)->and($c['papers'])->toBe(10000)->and($c['per_km'])->toBe(50)->and($c['per_100'])->toBe(2.5)
        // From before the first reading: that tank was used up before the distance starts.
        ->and(($early = $this->fleet->cost($v, now()->setDate(2027, 2, 1), now()))['total'])->toBe(52000)->and($early['per_km'])->toBe(50)
        ->and(fn () => $fill('2027-03-12', 5, 7000, 1900))->toThrow(DomainException::class, 'do not fit');
});

it('makes fuel from someone’s own pocket an expense claim, and moves the servicing meter on', function () {
    $asset = (new MaintenanceAsset)->forceFill(['tenant_id' => $this->tenant->id, 'number' => 'EQ-1', 'name' => 'Boxer', 'owner' => 'own', 'category' => 'vehicle', 'branch_id' => $this->hq->id, 'meter_unit' => 'km', 'meter_reading' => 1000]);
    $asset->save();
    $v = ($this->bike)(['asset_id' => $asset->id]);
    $rider = staff($this->owner, 'kwesi', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    $log = $this->fleet->fuel(actorFor($rider), $v, ['litres' => 5, 'amount_minor' => 7500, 'odometer_km' => 1250, 'own_money' => true]);
    $claim = ExpenseClaim::sole();
    expect($log->expense_claim_id)->toBe($claim->id)->and($claim->amount_minor)->toBe(7500)->and($claim->claimant_id)->toBe($rider->id)->and($claim->status)->toBe('submitted')
        ->and((float) $asset->fresh()->meter_reading)->toBe(1250.0)->and($v->fresh()->odometer_km)->toBe(1250);
    $this->fleet->fuel($this->me, $v, ['litres' => 5, 'amount_minor' => 7500, 'odometer_km' => 1500]);
    expect(ExpenseClaim::count())->toBe(1);
});

it('warns once before a paper ends and once after, and not when it has been renewed', function () {
    $v = ($this->bike)();
    $add = fn (string $kind, string $from, string $to) => $this->fleet->savePaper($this->me, $v, new VehiclePaper, ['kind' => $kind, 'starts_on' => $from, 'expires_on' => $to]);
    $add('insurance', '2026-04-10', '2027-04-10');
    $add('roadworthy', '2026-04-01', '2027-04-01');
    $add('roadworthy', '2027-04-01', '2028-04-01');
    expect($this->fleet->remind($this->tenant->id))->toBe(1)->and($this->fleet->remind($this->tenant->id))->toBe(0);
    $this->travel(11)->days();
    expect($this->fleet->remind($this->tenant->id))->toBe(1)->and($this->fleet->remind($this->tenant->id))->toBe(0);
});

it('sends goods with an outside courier, with the charge for each delivery', function () {
    $c = $this->fleet->saveCourier($this->me, new DeliveryCourier, $this->hq, ['name' => 'Quick Courier', 'charge_minor' => 1500]);
    $runs = app(RunService::class);
    [$a, $b] = [($this->job)('1 High Street'), ($this->job)('2 High Street')];
    $run = $runs->start($this->me, $runs->plan($this->me, $this->hq, $c, [$a->id, $b->id]));
    expect($run->rider_id)->toBeNull()->and($run->rider_name)->toBe('Quick Courier')->and($run->courier_charge_minor)->toBe(3000);
    app(DeliveryService::class)->deliver($this->me, $a->fresh(), ['received_by' => 'Ama', 'code' => $a->code]);
    expect($a->fresh()->status)->toBe('delivered');
});

it('orders the stops by the places learned from earlier deliveries', function () {
    foreach (['Near' => [5.60, -0.18], 'Middle' => [5.65, -0.18], 'Far' => [5.75, -0.18]] as $address => [$lat, $lng]) {
        $old = ($this->job)($address);
        DB::table('delivery_jobs')->where('id', $old->id)->update(['status' => 'delivered', 'done_at' => now(), 'lat' => $lat, 'lng' => $lng]);
    }
    $jobs = array_map(fn ($a) => ($this->job)($a), ['Near', 'Far', 'Never seen', ' middle ']);
    $plan = app(RoutePlanner::class)->order($jobs);
    expect($plan['known'])->toBe(3)->and(array_map(fn ($id) => trim(DeliveryJob::find($id)->address), $plan['ids']))->toBe(['Near', 'middle', 'Far', 'Never seen']);
});

it('keeps the vehicles, papers, fuel and couriers in the back office', function () {
    withMfa($this->owner);
    $this->actingAs($this->owner, 'web');
    $v = $this->postJson('/office-api/logistics/vehicles', ['branch_id' => $this->hq->id, 'reg_no' => 'GT 55-20', 'kind' => 'van', 'fuel' => 'diesel', 'odometer_km' => 500])->assertOk()->json('id');
    $this->postJson("/office-api/logistics/vehicles/{$v}/papers", ['kind' => 'insurance', 'starts_on' => '2026-03-01', 'expires_on' => '2027-03-01', 'cost' => '900'])->assertOk();
    $this->postJson("/office-api/logistics/vehicles/{$v}/fuel", ['filled_on' => '2027-03-30', 'litres' => 30, 'amount' => '450.50', 'odometer_km' => 800])->assertOk();
    expect($this->getJson('/office-api/logistics/vehicles')->assertOk()->json('rows.0'))->toMatchArray(['reg_no' => 'GT 55-20', 'km' => 800])->next_paper->state->toBe('expired')
        ->and($this->getJson("/office-api/logistics/vehicles/{$v}")->assertOk()->json('logs.0.amount'))->toBe(45050)
        ->and($this->getJson('/office-api/logistics/board?branch='.$this->hq->id)->json('vehicles.0.expired'))->toBe(['Insurance']);
    $c = $this->postJson('/office-api/logistics/couriers', ['branch_id' => $this->hq->id, 'name' => 'Quick Courier', 'charge' => '15'])->assertOk()->json('id');
    $jobs = [($this->job)('1 High Street')->id, ($this->job)('2 High Street')->id];
    expect($this->postJson('/office-api/logistics/route', ['job_ids' => $jobs])->assertOk()->json())->toBe(['ids' => $jobs, 'known' => 0]);
    $run = $this->postJson('/office-api/logistics/runs', ['branch_id' => $this->hq->id, 'courier_id' => $c, 'vehicle_id' => $v, 'job_ids' => $jobs])->assertOk()->json('id');
    $this->postJson("/office-api/logistics/runs/{$run}/action", ['action' => 'start'])->assertOk();
    expect($this->getJson('/office-api/logistics/couriers')->json('rows.0'))->toMatchArray(['sent' => 2, 'delivered' => 0, 'charges' => 3000])
        ->and($this->getJson('/office-api/logistics/runs?rider='.$c)->json('rows.0.vehicle'))->toBe('GT 55-20')
        ->and($this->getJson('/office-api/logistics/jobs?rider='.$c)->json('total'))->toBe(2);
    $this->postJson("/office-api/logistics/couriers/{$c}/archive", ['reason' => 'Too slow'])->assertStatus(422); // goods still on the road
    foreach ($jobs as $id) {
        app(DeliveryService::class)->fail($this->me, DeliveryJob::find($id), 'Nobody home');
    }
    $this->postJson("/office-api/logistics/couriers/{$c}/archive", ['reason' => 'Too slow'])->assertOk();
    expect($this->getJson('/office-api/logistics/couriers')->json('rows'))->toBe([]);

    $this->actingAs(staff($this->owner, 'kwesi', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id), 'web');
    $this->getJson('/office-api/logistics/vehicles')->assertStatus(403);
    $this->postJson('/office-api/logistics/couriers', ['branch_id' => $this->hq->id, 'name' => 'X'])->assertStatus(403);
});
