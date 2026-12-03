<?php

namespace App\Filament\Pages;

use App\Filament\Support\ExportsPage;
use App\Office\Reports\ScaleItemsData;
use App\Office\Rules\ScaleItemsRules;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Industries → Grocery → Scale items: the weighed products with a scale code (PLU), their unit and retail price, as the scales need
 * them. Export it to load the scales; the till reads the labels they print (prefix, PLU, weight).
 */
class ScaleItems extends Page
{
    use ExportsPage;
    use ScaleItemsData;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedScale;

    protected static string|UnitEnum|null $navigationGroup = 'Grocery';

    protected static ?string $navigationLabel = 'Scale items';

    protected static ?string $title = 'Scale items';

    protected static ?int $navigationSort = 2;

    protected static ?string $slug = 'grocery/scale-items';

    protected string $view = 'filament.pages.scale-items';

    public static function canAccess(): bool
    {
        return ScaleItemsRules::canAccess();
    }
}
