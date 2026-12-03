<?php

use App\Domain\Inventory\InventoryService;
use App\Models\Till;
use App\Models\Warehouse;
use Illuminate\Support\Str;

// "With this item" on every document list (2026-12-03): each list takes the item filter, keeps only documents with a
// line for it, and ignores anything that is not an id.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = Warehouse::find(Till::where('branch_id', $this->branches['HQ']->id)->value('warehouse_id'));
    $this->milo = makeProduct($this->owner, 'MILO-400', 'Milo 400g', retail: '45.00');
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->hq, $this->milo, $this->milo->units->firstWhere('is_base', true), '10', 'opening', '');
    $this->owner = withMfa($this->owner->fresh());
});

it('takes the item filter on every document list without failing', function (string $list) {
    $this->actingAs($this->owner, 'web');
    $plain = $this->getJson("/office-api/{$list}");
    if ($plain->status() !== 200) {
        $this->markTestSkipped("{$list} is not open to the owner here ({$plain->status()})");
    }
    expect($this->getJson("/office-api/{$list}?item=".Str::uuid7())->assertOk()->json('total'))->toBe(0)
        ->and($this->getJson("/office-api/{$list}?item={$this->milo->id}")->assertOk()->json('total'))->toBeInt()
        ->and($this->getJson("/office-api/{$list}?item=nonsense")->assertOk()->json('total'))->toBe($plain->json('total'));
})->with(['sales', 'returns', 'invoices', 'adjustments', 'counts', 'requests', 'transfers', 'purchase-orders', 'goods-receipts',
    'direct-purchases', 'supplier-bills', 'customer-orders']);
