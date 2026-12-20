<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who sets up shifts, weekly hours, holidays and the attendance rules: HR. */
class WorkingHoursRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('hr.manage') && config('erp.node.role') !== 'branch';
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
