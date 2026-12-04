<?php

use App\Domain\Inventory\InventoryService;
use App\Models\Till;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\People;
use App\Support\Settings;
use Illuminate\Support\Once;

// Restored 2026-12-03: records keep the name a person had then; where the account has been renamed since, lists and
// documents carry `renamed` (field => today's name) and the office shows a small icon with it.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = Warehouse::find(Till::where('branch_id', $this->branches['HQ']->id)->value('warehouse_id'));
    $this->milo = makeProduct($this->owner, 'MILO-400', 'Milo 400g', retail: '45.00');
    $this->pc = $this->milo->units->firstWhere('is_base', true);
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->hq, $this->milo, $this->pc, '40', 'opening', '', null, '30.00');
    $this->then = $this->owner->name;
    $this->owner = withMfa($this->owner->fresh());
});

it('lists only people whose account was renamed since', function () {
    expect(People::renamed(['by' => [$this->owner->id, $this->then]]))->toBe([])
        ->and(People::renamed(['by' => [null, 'Someone']]))->toBe([]);
});

it('gives today\'s name beside the name on the record, on lists and documents', function () {
    // A submitted adjustment, so the document has a "Submitted by".
    app(Settings::class)->set(actorFor($this->owner), 'stock.adjustment_approval_minor', 1000);
    $this->actingAs($this->owner, 'web');
    $id = $this->postJson('/office-api/adjustments', ['values' => ['warehouse_id' => $this->hq->id, 'reason_code' => 'damaged',
        'lines' => [['product_uom_id' => $this->pc->id, 'mode' => 'remove', 'qty' => '5']]]])->assertOk()->json('id');
    $this->postJson("/office-api/adjustments/{$id}/action", ['action' => 'submit'])->assertOk();

    User::whereKey($this->owner->id)->update(['name' => 'Ama Owusu-Mensah']);
    Once::flush(); // names are read once per request; in a test the requests share one process

    $move = $this->getJson('/office-api/stock/movements')->assertOk()->json('rows.0');
    expect($move['by'])->toBe($this->then)->and($move['renamed'])->toBe(['by' => 'Ama Owusu-Mensah']);

    $event = collect($this->getJson('/office-api/system/audit')->assertOk()->json('rows'))->firstWhere('by', $this->then);
    expect($event['renamed'])->toBe(['by' => 'Ama Owusu-Mensah']);

    $doc = $this->getJson("/office-api/adjustments/{$id}")->assertOk()->json();
    expect($doc['facts']['Submitted by'])->toBe($this->then)->and($doc['renamed'])->toBe(['Submitted by' => 'Ama Owusu-Mensah']);
});
