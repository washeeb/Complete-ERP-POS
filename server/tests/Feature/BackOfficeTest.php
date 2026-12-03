<?php

use App\Filament\Pages\LicensePage;
use App\Filament\Pages\SetupWizard;
use App\Models\Branch;
use Filament\Facades\Filament;
use Livewire\Livewire;

// The classic panel's sign-in gates and setup wizard: they go with part 5 of the classic removal. The rest of this file's
// checks moved to the new back office's tests (OfficeUsersTest, OfficeDevicesTest, OfficeSettingsTest, OfficeCompanyTest).

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('sends an L3+ person without an authenticator to two-factor setup', function () {
    // Owner of a new company: dashboard → wizard → wizard demands two-factor first.
    $this->actingAs($this->owner)->get('/admin')->assertRedirect(SetupWizard::getUrl());
    $this->get(SetupWizard::getUrl())->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());

    setUpBranches($this->owner);
    $this->get(LicensePage::getUrl())->assertRedirect(Filament::getSetUpRequiredMultiFactorAuthenticationUrl());
});

it('does not force two-factor below the configured level', function () {
    setUpBranches($this->owner);
    $clerk = staff($this->owner, 'clerk', 2);

    $this->actingAs($clerk)->get('/admin')->assertRedirect('/office/'); // the classic home opens the new back office's
});

it('sends the owner to the setup wizard until the company is set up', function () {
    $owner = withMfa($this->owner);

    $this->actingAs($owner)->get('/admin')->assertRedirect(SetupWizard::getUrl());
    $this->actingAs($owner)->get(SetupWizard::getUrl())->assertOk()->assertSee('Branches');
});

it('completes setup from the wizard screen', function () {
    $this->actingAs(withMfa($this->owner));

    Livewire::test(SetupWizard::class)
        ->assertSet('data.branches', fn ($b) => count($b) === 4)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect($this->tenant->fresh()->isSetUp())->toBeTrue()
        ->and(Branch::count())->toBe(4);
    $this->get('/admin')->assertRedirect('/office/');
});
