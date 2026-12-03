<?php

use App\Domain\Reports\OwnerToday;
use App\Security\ScopeType;

/** The owner's phone view (owner request 2026-10-24). */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
});

it('shows the business today on one screen for the owner, and not for a cashier', function () {
    $d = app(OwnerToday::class)->build($this->tenant->fresh(), null);
    expect($d['branches'])->toHaveCount(count($this->branches))->and($d['payments'])->toHaveKeys(['Cash', 'Mobile money', 'Card'])
        ->and($d['branches'][0]['closed'])->toBeNull();
    $this->actingAs(withMfa($this->owner), 'web');
    expect($this->getJson('/office-api/today')->assertOk()->json())->toMatchArray(['yesterday' => false])->toHaveKey('branches')
        ->and($this->getJson('/office-api/today?yesterday=1')->assertOk()->json('yesterday'))->toBeTrue();
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs(withMfa(staff($this->owner, 'efua', 2, 'teller', ScopeType::Branch, $this->branches['HQ']->id)), 'web');
    $this->getJson('/office-api/today')->assertForbidden();
});
