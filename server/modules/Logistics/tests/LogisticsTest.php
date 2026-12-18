<?php

use App\Domain\Channels\ChannelAdmin;
use App\Domain\Channels\OnlineOrderService;
use App\Domain\Finance\AutoPoster;
use App\Domain\Inventory\InventoryService;
use App\Domain\Launch\TestTradingReset;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\Account;
use App\Models\PriceList;
use App\Models\ReviewItem;
use App\Models\SalesChannel;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Logistics\Domain\DeliveryService;
use Modules\Logistics\Domain\RunService;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryZone;

// Logistics part 1 (2026-12-18): deliveries, runs, proof at the door and the cash riders bring back.

beforeEach(function () {
    Storage::fake('local');
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    enableModule($this->owner, $this->hq, 'storefront');
    enableModule($this->owner, $this->hq, 'logistics');
    $this->wh = Warehouse::where('branch_id', $this->hq->id)->first();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00');
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->wh, $this->milo, $this->milo->units->first(), '100', 'opening', '', null, '10.00');
    $this->shop = app(ChannelAdmin::class)->save(actorFor($this->owner), new SalesChannel, ['name' => 'Shop', 'type' => 'storefront', 'branch_id' => $this->hq->id, 'warehouse_id' => $this->wh->id,
        'price_list_id' => PriceList::where('code', 'RETAIL')->first()->id, 'safety_stock' => '0']);
    app(ChannelAdmin::class)->activate($this->me ?? actorFor($this->owner), $this->shop);
    $this->rider = staff($this->owner, 'kwesi', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    $this->other = staff($this->owner, 'yaw', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    $this->deliveries = app(DeliveryService::class);
    $this->runs = app(RunService::class);
    $this->me = actorFor($this->owner);
    $this->order = fn (string $id, string $payment = 'unpaid') => app(OnlineOrderService::class)->ingest(SalesChannel::findOrFail($this->shop->id), ['external_id' => $id, 'number' => "WEB-{$id}",
        'customer' => ['name' => 'Akosua', 'phone' => '0241234567'], 'fulfilment' => 'delivery', 'address' => ['address' => '12 Boundary Road, East Legon'], 'payment_status' => $payment,
        'payment_method' => $payment === 'paid' ? 'online' : null, 'lines' => [['product_uom_id' => $this->milo->units->first()->id, 'qty' => '2', 'unit_price_minor' => 1500]]])['order'];
    $this->errand = fn (string $name) => $this->deliveries->create($this->me, 'errand', null, ['branch_id' => $this->hq->id, 'contact_name' => $name, 'address' => 'High Street, Osu']);
    $this->send = fn (DeliveryJob ...$jobs) => $this->runs->start(actorFor($this->rider), $this->runs->plan($this->me, $this->hq, $this->rider, array_map(fn ($j) => $j->id, $jobs)));
    $this->balance = function (string $key) {
        app(AutoPoster::class)->run($this->tenant->id);

        return (int) DB::table('journal_lines')->where('account_id', Account::where('system_key', $key)->sole()->id)->sum('amount_minor');
    };
});

it('delivers an unpaid online order: stock leaves once, the cash is with the rider until someone else counts it in', function () {
    $zone = $this->deliveries->saveZone($this->me, new DeliveryZone, $this->hq, ['name' => 'Legon', 'areas' => ['East Legon', 'Madina'], 'minutes' => 45]);
    $order = ($this->order)('1');
    $job = $this->deliveries->create($this->me, 'sales_order', $order->id);
    expect($job->only(['zone_id', 'collect_minor', 'status', 'contact_name']))->toBe(['zone_id' => $zone->id, 'collect_minor' => 3000, 'status' => 'waiting', 'contact_name' => 'Akosua'])
        ->and($job->promised_at)->not->toBeNull()->and($job->toArray())->not->toHaveKey('code');
    expect(fn () => $this->deliveries->create($this->me, 'sales_order', $order->id))->toThrow(DomainException::class, 'already has a delivery');

    $run = ($this->send)($job);
    $rider = actorFor($this->rider);
    expect(fn () => $this->deliveries->deliver($rider, $job->fresh(), ['received_by' => 'Akosua', 'photo' => 'jpg']))->toThrow(DomainException::class, 'how the customer paid');
    expect(Storage::disk('local')->allFiles('delivery-proof'))->toBe([]); // a refused delivery leaves no picture behind
    $proof = ['received_by' => 'Akosua', 'photo' => 'jpg', 'paid_method' => 'cash'];
    $this->deliveries->deliver($rider, $job->fresh(), $proof);
    $this->deliveries->deliver($rider, $job->fresh(), $proof); // the phone sends it again
    expect($order->fresh()->only(['status', 'payment_status', 'payment_method']))->toBe(['status' => 'fulfilled', 'payment_status' => 'paid', 'payment_method' => 'rider'])
        ->and((string) StockLevel::where('warehouse_id', $this->wh->id)->where('product_id', $this->milo->id)->value('on_hand'))->toBe('98.000')
        ->and($run->fresh()->only(['status', 'cash_expected_minor']))->toBe(['status' => 'back', 'cash_expected_minor' => 3000]);

    expect(($this->balance)('cash_riders'))->toBe(3000)->and(($this->balance)('cash_office'))->toBe(0);
    expect(fn () => $this->runs->settle($rider, $run->fresh(), 3000))->toThrow(AccessDenied::class);
    $this->runs->settle($this->me, $run->fresh(), 3000);
    expect(($this->balance)('cash_riders'))->toBe(0)->and(($this->balance)('cash_office'))->toBe(3000)->and($run->fresh()->status)->toBe('closed');
});

it('asks why when the cash does not match, and puts the difference on the review list', function () {
    $job = $this->deliveries->create($this->me, 'sales_order', ($this->order)('2')->id);
    $run = ($this->send)($job);
    $this->deliveries->deliver(actorFor($this->rider), $job->fresh(), ['received_by' => 'Akosua', 'signature' => 'png', 'paid_method' => 'cash']);
    expect(fn () => $this->runs->settle($this->me, $run->fresh(), 2500))->toThrow(DomainException::class, 'does not match');
    $this->runs->settle($this->me, $run->fresh(), 2500, 'Gave the wrong change');
    expect(($this->balance)('cash_riders'))->toBe(0)->and(($this->balance)('cash_office'))->toBe(2500)->and(($this->balance)('cash_over_short'))->toBe(500)
        ->and(ReviewItem::where('type', 'rider_cash')->count())->toBe(1)->and(ReviewItem::TYPES)->toHaveKey('rider_cash');
});

it('takes the customer’s code as proof, and locks it after five wrong ones', function () {
    $a = $this->deliveries->create($this->me, 'sales_order', ($this->order)('3', 'paid')->id);
    $b = $this->deliveries->create($this->me, 'sales_order', ($this->order)('4', 'paid')->id);
    $run = ($this->send)($a, $b);
    $rider = actorFor($this->rider);
    expect(fn () => $this->deliveries->deliver($rider, $a->fresh(), ['received_by' => 'Akosua']))->toThrow(DomainException::class, 'Add proof');
    $this->deliveries->deliver($rider, $a->fresh(), ['received_by' => 'Akosua', 'code' => $a->fresh()->code]);
    expect($a->fresh()->code_ok)->toBeTrue()->and($a->fresh()->code)->toBeNull()->and($run->fresh()->status)->toBe('out');

    $right = $b->fresh()->code;
    $wrong = $right === '1111' ? '2222' : '1111';
    foreach (range(1, 5) as $i) {
        expect(fn () => $this->deliveries->deliver($rider, $b->fresh(), ['received_by' => 'X', 'code' => $wrong]))->toThrow(DomainException::class, 'not this delivery');
    }
    expect(fn () => $this->deliveries->deliver($rider, $b->fresh(), ['received_by' => 'X', 'code' => $right]))->toThrow(DomainException::class, 'Too many');
    $this->deliveries->deliver($rider, $b->fresh(), ['received_by' => 'Akosua', 'photo' => 'jpg']);
    expect($run->fresh()->status)->toBe('closed'); // paid online: no cash to hand in
});

it('sends a failed delivery again, and leaves the order open', function () {
    $order = ($this->order)('5');
    $job = $this->deliveries->create($this->me, 'sales_order', $order->id);
    $run = ($this->send)($job);
    $this->deliveries->fail(actorFor($this->rider), $job->fresh(), 'Nobody home');
    expect($job->fresh()->status)->toBe('failed')->and($run->fresh()->status)->toBe('closed')->and($order->fresh()->status)->toBe('confirmed');
    $this->deliveries->retry($this->me, $job->fresh());
    ($this->send)($job->fresh());
    expect($job->fresh()->attempts)->toBe(2);
});

it('lets a rider deliver only their own run, and only riders ride', function () {
    $job = ($this->errand)('Bank');
    ($this->send)($job);
    expect(fn () => $this->deliveries->deliver(actorFor($this->other), $job->fresh(), ['received_by' => 'X', 'photo' => 'jpg']))->toThrow(AccessDenied::class)
        ->and(fn () => $this->deliveries->create(actorFor($this->rider), 'errand', null, ['branch_id' => $this->hq->id, 'contact_name' => 'A', 'address' => 'B']))->toThrow(AccessDenied::class);
    $teller = staff($this->owner, 'efua', 2, 'teller', ScopeType::Branch, $this->hq->id);
    $next = ($this->errand)('A');
    expect(fn () => $this->runs->plan($this->me, $this->hq, $teller, [$next->id]))->toThrow(DomainException::class, 'not a rider');
    expect(DeliveryRun::count())->toBe(1)->and($next->fresh()->status)->toBe('waiting');
});

it('changes or cancels a run until it leaves, and one delivery is on one run only', function () {
    [$a, $b] = [($this->errand)('A'), ($this->errand)('B')];
    $run = $this->runs->plan($this->me, $this->hq, $this->rider, [$a->id, $b->id]);
    expect(fn () => $this->runs->plan($this->me, $this->hq, $this->other, [$a->id]))->toThrow(DomainException::class, 'already');
    $this->runs->change($this->me, $run, $this->other, [$b->id]);
    expect($a->fresh()->status)->toBe('waiting')->and($b->fresh()->sequence)->toBe(1)->and($run->fresh()->rider_id)->toBe($this->other->id);
    $this->runs->cancel($this->me, $run, 'Rain');
    expect($b->fresh()->only(['status', 'run_id']))->toBe(['status' => 'waiting', 'run_id' => null]);
    expect(fn () => $this->runs->start($this->me, $run->fresh()))->toThrow(DomainException::class, 'cancelled');
});

it('clears practice deliveries and runs before go-live, and keeps the zones', function () {
    $this->deliveries->saveZone($this->me, new DeliveryZone, $this->hq, ['name' => 'Osu']);
    $job = $this->deliveries->create($this->me, 'sales_order', ($this->order)('6')->id);
    ($this->send)($job);
    $this->deliveries->deliver(actorFor($this->rider), $job->fresh(), ['received_by' => 'Akosua', 'photo' => 'jpg', 'paid_method' => 'cash']);
    app(TestTradingReset::class)->clear($this->me);
    expect(DeliveryJob::count())->toBe(0)->and(DeliveryRun::count())->toBe(0)->and(DeliveryZone::count())->toBe(1);
});
