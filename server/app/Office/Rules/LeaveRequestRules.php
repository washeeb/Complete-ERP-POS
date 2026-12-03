<?php

namespace App\Office\Rules;

use App\Models\LeaveRequest;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use LeaveRequestResource's screens, and which records they see (moved from the classic class, part 3). */
class LeaveRequestRules
{
    public static function canViewAny(): bool
    {
        return (Erp::canAnywhere('leave.approve') || Erp::canAnywhere('hr.manage')) && config('erp.node.role') !== 'branch';
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::canAnywhere('hr.manage') ? null : Erp::branchIds('leave.approve');

        return LeaveRequest::query()->with('employee', 'leaveType')
            ->when($ids !== null, fn ($q) => $q->whereHas('employee', fn ($e) => $e->whereIn('branch_id', $ids)));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'requested')->count();

        return $n ? (string) $n : null;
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
