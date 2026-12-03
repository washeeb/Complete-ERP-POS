<?php

namespace App\Office\Rules;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use CategoryResource's screens, and which records they see (moved from the classic class, part 3). */
class CategoryRules extends SimpleCatalogRules
{
    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return Category::query();
    }
}
