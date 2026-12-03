<?php

use App\Domain\Catalog\CatalogService;
use App\Models\Industry;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Models\Uom;

// Every product picker in the new back office follows the industry in view, as the classic product picker did (owner
// 2026-11-09: every industry independent). A person looking at Grocery never picks a Pharmacy product; shared products
// (no industry) are offered everywhere.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner, [
        ['code' => 'HQ', 'name' => 'Head Office', 'is_hq' => true, 'tills' => 1, 'modules' => []],
        ['code' => 'P1', 'name' => 'Pharmacy Osu', 'is_hq' => false, 'tills' => 1, 'modules' => ['pharmacy']],
        ['code' => 'G1', 'name' => 'Grocery Spintex', 'is_hq' => false, 'tills' => 1, 'modules' => ['grocery']],
    ]);
    $this->owner = withMfa($this->owner);
    $make = fn (string $name, ?string $industry) => app(CatalogService::class)->saveProduct(actorFor($this->owner), new Product, [
        'name' => $name, 'industry_id' => $industry, 'base_uom_id' => Uom::where('code', 'PC')->value('id'),
        'tax_group_id' => TaxGroup::where('code', 'STD')->value('id'), 'track_stock' => true, 'is_active' => true]);
    $grocery = Industry::where('module_key', 'grocery')->value('id');
    $pharmacy = Industry::where('module_key', 'pharmacy')->value('id');
    $this->rice = $make('Zeta rice', $grocery);
    $this->pill = $make('Zeta pill', $pharmacy);
    Product::whereKey([$this->rice->id, $this->pill->id])->update(['track_batches' => true]);
    $this->actingAs($this->owner, 'web');
    $this->postJson('/office-api/scope', ['industry' => $grocery, 'branch' => ''])->assertOk();
});

it('offers only the products of the industry in view', function (string $url) {
    expect($this->getJson($url)->assertOk()->getContent())->toContain('ZETA RICE')->not->toContain('ZETA PILL');
})->with([
    'batches' => ['/office-api/batches/products?q=zeta'],
    'cost runs' => ['/office-api/cost-runs/products?q=zeta'],
    'price list export' => ['/office-api/price-list/products?q=zeta'],
    'pricing rules' => ['/office-api/pricing-rules/products?q=zeta'],
    'promotions' => ['/office-api/promotions/products?q=zeta'],
    'reorder levels' => ['/office-api/reorder-rules/products?q=zeta'],
    'recipe ingredients' => ['/office-api/products/ingredients?q=zeta'],
]);
