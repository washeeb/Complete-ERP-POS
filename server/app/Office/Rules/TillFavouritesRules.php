<?php

namespace App\Office\Rules;

use App\Http\Controllers\Office\TillFavouritesController;

/** Who may open and use TillFavourites's screens, and which records they see (moved from the classic class, part 3). */
class TillFavouritesRules
{
    public static function canAccess(): bool
    {
        return TillFavouritesController::can();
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
