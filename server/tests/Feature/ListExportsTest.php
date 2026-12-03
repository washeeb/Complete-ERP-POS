<?php

use App\Domain\Catalog\CatalogService;
use App\Domain\Inventory\InventoryService;
use App\Models\Brand;
use App\Models\Warehouse;
use App\Support\Exports\Exporter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->actingAs(withMfa($this->owner), 'web');
    $this->a = actorFor($this->owner);
    $this->hq = Warehouse::where('branch_id', $this->branches['HQ']->id)->first();
    $this->med = makeProduct($this->owner, 'A1', 'Thing and Co', retail: '12.19', carton: [10, '100.00'])->fresh(['units']);
    $this->base = $this->med->units->firstWhere('is_base', true);
    app(InventoryService::class)->adjust($this->a, $this->hq, $this->med, $this->base, '5', 'opening', '', 'x', '2.00');
});

it('exports the stock ledger with its rows, and filters by date, product, type and person', function () {
    $other = makeProduct($this->owner, 'B1', 'Other', retail: '1.00')->fresh(['units']);
    app(InventoryService::class)->adjust($this->a, $this->hq, $other, $other->units->first(), '1', 'adjustment', 'found', 'x');
    $csv = fn (array $p = []) => $this->get('/office-api/export/movements?'.http_build_query($p + ['format' => 'csv']))->assertOk()->streamedContent();
    $total = fn (array $p) => $this->getJson('/office-api/stock/movements?'.http_build_query($p))->assertOk()->json('total');

    expect($csv())->toContain('THING AND CO')->toContain('OTHER');
    expect($csv(['product' => $this->med->id]))->toContain('THING AND CO')->not->toContain('OTHER');

    expect($total(['from' => now()->addDay()->toDateString()]))->toBe(0)
        ->and($total(['types' => ['opening']]))->toBe(1)
        ->and($total(['by' => $this->owner->id]))->toBe(2);
});

it('refuses a PDF too long to build and says what to do, without a server error', function () {
    $rows = [];
    for ($i = 0; $i <= Exporter::PDF_ROW_LIMIT; $i++) {
        $rows[] = ['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'branch_id' => $this->hq->branch_id, 'warehouse_id' => $this->hq->id, 'product_id' => $this->med->id, 'qty_base' => '1.000',
            'uom_id' => $this->base->uom_id, 'qty_entered' => '1.000', 'factor' => '1', 'type' => 'sale', 'actor_name' => 'Ama', 'origin_node' => 'HQ', 'occurred_at' => now(), 'received_at' => now()];
    }
    foreach (array_chunk($rows, 500) as $part) {
        DB::table('stock_movements')->insert($part);
    }
    $this->get('/office-api/export/movements?format=pdf', ['Accept' => 'application/json'])->assertStatus(422)
        ->assertJsonPath('error', 'too_many_rows')->assertJsonPath('detail', fn ($d) => str_starts_with($d, '802 rows are too many for a PDF'));
});

it('lists prices by unit with tax, and filters by brand and stock', function () {
    $brand = Brand::create(['name' => 'Acme']);
    app(CatalogService::class)->saveProduct($this->a, $this->med, ['brand_id' => $brand->id]);
    makeProduct($this->owner, 'C1', 'Plain', retail: '5.00');

    $text = $this->get('/office-api/export/price-list?format=csv')->assertOk()->streamedContent();
    expect($text)->toContain('THING AND CO')->toContain('PC')->toContain('× 10')->toContain('GH₵ 12.19')->toContain('PLAIN');
    expect($this->get('/office-api/export/price-list?'.http_build_query(['format' => 'csv', 'brand' => [$brand->id]]))->assertOk()->streamedContent())
        ->toContain('THING AND CO')->not->toContain('PLAIN');
    expect($this->getJson('/office-api/price-list?in_stock=1')->assertOk()->json('total'))->toBe(2); // the piece and the carton of the one in stock
});

it('switches on batches in bulk, leaves those already on, and puts stock in OPENING', function () {
    $on = makeProduct($this->owner, 'ON1', 'Already on', retail: '1.00');
    app(CatalogService::class)->saveProduct($this->a, $on, ['track_batches' => true]);
    $version = $on->fresh()->version;

    $r = app(CatalogService::class)->switchOnBatches($this->a, [$this->med->fresh(), $on->fresh()]);
    expect($r['done'])->toBe(1)->and($r['untouched'])->toBe(1)->and($on->fresh()->version)->toBe($version)
        ->and($this->med->fresh()->track_batches)->toBeTrue()
        ->and(DB::table('stock_batches')->where('product_id', $this->med->id)->value('batch_no'))->toBe('OPENING')
        ->and((float) DB::table('stock_levels')->where('warehouse_id', $this->hq->id)->where('product_id', $this->med->id)->value('on_hand'))->toBe(5.0);

    $more = makeProduct($this->owner, 'M1', 'More', retail: '1.00');
    $this->postJson('/office-api/products/batches-all')->assertOk();
    expect($more->fresh()->track_batches)->toBeTrue();
});
