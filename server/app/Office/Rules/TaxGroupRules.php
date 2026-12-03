<?php

namespace App\Office\Rules;

use App\Models\TaxGroup;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use TaxGroupResource's screens, and which records they see (moved from the classic class, part 3). */
class TaxGroupRules extends SimpleCatalogRules
{
    protected static string $managePermission = 'pricing.manage';

    public static function getNavigationBadge(): ?string
    {
        $unverified = TaxGroup::whereNull('verified_at')->count();

        return $unverified ? (string) $unverified : null;
    }

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return TaxGroup::query();
    }
}
