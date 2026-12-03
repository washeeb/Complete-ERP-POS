<?php

namespace App\Domain\Inventory;

use Illuminate\Support\Facades\DB;

/**
 * Who prepared the entry behind each stock movement (owner 2026-12-03: the stock ledger showed only who posted it, so an
 * adjustment typed by a storekeeper and approved by a manager read as the manager's). Worked out from the document the
 * movement came from, rather than stored on the movement: the ledger is append-only, so this way every movement, old and
 * new, shows its preparer without rewriting the ledger. Null = nobody else (the person who posted it made it).
 */
final class Preparers
{
    /** source_type => [table, column naming who prepared it] */
    public const SOURCES = [
        'stock_adjustment' => ['stock_adjustments', 'created_by_name'],
        'stock_count' => ['stock_counts', 'started_by_name'], // each line's counter first
        'stock_transfer' => ['stock_transfers', 'created_by_name'],
        'goods_receipt' => ['goods_receipts', 'received_by_name'], // a direct purchase's creator first
        'supplier_return' => ['supplier_returns', 'prepared_by_name'],
        'work_order' => ['work_orders', 'created_by_name'],
        'van_settlement' => ['van_settlements', 'started_by_name'],
        // Not sales: the teller who rang the sale is the one who posted it.
    ];

    /**
     * @param  iterable<object>  $movements  each with id, source_type, source_id, product_id, actor_name
     * @return array<string, string> movement id => who prepared it, only where that is someone other than who posted it
     */
    public static function forMovements(iterable $movements): array
    {
        $bySource = [];
        foreach ($movements as $m) {
            if ($m->source_id && isset(self::SOURCES[$m->source_type])) {
                $bySource[$m->source_type][$m->source_id] = true;
            }
        }
        $names = [];
        foreach ($bySource as $type => $ids) {
            [$table, $column] = self::SOURCES[$type];
            $names[$type] = DB::table($table)->whereIn('id', array_keys($ids))->pluck($column, 'id')->all();
        }
        // A direct purchase is received as a goods receipt by whoever posts it; the one who typed it in prepared it.
        if (! empty($bySource['goods_receipt'])) {
            foreach (DB::table('direct_purchases')->whereIn('goods_receipt_id', array_keys($bySource['goods_receipt']))->pluck('created_by_name', 'goods_receipt_id') as $grn => $who) {
                $names['goods_receipt'][$grn] = $who;
            }
        }
        // A count: whoever counted that product.
        $counted = [];
        if (! empty($bySource['stock_count'])) {
            foreach (DB::table('stock_count_lines')->whereIn('stock_count_id', array_keys($bySource['stock_count']))->whereNotNull('counted_by_name')
                ->get(['stock_count_id', 'product_id', 'counted_by_name']) as $l) {
                $counted[$l->stock_count_id][$l->product_id] = $l->counted_by_name;
            }
        }

        $out = [];
        foreach ($movements as $m) {
            $who = $m->source_type === 'stock_count' ? ($counted[$m->source_id][$m->product_id] ?? null) : null;
            $who ??= $names[$m->source_type][$m->source_id] ?? null;
            if ($who && $who !== $m->actor_name) {
                $out[$m->id] = $who;
            }
        }

        return $out;
    }

    /** @var array<string, ?string> */
    private array $memo = [];

    /** One movement at a time (a long export): each document is looked up once. */
    public function of(object $m): ?string
    {
        if (! $m->source_id || ! isset(self::SOURCES[$m->source_type])) {
            return null;
        }
        $key = $m->source_type.'|'.$m->source_id.'|'.($m->source_type === 'stock_count' ? $m->product_id : '').'|'.$m->actor_name;

        return array_key_exists($key, $this->memo) ? $this->memo[$key] : ($this->memo[$key] = self::forMovements([$m])[$m->id] ?? null);
    }
}
