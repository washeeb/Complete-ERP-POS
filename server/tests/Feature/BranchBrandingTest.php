<?php

use App\Domain\Access\AccessService;
use App\Domain\Branding\Branding;
use App\Domain\Devices\DeviceService;
use App\Http\Controllers\PrintController;
use App\Models\Branch;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\Till;
use App\Security\ScopeType;
use App\Support\BranchContext;
use App\Support\IndustryContext;
use Illuminate\Http\UploadedFile;

/**
 * Each branch's own brand (owner 2026-11-29): name, colours, receipt logo and images over its industry's and the
 * company's; the back office shows the chosen branch's brand and name; without a trading name, the legal entity's.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->o = actorFor($this->owner);
    $this->branding = app(Branding::class);
    $this->ba = Branch::find($this->branches['BA']->id);
    $this->industry = $this->ba->industry_id ? Industry::find($this->ba->industry_id)
        : tap(Industry::create(['code' => 'GROC', 'name' => 'Grocery', 'is_active' => true]), fn ($i) => $this->ba->forceFill(['industry_id' => $i->id])->save());
    $this->tmp = tempnam(sys_get_temp_dir(), 'bbrand');
});

function branchPng(string $path): string
{
    $img = imagecreatetruecolor(500, 160);
    imagefill($img, 0, 0, imagecolorallocate($img, 120, 40, 90));
    imagepng($img, $path);
    imagedestroy($img);

    return $path;
}

it('lets a branch have its own name, colour and logo, and takes the rest from its industry, then the company', function () {
    $this->branding->saveSettings($this->o, '#B5471B', true);
    $this->branding->saveIndustry($this->o, $this->industry, 'Adom Mart', '#0F766E', '#12302C', null);
    $this->branding->saveIndustry($this->o, $this->ba, 'Adom Mart Kasoa', '#7A1F5C', null, false);
    $this->branding->upload($this->o, 'logo', branchPng($this->tmp.'.png'), null, $this->ba->id);

    $b = Branding::forTenant($this->tenant->fresh(), null, $this->ba->id);
    expect($b)->toMatchArray(['company' => 'Adom Mart Kasoa', 'trading_name' => 'Adom Mart Kasoa', 'color' => '#7A1F5C', 'menu_color' => '#12302C', // the menu colour from the industry
        'receipt_logo' => false, 'branch_id' => $this->ba->id, 'industry_id' => $this->industry->id])
        ->and($b['logo_url'])->toContain("&b={$this->ba->id}");
    // The industry and the company keep theirs; the branch's logo is served at its own address only.
    expect(Branding::forTenant($this->tenant->fresh(), $this->industry->id))->toMatchArray(['company' => 'Adom Mart', 'color' => '#0F766E'])
        ->and(Branding::forTenant($this->tenant->fresh(), $this->industry->id)['logo_url'])->toBeNull();
    $this->get("/brand/{$this->tenant->slug}/logo?b={$this->ba->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get("/brand/{$this->tenant->slug}/logo?i={$this->industry->id}")->assertNotFound();
    expect(Branding::logoDataUri($this->tenant->id, branchId: $this->ba->id))->toStartWith('data:image/png')
        ->and(Branding::logoDataUri($this->tenant->id, industryId: $this->industry->id))->toBeNull();

    // Documents and messages of the branch use its name; the legal name stays with them.
    expect(PrintController::companyOf($this->tenant->id, $this->ba->id))->toMatchArray(['trading_name' => 'Adom Mart Kasoa', 'branch_id' => $this->ba->id])
        ->and(Branding::nameForBranch($this->tenant, $this->ba->id))->toBe('Adom Mart Kasoa');

    // A branch that sets nothing: its industry's name and colour.
    $this->branding->saveIndustry($this->o, $this->ba, null, null, null, null);
    $this->branding->remove($this->o, 'logo', null, $this->ba->id);
    expect(Branding::forTenant($this->tenant->fresh(), null, $this->ba->id))->toMatchArray(['company' => 'Adom Mart', 'color' => '#0F766E', 'logo_url' => null, 'receipt_logo' => false]);
});

it('shows the legal entity a branch or industry trades as when no trading name is set; the group name for all industries', function () {
    $entity = LegalEntity::create(['name' => 'OheneBa Pharmacy Ltd', 'tin' => 'C0099887766', 'is_active' => true]);
    $this->industry->forceFill(['legal_entity_id' => $entity->id, 'trading_name' => null])->save();
    $this->ba->forceFill(['legal_entity_id' => $entity->id])->save();

    expect(Branding::forTenant($this->tenant->fresh(), $this->industry->id))->toMatchArray(['company' => 'OheneBa Pharmacy Ltd', 'legal_name' => 'OheneBa Pharmacy Ltd', 'trading_name' => null])
        ->and(Branding::forTenant($this->tenant->fresh(), null, $this->ba->id)['company'])->toBe('OheneBa Pharmacy Ltd')
        ->and(Branding::forTenant($this->tenant->fresh())['company'])->toBe($this->tenant->name);

    // The back office: the branch chosen at the top gives the name beside the logo.
    $this->actingAs(withMfa($this->owner), 'web');
    $this->postJson('/office-api/scope', ['industry' => $this->industry->id, 'branch' => $this->ba->id])->assertOk();
    expect(BranchContext::selected())->toBe($this->ba->id)->and(IndustryContext::selected())->toBe($this->industry->id);
    $this->getJson('/office-api/me')->assertOk()->assertJsonPath('company.name', 'OheneBa Pharmacy Ltd');
    $this->postJson('/office-api/scope', ['industry' => '', 'branch' => ''])->assertOk();
    $this->getJson('/office-api/me')->assertOk()->assertJsonPath('company.name', $this->tenant->name);
});

it('serves the Branding page for a branch: its own fields, and the industry it falls back to', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    $this->postJson('/office-api/branding', ['branch' => $this->ba->id, 'trading_name' => 'Adom Mart Kasoa', 'color' => '#7A1F5C', 'receipt_logo' => null])->assertOk()
        ->assertJsonPath('branding.branch', $this->ba->id)->assertJsonPath('branding.trading_name', 'Adom Mart Kasoa')->assertJsonPath('branding.above', 'its industry');
    expect($this->getJson('/office-api/branding')->assertOk()->json('branches'))->toHaveCount(Branch::where('is_active', true)->count());
    $this->post("/office-api/branding/logo?branch={$this->ba->id}", ['file' => new UploadedFile(branchPng($this->tmp.'.png'), 'logo.png', 'image/png', null, true)])->assertOk();
    expect($this->getJson("/office-api/branding?branch={$this->ba->id}")->json('assets.0.url'))->toContain("&b={$this->ba->id}")
        ->and($this->getJson("/office-api/branding?industry={$this->industry->id}")->json('assets.0.url'))->toBeNull();
});

it('starts a till with its branch\'s brand: trading name, colour, receipt logo (owner 2026-11-29)', function () {
    $this->branding->saveSettings($this->o, '#B5471B', true);
    $this->branding->saveIndustry($this->o, $this->industry, 'Adom Mart', '#0F766E', null, null);
    $this->branding->saveIndustry($this->o, $this->ba, 'Adom Mart Kasoa', '#7A1F5C', null, false);

    $till = Till::where('branch_id', $this->ba->id)->first();
    [, $code] = app(DeviceService::class)->register($this->o, ['branch_id' => $this->ba->id, 'till_id' => $till->id, 'name' => 'Kasoa till', 'kind' => 'pos']);
    $deviceToken = $this->postJson('/api/v1/devices/enroll', ['code' => $code, 'public_key' => str_repeat('k', 64)])->assertCreated()->json('token');
    $cashier = staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, $till->id);
    app(AccessService::class)->setPin($this->o, $cashier, '4826');
    $token = $this->withToken($deviceToken)->postJson('/api/v1/pos/login', ['username' => 'esi', 'pin' => '4826'])->assertOk()->json('token');
    app('auth')->forgetGuards();

    $brand = $this->withToken($token)->getJson('/api/v1/pos/bootstrap')->assertOk()->json('brand');
    expect($brand)->toMatchArray(['trading_name' => 'Adom Mart Kasoa', 'color' => '#7A1F5C', 'receipt_logo' => false])
        ->and($brand['icon_url'])->toContain("&b={$this->ba->id}"); // the branch's own monogram

    // The branch clears its own: the till starts with its industry's.
    $this->branding->saveIndustry($this->o, $this->ba->fresh(), null, null, null, null);
    expect($this->withToken($token)->getJson('/api/v1/pos/bootstrap')->assertOk()->json('brand'))->toMatchArray(['trading_name' => 'Adom Mart', 'color' => '#0F766E']);
});
