<?php

namespace App\Office\Rules;

use App\Models\PriceList;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use PriceListResource's screens, and which records they see (moved from the classic class, part 3). */
class PriceListRules extends SimpleCatalogRules
{
    protected static string $managePermission = 'pricing.manage';

    protected static bool $industryPricing = true;

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return PriceList::query();
    }
}
