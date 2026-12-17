<?php

namespace App\Domain\Office;

use App\Models\ReviewItem;
use App\Support\Money;
use App\Support\Words;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What a review item shows when opened, so the person can act without hunting: the lines it is about (each product,
 * quantity and price), the facts (what the till charged against what the server works out; what is on hand now), each
 * time it happened, links to the sale, the product and its stock ledger, and the action that settles it (count the
 * product in that warehouse).
 */
final class ReviewDetails
{
    /**
     * @param  array<string, string>  $countable  warehouses the person may count in (id => name)
     * @return array{facts: list<array{label: string, value: string}>, table: ?array{columns: list<string>, rows: list<list<string>>}, links: list<array{label: string, to: string}>,
     *               occasions: list<string>, count: ?array{warehouse_id: string, product_id: string, label: string}}
     */
    public static function of(ReviewItem $r, array $countable): array
    {
        $d = (array) ($r->details ?? []);
        $currency = (string) ($d['currency'] ?? 'GHS');
        $money = fn ($minor) => $minor === null ? 'none' : Money::display((int) $minor, $currency);
        $facts = $links = $occasions = [];
        $table = null;
        $count = null;

        $products = [];
        if ($r->type === 'offline_price' && ! empty($d['lines'])) {
            $table = ['columns' => ['Line', 'Product', 'Quantity', 'Charged each', 'Price now', 'Difference each'], 'rows' => array_map(fn ($l) => [
                isset($l['line']) ? (string) $l['line'] : '—', trim(($l['product'] ?? '').(! empty($l['sku']) ? " · {$l['sku']}" : '')),
                isset($l['qty']) ? Words::qty($l['qty'], $l['unit'] ?? null) : ($l['unit'] ?? '—'), $money($l['charged_minor'] ?? null), $money($l['current_minor'] ?? null),
                ($l['current_minor'] ?? null) === null ? '—' : $money((int) $l['charged_minor'] - (int) $l['current_minor']),
            ], $d['lines'])];
            $products = array_column($d['lines'], 'product', 'product_id');
        } elseif ($r->type === 'offline_price' && isset($d['till_minor'])) {
            $facts = [['label' => 'The till charged', 'value' => $money($d['till_minor'])], ['label' => 'The server works out', 'value' => $money($d['server_minor'])],
                ['label' => 'Difference', 'value' => $money((int) $d['till_minor'] - (int) $d['server_minor'])]];
        } elseif ($r->type === 'expired_sold' && ! empty($d['lines'])) {
            $table = ['columns' => ['Product', 'Batch', 'Expired'], 'rows' => array_map(fn ($l) => [(string) ($l['product'] ?? ''), (string) ($l['batch'] ?? ''),
                ! empty($l['expired']) ? Carbon::parse($l['expired'])->format('j M Y') : '—'], $d['lines'])];
            $products = array_column($d['lines'], 'product', 'product_id');
        } elseif ($r->type === 'negative_stock') {
            // Only real ids are looked up: an item written by hand or before 2026-12-11 may name neither.
            $uuid = fn ($v) => is_string($v) && Str::isUuid($v) ? $v : '';
            $productId = $uuid($d['product_id'] ?? $r->subject_id);
            $warehouseId = $uuid($d['warehouse_id'] ?? null);
            $now = $warehouseId !== '' && $productId !== '' ? DB::table('stock_levels')->where('warehouse_id', $warehouseId)->where('product_id', $productId)->value('on_hand') : null;
            $wh = $warehouseId !== '' ? DB::table('warehouses')->where('id', $warehouseId)->first(['code', 'name']) : null;
            $name = $productId !== '' ? DB::table('products')->where('id', $productId)->value('name') : null;
            $facts = array_values(array_filter([
                // The summary keeps the name the product had when it was flagged; say so when it has been renamed since.
                $name && ! str_starts_with((string) $r->summary, "{$name} (") ? ['label' => 'Product', 'value' => "{$name} (renamed since it was flagged)"] : null,
                $wh ? ['label' => 'Warehouse', 'value' => "{$wh->code} · {$wh->name}"] : null,
                isset($d['on_hand']) ? ['label' => 'When it was flagged', 'value' => Words::qty($d['on_hand'], $d['unit'] ?? null)] : null,
                $now !== null ? ['label' => 'On hand now', 'value' => Words::qty((string) $now, $d['unit'] ?? null)] : null,
            ]));
            $products = $name ? [$productId => $name] : [];
            if ($warehouseId !== '' && isset($countable[$warehouseId]) && $name) {
                $count = ['warehouse_id' => $warehouseId, 'product_id' => $productId, 'label' => "Count {$name} in ".($wh->code ?? 'the warehouse')];
            }
            $name && $links[] = ['label' => 'Stock ledger', 'to' => '/office/stock/movements?'.http_build_query(['product' => $productId, 'product_name' => $name]
                + ($warehouseId !== '' ? ['warehouses' => [$warehouseId]] : []))];
        }
        foreach ((array) ($d['occasions'] ?? []) as $o) {
            $occasions[] = trim(($o['after'] ?? (isset($o['receipt_no']) ? "Sale {$o['receipt_no']}" : '')).(isset($o['on_hand']) ? ': '.Words::qty($o['on_hand'], $o['unit'] ?? null) : ''));
        }
        foreach (array_slice(array_filter($products), 0, 5, true) as $id => $name) {
            if (is_string($id) && $id !== '') {
                $links[] = ['label' => $name, 'to' => "/office/products/{$id}"];
                if ($r->type !== 'negative_stock') {
                    $links[] = ['label' => "{$name}: stock ledger", 'to' => '/office/stock/movements?'.http_build_query(['product' => $id, 'product_name' => $name])];
                }
            }
        }

        return ['facts' => $facts, 'table' => $table, 'links' => $links, 'occasions' => array_values(array_filter($occasions)), 'count' => $count];
    }
}
