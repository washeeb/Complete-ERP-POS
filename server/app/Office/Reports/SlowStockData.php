<?php

namespace App\Office\Reports;

use App\Models\Warehouse;
use App\Office\Rules\SlowStockRules;
use App\Support\Erp;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The figures and filters of SlowStock (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's SlowStock both use this one copy.
 */
trait SlowStockData
{
    public const PERIODS = SlowStockRules::PERIODS;

    public string $warehouse = '';

    public int $days = 90;

    /** @return array<string, string> */
    public function warehouses(): array
    {
        $ids = Erp::branchIds('stock.view');

        return Warehouse::when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} · {$w->name}"])->all();
    }

    public function updatedWarehouse(): void
    {
        $mine = $this->warehouses();
        $this->warehouse = array_key_exists($this->warehouse, $mine) ? $this->warehouse : (string) array_key_first($mine);
        $this->days = array_key_exists($this->days, self::PERIODS) ? $this->days : 90;
    }

    /**
     * @return Collection<int, object{product_id: string, sku: string, name: string, on_hand: string, value: int, last_sold: ?string, idle_days: int,
     *   move_to: ?object, supplier: ?string}>
     */
    public function rows(): Collection
    {
        if ($this->warehouse === '') {
            return collect();
        }
        $since = now()->subDays($this->days);
        $last = fn (array $types) => DB::table('stock_movements')->where('warehouse_id', $this->warehouse)->whereIn('type', $types)
            ->groupBy('product_id')->selectRaw('product_id, MAX(occurred_at) AS at')->pluck('at', 'product_id');
        $lastSold = $last(['sale']);
        $lastIn = $last(['receipt', 'opening', 'transfer_in', 'adjustment']);
        $rows = DB::table('stock_levels as sl')->join('products as p', 'p.id', '=', 'sl.product_id')
            ->where('sl.warehouse_id', $this->warehouse)->where('sl.on_hand', '>', 0)->where('p.track_stock', true)->where('p.is_active', true)
            ->get(['p.id', 'p.sku', 'p.name', 'sl.on_hand', 'sl.avg_cost_minor'])
            ->filter(function ($r) use ($lastSold, $lastIn, $since) {
                $sold = $lastSold[$r->id] ?? null;

                return $sold ? $sold < $since : (($lastIn[$r->id] ?? null) === null || $lastIn[$r->id] < $since); // never sold: idle since it came in
            });
        if ($rows->isEmpty()) {
            return collect();
        }
        $ids = $rows->pluck('id')->all();
        // Where the same products sell: units sold in the last 90 days in the other stores.
        $elsewhere = DB::table('stock_movements as m')->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')
            ->whereIn('m.product_id', $ids)->where('m.type', 'sale')->where('m.warehouse_id', '<>', $this->warehouse)->where('m.occurred_at', '>=', now()->subDays(90))
            ->groupBy('m.product_id', 'w.id', 'w.code', 'w.name')->selectRaw('m.product_id, w.id, w.code, w.name, -SUM(m.qty_base) AS sold')
            ->orderByDesc('sold')->get()->groupBy('product_id');
        $supplier = DB::table('goods_receipt_lines as l')->join('goods_receipts as g', 'g.id', '=', 'l.goods_receipt_id')->join('suppliers as s', 's.id', '=', 'g.supplier_id')
            ->whereIn('l.product_id', $ids)->where('g.warehouse_id', $this->warehouse)->whereNotNull('s.return_days_before_expiry')
            ->orderByDesc('g.created_at')->get(['l.product_id', 's.name'])->unique('product_id')->pluck('name', 'product_id');

        return $rows->map(fn ($r) => (object) [
            'product_id' => $r->id, 'sku' => $r->sku, 'name' => $r->name, 'on_hand' => (string) $r->on_hand,
            'value' => (int) round((float) $r->on_hand * (float) ($r->avg_cost_minor ?? 0)),
            'last_sold' => isset($lastSold[$r->id]) ? substr((string) $lastSold[$r->id], 0, 10) : null,
            'idle_days' => (int) now()->diffInDays($lastSold[$r->id] ?? $lastIn[$r->id] ?? now()->subYears(5), true),
            'move_to' => $elsewhere->get($r->id)?->first(), 'supplier' => $supplier->get($r->id),
        ])->sortByDesc('value')->values();
    }
}
