<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use Copilot's screens, and which records they see (moved from the classic class, part 3). */
class CopilotRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('ai.copilot');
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
