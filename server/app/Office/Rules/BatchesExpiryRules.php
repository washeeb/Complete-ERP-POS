<?php

namespace App\Office\Rules;

use App\Support\Erp;
use Illuminate\Support\Facades\DB;

/** Who may open and use BatchesExpiry's screens, and which records they see (moved from the classic class, part 3). */
class BatchesExpiryRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('stock.view') && DB::table('products')->where('track_batches', true)->exists();
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
