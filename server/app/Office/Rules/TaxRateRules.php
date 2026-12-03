<?php

namespace App\Office\Rules;

use App\Models\TaxRate;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use TaxRateResource's screens, and which records they see (moved from the classic class, part 3). */
class TaxRateRules extends SimpleCatalogRules
{
    protected static string $managePermission = 'pricing.manage';

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return TaxRate::query();
    }
}
