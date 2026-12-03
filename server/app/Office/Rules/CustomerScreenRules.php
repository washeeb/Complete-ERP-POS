<?php

namespace App\Office\Rules;

use App\Http\Controllers\Office\CustomerScreenController;

/** Who may open and use CustomerScreen's screens, and which records they see (moved from the classic class, part 3). */
class CustomerScreenRules
{
    public static function canAccess(): bool
    {
        return CustomerScreenController::can();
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
