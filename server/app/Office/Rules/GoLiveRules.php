<?php

namespace App\Office\Rules;

use App\Models\Tenant;
use App\Support\Erp;

/** Who may open and use GoLive's screens, and which records they see (moved from the classic class, part 3). */
class GoLiveRules
{
    public static function canAccess(): bool
    {
        return Erp::can('golive.manage') && ! Tenant::isPractice(Erp::user()?->tenant_id);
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
