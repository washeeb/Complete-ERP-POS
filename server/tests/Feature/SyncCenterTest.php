<?php

use App\Domain\Sync\ReviewQueue;
use App\Models\SyncPeer;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->actingAs(withMfa($this->owner));
});

it('registers a branch server, keeping its secret encrypted', function () {
    $this->postJson('/office-api/system/sync/branch', ['node_id' => 'b01', 'name' => 'Branch A server'])->assertOk();

    $peer = SyncPeer::first();
    expect($peer->node_id)->toBe('B01')->and($peer->role)->toBe('branch')
        ->and(strlen($peer->secret))->toBe(48)
        ->and(DB::table('sync_peers')->value('secret'))->not->toBe($peer->secret) // encrypted at rest
        ->and($peer->groups)->toHaveKeys(['sales', 'stock', 'reviews']);
});

it('limits the review queue to the branches a manager covers', function () {
    $mgr = withMfa(staff($this->owner, 'bm', 4, 'branch_manager', ScopeType::Branch, $this->branches['BA']->id));
    DB::transaction(function () {
        app(ReviewQueue::class)->add(actorFor($this->owner), 'clock_skew', 'sale', null, 'Branch A item', [], $this->branches['BA']->id);
        app(ReviewQueue::class)->add(actorFor($this->owner), 'clock_skew', 'sale', null, 'HQ item', [], $this->branches['HQ']->id);
    });

    expect($this->actingAs($mgr)->getJson('/office-api/review-queue')->assertOk()->getContent())->toContain('Branch A item')->not->toContain('HQ item');
});

it('keeps the Sync Center away from people without sync rights', function () {
    $mgr = withMfa(staff($this->owner, 'gm', 5, 'general_manager'));

    $this->actingAs($mgr)->getJson('/office-api/system/sync')->assertForbidden();
});
