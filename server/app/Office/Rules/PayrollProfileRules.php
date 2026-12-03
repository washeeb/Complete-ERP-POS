<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use PayrollProfilePage's screens, and which records they see (moved from the classic class, part 3). */
class PayrollProfileRules
{
    public static function canAccess(): bool
    {
        return (Erp::canAnywhere('payroll.prepare') || Erp::canAnywhere('payroll.approve')) && config('erp.node.role') !== 'branch';
    }

    protected static bool $shouldRegisterNavigation = false;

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
