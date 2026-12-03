<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use AccessReviewPage's screens, and which records they see (moved from the classic class, part 3). */
class AccessReviewRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('audit.view');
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
