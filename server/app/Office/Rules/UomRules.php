<?php

namespace App\Office\Rules;

use App\Models\Uom;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use UomResource's screens, and which records they see (moved from the classic class, part 3). */
class UomRules extends SimpleCatalogRules
{
    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return Uom::query();
    }
}
