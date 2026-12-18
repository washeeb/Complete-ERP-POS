<?php

namespace Modules\Grocery;

use App\Modules\Module as BaseModule;
use App\Office\Rules\GroceryMarkdownsRules;
use App\Office\Rules\ScaleItemsRules;
use Modules\Grocery\Domain\EslRelay;
use Modules\Grocery\Domain\GroceryDemoRange;

/**
 * Grocery: its menu (near-expiry markdowns and scale items) and electronic shelf labels. Markdowns themselves are a
 * shared batch and expiry feature (Pharmacy uses them too), so their service and pages stay in shared code.
 */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Markdowns', 'group' => 'Grocery', 'sort' => 1, 'order' => 25, 'icon' => 'o-receipt-percent', 'path' => '/office/grocery/markdowns', 'admin' => '/admin/grocery/markdowns', 'class' => GroceryMarkdownsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Scale items', 'group' => 'Grocery', 'sort' => 2, 'order' => 53, 'icon' => 'o-scale', 'path' => '/office/scale-items', 'admin' => '/admin/grocery/scale-items', 'class' => ScaleItemsRules::class, 'badge' => false, 'create' => false, 'model' => null],
        ];
    }

    public function relays(): array
    {
        return ['Shelf-label prices' => EslRelay::class];
    }

    public function demoRanges(): array
    {
        return [GroceryDemoRange::class];
    }
}
