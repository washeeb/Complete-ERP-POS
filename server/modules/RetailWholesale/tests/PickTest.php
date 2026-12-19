<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Inventory\BinService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Sales\DeliveryService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\AuditEvent;
use App\Models\Bin;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;
use Modules\RetailWholesale\Domain\PickService;
use Modules\RetailWholesale\Domain\TradeService;
use Modules\RetailWholesale\Models\PickList;

// Retail & Wholesale part 2 (2026-12-18): pick lists bin by bin, packing, delivering, back-orders and letting the rest go.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->hq = $this->b['HQ'];
    enableModule($this->owner, $this->hq, 'retail_wholesale');
    withMfa($this->owner);
    $this->me = actorFor($this->owner);
    $this->wh = $this->hq->warehouses()->first();
    $this->picks = app(PickService::class);
    $this->orders = app(CustomerOrderService::class);
    $this->milk = makeProduct($this->owner, 'MILK', 'Milk', '10.00', [12, '100.00'], '9.00');
    $this->ctn = $this->milk->units()->whereHas('uom', fn ($q) => $q->where('code', 'CTN'))->first();

    // Bins: A-01 is walked before B-01. 3 cartons in A-01, 2 in B-01.
    $bins = app(BinService::class);
    $bins->setUseBins($this->me, $this->wh, true);
    $this->a = $bins->saveBin($this->me, new Bin, ['warehouse_id' => $this->wh->id, 'code' => 'A-01', 'pick_order' => 10]);
    $this->bb = $bins->saveBin($this->me, new Bin, ['warehouse_id' => $this->wh->id, 'code' => 'B-01', 'pick_order' => 20]);
    app(InventoryService::class)->adjust($this->me, $this->wh->fresh(), $this->milk, $this->ctn, '5', 'opening', '', null, '80.00');
    $recv = BinService::receivingBin($this->wh)->id;
    $bins->putAway($this->me, $this->wh->fresh(), $this->milk, $this->ctn, '3', $recv, $this->a->id);
    $bins->putAway($this->me, $this->wh->fresh(), $this->milk, $this->ctn, '2', $recv, $this->bb->id);

    $this->customer = fn (string $name) => app(CustomerService::class)->save($this->me, new Customer, ['name' => $name, 'type' => 'business'])->fresh();
    $this->order = fn ($customer, int $cartons, $branch = null) => $this->orders->confirm($this->me, $this->orders->saveQuotation($this->me, new CustomerOrder, [
        'customer_id' => $customer->id, 'warehouse_id' => ($branch ?? $this->hq)->warehouses()->value('id'),
        'lines' => [['product_uom_id' => $this->ctn->id, 'qty' => (string) $cartons]]]));
    $this->inBin = fn ($bin) => (string) DB::table('stock_bin_levels')->where('bin_id', $bin->id)->where('product_id', $this->milk->id)->value('on_hand');
});

it('walks the bins in pick order, serves the oldest order first, and never promises the same cartons twice', function () {
    $first = ($this->order)(($this->customer)('Adom Stores'), 4);
    $second = ($this->order)(($this->customer)('Kasoa Mart'), 3);

    $list = $this->picks->create($this->me, $this->wh, [$second->id, $first->id]);
    expect($list->number)->toStartWith('PK-')->and($list->status)->toBe('picking')
        ->and($list->lines->map(fn ($l) => [$l->bin_id === $this->a->id ? 'A-01' : 'B-01', $l->customer_order_id === $first->id ? 'first' : 'second', (string) $l->qty])->all())
        ->toBe([['A-01', 'first', '3.000'], ['B-01', 'first', '1.000'], ['B-01', 'second', '1.000']]); // the second order is 2 cartons short

    expect(fn () => $this->picks->create($this->me, $this->wh, [$first->id]))->toThrow(DomainException::class, 'already on an open pick list');
    $third = ($this->order)(($this->customer)('Tema Depot'), 1);
    expect(fn () => $this->picks->create($this->me, $this->wh, [$third->id]))->toThrow(DomainException::class, 'Nothing on these orders is in stock');

    // Cancelling puts the cartons back for others.
    $this->picks->cancel($this->me, $list, 'Truck broke down');
    expect($this->picks->create($this->me, $this->wh, [$third->id])->lines->sole()->bin_id)->toBe($this->a->id);
});

it('records what was found, packs it, and delivers each order from the bins it was picked from', function () {
    $first = ($this->order)(($this->customer)('Adom Stores'), 4);
    $second = ($this->order)(($this->customer)('Kasoa Mart'), 3);
    $list = $this->picks->create($this->me, $this->wh, [$first->id, $second->id]);
    [$a, $b1, $b2] = $list->lines->all();

    expect(fn () => $this->picks->picked($this->me, $list, [$a->id => '0', $b1->id => '0', $b2->id => '0']))->toThrow(DomainException::class, 'Nothing was found');
    $this->picks->picked($this->me, $list, [$a->id => '2']); // one carton missing from A-01
    $line1 = $first->lines[0]->id;
    $line2 = $second->lines[0]->id;
    expect(fn () => $this->picks->pack($this->me, $list, [['kind' => 'pallet', 'order_id' => $first->id, 'lines' => [$line1 => '4']]]))
        ->toThrow(DomainException::class, 'more is packed than was picked');
    $this->picks->pack($this->me, $list, [['kind' => 'pallet', 'order_id' => $first->id, 'weight' => '40', 'lines' => [$line1 => '2']],
        ['kind' => 'carton', 'order_id' => $second->id, 'lines' => [$line2 => '1']]]);
    expect(fn () => $this->picks->dispatch($this->me, $list->fresh()))->toThrow(DomainException::class, '3.000 picked but 2.000 packed');

    $this->picks->pack($this->me, $list, [['kind' => 'pallet', 'order_id' => $first->id, 'lines' => [$line1 => '2']], ['kind' => 'carton', 'order_id' => $first->id, 'lines' => [$line1 => '1']],
        ['kind' => 'carton', 'order_id' => $second->id, 'lines' => [$line2 => '1']]]);
    $r = $this->picks->dispatch($this->me, $list->fresh(), ['vehicle' => 'GR 1234-24']);

    expect($r['deliveries'])->toHaveCount(2)->and($list->fresh()->status)->toBe('done')->and($list->fresh()->deliveries)->toBe($r['deliveries'])
        ->and(($this->inBin)($this->a))->toBe('12.000') // 1 carton (12 pieces) still in A-01: it was not found, so it was not taken
        ->and(($this->inBin)($this->bb))->toBe('0.000')
        ->and($first->fresh()->status)->toBe('partially_delivered')->and((string) $first->fresh()->lines[0]->delivered_qty)->toBe('3.000')
        ->and($second->fresh()->status)->toBe('partially_delivered')
        ->and(Invoice::where('customer_order_id', $first->id)->sole()->total_minor)->toBe(30000)
        ->and(Delivery::where('customer_order_id', $first->id)->sole()->note)->toBe("Pick list {$list->number}. 1 pallet, 1 carton");
});

it('lets the rest go for a customer who takes no back-orders, and on request for anyone', function () {
    $adom = ($this->customer)('Adom Stores');
    app(TradeService::class)->saveAccount($this->me, $adom, ['backorders' => false]);
    $o = ($this->order)($adom, 4);
    app(DeliveryService::class)->deliver($this->me, $o, [$o->lines[0]->id => '1']);
    expect($o->fresh()->status)->toBe('delivered')->and((string) $o->fresh()->lines[0]->closed_qty)->toBe('3.000')
        ->and(AuditEvent::where('action', 'customer_order.rest_closed')->sole()->reason)->toContain('takes no back-orders');

    $other = ($this->order)(($this->customer)('Kasoa Mart'), 3);
    expect(fn () => $this->orders->closeRest($this->me, $other, 'Out of season'))->toThrow(DomainException::class, 'Only the rest of a partly delivered order');
    app(DeliveryService::class)->deliver($this->me, $other, [$other->lines[0]->id => '1']);
    expect($other->fresh()->status)->toBe('partially_delivered');
    $this->orders->closeRest($this->me, $other->fresh(), 'Out of season');
    expect($other->fresh()->status)->toBe('delivered')->and($other->fresh()->close_reason)->toBe('Out of season')
        ->and(fn () => app(DeliveryService::class)->deliver($this->me, $other->fresh()))->toThrow(DomainException::class, 'cannot be delivered');
});

it('is for people who may deliver, in stores where Wholesale is on', function () {
    $o = ($this->order)(($this->customer)('Adom Stores'), 1);
    $teller = staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->hq->id);
    expect(fn () => $this->picks->create(actorFor($teller), $this->wh, [$o->id]))->toThrow(AccessDenied::class);
    $picker = staff($this->owner, 'yaw', 2, 'picker_packer', ScopeType::Branch, $this->hq->id);
    expect($this->picks->create(actorFor($picker), $this->wh, [$o->id])->created_by_name)->toBe('Yaw');

    $away = $this->b['BA']->warehouses()->first();
    expect(fn () => $this->picks->create($this->me, $away, [$o->id]))->toThrow(DomainException::class, 'not switched on');
});

it('runs from the back office pages, prints, and lists back-orders with what is in stock', function () {
    $this->actingAs($this->owner, 'web');
    $first = ($this->order)(($this->customer)('Adom Stores'), 4);
    $second = ($this->order)(($this->customer)('Kasoa Mart'), 3);

    $page = $this->getJson('/office-api/wholesale/picking')->assertOk()->json();
    expect($page['store'])->toBe($this->wh->id)->and(collect($page['waiting'])->pluck('stock', 'order')->all())->toBe([$first->number => 'all', $second->number => 'some']);

    $id = $this->postJson('/office-api/wholesale/pick-lists', ['store' => $this->wh->id, 'orders' => [$first->id, $second->id]])->assertOk()->json('id');
    $show = $this->getJson("/office-api/wholesale/pick-lists/{$id}")->assertOk()->json();
    expect(collect($show['lines'])->pluck('bin')->all())->toBe(['A-01', 'B-01', 'B-01'])->and($show['actions']['pick'])->toBeTrue();
    $this->get($show['actions']['print'])->assertOk()->assertSee('A-01')->assertSee($first->number);

    $this->postJson("/office-api/wholesale/pick-lists/{$id}", ['action' => 'picked', 'found' => []])->assertOk()->assertJsonPath('list.status', 'packing');
    $this->postJson("/office-api/wholesale/pick-lists/{$id}", ['action' => 'pack', 'packages' => [['kind' => 'pallet', 'order_id' => $first->id, 'lines' => [$first->lines[0]->id => '4']]]])
        ->assertOk()->assertJsonPath('message', 'Packing saved: 1 pallet.');
    $this->get("/print/pick-list/{$id}/labels")->assertOk()->assertSee('Pallet 1 of 1')->assertSee('ADOM STORES');
    $this->postJson("/office-api/wholesale/pick-lists/{$id}", ['action' => 'dispatch'])->assertOk()->assertJsonPath('list.status', 'done');

    $back = $this->getJson('/office-api/wholesale/backorders')->assertOk()->json();
    expect($back['rows'])->toHaveCount(1)->and($back['rows'][0])->toMatchArray(['order' => $second->number, 'waiting' => '2', 'in_stock' => '0', 'can_go' => 'none']);
    app(InventoryService::class)->adjust($this->me, $this->wh->fresh(), $this->milk, $this->ctn, '2', 'adjustment', 'found', null, '80.00');
    expect($this->getJson('/office-api/wholesale/backorders')->json('rows.0.can_go'))->toBe('all');

    // The order page lets the rest go.
    $this->postJson("/office-api/customer-orders/{$second->id}/action", ['action' => 'close_rest', 'reason' => 'Customer cancelled the rest'])->assertOk()
        ->assertJsonPath('order.status', 'delivered');
    expect($this->getJson('/office-api/wholesale/backorders')->json('rows'))->toBe([]);

    $teller = staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->hq->id);
    withMfa($teller);
    $this->actingAs($teller, 'web')->getJson('/office-api/wholesale/picking')->assertForbidden();
    expect(PickList::count())->toBe(1);
});

it('opens on the store with something to pick, and offers no vans or quarantine', function () {
    $this->b['BA']->forceFill(['industry_id' => null])->save(); // a second wholesale branch
    enableModule($this->owner, $this->b['BA'], 'retail_wholesale');
    $this->actingAs($this->owner, 'web');
    $away = $this->b['BA']->warehouses()->sellable()->first();
    $page = $this->getJson('/office-api/wholesale/picking')->assertOk()->json();
    $real = Warehouse::sellable()->pluck('id')->sort()->values()->all();
    expect(collect($page['stores'])->pluck('id')->sort()->values()->all())->toBe($real);
    foreach ([$this->wh, $away] as $store) { // wherever the work is, that is where it opens
        CustomerOrder::query()->delete();
        app(InventoryService::class)->adjust($this->me, $away, $this->milk, $this->ctn, '2', 'adjustment', 'found', null, '80.00');
        $customer = ($this->customer)('Shop '.$store->code);
        $this->orders->confirm($this->me, $this->orders->saveQuotation($this->me, new CustomerOrder, ['customer_id' => $customer->id, 'warehouse_id' => $store->id,
            'lines' => [['product_uom_id' => $this->ctn->id, 'qty' => '1']]]));
        $this->getJson('/office-api/wholesale/picking')->assertJsonPath('store', $store->id);
    }
});
