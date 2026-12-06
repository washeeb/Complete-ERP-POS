<?php

use App\Domain\Catalog\CatalogService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Purchasing\SupplierService;
use App\Models\Product;
use App\Models\SerialNumber;
use App\Models\Supplier;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Modules\Electronics\Models\RepairJob;

// Electronics in the new back office (part 36): repairs and serial numbers.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->hq = $this->b['HQ'];
    withMfa($this->owner);
    $this->wh = Warehouse::where('branch_id', $this->hq->id)->first();
});

it('opens a repair job, moves it along with parts and labour, sends it to the supplier and hands it over', function () {
    enableModule($this->owner, $this->hq, 'electronics');
    $this->actingAs($this->owner, 'web');
    $o = actorFor($this->owner);
    $screen = makeProduct($this->owner, 'SCR', 'Replacement screen', retail: '200.00');
    app(InventoryService::class)->adjust($o, $this->wh, $screen, $screen->units->first(), '10', 'opening', '', null, '120.00');
    $supplier = app(SupplierService::class)->save($o, new Supplier, ['code' => 'TEC', 'name' => 'Tecno Ghana']);

    $this->postJson('/office-api/electronics/repairs', ['branch_id' => $this->hq->id, 'customer_name' => 'Kwame', 'fault' => 'Cracked screen'])->assertStatus(422); // no device
    $id = $this->postJson('/office-api/electronics/repairs', ['branch_id' => $this->hq->id, 'customer_name' => 'Kwame', 'phone' => '0201234567', 'device' => 'Tecno Spark 20',
        'accessories' => 'charger', 'fault' => 'Cracked screen', 'promised_on' => now()->addDay()->toDateString()])->assertOk()->json('id');
    $job = $this->getJson("/office-api/electronics/repairs/{$id}")->assertOk()->json();
    expect($job)->toMatchArray(['status' => 'received', 'device' => 'Tecno Spark 20', 'accessories' => 'charger', 'warranty' => false, 'charge' => 0])
        ->and($job['actions'])->toMatchArray(['progress' => true, 'lines' => true, 'hand_over' => false])->and($job['log'])->toHaveCount(1);
    $act = fn (array $b) => $this->postJson("/office-api/electronics/repairs/{$id}/action", $b);
    $act(['action' => 'lines', 'lines' => [['product_uom_id' => $screen->units->first()->id, 'qty' => '1']]])->assertOk();
    expect($this->getJson("/office-api/electronics/repairs/{$id}")->json())->toMatchArray(['charge' => 20000])
        ->and($this->getJson("/office-api/electronics/repairs/{$id}")->json('line_values.0'))->toMatchArray(['qty' => '1', 'unit' => 'SCR · REPLACEMENT SCREEN — PC']);
    $act(['action' => 'progress', 'status' => 'at_supplier'])->assertStatus(422); // which supplier
    $act(['action' => 'progress', 'status' => 'at_supplier', 'supplier_id' => $supplier->id, 'rma_reference' => 'RMA-9', 'note' => 'Board fault'])->assertOk();
    $act(['action' => 'progress', 'status' => 'ready'])->assertOk();
    $act(['action' => 'hand_over', 'warehouse_id' => $this->wh->id])->assertStatus(422); // charges: paid at the till
    $act(['action' => 'lines', 'lines' => []])->assertOk();
    $job = $this->getJson("/office-api/electronics/repairs/{$id}")->json();
    expect($job)->toMatchArray(['supplier' => 'TECNO GHANA', 'rma' => 'RMA-9', 'charge' => 0])->and($job['actions']['hand_over'])->toBeTrue()
        ->and($job['log'][0]['status'])->toBe('Ready to collect')->and($job['log'][1]['note'])->toBe('Board fault');
    $act(['action' => 'hand_over', 'warehouse_id' => $this->wh->id])->assertOk();
    expect(RepairJob::find($id)->status)->toBe('collected')
        ->and($this->getJson('/office-api/electronics/repairs?status=collected')->json('rows.0'))->toMatchArray(['customer' => 'Kwame', 'tone' => 'subtle'])
        ->and($this->getJson('/office-api/electronics/suppliers?q=tecno')->json('results.0.label'))->toBe('TECNO GHANA');
});

it('lists serial numbers with their history and registers numbers for stock already on hand', function () {
    enableModule($this->owner, $this->hq, 'electronics');
    $this->actingAs($this->owner, 'web');
    $o = actorFor($this->owner);
    $phone = makeProduct($this->owner, 'TECNO', 'Tecno Spark 20', retail: '1500.00');
    app(InventoryService::class)->adjust($o, $this->wh, $phone, $phone->units->first(), '2', 'opening', '', null, '1000.00');
    app(CatalogService::class)->saveProduct($o, $phone, ['track_serials' => true, 'warranty_months' => 12]);

    $list = $this->getJson('/office-api/electronics/serials')->assertOk()->json();
    expect($list)->toMatchArray(['total' => 0, 'can_register' => true])->and($list['gaps'])->toBeGreaterThan(0);
    expect($this->getJson('/office-api/electronics/serial-products?q=spark')->json('results.0.id'))->toBe($phone->id);
    $reg = fn (array $s) => $this->postJson('/office-api/electronics/serials/register', ['warehouse_id' => $this->wh->id, 'product_id' => $phone->id, 'serials' => $s]);
    $reg(['111', '222', '333'])->assertStatus(422); // only 2 on hand
    expect($reg(['356938035643809', '356938035643810'])->assertOk()->json('message'))->toBe('2 serial number(s) registered.');
    $rows = $this->getJson('/office-api/electronics/serials?status=in_stock&q=3569')->assertOk()->json('rows');
    expect($rows)->toHaveCount(2)->and($rows[0])->toMatchArray(['product' => 'TECNO SPARK 20', 'status' => 'in_stock', 'where' => $this->wh->code]);
    $one = $this->getJson('/office-api/electronics/serials/'.SerialNumber::where('serial', '356938035643809')->value('id'))->assertOk()->json();
    expect($one)->toMatchArray(['serial' => '356938035643809', 'sku' => 'TECNO', 'status_label' => 'In stock', 'receipt' => null, 'history' => []]); // registering moves no stock

    $cashier = staff($this->owner, 'esi', 3, 'cashier', ScopeType::Branch, $this->hq->id);
    $this->actingAs($cashier, 'web');
    $this->postJson('/office-api/electronics/serials/register', ['warehouse_id' => $this->wh->id, 'product_id' => $phone->id, 'serials' => ['9']])->assertForbidden();
    $this->getJson('/office-api/electronics/repairs')->assertForbidden();
    expect(Product::find($phone->id)->track_serials)->toBeTrue();
});
