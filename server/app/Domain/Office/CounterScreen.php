<?php

namespace App\Domain\Office;

use App\Models\User;
use App\Office\Reports\ScaleItems;
use App\Office\Rules\ScaleItemsRules;
use App\Support\Money;
use App\Support\Ui\FinanceUi;

/**
 * Industries → Grocery → Scale items in the new back office (part 20 of the rewrite): the weighed products the scales are
 * loaded with. (Pharmacy → Health checks, the counter's other page, is in the Pharmacy module: HealthChecksScreen.)
 */
final class CounterScreen
{
    public function __construct(private readonly User $user) {}

    private function currency(): string
    {
        return $this->user->tenant?->currency_code ?? 'GHS';
    }

    // -------------------------------------------------------------------------------------------- Scale items

    public static function canScale(): bool
    {
        return ScaleItemsRules::canAccess();
    }

    public function scaleItems(): array
    {
        $page = new ScaleItems;

        return ['prefixes' => $page->prefixes(), 'currency' => $this->currency(), 'exponent' => Money::exponent($this->currency()),
            'rows' => collect($page->items())->map(fn ($i) => ['id' => (string) $i->plu.'-'.$i->sku, 'plu' => str_pad((string) $i->plu, 5, '0', STR_PAD_LEFT), 'sku' => $i->sku,
                'name' => $i->name, 'unit' => $i->unit, 'price' => $i->amount_minor === null ? null : (int) $i->amount_minor])->values()->all()];
    }

    public function scaleSheets(): array
    {
        $d = $this->scaleItems();

        return ['title' => 'Scale items', 'filters' => ["Label prefixes: {$d['prefixes']}"], 'sheets' => [['title' => 'Scale items',
            'headings' => ['Scale code (PLU)', 'SKU', 'Product', 'Unit', 'Retail price per unit'],
            'rows' => array_map(fn ($r) => [$r['plu'], (string) $r['sku'], $r['name'], (string) $r['unit'], $r['price'] === null ? 'No retail price' : FinanceUi::money($r['price'])], $d['rows'])]]];
    }
}
