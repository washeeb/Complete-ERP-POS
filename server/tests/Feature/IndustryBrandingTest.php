<?php

use App\Domain\Branding\Branding;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Http\Controllers\PrintController;
use App\Models\Branch;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\Till;
use App\Security\ScopeType;
use Illuminate\Http\UploadedFile;

/**
 * Each industry's own brand (owner 2026-11-28): trading name, colour, menu colour, receipt logo and images, each
 * falling back to the company's; the legal name stays on documents.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->o = actorFor($this->owner);
    $this->branding = app(Branding::class);
    $ba = $this->branches['BA'];
    $this->grocery = $ba->industry_id ? Industry::find($ba->industry_id) : tap(Industry::create(['code' => 'GROC', 'name' => 'Grocery', 'is_active' => true]),
        fn ($i) => Branch::whereKey($ba->id)->update(['industry_id' => $i->id]));
    $this->tmp = tempnam(sys_get_temp_dir(), 'ibrand');
    // Without a trading name, a chosen industry shows the legal entity it trades as (owner 2026-10-22 and 2026-11-29).
    $this->entity = LegalEntity::find($this->grocery->fresh()->legal_entity_id)?->name ?? $this->tenant->name;
});

function industryPng(string $path): string
{
    $img = imagecreatetruecolor(600, 200);
    imagefill($img, 0, 0, imagecolorallocate($img, 20, 120, 110));
    imagepng($img, $path);
    imagedestroy($img);

    return $path;
}

it('gives an industry its own name, colour and logo, and falls back to the company for what it has not set', function () {
    $this->branding->saveSettings($this->o, '#B5471B', true);
    $company = Branding::forTenant($this->tenant->fresh());
    expect($company['company'])->toBe($this->tenant->name)->and($company['trading_name'])->toBeNull()->and($company['color'])->toBe('#B5471B');

    // Nothing set for the industry: it shows the company's brand.
    expect(Branding::forTenant($this->tenant->fresh(), $this->grocery->id))->toMatchArray(['company' => $this->entity, 'color' => '#B5471B', 'industry_id' => $this->grocery->id]);

    $this->branding->saveIndustry($this->o, $this->grocery, '  OheneBa Mart ', '#0f766e', null, null);
    $this->branding->upload($this->o, 'logo', industryPng($this->tmp.'.png'), $this->grocery->id);
    $b = Branding::forTenant($this->tenant->fresh(), $this->grocery->id);
    expect($b)->toMatchArray(['company' => 'OheneBa Mart', 'legal_name' => $this->entity, 'trading_name' => 'OheneBa Mart', 'color' => '#0F766E', 'receipt_logo' => true])
        ->and($b['logo_url'])->toContain("&i={$this->grocery->id}");
    // The company still has no logo of its own; the industry's is served by its own address only.
    expect(Branding::forTenant($this->tenant->fresh())['logo_url'])->toBeNull();
    $this->get("/brand/{$this->tenant->slug}/logo?i={$this->grocery->id}")->assertOk()->assertHeader('Content-Type', 'image/png');
    $this->get("/brand/{$this->tenant->slug}/logo")->assertNotFound();
    expect(Branding::logoDataUri($this->tenant->id, industryId: $this->grocery->id))->toStartWith('data:image/png')
        ->and(Branding::logoDataUri($this->tenant->id))->toBeNull();

    // Documents and messages of the industry's branch: the trading name, the legal name kept beneath it.
    expect(PrintController::companyOf($this->tenant->id, $this->branches['BA']->id))->toMatchArray(['trading_name' => 'OheneBa Mart', 'industry_id' => $this->grocery->id])
        ->and(PrintController::companyOf($this->tenant->id, $this->branches['HQ']->id)['trading_name'])->toBeNull()
        ->and(Branding::nameForBranch($this->tenant, $this->branches['BA']->id))->toBe('OheneBa Mart')
        ->and(Branding::nameForBranch($this->tenant, $this->branches['HQ']->id))->toBe($this->tenant->name);

    // Receipts can skip the logo for this industry only; removing its logo falls back to the company's (none here).
    $this->branding->saveIndustry($this->o, $this->grocery, 'OheneBa Mart', '#0F766E', '#12302C', false);
    expect(Branding::forTenant($this->tenant->fresh(), $this->grocery->id))->toMatchArray(['receipt_logo' => false, 'menu_color' => '#12302C']);
    $this->branding->remove($this->o, 'logo', $this->grocery->id);
    expect(Branding::forTenant($this->tenant->fresh(), $this->grocery->id)['logo_url'])->toBeNull();

    expect(fn () => $this->branding->saveIndustry($this->o, $this->grocery, 'X', 'teal', null, null))->toThrow(DomainException::class, '#RRGGBB');
    $teller = staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, Till::where('branch_id', $this->branches['BA']->id)->first()->id);
    expect(fn () => $this->branding->saveIndustry(actorFor($teller), $this->grocery, 'X', null, null, null))->toThrow(AccessDenied::class);
});

it('serves the Branding page per industry: its own fields and images, the company\'s untouched', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    $this->postJson('/office-api/branding', ['industry' => $this->grocery->id, 'trading_name' => 'OheneBa Mart', 'color' => '#0F766E', 'receipt_logo' => null])
        ->assertOk()->assertJsonPath('branding.trading_name', 'OheneBa Mart')->assertJsonPath('branding.shown_color', '#0F766E')->assertJsonPath('branding.receipt_logo', null);
    $this->getJson("/office-api/branding?industry={$this->grocery->id}")->assertOk()->assertJsonPath('company', 'OheneBa Mart')->assertJsonPath('legal_name', $this->entity);
    $this->getJson('/office-api/branding')->assertOk()->assertJsonPath('company', $this->tenant->name)->assertJsonPath('trading_name', '');
    $this->post("/office-api/branding/logo?industry={$this->grocery->id}", ['file' => new UploadedFile(industryPng($this->tmp.'.png'), 'logo.png', 'image/png', null, true),
        'industry' => $this->grocery->id])->assertOk();
    expect($this->getJson("/office-api/branding?industry={$this->grocery->id}")->json('assets.0.url'))->toContain("&i={$this->grocery->id}")
        ->and($this->getJson('/office-api/branding')->json('assets.0.url'))->toBeNull();
});
