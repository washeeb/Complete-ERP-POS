<?php

use App\Domain\Channels\WhatsappOrders;
use App\Domain\Inventory\InventoryService;
use App\Domain\Purchasing\ReorderLevels;
use App\Domain\Purchasing\ReorderService;
use App\Models\Branch;
use App\Models\Warehouse;
use App\Support\Ui\Fields;

// Found in the sales demo (2026-12-18): a quarantine store's code (HQ-QUAR) sorts before the main store's (HQ-W1), so
// after a branch's first damaged return everything that took "the branch's first store" took the damaged goods.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    $this->main = Warehouse::where('branch_id', $this->hq->id)->sole();
    $this->quarantine = (new Warehouse)->forceFill(['tenant_id' => $this->tenant->id, 'branch_id' => $this->hq->id, 'code' => 'AA-QUAR',
        'name' => 'Quarantine', 'is_active' => true, 'is_quarantine' => true]);
    $this->quarantine->save();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00');
});

it('never sells from the quarantine store by itself, and lists it last', function () {
    $channel = (new ReflectionMethod(WhatsappOrders::class, 'channelFor'))->invoke(app(WhatsappOrders::class), actorFor($this->owner), Branch::find($this->hq->id));
    expect($channel->warehouse_id)->toBe($this->main->id);

    $this->actingAs($this->owner, 'web');
    $mine = array_keys(Fields::warehouses('purchasing.manage'));
    expect($mine[0])->not->toBe($this->quarantine->id)->and(end($mine))->toBe($this->quarantine->id);
});

it('never asks to restock the quarantine store, nor to send its damaged goods to a shop', function () {
    expect(app(ReorderLevels::class)->low($this->quarantine))->toBe([])
        ->and(app(ReorderLevels::class)->low($this->main))->toHaveKey($this->milo->id);

    app(InventoryService::class)->adjust(actorFor($this->owner), $this->quarantine, $this->milo, $this->milo->units->first(), '500', 'opening', '', null, '10.00');
    $from = json_encode(app(ReorderService::class)->spareElsewhere($this->main, [$this->milo->id]));
    expect($from)->not->toContain($this->quarantine->id);
});
