<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use SlowStock's screens, and which records they see (moved from the classic class, part 3). */
class SlowStockRules
{
    public const PERIODS = [60 => '60 days', 90 => '90 days', 180 => '180 days'];

    public static function canAccess(): bool
    {
        return Erp::canAnywhere('stock.view');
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
