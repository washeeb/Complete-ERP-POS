<?php

namespace App\Office\Rules;

use App\Domain\Access\OwnerSeparation;
use App\Support\Erp;

/** Who may open and use MyApprovals's screens, and which records they see (moved from the classic class, part 3). */
class MyApprovalsRules
{
    /** kind => [label, permission, table, waiting status, list page, branch column (null = company-wide), who asked] */
    public const KINDS = [
        'po' => ['Purchase orders', 'purchasing.approve', 'purchase_orders', 'pending_approval', PurchaseOrderRules::class, 'branch_id', 'created_by'],
        'adjustment' => ['Stock adjustments', 'stock.adjust.approve', 'stock_adjustments', 'submitted', StockAdjustmentRules::class, 'branch_id', 'submitted_by'],
        'return' => ['Returns', 'returns.office.approve', 'office_returns', 'submitted', OfficeReturnRules::class, 'branch_id', 'created_by'],
        'direct' => ['Direct purchases', 'purchasing.direct.approve', 'direct_purchases', 'submitted', DirectPurchaseRules::class, 'branch_id', 'submitted_by'],
        'cost_run' => ['Cost runs', 'stock.cost.approve', 'stock_cost_runs', 'submitted', StockCostRunRules::class, null, 'submitted_by'],
        'claim' => ['Expense claims', 'expenses.approve', 'expense_claims', 'submitted', ExpenseClaimRules::class, 'branch_id', 'claimant_id'],
        'leave' => ['Leave requests', 'leave.approve', 'leave_requests', 'requested', LeaveRequestRules::class, null, null],
        'prices' => ['Prices to review', 'pricing.manage', 'price_suggestions', 'pending', PricesToReviewRules::class, null, null],
    ];

    public static function canView(): bool
    {
        return collect(self::KINDS)->contains(fn ($k) => Erp::canAnywhere($k[1])) || TimeApprovalsRules::canAccess() || self::decidesAccess();
    }

    public static function decidesAccess(): bool
    {
        $me = Erp::user();

        return $me && ($me->isSupport() || OwnerSeparation::isOwnerAccount($me));
    }

    protected static bool $shouldRegisterNavigation = true;
}
