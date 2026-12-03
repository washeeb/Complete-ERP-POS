<?php

namespace App\Office\Rules;

use App\Support\Ui\ServiceUi;

/** Who may open and use ServiceLevels's screens, and which records they see (moved from the classic class, part 3). */
class ServiceLevelsRules
{
    public static function canAccess(): bool
    {
        return ServiceUi::can('helpdesk.manage');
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
