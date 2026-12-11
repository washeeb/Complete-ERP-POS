<?php

use App\Domain\Access\AccessService;
use App\Domain\Catalog\CatalogService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Office\StockScreen;
use App\Domain\Pos\SaleService;
use App\Domain\Sync\ReviewQueue;
use App\Models\PriceList;
use App\Models\ReviewItem;
use App\Models\StockCount;
use App\Models\Till;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// Review items name exactly what to deal with, open with the lines, links and a "count it" action, and a product
// that keeps going below zero is one item that counts the times; the stock ledger explains an empty search and
// shows a running balance for one product (2026-12-11).

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->till = Till::where('branch_id', $this->branches['HQ']->id)->first();
    $this->wh = Warehouse::find($this->till->warehouse_id);
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '58.00');
    $this->bread = makeProduct($this->owner, 'BREAD', 'Bread', retail: '25.00', tax: 'EXEMPT');
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->wh, $this->milo, $this->milo->units->first(), '10', 'opening', '');
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->wh, $this->bread, $this->bread->units->first(), '1', 'opening', '');
    $this->cashier = staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, $this->till->id);
    app(AccessService::class)->setPin(actorFor($this->owner), $this->cashier, '482613');
    $this->t = fakeTill($this, $this->till, 'esi', '482613');
    withMfa($this->owner);
});

it('names the product, line, quantity and both prices when an offline sale used an old price', function () {
    $events = [$this->t->openShift(0, now()->subHour()->toIso8601String()), $this->t->sale([[$this->bread, '1', null], [$this->milo, '2', null]], now()->subMinutes(30)->toIso8601String())];
    $retail = PriceList::where('code', 'RETAIL')->first();
    app(CatalogService::class)->saveProduct(actorFor($this->owner), $this->milo, ['prices' => [
        ['price_list_id' => $retail->id, 'uom_id' => $this->milo->units->first()->uom_id, 'min_qty' => '1', 'amount' => '62.00'],
    ]]);
    $this->t->sync($events)->assertOk();

    $item = ReviewItem::where('type', 'offline_price')->sole();
    expect($item->summary)->toContain('sold at an old price: MILO 400G (line 2): 2 PC at GH₵ 58.00 each; the price now is GH₵ 62.00')
        ->and($item->summary)->not->toContain('(s)')
        ->and($item->details['lines'][0])->toMatchArray(['product' => 'MILO 400G', 'sku' => 'MILO', 'line' => 2, 'qty' => '2']);

    $row = collect($this->actingAs($this->owner, 'web')->getJson('/office-api/review-queue')->assertOk()->json('rows'))->firstWhere('id', $item->id);
    expect($row['table']['columns'])->toBe(['Line', 'Product', 'Quantity', 'Charged each', 'Price now', 'Difference each'])
        ->and($row['table']['rows'][0])->toBe(['2', 'MILO 400G · MILO', '2 PC', 'GH₵ 58.00', 'GH₵ 62.00', '-GH₵ 4.00'])
        ->and($row['sale'])->toStartWith('/office/sales/')
        ->and(collect($row['links'])->pluck('to')->implode(' '))->toContain("/office/products/{$this->milo->id}");
});

it('words several old-price lines as a list, and one with no price now', function () {
    $diffs = [
        ['product' => 'A', 'line' => 1, 'qty' => '1', 'unit' => 'PC', 'charged_minor' => 100, 'current_minor' => 120],
        ['product' => 'B', 'line' => 3, 'qty' => '2', 'unit' => 'BOX', 'charged_minor' => 500, 'current_minor' => null],
        ['product' => 'C', 'line' => 4, 'qty' => '1', 'unit' => 'PC', 'charged_minor' => 50, 'current_minor' => 40],
    ];
    expect(SaleService::priceDiffSummary([$diffs[1]], 'GHS'))->toBe('sold at an old price: B (line 3): 2 BOX at GH₵ 5.00 each; it has no price now')
        ->and(SaleService::priceDiffSummary($diffs, 'GHS'))->toStartWith('3 lines sold at old prices: A (line 1)')->toEndWith('and 1 more');
});

it('keeps one item for a product that keeps going below zero, counting the times, and offers to count it', function () {
    $sell = function () {
        $other = fakeTill($this, $this->till, 'esi', '482613');
        $other->sync([$other->openShift(0, now()->subHour()->toIso8601String()), $other->sale([[$this->bread, '1', null]], now()->subMinutes(10)->toIso8601String())])->assertOk();
    };
    $sell();
    $sell();
    $sell();

    $item = ReviewItem::where('type', 'negative_stock')->sole();
    expect($item->occurrences)->toBe(2) // the first sale took the last one; the next two went below zero
        ->and($item->summary)->toStartWith('BREAD (BREAD) is at -2 PC in '.$this->wh->code.' after offline sale ')
        ->and($item->summary)->toEndWith(': count it and put the stock right')
        ->and($item->details['occasions'])->toHaveCount(2);

    $row = collect($this->actingAs($this->owner, 'web')->getJson('/office-api/review-queue')->assertOk()->json('rows'))->firstWhere('id', $item->id);
    expect($row['times'])->toBe(2)
        ->and($row['count'])->toMatchArray(['warehouse_id' => $this->wh->id, 'product_id' => $this->bread->id])
        ->and(collect($row['facts'])->pluck('value', 'label')->all())->toMatchArray(['On hand now' => '-2 PC'])
        ->and(collect($row['links'])->firstWhere('label', 'Stock ledger')['to'])->toContain("product={$this->bread->id}");

    // "Count Bread in HQ-W1" starts a spot count of that one product.
    $id = $this->postJson('/office-api/counts', ['warehouse_id' => $this->wh->id, 'blind' => true, 'product_ids' => [$this->bread->id]])->assertOk()->json('id');
    expect(StockCount::find($id)->lines()->pluck('product_id')->all())->toBe([$this->bread->id]);
});

it('rewrites the old wording of items already in the queue', function () {
    $migration = require database_path('migrations/2027_01_25_100001_clear_review_items.php');
    $base = ['tenant_id' => $this->tenant->id, 'status' => 'open', 'created_at' => now(), 'updated_at' => now(), 'subject_type' => 'product', 'subject_id' => $this->bread->id, 'origin_node' => 'hq'];
    $neg = (string) Str::uuid7();
    DB::table('review_items')->insert($base + ['id' => $neg, 'type' => 'negative_stock', 'summary' => "BREAD is at -2.000 in {$this->wh->code} after offline sale X-1 — count it"]);
    $migration->reword();

    $item = ReviewItem::find($neg);
    expect($item->summary)->toBe("BREAD (BREAD) is at -2 PC in {$this->wh->code} after offline sale X-1: count it and put the stock right")
        ->and($item->details['product_id'])->toBe($this->bread->id)
        ->and($item->group_key)->toBe("negative_stock:{$this->wh->id}:{$this->bread->id}");
});

it('explains an empty ledger search with what is on hand, and gives one product a running balance', function () {
    $never = makeProduct($this->owner, 'NEVER', 'Never Moved Syrup', retail: '5.00');
    $this->actingAs($this->owner, 'web');
    $screen = new StockScreen($this->owner);

    $empty = $screen->movements(['q' => 'Never Moved']);
    expect($empty['total'])->toBe(0)
        ->and($empty['found'])->toHaveCount(1)
        ->and($empty['found'][0])->toMatchArray(['id' => $never->id, 'on_hand' => '0', 'unit' => 'PC', 'last_moved' => null]);

    app(InventoryService::class)->adjust(actorFor($this->owner), $this->wh, $this->milo, $this->milo->units->first(), '-3', 'adjustment', 'damaged', 'Leaking');
    $card = $screen->movements(['product' => $this->milo->id]);
    expect($card['card'])->toMatchArray(['opening' => '0', 'in' => '10', 'out' => '3', 'closing' => '7', 'unit' => 'PC'])
        ->and(array_column($card['rows'], 'balance'))->toBe(['7', '10']); // newest first: after the damage, after the opening

    $later = $screen->movements(['product' => $this->milo->id, 'from' => now()->addDay()->toDateString()]);
    expect($later['total'])->toBe(0)
        ->and($later['card'])->toMatchArray(['opening' => '7', 'closing' => '7', 'dated' => true])
        ->and($later['found'][0]['last_moved'])->not->toBeNull();
});

it('merges the repeats already open into one item, closing the others with where they went', function () {
    $base = ['tenant_id' => $this->tenant->id, 'status' => 'open', 'updated_at' => now(), 'subject_type' => 'product', 'subject_id' => $this->bread->id,
        'origin_node' => 'hq', 'type' => 'negative_stock', 'group_key' => "negative_stock:{$this->wh->id}:{$this->bread->id}", 'occurrences' => 1];
    $ids = [];
    foreach ([3, 2, 1] as $i => $hoursAgo) {
        $ids[] = $id = (string) Str::uuid7();
        DB::table('review_items')->insert($base + ['id' => $id, 'created_at' => now()->subHours($hoursAgo), 'summary' => "BREAD (BREAD) is at -{$i} PC",
            'details' => json_encode(['after' => "offline sale R-{$i}", 'on_hand' => "-{$i}", 'unit' => 'PC'])]);
    }

    expect(app(ReviewQueue::class)->mergeRepeats())->toBe(2);

    $keep = ReviewItem::find($ids[2]);
    expect($keep->status)->toBe('open')->and($keep->occurrences)->toBe(3)
        ->and(array_column($keep->details['occasions'], 'after'))->toBe(['offline sale R-0', 'offline sale R-1', 'offline sale R-2']);
    foreach ([$ids[0], $ids[1]] as $id) {
        expect(ReviewItem::find($id))->status->toBe('resolved')->resolved_by_name->toBe('System')
            ->resolution->toStartWith('Merged into the newer item for the same situation');
    }
    expect(DB::table('audit_events')->where('action', 'review.resolved')->count())->toBe(2)
        ->and(app(ReviewQueue::class)->mergeRepeats())->toBe(0); // nothing left to merge
});
