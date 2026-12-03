<?php

namespace App\Support\Ui;

use App\Models\Bin;
use App\Models\ProductUom;
use App\Models\Warehouse;
use App\Support\Erp;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;

/** Stock lookups and wording shared by the purchasing and warehouse screens: units, what a store holds, quantities. */
class Fields
{
    public static function unitLabel(ProductUom $u, bool $buying = false): string
    {
        $u->loadMissing('product', 'uom');
        $holds = rtrim(rtrim((string) $u->factor, '0'), '.');
        $base = $buying && ! $u->is_base ? ' (= '.$holds.' '.(ProductUom::with('uom')->where('product_id', $u->product_id)->where('is_base', true)->first()?->uom->code ?? '').')' : '';
        $usual = $buying && $u->product->buying_uom_id === $u->uom_id ? ' · usual buying unit' : '';

        return "{$u->product->sku} · {$u->product->name} — {$u->uom->code}".($u->is_base ? '' : ' × '.$holds).$base.$usual;
    }

    /**
     * Stock of the chosen unit's product at a store (and of one batch when its number is given): in the chosen unit,
     * with the average cost per base unit. Null when no product or store is chosen yet.
     *
     * @return array{qty: float, unit: string, factor: float, cost: ?float, batch: ?float}|null
     */
    public static function stockOf(?string $productUomId, ?string $warehouseId, ?string $batchNo = null): ?array
    {
        $u = ($productUomId && $warehouseId) ? ProductUom::with('uom')->find($productUomId) : null;
        if (! $u) {
            return null;
        }
        $factor = (float) $u->factor ?: 1.0;
        $row = DB::table('stock_levels')->where('warehouse_id', $warehouseId)->where('product_id', $u->product_id)->first(['on_hand', 'avg_cost_minor']);
        $batch = filled($batchNo) ? DB::table('stock_batch_levels as l')->join('stock_batches as b', 'b.id', '=', 'l.batch_id')
            ->where('l.warehouse_id', $warehouseId)->where('l.product_id', $u->product_id)->where('b.batch_no', trim($batchNo))->sum('l.on_hand') : null;

        return ['qty' => (float) ($row->on_hand ?? 0) / $factor, 'unit' => $u->uom->code, 'factor' => $factor,
            'cost' => isset($row->avg_cost_minor) ? (float) $row->avg_cost_minor : null, 'batch' => $batch === null ? null : (float) $batch / $factor];
    }

    /** True when the product of the chosen unit is serial-numbered (phones, laptops…): only then ask for serials. */
    public static function serialised(?string $productUomId): bool
    {
        return $productUomId !== null && (bool) ProductUom::with('product')->find($productUomId)?->product?->track_serials;
    }

    /** Warehouses where the signed-in person holds the permission. */
    /** @param  string|list<string>  $permission  any of these */
    public static function warehouses(string|array $permission): array
    {
        $ids = [];
        foreach ((array) $permission as $p) {
            $branches = Erp::branchIds($p);
            if ($branches === null) {
                $ids = null;
                break;
            }
            $ids = array_merge($ids, $branches);
        }

        return Warehouse::where('is_active', true)->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))
            ->orderBy('code')->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} · {$w->name}"])->all();
    }

    public static function bins(?string $warehouseId): array
    {
        return Bin::where('warehouse_id', $warehouseId)->where('is_active', true)->orderBy('pick_order')->orderBy('code')
            ->get()->mapWithKeys(fn ($b) => [$b->id => $b->code.($b->name ? " · {$b->name}" : '')])->all();
    }

    /**
     * A quantity for people to read: "24", "2.5 CTN". Unit factors are stored with six decimals ("24.000000"): the zeros
     * beyond three are dropped, and a true fraction ("0.333333") is shown as it is, instead of failing (found 2026-11-18:
     * the Reorder levels form's unit list failed for every product bought in packs).
     */
    public static function qty(string|int|float|null $value, ?string $uom = null): string
    {
        $v = trim((string) ($value ?? '0'));
        if (preg_match('/^(-?\d+)\.(\d{4,})$/', $v, $m)) {
            $frac = rtrim($m[2], '0');
            if (strlen($frac) > 3) {
                return $m[1].'.'.$frac.($uom ? " {$uom}" : '');
            }
            $v = $m[1].($frac !== '' ? ".{$frac}" : '');
        }

        return rtrim(rtrim(Qty::format(Qty::toMilli($v)), '0'), '.').($uom ? " {$uom}" : '');
    }
}
