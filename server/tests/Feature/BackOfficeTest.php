<?php

// The two-factor rule by level, and the classic back office's addresses (classic removal part 5). The setup wizard and
// the two-factor set-up page have their own tests (OfficeLastPagesTest, OfficeSignInTest).

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
});

it('sends an L3+ person without an authenticator to two-factor setup', function () {
    setUpBranches($this->owner);
    $this->actingAs($this->owner)->get('/office/sales')->assertRedirect('/office/two-factor-setup');
    $this->getJson('/office-api/me')->assertForbidden()->assertJsonPath('url', '/office/two-factor-setup');
});

it('does not force two-factor below the configured level', function () {
    setUpBranches($this->owner);
    $clerk = staff($this->owner, 'clerk', 2);

    $this->actingAs($clerk)->getJson('/office-api/me')->assertOk();
    $this->get('/admin')->assertRedirect(rtrim(url('/'), '/').'/office/'); // the classic home opens the new back office's
});

it('sends the owner to the setup wizard until the company is set up', function () {
    $this->actingAs(withMfa($this->owner));
    expect($this->getJson('/office-api/me')->assertOk()->json('setup'))->toBe('/office/setup-wizard');
    $this->get('/admin/setup-wizard')->assertRedirect(url('/office/setup-wizard'));
});
