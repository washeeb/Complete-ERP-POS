<?php

use App\Domain\Access\AccessService;
use App\Domain\Channels\ChannelAdmin;
use App\Domain\Channels\OnlineOrderService;
use App\Domain\Devices\DeviceService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Support\DomainException;
use App\Models\Device;
use App\Models\ExpenseClaim;
use App\Models\PriceList;
use App\Models\ReviewItem;
use App\Models\SalesChannel;
use App\Models\Till;
use App\Models\User;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Logistics\Domain\DeliveryService;
use Modules\Logistics\Domain\FleetService;
use Modules\Logistics\Domain\RunService;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\FuelLog;

// Logistics part 2 (2026-12-18): the rider's phone, with a signal and without one.

beforeEach(function () {
    Storage::fake('local');
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = $this->branches['HQ'];
    enableModule($this->owner, $this->hq, 'storefront');
    enableModule($this->owner, $this->hq, 'logistics');
    $this->me = actorFor($this->owner);
    $this->rider = staff($this->owner, 'kwesi', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    $this->other = staff($this->owner, 'yaw', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    foreach ([$this->rider, $this->other] as $u) {
        app(AccessService::class)->setPin($this->me, $u, '482613');
    }

    $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'config' => base_path('tests/fixtures/openssl.cnf')]);
    $spki = trim(preg_replace('/-----[^-]+-----|\s+/', '', openssl_pkey_get_details($key)['key']));
    [$device, $code] = app(DeviceService::class)->register($this->me, ['branch_id' => $this->hq->id, 'name' => 'Kwesi’s phone', 'kind' => 'rider']);
    $this->phone = new FakeTill($this, $device, $key);
    $this->phone->token = $this->postJson('/api/v1/devices/enroll', ['code' => $code, 'public_key' => $spki])->assertCreated()->assertJson(['kind' => 'rider'])->json('token');
    $this->signIn = function (string $who) {
        app('auth')->forgetGuards();
        $r = $this->withToken($this->phone->token)->postJson('/api/v1/pos/login', ['username' => $who, 'pin' => '482613']);
        app('auth')->forgetGuards();

        return $r;
    };
    $login = ($this->signIn)('kwesi')->assertOk()->json();
    $this->phone->grant = $login['offline_grant'];
    $this->session = $login['token'];
    $this->as = function (string $token, string $method, string $path, array $body = []) {
        app('auth')->forgetGuards();

        return $this->withToken($token)->json($method, "/api/v1/{$path}", $body);
    };

    $this->errand = fn (string $name) => app(DeliveryService::class)->create($this->me, 'errand', null, ['branch_id' => $this->hq->id, 'contact_name' => $name, 'address' => 'High Street, Osu']);
    $this->plan = fn (DeliveryJob ...$jobs) => app(RunService::class)->plan($this->me, $this->hq, $this->rider, array_map(fn ($j) => $j->id, $jobs));
    $this->event = fn (string $type, array $p) => ['id' => (string) Str::uuid7(), 'type' => $type, 'grant' => $this->phone->grant, 'payload' => $p];
    $picture = function (string $type) {
        $g = imagecreatetruecolor(8, 8);
        ob_start();
        $type === 'png' ? imagepng($g) : imagejpeg($g);

        return "data:image/{$type};base64,".base64_encode((string) ob_get_clean());
    };
    $this->photo = $picture('jpeg');
    $this->signature = $picture('png');
});

it('shows the rider only their own runs, without the customer’s code, and nothing of the till or the warehouse', function () {
    $job = ($this->errand)('Ama');
    $run = ($this->plan)($job);
    $day = ($this->as)($this->session, 'GET', 'rider/day')->assertOk();
    $day->assertJsonPath('runs.0.number', $run->number)->assertJsonPath('runs.0.jobs.0.name', 'Ama')->assertJsonPath('runs.0.jobs.0.has_code', true)->assertJsonPath('branch.country', 'Ghana');
    expect(json_encode($day->json('runs')))->not->toContain('"'.$job->code.'"')
        ->and(DB::table('audit_events')->where('subject_type', 'delivery_job')->pluck('changes')->implode(' '))->not->toContain('"'.$job->code.'"');

    $yaw = ($this->signIn)('yaw')->assertOk()->json('token');
    ($this->as)($yaw, 'GET', 'rider/day')->assertOk()->assertJsonPath('runs', []);
    ($this->as)($yaw, 'POST', "rider/runs/{$run->id}/start")->assertJsonPath('error', 'not_found');
    ($this->as)($this->session, 'GET', 'pos/bootstrap')->assertUnauthorized();
    ($this->as)($this->session, 'GET', 'wms/bootstrap')->assertUnauthorized();
});

it('is only for riders, and only where deliveries are switched on', function () {
    staff($this->owner, 'efua', 2, 'teller', ScopeType::Till, Till::where('branch_id', $this->hq->id)->first()->id);
    app(AccessService::class)->setPin($this->me, User::where('username', 'efua')->sole(), '482613');
    ($this->signIn)('efua')->assertForbidden()->assertJsonFragment(['detail' => 'You are not set up as a rider at this branch. A manager can add the Delivery Rider role (People → Users → you).']);
    expect(Device::kindsFor($this->hq->id))->toHaveKey('rider')->and(Device::kindsFor($this->branches['BA']->id))->not->toHaveKey('rider')->and(Device::kindLabel('rider'))->toBe('Delivery rider’s phone')
        ->and(fn () => app(DeviceService::class)->register($this->me, ['branch_id' => $this->branches['BA']->id, 'name' => 'X', 'kind' => 'rider']))->toThrow(DomainException::class);
});

it('starts a run, refuses a wrong code at the door, and takes the delivery once', function () {
    $job = ($this->errand)('Ama');
    $run = ($this->plan)($job);
    ($this->as)($this->session, 'POST', "rider/runs/{$run->id}/start")->assertOk()->assertJson(['status' => 'accepted']);
    $wrong = $job->code === '1234' ? '4321' : '1234';
    ($this->as)($this->session, 'POST', "rider/jobs/{$job->id}/deliver", ['received_by' => 'Ama', 'code' => $wrong])->assertStatus(422)->assertJson(['error' => 'wrong_code']);
    expect($job->fresh()->code_tries)->toBe(1)->and(ReviewItem::count())->toBe(0); // told at the door; nothing for a manager to look at
    $ok = ['received_by' => 'Ama', 'code' => $job->code, 'signature' => $this->signature, 'lat' => 5.6037, 'lng' => -0.187];
    ($this->as)($this->session, 'POST', "rider/jobs/{$job->id}/deliver", $ok)->assertOk()->assertJson(['status' => 'accepted']);
    ($this->as)($this->session, 'POST', "rider/jobs/{$job->id}/deliver", $ok)->assertOk()->assertJson(['status' => 'duplicate']);
    expect($job->fresh()->only(['status', 'code_ok', 'received_by', 'lat']))->toBe(['status' => 'delivered', 'code_ok' => true, 'received_by' => 'Ama', 'lat' => 5.6037])
        ->and(Storage::disk('local')->allFiles('delivery-proof'))->toHaveCount(1)->and($run->fresh()->status)->toBe('closed')
        ->and(DB::table('audit_events')->where('action', 'delivery_job.delivered')->where('source', 'rider')->count())->toBe(1);
    $bad = ($this->errand)('Kofi');
    ($this->as)($this->session, 'POST', 'rider/runs/'.($this->plan)($bad)->id.'/start')->assertOk();
    ($this->as)($this->session, 'POST', "rider/jobs/{$bad->id}/deliver", ['received_by' => 'Kofi', 'photo' => 'data:image/jpeg;base64,'.base64_encode('<?php echo 1;')])->assertStatus(422);
    expect($bad->fresh()->status)->toBe('out');
});

it('keeps a whole run done without a signal: in order, with its money, once', function () {
    $wh = Warehouse::where('branch_id', $this->hq->id)->first();
    $milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00');
    app(InventoryService::class)->adjust($this->me, $wh, $milo, $milo->units->first(), '100', 'opening', '', null, '10.00');
    $shop = app(ChannelAdmin::class)->save($this->me, new SalesChannel, ['name' => 'Shop', 'type' => 'storefront', 'branch_id' => $this->hq->id, 'warehouse_id' => $wh->id,
        'price_list_id' => PriceList::where('code', 'RETAIL')->first()->id, 'safety_stock' => '0']);
    app(ChannelAdmin::class)->activate($this->me, $shop);
    $order = app(OnlineOrderService::class)->ingest(SalesChannel::findOrFail($shop->id), ['external_id' => '1', 'number' => 'WEB-1', 'customer' => ['name' => 'Akosua', 'phone' => '0241234567'],
        'fulfilment' => 'delivery', 'address' => ['address' => 'East Legon'], 'payment_status' => 'unpaid', 'lines' => [['product_uom_id' => $milo->units->first()->id, 'qty' => '2', 'unit_price_minor' => 1500]]])['order'];
    $a = app(DeliveryService::class)->create($this->me, 'sales_order', $order->id);
    $b = ($this->errand)('Ama');
    $run = ($this->plan)($a, $b);
    $at = now()->subMinutes(40)->startOfSecond();
    $wrong = $a->code === '1234' ? '4321' : '1234';
    $events = [
        ($this->event)('rider_start', ['run_id' => $run->id, 'at' => $at->copy()->subHour()->toIso8601String()]),
        ($this->event)('rider_deliver', ['job_id' => $a->id, 'received_by' => 'Akosua', 'code' => $wrong, 'photo' => $this->photo, 'paid_method' => 'cash', 'at' => $at->toIso8601String()]),
        ($this->event)('rider_fail', ['job_id' => $b->id, 'reason' => 'Nobody home', 'at' => $at->copy()->addMinutes(10)->toIso8601String()]),
    ];
    expect(collect($this->phone->sync($events)->assertOk()->json('results'))->pluck('status')->all())->toBe(['accepted', 'accepted', 'accepted']);
    expect(collect($this->phone->sync($events)->assertOk()->json('results'))->pluck('status')->all())->toBe(['duplicate', 'duplicate', 'duplicate']);
    // The code was wrong, but the goods are gone and there is a photo: kept, marked, and a manager looks.
    expect($a->fresh()->only(['status', 'code_ok', 'collected_minor']))->toBe(['status' => 'delivered', 'code_ok' => false, 'collected_minor' => 3000])
        ->and($a->fresh()->done_at->equalTo($at))->toBeTrue()->and($order->fresh()->status)->toBe('fulfilled')->and($b->fresh()->reason)->toBe('Nobody home')
        ->and($run->fresh()->only(['status', 'cash_expected_minor']))->toBe(['status' => 'back', 'cash_expected_minor' => 3000])
        ->and(ReviewItem::pluck('type')->all())->toBe(['delivery_code'])->and(ReviewItem::TYPES)->toHaveKey('delivery_code');
});

it('refuses queued work that is not the rider’s, has no proof, or is malformed, and tells a manager', function () {
    $job = ($this->errand)('Ama');
    $mine = ($this->plan)($job);
    $theirs = app(RunService::class)->plan($this->me, $this->hq, $this->other, [($this->errand)('Kofi')->id]);
    $wrong = $job->code === '1234' ? '4321' : '1234';
    $r = $this->phone->sync([
        ($this->event)('rider_start', ['run_id' => $theirs->id]),
        ($this->event)('rider_start', ['run_id' => ['x']]),
        ($this->event)('rider_start', ['run_id' => $mine->id, 'at' => 'not a time']),
        ($this->event)('rider_deliver', ['job_id' => $job->id, 'received_by' => 'Ama', 'code' => $wrong]),
        ($this->event)('rider_deliver', ['job_id' => $job->id, 'received_by' => ['Ama'], 'photo' => $this->photo]),
    ])->assertOk()->json('results');
    expect(collect($r)->map(fn ($x) => $x['code'] ?? $x['status'])->all())->toBe(['not_found', 'malformed', 'accepted', 'wrong_code', 'rule_violation'])
        ->and(DeliveryRun::find($theirs->id)->status)->toBe('planned')->and($job->fresh()->status)->toBe('out')->and(ReviewItem::where('type', 'sync_failed')->count())->toBe(4);
});

it('takes fuel bought on the way once, with or without a signal, as an expense claim when it was the rider’s own money', function () {
    $v = app(FleetService::class)->saveVehicle($this->me, new DeliveryVehicle, $this->hq, ['reg_no' => 'M-24 GR 1001', 'odometer_km' => 1000]);
    expect(($this->as)($this->session, 'GET', 'rider/day')->json('vehicles.0'))->toBe(['id' => $v->id, 'label' => 'M-24 GR 1001', 'km' => 1000]);
    $body = ['id' => (string) Str::uuid7(), 'vehicle_id' => $v->id, 'litres' => 5, 'amount_minor' => 7500, 'odometer_km' => 1200, 'own_money' => true];
    ($this->as)($this->session, 'POST', 'rider/fuel', $body)->assertOk()->assertJson(['status' => 'accepted']);
    ($this->as)($this->session, 'POST', 'rider/fuel', $body)->assertOk()->assertJson(['status' => 'duplicate']);
    $queued = [($this->event)('rider_fuel', $body), ($this->event)('rider_fuel', ['id' => (string) Str::uuid7(), 'odometer_km' => 1300, 'own_money' => false] + $body), ($this->event)('rider_fuel', ['vehicle_id' => $v->id])];
    expect(collect($this->phone->sync($queued)->assertOk()->json('results'))->map(fn ($x) => $x['code'] ?? $x['status'])->all())->toBe(['duplicate', 'accepted', 'malformed'])
        ->and(FuelLog::count())->toBe(2)->and(ExpenseClaim::sole()->claimant_id)->toBe($this->rider->id)->and($v->fresh()->odometer_km)->toBe(1300);
});
