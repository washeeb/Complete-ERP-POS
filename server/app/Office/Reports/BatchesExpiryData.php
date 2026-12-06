<?php

namespace App\Office\Reports;

use App\Domain\Inventory\MarkdownService;
use App\Domain\Inventory\StockBatches;
use App\Models\Markdown;
use App\Models\Warehouse;
use App\Support\Erp;
use Illuminate\Support\Facades\DB;

/**
 * The figures and filters of BatchesExpiry (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's BatchesExpiry both use this one copy.
 */
trait BatchesExpiryData
{
    public string $warehouse = '';

    /** Industries → Grocery → Markdowns shows the same page without the full batch list. */
    public bool $markdownsOnly = false;

    /** @var array<string, string> batch id → percent typed */
    public array $percent = [];

    public function warehouses(): array
    {
        $ids = Erp::branchIds('stock.view');

        return Warehouse::when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} · {$w->name}"])->all();
    }

    /** Only a store the person may see (the address bar or a changed request cannot show another branch's batches). */
    public function updatedWarehouse(): void
    {
        $mine = $this->warehouses();
        $this->warehouse = array_key_exists($this->warehouse, $mine) ? $this->warehouse : (string) array_key_first($mine);
    }

    public function canMarkDown(): bool
    {
        return ($w = Warehouse::find($this->warehouse)) && Erp::can('grocery.markdowns', $w);
    }

    public function suggestions(): array
    {
        $rows = $this->warehouse !== '' ? app(MarkdownService::class)->suggestions(Erp::user()->tenant_id, [$this->warehouse]) : [];
        foreach ($rows as $r) {
            $this->percent[$r->batch_id] ??= (string) ($r->suggested_bp / 100);
        }

        return $rows;
    }

    public function expired()
    {
        if ($this->warehouse === '') {
            return collect(); // no store this person can see
        }

        return DB::table('stock_batch_levels as l')->join('stock_batches as b', 'b.id', '=', 'l.batch_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('l.warehouse_id', $this->warehouse)->where('l.on_hand', '>', 0)->where('b.expires_on', '<', StockBatches::today())
            ->orderBy('b.expires_on')->get(['l.batch_id', 'b.batch_no', 'b.expires_on', 'l.on_hand', 'p.name', 'p.sku']);
    }

    public function batches()
    {
        if ($this->warehouse === '') {
            return collect();
        }

        return DB::table('stock_batch_levels as l')->join('stock_batches as b', 'b.id', '=', 'l.batch_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('l.warehouse_id', $this->warehouse)->where('l.on_hand', '<>', 0)
            ->orderByRaw('b.expires_on ASC NULLS LAST')->orderBy('p.name')->limit(500)->get(['l.batch_id', 'b.batch_no', 'b.expires_on', 'l.on_hand', 'p.name', 'p.sku']);
    }

    public function markdowns()
    {
        if ($this->warehouse === '') {
            return collect();
        }

        return Markdown::with('product', 'batch')->where('warehouse_id', $this->warehouse)->where('status', 'active')->orderBy('valid_until')->get();
    }

    public function canCorrect(): bool
    {
        return Erp::canAnywhere('stock.adjust');
    }
}
