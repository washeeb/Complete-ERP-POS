<?php

namespace App\Office\Rules;

use App\Models\EmployeeLoan;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use EmployeeLoanResource's screens, and which records they see (moved from the classic class, part 3). */
class EmployeeLoanRules
{
    public static function canViewAny(): bool
    {
        return (Erp::canAnywhere('loans.manage') || Erp::canAnywhere('payroll.prepare') || Erp::canAnywhere('payroll.approve')) && config('erp.node.role') !== 'branch';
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
        return EmployeeLoan::query()->with('employee');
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

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
