<?php

namespace App\Office\Rules;

use App\Models\Branch;
use App\Models\Sale;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SaleResource's screens, and which records they see (moved from the classic class, part 3). */
class SaleRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('sales.view');
    }

    public static function canView(Model $record): bool
    {
        return Erp::can('sales.view', Branch::find($record->branch_id));
    }

    public static function canCreate(): bool
    {
        return false; // sales come from tills
    }

    public static function canEdit(Model $record): bool
    {
        return false; // posted sales are immutable; returns arrive with POS returns
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('sales.view');

        return Sale::query()->with('branch', 'till', 'payments')
            ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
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
