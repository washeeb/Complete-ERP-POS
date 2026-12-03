<?php

use App\Domain\Inventory\InventoryService;
use App\Domain\Inventory\Preparers;
use App\Domain\Inventory\StockChecks;
use App\Models\StockMovement;
use App\Models\Till;
use App\Models\Warehouse;
use App\Security\ScopeType;
use App\Support\Settings;

// Owner 2026-12-03: "don't use the person who posts an entry as the one who did it". An adjustment typed by one person
// and approved by another must show both in the stock ledger, its export, the product page and the loss checks.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = Warehouse::find(Till::where('branch_id', $this->branches['HQ']->id)->value('warehouse_id'));
    $this->milo = makeProduct($this->owner, 'MILO-400', 'Milo 400g', retail: '45.00', carton: ['24', '1000.00']);
    $this->pc = $this->milo->units->firstWhere('is_base', true);
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->hq, $this->milo, $this->pc, '40', 'opening', '', null, '30.00');
    $this->owner = withMfa($this->owner->fresh());
    app(Settings::class)->set(actorFor($this->owner), 'stock.adjustment_approval_minor', 1000);

    // The owner types and submits a loss; the general manager approves and posts it.
    $this->actingAs($this->owner, 'web');
    $id = $this->postJson('/office-api/adjustments', ['values' => ['warehouse_id' => $this->hq->id, 'reason_code' => 'damaged',
        'lines' => [['product_uom_id' => $this->pc->id, 'mode' => 'remove', 'qty' => '5']]]])->assertOk()->json('id');
    $this->postJson("/office-api/adjustments/{$id}/action", ['action' => 'submit'])->assertOk();
    $this->gm = withMfa(staff($this->owner, 'kwame', 5, 'general_manager', ScopeType::Tenant, $this->tenant->id));
    $this->actingAs($this->gm, 'web');
    $this->postJson("/office-api/adjustments/{$id}/action", ['action' => 'post'])->assertOk();
    $this->loss = StockMovement::where('source_type', 'stock_adjustment')->where('source_id', $id)->firstOrFail();
});

it('names who prepared an entry apart from who posted it', function () {
    expect($this->loss->actor_name)->toBe($this->gm->name)
        ->and(Preparers::forMovements([$this->loss]))->toBe([$this->loss->id => $this->owner->name])
        ->and((new Preparers)->of($this->loss))->toBe($this->owner->name);

    $row = collect($this->getJson('/office-api/stock/movements')->assertOk()->json('rows'))->firstWhere('by', $this->gm->name);
    expect($row['prepared_by'])->toBe($this->owner->name)->and($row['by'])->toBe($this->gm->name);

    // The opening balance was made and posted by the owner: one name, the same in both.
    $opening = StockMovement::where('type', 'opening')->firstOrFail();
    expect(Preparers::forMovements([$opening]))->toBe([]);

    $csv = $this->get('/office-api/export/movements?format=csv')->assertOk()->streamedContent();
    expect($csv)->toContain('Prepared by')->toContain('Posted by');
    $line = collect(explode("\n", $csv))->first(fn ($l) => str_contains($l, $this->gm->name));
    expect($line)->toContain($this->owner->name);

    $moves = $this->getJson("/office-api/products/{$this->milo->id}")->assertOk()->json('movements');
    expect(collect($moves)->firstWhere('by', $this->gm->name)['prepared_by'])->toBe($this->owner->name);
});

it('puts a large loss on whoever made it, not on the manager who approved it', function () {
    $loss = app(StockChecks::class)->largerThanUsual($this->hq->id)->first();
    expect($loss)->not->toBeNull()->and($loss->by)->toBe($this->owner->name)->and($loss->posted_by)->toBe($this->gm->name);
});
