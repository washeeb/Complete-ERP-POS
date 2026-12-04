<?php

use App\Domain\Inventory\InventoryService;
use App\Models\StockCount;
use App\Models\StockLevel;
use App\Models\Till;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;

// Stock counts in the new back office (release 3, part 4): start, enter counts, submit, approve and post, through
// StockCountService; a blind count hides the expected figures from counters until it is submitted.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = Warehouse::find(Till::where('branch_id', $this->branches['HQ']->id)->value('warehouse_id'));
    $this->milo = makeProduct($this->owner, 'MILO-400', 'Milo 400g', retail: '45.00', carton: ['24', '1000.00']);
    $this->pc = $this->milo->units->firstWhere('is_base', true);
    $this->ctn = $this->milo->units->firstWhere('is_base', false);
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->hq, $this->milo, $this->pc, '40', 'opening', '', null, '30.00');
    $this->owner = withMfa($this->owner->fresh());
    $this->onHand = fn () => StockLevel::where('warehouse_id', $this->hq->id)->where('product_id', $this->milo->id)->value('on_hand');
});

it('starts a count, takes the counted quantities, and posts the difference once approved', function () {
    $this->actingAs($this->owner, 'web');
    expect($this->getJson('/office-api/counts/options')->assertOk()->json('can_start'))->toBeTrue();
    $id = $this->postJson('/office-api/counts', ['warehouse_id' => $this->hq->id, 'blind' => false, 'note' => 'Month end'])->assertOk()->json('id');

    // Counted in cartons first (1 = 24 pieces); a recount in pieces replaces it: 38 counted against 40 expected.
    $this->postJson("/office-api/counts/{$id}/record", ['items' => [['product_uom_id' => $this->ctn->id, 'qty' => '1']]])->assertOk();
    expect(collect($this->getJson("/office-api/counts/{$id}")->json('lines'))->firstWhere('sku', 'MILO-400')['counted'])->toBe('24');
    $doc = $this->postJson("/office-api/counts/{$id}/record", ['items' => [['product_uom_id' => $this->pc->id, 'qty' => '38']]])->assertOk()->json();
    $milo = collect($doc['lines'])->firstWhere('sku', 'MILO-400');
    expect($doc['shows_expected'])->toBeTrue()->and($milo['expected'])->toBe('40')->and($doc['counted'])->toBeGreaterThan(0);

    // Not blind, so the counter sees it is 2 short and says why before submitting (2026-12-03).
    expect($milo['needs_reason'])->toBeTrue()->and($doc['unexplained'])->toBe(1)->and($doc['actions']['explain'])->toBeTrue();
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'submit'])->assertStatus(422)->assertJsonPath('error', 'reasons_missing');
    $this->postJson("/office-api/counts/{$id}/explain", ['line_id' => $milo['id'], 'reason' => 'other'])->assertStatus(422); // "other" needs a note
    $this->postJson("/office-api/counts/{$id}/explain", ['line_id' => $milo['id'], 'reason' => 'stolen'])->assertStatus(422); // not on the list
    $doc = $this->postJson("/office-api/counts/{$id}/explain", ['line_id' => $milo['id'], 'reason' => 'unrecorded_sale', 'note' => 'Sold during the power cut'])->assertOk()->json();
    expect(collect($doc['lines'])->firstWhere('sku', 'MILO-400'))->toMatchArray(['reason' => 'unrecorded_sale', 'reason_label' => 'Sold but not recorded',
        'note' => 'Sold during the power cut', 'reason_by' => $this->owner->name, 'needs_reason' => false])->and($doc['unexplained'])->toBe(0);
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'submit'])->assertOk()->assertJsonPath('status', 'submitted');
    // Whoever submitted it may not approve it.
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'post'])->assertStatus(422)->assertJsonPath('error', 'own_document');
    $gm = withMfa(staff($this->owner, 'kwame', 5, 'general_manager', ScopeType::Tenant, $this->tenant->id));
    $this->actingAs($gm, 'web');
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'post'])->assertOk()->assertJsonPath('status', 'posted')->assertJsonPath('posted_lines', 1);
    expect(($this->onHand)())->toBe('38.000')
        ->and(DB::table('stock_movements')->where('source_id', $id)->value('reason'))->toEndWith('Sold but not recorded: Sold during the power cut');
    // Posted: the reason stays as it was.
    $this->postJson("/office-api/counts/{$id}/explain", ['line_id' => $milo['id'], 'reason' => 'damaged'])->assertStatus(422);
    $this->get("/office-api/counts/{$id}/sheet?format=csv")->assertOk();
    expect($this->getJson('/office-api/counts?status=posted')->json('total'))->toBe(1)
        ->and($this->get('/office-api/export/counts?format=csv')->streamedContent())->toContain(StockCount::find($id)->number);
});

it('hides the expected figures of a blind count from a counter until it is submitted', function () {
    $this->actingAs($this->owner, 'web');
    $id = $this->postJson('/office-api/counts', ['warehouse_id' => $this->hq->id, 'blind' => true])->assertOk()->json('id');
    $clerk = withMfa(staff($this->owner, 'yaw', 2, 'storekeeper', ScopeType::Branch, $this->branches['HQ']->id));
    $this->actingAs($clerk, 'web');
    $doc = $this->getJson("/office-api/counts/{$id}")->assertOk()->json();
    expect($doc['shows_expected'])->toBeFalse()->and(collect($doc['lines'])->pluck('expected')->filter()->all())->toBe([]);
});

it('refuses a submit with nothing counted, a cancel without a reason, and someone who may not count', function () {
    $this->actingAs($this->owner, 'web');
    $id = $this->postJson('/office-api/counts', ['warehouse_id' => $this->hq->id, 'blind' => true])->assertOk()->json('id');
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'submit'])->assertStatus(422)->assertJsonPath('detail', 'Nothing has been counted yet.');
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'cancel'])->assertStatus(422);
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'cancel', 'reason' => 'Started by mistake'])->assertOk()->assertJsonPath('status', 'cancelled');

    $teller = withMfa(staff($this->owner, 'esi', 2, 'teller', ScopeType::Branch, $this->branches['HQ']->id));
    $this->actingAs($teller, 'web');
    $this->getJson('/office-api/counts')->assertForbidden();
    $this->postJson('/office-api/counts', ['warehouse_id' => $this->hq->id])->assertForbidden();
});

it('lets a blind count be submitted unexplained, then needs the reasons before it is approved', function () {
    $this->actingAs($this->owner, 'web');
    $id = $this->postJson('/office-api/counts', ['warehouse_id' => $this->hq->id, 'blind' => true])->assertOk()->json('id');
    $clerk = withMfa(staff($this->owner, 'yaw', 2, 'storekeeper', ScopeType::Branch, $this->branches['HQ']->id));
    $this->actingAs($clerk, 'web');
    $doc = $this->postJson("/office-api/counts/{$id}/record", ['items' => [['product_uom_id' => $this->pc->id, 'qty' => '43']]])->assertOk()->json();
    // The counter cannot see the difference, so is not asked for a reason and may submit.
    expect($doc['unexplained'])->toBe(0)->and(collect($doc['lines'])->pluck('needs_reason')->filter()->all())->toBe([]);
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'submit'])->assertOk()->assertJsonPath('status', 'submitted');

    $this->actingAs($this->owner, 'web');
    $doc = $this->getJson("/office-api/counts/{$id}")->assertOk()->json();
    $line = collect($doc['lines'])->firstWhere('sku', 'MILO-400');
    expect($doc['unexplained'])->toBe(1)->and($line['needs_reason'])->toBeTrue()->and($line['difference'])->toBe('3');
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'post'])->assertStatus(422)->assertJsonPath('error', 'reasons_missing');
    $this->postJson("/office-api/counts/{$id}/explain", ['line_id' => $line['id'], 'reason' => 'supplier_short', 'note' => 'Delivery of 3 not entered'])->assertOk();
    $this->postJson("/office-api/counts/{$id}/action", ['action' => 'post'])->assertOk()->assertJsonPath('status', 'posted');
    expect(($this->onHand)())->toBe('43.000')
        ->and(DB::table('audit_events')->where('action', 'stock_count.explained')->where('actor_name', $this->owner->name)->exists())->toBeTrue();
});

it('lets no one explain a line of a count they may not count or approve', function () {
    $this->actingAs($this->owner, 'web');
    $id = $this->postJson('/office-api/counts', ['warehouse_id' => $this->hq->id, 'blind' => false])->assertOk()->json('id');
    $line = $this->postJson("/office-api/counts/{$id}/record", ['items' => [['product_uom_id' => $this->pc->id, 'qty' => '39']]])->assertOk()->json('lines.0.id');
    $teller = withMfa(staff($this->owner, 'esi', 2, 'teller', ScopeType::Branch, $this->branches['HQ']->id));
    $this->actingAs($teller, 'web');
    $this->postJson("/office-api/counts/{$id}/explain", ['line_id' => $line, 'reason' => 'damaged'])->assertForbidden();
});
