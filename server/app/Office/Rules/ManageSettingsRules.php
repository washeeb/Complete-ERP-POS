<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use ManageSettings's screens, and which records they see (moved from the classic class, part 3). */
class ManageSettingsRules
{
    public static function canAccess(): bool
    {
        return Erp::can('settings.business') || Erp::can('admin.settings.manage');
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
