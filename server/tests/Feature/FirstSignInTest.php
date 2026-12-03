<?php

use App\Domain\Licensing\LicenseManager;
use App\Domain\Org\TenantInstaller;
use App\Models\AuditEvent;

// A real first installation: the company exists, but it is neither activated nor set up. The licence comes first, then
// the setup wizard; the two must never send each other's page back and forth (it looped on a test PC).
it('sends a brand-new installation to the licence page first, and to the setup wizard once activated', function () {
    [, $owner] = app(TenantInstaller::class)->install('Fresh Ltd', [
        'name' => 'Ama Owner', 'username' => 'ama', 'email' => 'ama@fresh.test', 'password' => 'correct-horse-battery',
    ]);

    // Two-step sign-in comes before everything, so it can be saved while the installation is still read-only.
    expect(app(LicenseManager::class)->status()['read_only'])->toBeTrue();
    $owner->saveAppAuthenticationSecret('JBSWY3DPEHPK3PXP');
    $owner->saveAppAuthenticationRecoveryCodes(['code-1', 'code-2']);
    expect($owner->fresh()->app_authentication_secret)->toBe('JBSWY3DPEHPK3PXP')
        ->and(AuditEvent::withoutGlobalScopes()->where('action', 'auth.mfa_enabled')->exists())->toBeTrue();
    $this->actingAs($owner->fresh());

    expect($this->getJson('/office-api/me')->assertOk()->json('licence'))->toBe('/office/licence');
    $this->get('/office/setup-wizard')->assertRedirect('/office/licence');
    $this->get('/office/licence')->assertStatus(is_file(public_path('office/index.html')) ? 200 : 404); // the page itself

    activateTestLicense();
    LicenseManager::forget();
    $me = $this->getJson('/office-api/me')->assertOk()->json();
    expect($me['licence'])->toBeNull()->and($me['setup'])->toBe('/office/setup-wizard');
    $this->get('/office/setup-wizard')->assertStatus(is_file(public_path('office/index.html')) ? 200 : 404);
});
