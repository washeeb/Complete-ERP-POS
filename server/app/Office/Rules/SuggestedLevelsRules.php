<?php

namespace App\Office\Rules;

use App\Support\Erp;
use App\Support\Settings;

/** Who may open and use SuggestedLevels's screens, and which records they see (moved from the classic class, part 3). */
class SuggestedLevelsRules
{
    public static function canAccess(): bool
    {
        return (Erp::canAnywhere('warehouse.manage') || Erp::canAnywhere('stock.levels')) && app(Settings::class)->get('stock.smart_levels', Erp::user()?->tenant_id) !== 'off';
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
