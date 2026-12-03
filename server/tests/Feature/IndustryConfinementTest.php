<?php

use App\Domain\Access\AccessService;
use App\Domain\Catalog\CatalogService;
use App\Domain\Catalog\SharedProducts;
use App\Domain\Inventory\InventoryService;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Industry;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Models\TaxGroup;
use App\Models\Uom;
use App\Office\Rules\CompanyWideAccessRules;
use App\Security\ScopeType;
use App\Support\Erp;
use App\Support\IndustryContext;
use App\Support\Settings;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner, [
        ['code' => 'HQ', 'name' => 'Head Office', 'is_hq' => true, 'tills' => 1, 'modules' => []],
        ['code' => 'P1', 'name' => 'Pharmacy Osu', 'is_hq' => false, 'tills' => 1, 'modules' => ['pharmacy']],
        ['code' => 'G1', 'name' => 'Grocery Spintex', 'is_hq' => false, 'tills' => 1, 'modules' => ['grocery']],
    ]);
    $this->pharmacy = Industry::where('module_key', 'pharmacy')->firstOrFail();
    $this->grocery = Industry::where('module_key', 'grocery')->firstOrFail();
    $this->clerk = staff($this->owner, 'stock', 3, 'stock_controller', ScopeType::Branch, $this->b['G1']->id);
});

function bareProduct(array $over = []): array
{
    return $over + ['name' => 'Rice 5kg', 'base_uom_id' => Uom::where('code', 'PC')->value('id'), 'tax_group_id' => TaxGroup::where('code', 'STD')->value('id'), 'track_stock' => true, 'is_active' => true];
}

function productIn(User|App\Models\User $owner, string $name, string $industry): Product
{
    return app(CatalogService::class)->saveProduct(actorFor($owner), new Product, bareProduct(['name' => $name, 'industry_id' => $industry]));
}

it('keeps someone with one industry in it: no picker, and they are always in it', function () {
    $this->actingAs(withMfa($this->clerk), 'web');
    expect(IndustryContext::selected())->toBe($this->grocery->id)
        ->and(Erp::branchIds('catalog.view'))->toBe([$this->b['G1']->id])
        ->and($this->getJson('/office-api/me')->assertOk()->json('scope'))->toBeNull();
});

it('offers All industries to company-wide people and those covering several industries, not to high levels in one', function () {
    $all = fn () => collect($this->getJson('/office-api/me')->assertOk()->json('scope.industries') ?? [])->pluck('id')->contains('');
    $this->actingAs(withMfa($this->owner), 'web');
    expect($all())->toBeTrue();

    $both = staff($this->owner, 'area', 4, 'branch_manager', ScopeType::Industry, $this->pharmacy->id);
    app(AccessService::class)->grant(actorFor($this->owner), $both, Role::where('key', 'branch_manager')->first(), ScopeType::Industry, $this->grocery->id);
    $this->actingAs(withMfa($both->fresh()), 'web');
    expect($all())->toBeTrue();

    $gm = staff($this->owner, 'gm', 5, 'general_manager', ScopeType::Branch, $this->b['G1']->id);
    $this->actingAs(withMfa($gm), 'web');
    expect($all())->toBeFalse();
});

it('never makes a new product shared by leaving the industry empty', function () {
    expect(fn () => app(CatalogService::class)->saveProduct(actorFor($this->owner), new Product, bareProduct()))
        ->toThrow(DomainException::class, 'Choose which industry');

    $mine = app(CatalogService::class)->saveProduct(actorFor($this->clerk), new Product, bareProduct());
    expect($mine->industry_id)->toBe($this->grocery->id)->and($mine->sku)->toStartWith('GROCER-');
});

it('keeps people to their own industry, and sharing to company-wide people', function () {
    $save = fn ($user, $industry) => app(CatalogService::class)->saveProduct(actorFor($user), new Product, bareProduct(['name' => 'Bag '.$industry, 'industry_id' => $industry]));

    expect(fn () => $save($this->clerk, $this->pharmacy->id))->toThrow(DomainException::class, 'your own industry')
        ->and(fn () => $save($this->clerk, IndustryContext::SHARED))->toThrow(DomainException::class, 'company-wide')
        ->and($save($this->owner, IndustryContext::SHARED)->industry_id)->toBeNull();

    app(Settings::class)->set(actorFor($this->owner), 'catalog.shared_products', 'never');
    expect(fn () => $save($this->owner, IndustryContext::SHARED))->toThrow(DomainException::class, 'switched off');
});

it('leaves existing shared products alone when they are edited, and refuses moving another industry\'s product', function () {
    $shared = app(CatalogService::class)->saveProduct(actorFor($this->owner), new Product, bareProduct(['name' => 'Carrier bag', 'industry_id' => IndustryContext::SHARED]));
    $pill = productIn($this->owner, 'Pill', $this->pharmacy->id);

    expect(app(CatalogService::class)->saveProduct(actorFor($this->clerk), $shared, ['name' => 'Carrier bag large'])->industry_id)->toBeNull()
        ->and(fn () => app(CatalogService::class)->moveToIndustry(actorFor($this->clerk), [$pill], $this->grocery->id))->toThrow(DomainException::class, 'your own industry')
        ->and(fn () => app(CatalogService::class)->moveToIndustry(actorFor($this->clerk), [$shared->fresh()], $this->grocery->id))->toThrow(DomainException::class, 'your own industry');
});

it('requires the industry on the product form and offers only the person\'s own', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    $v = $this->getJson('/office-api/products/form')->assertOk()->json('values');
    $this->postJson('/office-api/products', ['values' => ['name' => 'No industry', 'industry_id' => ''] + $v])->assertStatus(422);

    $this->actingAs(withMfa($this->clerk), 'web');
    $f = $this->getJson('/office-api/products/form')->assertOk()->json();
    expect(IndustryContext::choices($this->clerk))->toBe([$this->grocery->id => $this->grocery->name])
        ->and(collect($f['choices']['industries'])->pluck('id')->all())->toBe([$this->grocery->id])
        ->and($f['values']['industry_id'])->toBe($this->grocery->id);
});

it('hides another industry\'s products from lists, pages and pickers', function () {
    $pill = productIn($this->owner, 'Pill', $this->pharmacy->id);
    $rice = productIn($this->owner, 'Rice', $this->grocery->id);
    $this->actingAs(withMfa($this->clerk), 'web');

    expect(collect($this->getJson('/office-api/products')->assertOk()->json('rows'))->pluck('id')->all())->toContain($rice->id)->not->toContain($pill->id);
    $this->getJson("/office-api/products/{$pill->id}")->assertNotFound();
    expect($this->getJson('/office-api/stock/units?q=PILL')->assertOk()->json('results'))->toBe([])
        ->and($this->getJson('/office-api/stock/units?q=RICE')->json('results'))->toHaveCount(1);
});

it('suggests an industry from stock and sales, moves one at a time or all, and never by itself', function () {
    $save = fn ($name) => app(CatalogService::class)->saveProduct(actorFor($this->owner), new Product, bareProduct(['name' => $name, 'industry_id' => IndustryContext::SHARED]));
    $here = $save('Stocked');
    $there = $save('Not anywhere');
    $wh = $this->b['P1']->warehouses()->first();
    app(InventoryService::class)->adjust(actorFor($this->owner), $wh, $here, ProductUom::where('product_id', $here->id)->where('is_base', true)->first(), '5', 'opening', '', 'test', '1.00');

    $service = app(SharedProducts::class);
    $used = $service->whereUsed($this->tenant->id);
    expect(SharedProducts::suggestion($used[$here->id]))->toBe($this->pharmacy->id)
        ->and($used)->not->toHaveKey($there->id)
        ->and($here->fresh()->industry_id)->toBeNull();

    $this->actingAs(withMfa($this->owner), 'web');
    expect(collect($this->getJson('/office-api/shared-products')->assertOk()->json('rows'))->pluck('id')->all())->toContain($here->id, $there->id);
    $this->postJson('/office-api/shared-products/move-suggested', ['ids' => [$here->id, $there->id]])->assertOk();
    expect($here->fresh()->industry_id)->toBe($this->pharmacy->id)->and($there->fresh()->industry_id)->toBeNull();

    $this->postJson('/office-api/shared-products/move-all', ['industry' => $this->grocery->id])->assertOk();
    expect($there->fresh()->industry_id)->toBe($this->grocery->id)->and(Product::whereNull('industry_id')->count())->toBe(0);
});

it('limits company-wide access by role, and the owner can tighten it', function () {
    AccessService::$limitCompanyWide = true;
    $grant = fn (string $role, string $username, int $level) => staff($this->owner, $username, $level, $role);

    expect(fn () => $grant('picker_packer', 'pick', 2))->toThrow(DomainException::class, "can't have company-wide access")
        ->and($grant('accountant', 'acct', 4)->id)->not->toBeNull()
        ->and($grant('auditor', 'audit', 1)->id)->not->toBeNull();

    app(Settings::class)->set(actorFor($this->owner), 'access.company_wide', 'owner');
    expect(fn () => $grant('general_manager', 'gm', 5))->toThrow(DomainException::class, "can't have company-wide access");
});

it('lists people who have company-wide access but should not, and gives them a branch', function () {
    $old = staff($this->owner, 'pick', 2, 'picker_packer');
    $grant = RoleAssignment::where('user_id', $old->id)->firstOrFail();
    expect(CompanyWideAccessRules::getNavigationBadge())->toBe('1');

    $this->actingAs(withMfa($this->owner), 'web');
    expect(collect($this->getJson('/office-api/company-wide-access')->assertOk()->json('rows'))->pluck('id')->all())->toContain($grant->id);
    $this->postJson("/office-api/company-wide-access/{$grant->id}/narrow", ['scope_type' => 'branch', 'scope_id' => $this->b['G1']->id])->assertOk();

    $now = RoleAssignment::where('user_id', $old->id)->active()->get();
    expect($now)->toHaveCount(1)->and($now[0]->scope_type)->toBe(ScopeType::Branch)->and($now[0]->scope_id)->toBe($this->b['G1']->id)
        ->and($now[0]->role_id)->toBe($grant->role_id)->and(CompanyWideAccessRules::getNavigationBadge())->toBeNull();
});

it('asks staff with several branches of one industry nothing, and head office chooses', function () {
    $branch = Branch::where('code', 'HQ')->first();
    $hq = staff($this->owner, 'buyer', 3, 'stock_controller', ScopeType::Branch, $branch->id);
    expect(array_keys(IndustryContext::choices($hq)))->toContain($this->pharmacy->id, $this->grocery->id)->not->toContain(IndustryContext::SHARED);
});

it('shows pharmacy rules only on a branch that runs Pharmacy', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    $titles = fn ($b) => collect($this->getJson("/office-api/branches/{$b->id}")->assertOk()->json('sections'))->pluck('title')->all();
    expect($titles($this->b['P1']))->toContain('Pharmacy rules for this branch')
        ->and($titles($this->b['G1']))->not->toContain('Pharmacy rules for this branch');
});
