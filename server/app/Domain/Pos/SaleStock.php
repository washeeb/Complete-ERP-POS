<?php

namespace App\Domain\Pos;

use App\Models\RecipeLine;
use App\Support\Qty;

/**
 * Stock that leaves with a till sale: a product with a recipe (a restaurant dish, a made-to-order item) uses up its
 * ingredients, per base unit sold; everything else leaves as itself. Service charge lines move no stock. Recipes are
 * part of the shared catalogue, so this works in every edition.
 */
final class SaleStock
{
    /**
     * @param  list<array<string, mixed>>  $lines  the sale's checked lines (SaleService)
     * @return list<array<string, mixed>> entries for StockLedger::post()
     */
    public static function entries(array $lines, ?string $customerId = null, ?string $saleId = null): array
    {
        $recipes = RecipeLine::with(['ingredient', 'unit'])->whereIn('product_id', array_map(fn ($l) => $l['product']->id, $lines))->get()->groupBy('product_id');
        $out = [];
        foreach ($lines as $l) {
            if ($l['service']) {
                continue;
            }
            if ($recipe = $recipes[$l['product']->id] ?? null) {
                $dishes = Qty::toBaseMilli($l['qty'], Qty::factorMicro($l['unit']->factor));
                foreach ($recipe as $r) {
                    $out[] = ['product' => $r->ingredient, 'unit' => $r->unit, 'qty_milli' => -Qty::divRound($dishes * Qty::toMilli((string) $r->qty), 1000)];
                }

                continue;
            }
            $out[] = ['product' => $l['product'], 'unit' => $l['unit'], 'qty_milli' => -$l['qty'], 'serials' => $l['serials'] ?? null, 'customer_id' => $customerId, 'sale_id' => $saleId]
                + ($l['markdown'] ? ['batch_id' => $l['markdown']->batch_id] : []);
        }

        return $out;
    }
}
