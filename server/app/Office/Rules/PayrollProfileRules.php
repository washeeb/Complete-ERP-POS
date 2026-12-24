<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use PayrollProfilePage's screens, and which records they see (moved from the classic class, part 3). */
class PayrollProfileRules
{
    public static function canAccess(): bool
    {
        return (Erp::canAnywhere('payroll.prepare') || self::canConfirm()) && config('erp.node.role') !== 'branch';
    }

    /** The accountant confirms the rules without seeing anyone's pay (owner 2026-12-24); whoever approves payroll may too. */
    public static function canConfirm(): bool
    {
        return Erp::canAnywhere('payroll.rules') || Erp::canAnywhere('payroll.approve');
    }

    /** Reached from Payroll; in the menu only for people who cannot open Payroll. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess() && ! PayrollRunRules::canViewAny();
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
