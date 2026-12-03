<?php

use App\Domain\Catalog\CatalogService;
use App\Domain\Support\AccessDenied;
use App\Models\Role;
use App\Office\Rules\PriceListRules;
use App\Security\ScopeType;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
});

it('gives a stock controller products and stock, and nothing at the top level', function () {
    $role = Role::where('key', 'stock_controller')->sole();
    expect($role->name)->toBe('Stock Controller')->and($role->security_level)->toBe(3)
        ->and($role->permissions()->pluck('key')->all())->toContain('catalog.manage', 'stock.adjust', 'stock.count')
        ->not->toContain('pricing.manage', 'stock.adjust.approve', 'stock.count.approve', 'pos.access', 'sales.view', 'finance.view');
    // Products belong to the whole company, so the role is given company-wide.
    $this->actingAs(withMfa(staff($this->owner, 'ama', 3, 'stock_controller', ScopeType::Tenant, $this->tenant->id)), 'web');
    foreach (['/office-api/products', '/office-api/products/form', '/office-api/stock', '/office-api/adjustments', '/office-api/adjustments/form'] as $url) {
        expect($this->getJson($url)->status())->toBe(200, $url);
    }
    // Product pages without the Prices section (prices need a manager).
    expect($this->getJson('/office-api/products/form')->json('sections.prices'))->toBeFalse();
    // Prices can be seen (read-only), not changed.
    expect(PriceListRules::canCreate())->toBeFalse();
    foreach (['/office-api/sales', '/office-api/journals', '/office-api/customers', '/office-api/users', '/office-api/settings'] as $url) {
        expect($this->getJson($url)->status())->toBe(403, $url);
    }
});

it('lets a stock controller given one branch keep products up to date, but not change prices (owner 2026-11-03)', function () {
    $kofi = withMfa(staff($this->owner, 'kofi', 3, 'stock_controller', ScopeType::Branch, $this->branches['HQ']->id));
    $this->actingAs($kofi, 'web');
    $this->getJson('/office-api/products')->assertOk();
    expect($this->getJson('/office-api/products/form')->assertOk()->json('sections.prices'))->toBeFalse();
    expect(PriceListRules::canCreate())->toBeFalse(); // price lists stay with managers
    $product = makeProduct($this->owner, 'ITEMB', 'Item B', retail: '10.00');
    app(CatalogService::class)->saveProduct(actorFor($kofi), $product, ['name' => 'ITEM B (renamed)']);
    expect($product->fresh()->name)->toBe('ITEM B (RENAMED)');
    expect(fn () => app(CatalogService::class)->saveProduct(actorFor($kofi), $product->fresh(), ['prices' => []]))->toThrow(AccessDenied::class);
});

it('shows the Prices section on the product form to those who may change prices', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    expect($this->getJson('/office-api/products/form')->assertOk()->json('sections.prices'))->toBeTrue();
});
