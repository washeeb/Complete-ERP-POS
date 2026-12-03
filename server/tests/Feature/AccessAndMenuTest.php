<?php

use App\Domain\Access\AccessService;
use App\Domain\Devices\DeviceService;
use App\Models\AuditEvent;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\Till;
use App\Security\ScopeType;
use App\Support\Look;
use App\Support\Ui\PanelBrand;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
});

it('lets the new back office ask for access when a page is refused (part 46)', function () {
    $clerk = withMfa(staff($this->owner, 'clerk', 2));
    $this->actingAs($clerk, 'web');
    $this->getJson('/office-api/users')->assertForbidden(); // the page's data: the notice offers Ask for access
    $this->postJson(route('access.request'), ['path' => '/office/users', 'note' => 'For the new staff'])->assertOk()->assertJson(['told' => 1]);
    $n = $this->owner->notifications()->sole();
    expect($n->data['title'])->toBe('Clerk asks for access')->and($n->data['body'])->toContain('/office/users')->toContain('For the new staff')
        ->and(AuditEvent::where('action', 'access.requested')->exists())->toBeTrue();
});

it('shows the company of the industry, not the group, on the till and in the back office', function () {
    $entity = LegalEntity::primary();
    $entity->forceFill(['name' => 'Asante Pharmacy Ltd'])->save();
    enableModule($this->owner, $this->branches['HQ'], 'pharmacy');
    $industry = Industry::where('module_key', 'pharmacy')->firstOrFail();
    $industry->forceFill(['legal_entity_id' => $entity->id])->save();
    $this->branches['HQ']->forceFill(['industry_id' => $industry->id, 'legal_entity_id' => null])->save();

    $till = Till::where('branch_id', $this->branches['HQ']->id)->first();
    [, $code] = app(DeviceService::class)->register(actorFor($this->owner), ['branch_id' => $this->branches['HQ']->id, 'till_id' => $till->id, 'name' => 'Till', 'kind' => 'pos']);
    $deviceToken = $this->postJson('/api/v1/devices/enroll', ['code' => $code, 'public_key' => str_repeat('k', 64)])->assertCreated()->json('token');
    $cashier = staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, $till->id);
    app(AccessService::class)->setPin(actorFor($this->owner), $cashier, '4826');
    $token = $this->withToken($deviceToken)->postJson('/api/v1/pos/login', ['username' => 'esi', 'pin' => '4826'])->json('token');
    app('auth')->forgetGuards();
    $this->withToken($token)->getJson('/api/v1/pos/bootstrap')->assertOk()
        ->assertJsonPath('company.name', 'Asante Pharmacy Ltd')->assertJsonPath('company.group_name', $this->tenant->name);

    $pharmacist = staff($this->owner, 'ama', 4, 'branch_manager', ScopeType::Branch, $this->branches['HQ']->id);
    $this->actingAs($pharmacist, 'web');
    expect(PanelBrand::industryCompany($pharmacist))->toBe('Asante Pharmacy Ltd') // works in the pharmacy only
        ->and(PanelBrand::industryCompany($this->owner))->toBeNull(); // sees every industry: the group name stays
});

it('shows New and Edit buttons only to people allowed to use them', function () {
    $keeper = withMfa(staff($this->owner, 'yaw', 2, 'storekeeper', ScopeType::Branch, $this->branches['HQ']->id));
    $this->actingAs($keeper, 'web');
    expect(json_encode(Look::quickCreate()))->not->toContain('customer-orders');
    $this->getJson('/office-api/customer-orders/form')->assertForbidden();
});

it('still shows the New button to people who may create', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    expect(json_encode(Look::quickCreate(), JSON_UNESCAPED_SLASHES))->toContain('customer-orders');
    $this->getJson('/office-api/customer-orders/form')->assertOk();
});
