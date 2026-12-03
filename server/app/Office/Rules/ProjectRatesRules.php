<?php

namespace App\Office\Rules;

use App\Support\Ui\ProjectUi;

/** Who may open and use ProjectRates's screens, and which records they see (moved from the classic class, part 3). */
class ProjectRatesRules
{
    public static function canAccess(): bool
    {
        return ProjectUi::can('projects.manage');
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
