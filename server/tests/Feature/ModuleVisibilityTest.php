<?php

use App\Domain\Devices\DeviceService;
use App\Domain\Support\DomainException;
use App\Models\Device;
use App\Models\Role;
use App\Models\Till;
use App\Security\RoleCatalog;
use App\Support\Settings;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    // A pharmacy and a grocery shop: no restaurant, services or fashion anywhere.
    $this->b = setUpBranches($this->owner, [
        ['code' => 'PH', 'name' => 'Pharmacy', 'is_hq' => true, 'tills' => 2, 'modules' => ['pharmacy']],
        ['code' => 'RT', 'name' => 'Retail', 'is_hq' => false, 'tills' => 2, 'modules' => ['grocery']],
    ]);
    $this->actingAs(withMfa($this->owner), 'web');
});

it('offers only the device kinds the branch can use, never the unbuilt kiosk', function () {
    expect(array_keys(Device::kindsFor($this->b['PH']->id)))->toBe(['pos', 'handheld']);
    expect(fn () => app(DeviceService::class)->register(actorFor($this->owner), ['branch_id' => $this->b['PH']->id, 'name' => 'Kitchen', 'kind' => 'kds']))
        ->toThrow(DomainException::class, 'Restaurant module');
    expect(fn () => app(DeviceService::class)->register(actorFor($this->owner), ['branch_id' => $this->b['PH']->id, 'name' => 'Kiosk', 'kind' => 'kiosk']))
        ->toThrow(DomainException::class);

    [$till] = app(DeviceService::class)->register(actorFor($this->owner), ['branch_id' => $this->b['PH']->id,
        'till_id' => Till::where('branch_id', $this->b['PH']->id)->value('id'), 'name' => 'Counter', 'kind' => 'pos']);
    expect($till->kind)->toBe('pos');
});

it('leaves out roles, settings and messages of industries not switched on', function () {
    $hidden = RoleCatalog::hiddenKeys();
    expect($hidden)->toContain('waiter', 'kitchen_staff', 'tailor', 'service_staff')->not->toContain('pharmacist');
    $roles = json_encode($this->getJson('/office-api/roles')->assertOk()->json());
    expect($roles)->toContain(Role::where('key', 'pharmacist')->value('id'))->not->toContain(Role::where('key', 'waiter')->value('id'));
    // Settings: no Restaurant section, and saving leaves its values alone.
    app(Settings::class)->set(actorFor($this->owner), 'restaurant.tips_enabled', true);
    $settings = json_encode($this->getJson('/office-api/settings')->assertOk()->json());
    expect($settings)->not->toContain('Service-charge product')->toContain('Pharmacy');
    $this->postJson('/office-api/settings', ['values' => ['restaurant.tips_enabled' => false]])->assertOk();
    expect(app(Settings::class)->get('restaurant.tips_enabled', $this->tenant->id))->toBeTrue();
    $templates = json_encode($this->getJson('/office-api/message-templates')->assertOk()->json());
    expect($templates)->toContain('"receipt"')->not->toContain('reservation')->not->toContain('appointment');
});
