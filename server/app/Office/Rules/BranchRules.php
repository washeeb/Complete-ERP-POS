<?php

namespace App\Office\Rules;

use App\Models\Branch;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use BranchResource's screens, and which records they see (moved from the classic class, part 3). */
class BranchRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('setup.company.manage');
    }

    public static function canCreate(): bool
    {
        return Erp::can('setup.company.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('setup.company.manage', $record);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // branches are deactivated, never deleted (history references them)
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('setup.company.manage');

        return Branch::query()->when($ids !== null, fn ($q) => $q->whereIn('id', $ids));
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
