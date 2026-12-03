<?php

use App\Domain\Catalog\CatalogService;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Uom;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner);
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00', carton: ['24', '330.00'], baseBarcode: '6001067000123');
    $this->actingAs(withMfa($this->owner), 'web');
});

it('saves an edited product with its barcodes without calling them duplicates or making a new product', function () {
    $count = Product::count();
    $v = $this->getJson("/office-api/products/{$this->milo->id}/form")->assertOk()->json('values');
    $this->postJson("/office-api/products/{$this->milo->id}", ['values' => ['name' => 'MILO 400G TIN'] + $v])->assertOk();
    expect(Product::count())->toBe($count)->and($this->milo->fresh()->name)->toBe('MILO 400G TIN')
        ->and(DB::table('barcodes')->where('code', '6001067000123')->count())->toBe(1);
});

it('changes the base unit before any stock: barcodes and prices follow, one base unit', function () {
    $pk = Uom::firstOrCreate(['code' => 'PK'], ['name' => 'Pack', 'decimals' => 0]);
    $v = $this->getJson("/office-api/products/{$this->milo->id}/form")->assertOk()->json('values');
    $this->postJson("/office-api/products/{$this->milo->id}", ['values' => ['base_uom_id' => $pk->id] + $v])->assertOk();
    $p = $this->milo->fresh(['units']);
    $base = $p->units->where('is_base', true);
    expect($base)->toHaveCount(1)->and($base->first()->uom_id)->toBe($pk->id)
        ->and(DB::table('barcodes')->where('code', '6001067000123')->value('product_uom_id'))->toBe($base->first()->id)
        ->and(DB::table('prices')->where('product_uom_id', $base->first()->id)->exists())->toBeTrue();
    // A file that only changes the base unit keeps the carton and its barcode.
    app(CatalogService::class)->saveProduct(actorFor($this->owner), $p, ['base_uom_id' => Uom::where('code', 'PC')->value('id')]);
    expect($p->fresh(['units'])->units->where('is_sellable', true))->toHaveCount(2);
});

it('adds a missing category, brand, unit or supplier from the form it is needed on', function () {
    foreach ([['kind' => 'category', 'name' => 'HERBAL'], ['kind' => 'brand', 'name' => 'ERNEST CHEMISTS'], ['kind' => 'uom', 'code' => 'sach', 'name' => 'Sachet', 'decimals' => 0]] as $add) {
        $this->postJson('/office-api/products/quick-add', $add)->assertOk();
    }
    expect(Category::where('name', 'HERBAL')->exists())->toBeTrue()->and(Brand::where('name', 'ERNEST CHEMISTS')->exists())->toBeTrue()
        ->and(Uom::where('code', 'SACH')->exists())->toBeTrue()
        ->and(DB::table('audit_events')->whereIn('action', ['category.created', 'brand.created', 'uom.created'])->count())->toBe(3);
    $this->postJson('/office-api/purchase-orders/add-supplier', ['code' => 'kama', 'name' => 'Kama Industries'])->assertOk();
    expect(Supplier::where('code', 'KAMA')->exists())->toBeTrue();
});
