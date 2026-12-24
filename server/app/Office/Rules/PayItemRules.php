<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may see the company's allowances and deductions, and who may add and change them. */
class PayItemRules
{
    public static function canAccess(): bool
    {
        return (self::canManage() || Erp::canAnywhere('payroll.approve') || Erp::canAnywhere('hr.manage')) && config('erp.node.role') !== 'branch';
    }

    public static function canManage(): bool
    {
        return Erp::canAnywhere('payroll.prepare') && config('erp.node.role') !== 'branch';
    }
}
