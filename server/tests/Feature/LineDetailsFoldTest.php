<?php

use App\Domain\Catalog\CatalogService;
use App\Domain\Inventory\InventoryService;
use App\Models\StockAdjustment;
use App\Models\Warehouse;
use App\Support\Ui\Fields;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = Warehouse::where('branch_id', $this->branches['HQ']->id)->first();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00', carton: ['24', '330.00']);
    $this->phone = makeProduct($this->owner, 'PHN', 'Phone X', retail: '900.00');
    app(CatalogService::class)->saveProduct(actorFor($this->owner), $this->phone, ['track_serials' => true]);
    $this->piece = $this->milo->units->firstWhere('is_base', true);
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->hq, $this->milo, $this->piece, '48', 'opening', '', null, '10.00'); // 2 cartons at GHS 10 a tin
    $this->actingAs(withMfa($this->owner), 'web');
});

it('keeps a line on one row: available, after, value, and an end-of-line Details drop-down for batch, expiry, cost, reason and note', function () {
    $ctn = $this->milo->units->firstWhere('is_base', false);
    expect(Fields::serialised($this->piece->id))->toBeFalse()->and(Fields::serialised($this->phone->fresh()->units->first()->id))->toBeTrue()
        ->and(Fields::stockOf($ctn->id, $this->hq->id))->toMatchArray(['qty' => 2.0, 'unit' => 'CTN', 'factor' => 24.0]);
    // What the line shows as available (2 cartons), for the form to work out what is left and its value.
    expect($this->getJson("/office-api/stock/unit-stock?unit={$ctn->id}&warehouse={$this->hq->id}")->assertOk()->json('stock'))->toMatchArray(['qty' => 2, 'unit' => 'CTN']);
    $id = $this->postJson('/office-api/adjustments', ['values' => ['warehouse_id' => $this->hq->id, 'reason_code' => 'correction',
        'lines' => [['product_uom_id' => $ctn->id, 'mode' => 'remove', 'qty' => '3', 'note' => 'Damaged in the rain'],
            ['product_uom_id' => $this->piece->id, 'mode' => 'remove', 'qty' => '1']]]])->assertOk()->json('id');
    $a = StockAdjustment::sole();
    expect($a->id)->toBe($id)->and($a->lines()->orderBy('line_no')->first()->note)->toBe('Damaged in the rain');
    // An edited draft keeps the line's extras.
    $lines = $this->getJson("/office-api/adjustments/{$id}/form")->assertOk()->json('values.lines');
    expect($lines[0]['note'])->toBe('Damaged in the rain')->and($lines[1]['note'] ?? '')->toBe('');
});

it('shows the stock available on transfer and stock request lines, and numbers them', function () {
    $ctn = $this->milo->units->firstWhere('is_base', false);
    $ba = Warehouse::where('branch_id', $this->branches['BA']->id)->first();
    expect($this->getJson("/office-api/stock/unit-stock?unit={$ctn->id}&warehouse={$this->hq->id}")->assertOk()->json('stock'))->toMatchArray(['qty' => 2, 'unit' => 'CTN']);
    expect(json_encode($this->getJson("/office-api/requests/stock?unit={$ctn->id}&for={$ba->id}&from={$this->hq->id}")->assertOk()->json()))->toContain('CTN');
});
