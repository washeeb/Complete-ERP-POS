<?php

namespace App\Office\Rules;

use App\Domain\Pos\DayCloseService;
use App\Support\Erp;

/** Who may open and use CloseDay's screens, and which records they see (moved from the classic class, part 3). */
class CloseDayRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere(DayCloseService::PERMISSION);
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
