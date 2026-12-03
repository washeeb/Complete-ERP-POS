<?php

use App\Domain\Access\SupportAccount;
use App\Models\AuditEvent;
use App\Support\Settings;

/*
 * The classic panel checked on every request that the account may still use the back office; the new one checked only at
 * sign-in. Found 2026-12-03: after the company switched the SyncLytics support account off, or an account was switched
 * off, a session already open kept working in the new back office. Now it is signed out on its next request.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner);
});

it('signs out an open support session once the company switches the support account off', function () {
    [$support] = app(SupportAccount::class)->ensure($this->tenant, 'support@synclytics.test', 'SyncLytics Support', 'a-long-support-password');
    $this->actingAs(withMfa($support), 'web');
    $this->getJson('/office-api/me')->assertOk();
    app(Settings::class)->set(actorFor($this->owner), 'security.support_account', false);

    $this->getJson('/office-api/users')->assertUnauthorized()->assertJsonPath('error', 'signed_out');
    $this->assertGuest('web');
    expect(AuditEvent::where('action', 'auth.signed_out_no_access')->where('subject_id', $support->id)->exists())->toBeTrue();
});

it('sends a switched-off account from the page to sign in, and keeps everyone else in', function () {
    $clerk = withMfa(staff($this->owner, 'ama', 2));
    $this->actingAs($clerk, 'web')->get('/office/sales')->assertStatus(is_file(public_path('office/index.html')) ? 200 : 404); // 404 without a built back office (CI)
    $clerk->forceFill(['is_active' => false])->save();

    $this->get('/office/sales')->assertRedirect(route('office.sign-in-page'));
    $this->assertGuest('web');
    $this->actingAs(withMfa($this->owner), 'web')->getJson('/office-api/me')->assertOk(); // the owner, still allowed
});
