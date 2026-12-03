<?php

namespace App\Office\Rules;

use App\Models\ExpenseClaim;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use ExpenseClaimResource's screens, and which records they see (moved from the classic class, part 3). */
class ExpenseClaimRules
{
    public static function canViewAny(): bool
    {
        return (Erp::canAnywhere('expenses.claim') || Erp::canAnywhere('expenses.approve') || Erp::canAnywhere('expenses.pay') || Erp::canAnywhere('finance.view'))
            && config('erp.node.role') !== 'branch';
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('expenses.claim') && config('erp.node.role') !== 'branch';
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Your own claims, plus every claim in branches where you approve or pay (finance sees all). */
    public static function getEloquentQuery(): Builder
    {
        $me = Erp::user()?->id;
        $scopes = array_map(fn ($p) => Erp::branchIds($p), ['expenses.approve', 'expenses.pay', 'finance.view']);
        $all = in_array(null, $scopes, true);
        $ids = $all ? null : array_values(array_unique(array_merge(...$scopes)));

        return ExpenseClaim::query()->with('account', 'branch')
            ->when(! $all, fn ($q) => $q->where(fn ($w) => $w->where('claimant_id', $me)->orWhereIn('branch_id', $ids ?: ['00000000-0000-0000-0000-000000000000'])));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'submitted')->where('claimant_id', '<>', Erp::user()?->id)->count();

        return $n && Erp::canAnywhere('expenses.approve') ? (string) $n : null;
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    /** The classic framework's default. */
    public static function canView(Model $record): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
