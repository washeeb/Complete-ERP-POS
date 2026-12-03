<?php

use App\Domain\Branding\Branding;
use App\Domain\Branding\Letterhead;
use App\Domain\Inventory\StockCountService;
use App\Models\Branch;
use App\Models\Industry;
use App\Models\LegalEntity;
use App\Models\Till;
use App\Models\Warehouse;
use App\Support\BranchContext;
use App\Support\Exports\Exporter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Reports carry the brand of what they are about (owner 2026-12-03: a pharmacy's shift report showed the group's name):
 * one branch → its trading name, branch, address and TIN on top; everything → the company; the legal name and TIN in
 * small print at the foot.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->o = actorFor($this->owner);
    $this->ba = Branch::find($this->branches['BA']->id);
    $this->industry = $this->ba->industry_id ? Industry::find($this->ba->industry_id)
        : tap(Industry::create(['code' => 'PHARM', 'name' => 'Pharmacy', 'is_active' => true]), fn ($i) => $this->ba->forceFill(['industry_id' => $i->id])->save());
    $this->entity = LegalEntity::create(['name' => 'OheneBa Pharmacy Ltd', 'tin' => 'C0099887766', 'is_active' => true]);
    $this->industry->forceFill(['legal_entity_id' => $this->entity->id])->save();
    $this->ba->forceFill(['legal_entity_id' => $this->entity->id, 'address' => 'Kasoa Main Road', 'phone' => '0302 000 111'])->save();
    app(Branding::class)->saveIndustry($this->o, $this->ba, 'OheneBa Pharmacy Kasoa', null, null, null);
});

it('heads a report about one branch with its brand, and puts the legal name at the foot', function () {
    $h = Letterhead::for($this->tenant->id, $this->ba->id);
    expect($h)->toMatchArray(['name' => 'OheneBa Pharmacy Kasoa', 'address' => 'Kasoa Main Road', 'phone' => '0302 000 111', 'tin' => 'C0099887766',
        'legal' => 'OheneBa Pharmacy Ltd', 'legal_tin' => 'C0099887766', 'branch_id' => $this->ba->id])
        ->and($h['branch'])->toContain($this->ba->name);

    [$html] = app(Exporter::class)->pdfHtml($this->o, 'Shift report', [['title' => 'Sales', 'headings' => ['A'], 'rows' => [['1']]]], branchId: $this->ba->id);
    $html = plain($html);
    expect($html)->toContain('OheneBa Pharmacy Kasoa')->toContain('Kasoa Main Road')->toContain('TIN C0099887766')->toContain('OheneBa Pharmacy Ltd')
        ->toContain('OheneBa Pharmacy Ltd · TIN C0099887766 · Ref')->not->toContain('<div class="company">'.e($this->tenant->name).'</div>');
});

it('heads a report covering every branch with the company', function () {
    $h = Letterhead::for($this->tenant->id);
    expect($h['name'])->toBe($this->tenant->name)->and($h['branch'])->toBeNull();
    [$html] = app(Exporter::class)->pdfHtml($this->o, 'Sales by branch', [['title' => 'Sales', 'headings' => ['A'], 'rows' => [['1']]]]);
    $html = plain($html);
    expect($html)->toContain(e($this->tenant->name))->not->toContain('OheneBa Pharmacy Kasoa');
});

it('takes the branch from the report\'s branch filter, else the branch chosen at the top, else the industry', function () {
    $this->app->instance('request', Request::create('/office-api/reports/export?branch='.$this->ba->id));
    expect(Letterhead::current($this->tenant->id)['name'])->toBe('OheneBa Pharmacy Kasoa');

    $this->app->instance('request', Request::create('/office-api/reports/export?industry='.$this->industry->id));
    expect(Letterhead::current($this->tenant->id)['name'])->toBe(Branding::forTenant($this->tenant->fresh(), $this->industry->id)['company']);

    $this->app->instance('request', Request::create('/office-api/reports/export'));
    $this->actingAs(withMfa($this->owner), 'web');
    BranchContext::set($this->ba->id);
    expect(Letterhead::current($this->tenant->id)['name'])->toBe('OheneBa Pharmacy Kasoa');
    BranchContext::set(null);
    expect(Letterhead::current($this->tenant->id)['name'])->toBe($this->tenant->name);
});

it('prints a document of one branch (here a count sheet) under that branch\'s letterhead, whatever is chosen at the top', function () {
    $wh = Warehouse::find(Till::where('branch_id', $this->ba->id)->value('warehouse_id'));
    $count = app(StockCountService::class)->start($this->o, $wh);
    $this->actingAs(withMfa($this->owner), 'web');
    BranchContext::set(null); // all branches chosen at the top
    $this->get("/office-api/counts/{$count->id}/sheet?format=pdf")->assertOk()->streamedContent();
    $logged = DB::table('audit_events')->where('action', 'data.exported')->orderByDesc('seq')->value('changes');
    expect(json_decode($logged, true)['letterhead'][1] ?? null)->toBe('OheneBa Pharmacy Kasoa');
});

/** Without the licence watermark's invisible marks, to read the printed text. */
function plain(string $html): string
{
    return preg_replace('/[\x{200B}-\x{200D}\x{2060}]/u', '', $html);
}
