<?php

use App\Domain\Channels\ChannelAdmin;
use App\Domain\Inventory\InventoryService;
use App\Domain\Messaging\Templates;
use App\Models\Message;
use App\Models\MessageTemplate;
use App\Models\PriceList;
use App\Models\SalesChannel;
use App\Models\SalesOrder;
use App\Models\Warehouse;
use App\Security\ScopeType;
use App\Support\Settings;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Logistics\Domain\CustomerMessages;
use Modules\Logistics\Domain\DeliveryService;
use Modules\Logistics\Domain\HomeDelivery;
use Modules\Logistics\Domain\RunService;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliverySlot;
use Modules\Logistics\Models\DeliveryZone;

// Logistics part 3 (2026-12-18): delivery in the online shop (fees and times) and the customer's tracking page.

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    $this->travelTo(now()->next('Monday')->setTime(9, 0));
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    enableModule($this->owner, $this->hq, 'storefront');
    $this->me = actorFor($this->owner);
    $wh = Warehouse::where('branch_id', $this->hq->id)->first();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00');
    app(InventoryService::class)->adjust($this->me, $wh, $this->milo, $this->milo->units->first(), '100', 'opening', '', null, '10.00');
    $shop = app(ChannelAdmin::class)->save($this->me, new SalesChannel, ['type' => 'storefront', 'name' => 'Osu Shop', 'branch_id' => $this->hq->id, 'warehouse_id' => $wh->id,
        'price_list_id' => PriceList::where('code', 'RETAIL')->first()->id, 'safety_stock' => '0']);
    app(ChannelAdmin::class)->activate($this->me, $shop);
    $this->on = function () {
        enableModule($this->owner, $this->hq, 'logistics');
        $fee = makeProduct($this->owner, 'DELIVERY', 'Delivery', retail: '0.00');
        $fee->forceFill(['track_stock' => false])->save();
        app(Settings::class)->set($this->me, 'logistics.fee_sku', $fee->sku);
        $this->zone = app(DeliveryService::class)->saveZone($this->me, new DeliveryZone, $this->hq, ['name' => 'Legon', 'areas' => ['East Legon'], 'minutes' => 45, 'fee_minor' => 2000, 'free_over_minor' => 10000]);
    };
    $this->basket = fn (int $qty = 2) => $this->post('/shop/osu-shop/cart', ['product_id' => $this->milo->id, 'qty' => $qty]);
    $this->checkout = fn (array $more = []) => $this->post('/shop/osu-shop/checkout', $more + ['name' => 'Akosua', 'phone' => '024 123 4567', 'token' => (string) Str::uuid7(), 'how' => 'delivery',
        'address' => '12 Boundary Road', 'landmark' => 'Near the mosque', 'zone' => $this->zone->id ?? (string) Str::uuid7()]);
});

it('offers collection only, as before, until deliveries are switched on and a zone exists', function () {
    ($this->basket)();
    $this->get('/shop/osu-shop/cart')->assertOk()->assertDontSee('Deliver to me')->assertSee('Total (pay at pickup)');
    ($this->checkout)()->assertSessionHas('error', 'This shop does not deliver. Please collect your order.')->assertRedirect();
    expect(SalesOrder::count())->toBe(0);
});

it('adds the zone’s fee as a line, free above the amount, and the delivery takes the customer’s choice', function () {
    ($this->on)();
    ($this->basket)();
    $this->get('/shop/osu-shop/cart')->assertOk()->assertSee('Deliver to me')->assertSee('(East Legon)')->assertSee('20.00')->assertSee('50.00', false);
    ($this->checkout)()->assertSessionMissing('error');
    $o = SalesOrder::with('lines')->sole();
    expect($o->total_minor)->toBe(5000)->and($o->fulfilment)->toBe('delivery')->and($o->payment_status)->toBe('unpaid')->and($o->lines)->toHaveCount(2)
        ->and($o->short_stock)->toBeFalse(); // the fee has no stock to run short of
    $job = app(DeliveryService::class)->create($this->me, 'sales_order', $o->id);
    expect($job->only(['zone_id', 'address', 'landmark', 'collect_minor']))->toBe(['zone_id' => $this->zone->id, 'address' => '12 Boundary Road', 'landmark' => 'Near the mosque', 'collect_minor' => 5000]);
    ($this->basket)(7);
    ($this->checkout)();
    expect(SalesOrder::where('total_minor', 10500)->with('lines')->sole()->lines)->toHaveCount(1); // 105.00 of goods: delivered free
});

it('lets customers choose a time until it is full or too close', function () {
    ($this->on)();
    DeliverySlot::create(['tenant_id' => $this->tenant->id, 'branch_id' => $this->hq->id, 'days' => [1, 2, 3, 4, 5], 'starts_at' => '10:00', 'ends_at' => '12:00', 'cutoff_minutes' => 60, 'capacity' => 1]);
    $offer = fn () => app(HomeDelivery::class)->offer($this->hq)['slots'];
    expect($offer()[0]['label'])->toBe('Today, 10:00 to 12:00')->and($offer())->toHaveCount(5);
    ($this->basket)();
    ($this->checkout)()->assertSessionHas('error', 'Choose a delivery time.');
    $first = $offer()[0]['value'];
    ($this->checkout)(['slot' => $first])->assertSessionMissing('error');
    $job = app(DeliveryService::class)->create($this->me, 'sales_order', SalesOrder::sole()->id);
    expect($job->slot_start->format('H:i'))->toBe('10:00')->and($job->promised_at->equalTo($job->slot_end))->toBeTrue();
    expect($offer()[0]['label'])->toBe('Tomorrow, 10:00 to 12:00');
    ($this->basket)();
    ($this->checkout)(['slot' => $first])->assertSessionHas('error', 'That delivery time is full or has passed. Choose another.');
    $this->travel(1)->days();
    $this->travel(5)->minutes(); // 09:05 on Tuesday: less than an hour before 10:00
    expect($offer()[0]['label'])->toBe('Tomorrow, 10:00 to 12:00');
});

it('shows the customer where the delivery is, and never the address, the phone number or the code', function () {
    ($this->on)();
    $rider = staff($this->owner, 'kwesi', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    $svc = app(DeliveryService::class);
    $make = fn (string $n) => $svc->create($this->me, 'errand', null, ['branch_id' => $this->hq->id, 'contact_name' => $n, 'contact_phone' => '0241234567', 'address' => 'Secret Street 9']);
    [$a, $b] = [$make('Ama'), $make('Kofi')];
    $url = '/track/'.$b->track_token;
    $this->get($url)->assertOk()->assertSee('Getting ready');
    $run = app(RunService::class)->start($this->me, app(RunService::class)->plan($this->me, $this->hq, $rider, [$a->id, $b->id]));
    $run->forceFill(['lat' => 5.6, 'lng' => -0.18, 'seen_at' => now()])->save();
    $this->get($url)->assertSee('On the way')->assertSee('1 stop before yours')->assertDontSee('openstreetmap')->assertDontSee('Secret Street')->assertDontSee('0241234567')->assertDontSee($b->code);
    $svc->deliver(actorFor($rider), $a->fresh(), ['received_by' => 'Ama', 'photo' => 'jpg']);
    $this->get($url)->assertSee('You are next')->assertSee('openstreetmap');
    $svc->deliver(actorFor($rider), $b->fresh(), ['received_by' => 'Kofi', 'photo' => 'jpg']);
    $this->get($url)->assertSee('Delivered')->assertDontSee('openstreetmap');
    $this->travel(8)->days();
    $this->get($url)->assertNotFound()->assertSee('This link has ended');
    $this->get('/track/'.str_repeat('a', 20))->assertNotFound();
});

it('has wording for each message, with the code only in the one sent when it leaves', function () {
    foreach (['delivery_out' => true, 'delivery_done' => false, 'delivery_failed' => false] as $key => $on) {
        $t = Templates::find($this->tenant->id, $key, 'sms');
        expect($t)->toBeInstanceOf(MessageTemplate::class)->and($t->is_active)->toBe($on)->and(str_contains($t->body, '{code}'))->toBe($key === 'delivery_out');
    }
    expect(DeliveryJob::count())->toBe(0);
});

it('tells the customer when it leaves, once, in one SMS', function () {
    ($this->on)();
    app(CustomerMessages::class)->run(); // a relay that was already running
    $rider = staff($this->owner, 'kwesi', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    $job = app(DeliveryService::class)->create($this->me, 'errand', null, ['branch_id' => $this->hq->id, 'contact_name' => 'Ama', 'contact_phone' => '0241234567', 'address' => '9 High Street']);
    app(RunService::class)->start($this->me, app(RunService::class)->plan($this->me, $this->hq, $rider, [$job->id]));
    app(CustomerMessages::class)->run();
    app(CustomerMessages::class)->run();
    $sent = Message::where('reference', $job->number)->sole();
    expect($sent->body)->toContain($job->code)->toContain('/track/'.$job->track_token)->and(strlen($sent->body))->toBeLessThanOrEqual(160);
});
