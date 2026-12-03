<?php

use App\Domain\Catalog\CatalogService;
use App\Models\Industry;
use App\Models\Product;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner, [
        ['code' => 'PH', 'name' => 'Pharmacy', 'is_hq' => true, 'tills' => 1, 'modules' => ['pharmacy']],
        ['code' => 'RT', 'name' => 'Retail', 'is_hq' => false, 'tills' => 1, 'modules' => ['grocery']],
    ]);
    $this->pharmacy = Industry::where('module_key', 'pharmacy')->firstOrFail();
    $this->grocery = Industry::where('module_key', 'grocery')->firstOrFail();
    $this->actingAs(withMfa($this->owner), 'web');
    $this->csv = fn (string $rows) => UploadedFile::fake()->createWithContent('products.csv', "sku,name,industry,price_retail\n".$rows);
    // Import data in the new back office: upload, then check and import in one go.
    $this->upload = fn (string $rows) => $this->post('/office-api/system/import/upload', ['type' => 'products', 'file' => ($this->csv)($rows)], ['Accept' => 'application/json'])
        ->assertOk()->json('token');
    $this->import = fn (string $rows, string $industry) => $this->postJson('/office-api/system/import/run', ['type' => 'products', 'token' => ($this->upload)($rows),
        'industry' => $industry, 'commit' => true])->assertOk();
});

it('asks which industry the products are for, and puts them there', function () {
    $page = $this->getJson('/office-api/system/import?type=products')->assertOk()->json();
    expect($page['asks_industry'])->toBeTrue()->and(json_encode($page))->toContain('Shared by all industries');
    $token = ($this->upload)(",Paracetamol,,5\n,Vitamin C,,8\n");
    $this->postJson('/office-api/system/import/run', ['type' => 'products', 'token' => $token, 'industry' => '', 'commit' => true])->assertStatus(422);
    expect(Product::whereIn('name', ['PARACETAMOL', 'VITAMIN C'])->count())->toBe(0); // nothing until the industry is chosen

    $this->postJson('/office-api/system/import/run', ['type' => 'products', 'token' => $token, 'industry' => $this->pharmacy->id, 'commit' => true])->assertOk();
    expect(Product::whereIn('name', ['PARACETAMOL', 'VITAMIN C'])->pluck('industry_id')->unique()->all())->toBe([$this->pharmacy->id]);
});

it('takes the industry from the page by default, or from an industry column per row', function () {
    ($this->import)(",Carrier bag,,1\n,Rice 5kg,grocery,90\n,Ibuprofen,Pharmacy,6\n", 'shared');
    expect(Product::where('name', 'Carrier bag')->value('industry_id'))->toBeNull()
        ->and(Product::where('name', 'RICE 5KG')->value('industry_id'))->toBe($this->grocery->id)
        ->and(Product::where('name', 'IBUPROFEN')->value('industry_id'))->toBe($this->pharmacy->id);
});

it('downloads the chosen industry\'s products only, with their industry', function () {
    ($this->import)(",Paracetamol,,5\n,Rice 5kg,grocery,90\n", $this->pharmacy->id);
    $csv = $this->get("/office-api/system/import/download/current?type=products&industry={$this->pharmacy->id}")->assertOk()->streamedContent();
    expect($csv)->toContain('PARACETAMOL')->toContain($this->pharmacy->name)->not->toContain('RICE 5KG');
});

it('moves products imported to the wrong industry; their system SKUs take its series', function () {
    ($this->import)(",Paracetamol,,5\n,Vitamin C,,8\n", 'shared');
    $products = Product::whereIn('name', ['PARACETAMOL', 'VITAMIN C'])->get();
    $skus = $products->pluck('sku')->all();
    expect(app(CatalogService::class)->moveToIndustry(actorFor($this->owner), $products, $this->pharmacy->id))->toBe(2)
        ->and(Product::whereIn('name', ['PARACETAMOL', 'VITAMIN C'])->pluck('industry_id')->unique()->all())->toBe([$this->pharmacy->id])
        ->and($skus)->each->toMatch('/^1\d{5}$/') // shared: plain numbers
        ->and(Product::whereIn('name', ['PARACETAMOL', 'VITAMIN C'])->pluck('sku')->all())->each->toStartWith($this->pharmacy->code.'-');
});

it('downloads every product for updating, or the industry chosen at the top', function () {
    ($this->import)(",Paracetamol,,5\n,Rice 5kg,grocery,90\n", $this->pharmacy->id);
    $csv = fn () => $this->get('/office-api/system/import/download/current?type=products_update')->assertOk()->streamedContent();
    expect($csv())->toContain('PARACETAMOL')->toContain('RICE 5KG'); // all industries at the top: every product
    $this->postJson('/office-api/scope', ['industry' => $this->pharmacy->id, 'branch' => ''])->assertOk();
    expect($csv())->toContain('PARACETAMOL')->not->toContain('RICE 5KG');
});
