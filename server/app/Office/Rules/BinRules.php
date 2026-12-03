<?php

namespace App\Office\Rules;

use App\Models\Bin;
use App\Models\Warehouse;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use BinResource's screens, and which records they see (moved from the classic class, part 3). */
class BinRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('warehouse.manage') || Erp::canAnywhere('stock.bins');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('warehouse.manage', $record->warehouse) || Erp::can('stock.bins', $record->warehouse);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // switch off instead: movements refer to bins
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('stock.view');

        return Bin::query()->with('warehouse')
            ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', Warehouse::whereIn('branch_id', $ids)->pluck('id')));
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
