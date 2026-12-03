<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use FinancialReports's screens, and which records they see (moved from the classic class, part 3). */
class FinancialReportsRules
{
    public const REPORTS = ['tb' => 'Trial balance', 'pl' => 'Profit and loss', 'industries' => 'Profit by industry', 'bs' => 'Balance sheet', 'ledger' => 'Account ledger', 'budget' => 'Budget vs actual', 'vat' => 'VAT return', 'check' => 'Ledger check'];

    public static function canAccess(): bool
    {
        return Erp::canAnywhere('finance.view') && config('erp.node.role') !== 'branch';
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
