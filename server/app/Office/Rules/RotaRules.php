<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who makes the rota: whoever manages the attendance of a branch (head office and one-server companies). */
class RotaRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('attendance.manage') && config('erp.node.role') !== 'branch';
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
