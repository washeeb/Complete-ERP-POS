<?php

namespace App\Office\Rules;

use App\Domain\Access\OwnerSeparation;
use App\Models\AccessRequest;
use App\Office\MenuRegistry;
use App\Support\Erp;
use Illuminate\Support\Facades\DB;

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

    /**
     * The Home's "to approve" counts: one per kind this person may approve, with the list's address in the new back office
     * (null when they may not open it). The classic dashboard widget kept its own copy until it goes (part 4).
     *
     * @return list<array{label: string, count: int, url: ?string}>
     */
    public static function items(): array
    {
        $me = Erp::user();
        $out = [];
        foreach (self::KINDS as [$label, $permission, $table, $status, $rules, $branchCol, $askedBy]) {
            if (! Erp::canAnywhere($permission)) {
                continue;
            }
            $branches = $branchCol ? Erp::branchIds($permission) : (Erp::branchIds($permission) === null ? null : []);
            if ($branches === []) {
                continue;
            }
            $n = DB::table($table)->where('tenant_id', (string) $me?->tenant_id)->where('status', $status)
                ->when($branchCol && $branches !== null, fn ($q) => $q->whereIn($branchCol, $branches))
                ->when($askedBy, fn ($q) => $q->where(fn ($w) => $w->whereNull($askedBy)->orWhere($askedBy, '<>', $me->id)))
                ->count();
            $out[] = ['label' => $label, 'count' => $n, 'url' => self::listPath($rules)];
        }
        if (self::decidesAccess()) { // IT Admin's access requests: the owner and SyncLytics support decide
            $out[] = ['label' => 'Access requests', 'count' => AccessRequest::query()->waiting()->where('requested_by', '<>', $me->id)->count(), 'url' => self::listPath(AccessRequestRules::class, true)];
        }
        if (TimeApprovalsRules::canAccess()) { // time belongs to a branch through its project
            $out[] = ['label' => 'Timesheets', 'count' => TimeApprovalsRules::waiting()->count(), 'url' => self::listPath(TimeApprovalsRules::class)];
        }

        return $out;
    }

    /** The list's address in the new back office, when this person may open it. */
    private static function listPath(string $rules, bool $always = false): ?string
    {
        $row = collect(MenuRegistry::items())->firstWhere('class', $rules);
        $may = $always || (method_exists($rules, 'canViewAny') ? $rules::canViewAny() : $rules::canAccess());

        return $row && $may ? $row['path'] : null;
    }

    protected static bool $shouldRegisterNavigation = true;
}
