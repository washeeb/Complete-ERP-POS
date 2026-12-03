<?php

namespace App\Office\Rules;

use App\Models\Brand;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use BrandResource's screens, and which records they see (moved from the classic class, part 3). */
class BrandRules extends SimpleCatalogRules
{
    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return Brand::query();
    }
}
