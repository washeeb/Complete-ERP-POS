<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Purchasing\SupplierService;
use App\Models\Customer;
use App\Models\Supplier;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner);
    $this->actingAs(withMfa($this->owner), 'web');
});

it('finds products by name, SKU or barcode and shows the SKU', function () {
    $p = makeProduct($this->owner, 'MILO', 'MILO 400G', retail: '15.00', baseBarcode: '6001067000123');
    foreach (['milo', 'MILO', '6001067000123'] as $term) {
        $r = collect($this->getJson('/office-api/search?q='.$term)->assertOk()->json('results'))->firstWhere('title', 'MILO 400G');
        expect($r)->not->toBeNull()->and($r['details'])->toContain('SKU: MILO')->and($r['url'])->toContain((string) $p->id)->toStartWith('/office');
    }
});

it('searches customers and suppliers', function () {
    app(CustomerService::class)->save(actorFor($this->owner), new Customer, ['name' => 'AMA OWUSU', 'phone' => '0241112222']);
    app(SupplierService::class)->save(actorFor($this->owner), new Supplier, ['code' => 'ERNEST', 'name' => 'ERNEST CHEMISTS', 'phone' => '0302000000']);
    expect(collect($this->getJson('/office-api/search?q=0241112222')->assertOk()->json('results'))->pluck('title'))->toContain('AMA OWUSU');
    expect(collect($this->getJson('/office-api/search?q=ernest')->json('results'))->firstWhere('title', 'ERNEST CHEMISTS')['details'] ?? '')->toContain('Code: ERNEST');
    $this->getJson('/office-api/search?q=a')->assertOk()->assertJson(['results' => []]); // too short to search
    $this->getJson('/office-api/search?q=am')->assertOk();
});
