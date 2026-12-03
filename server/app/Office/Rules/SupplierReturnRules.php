<?php

namespace App\Office\Rules;

use App\Models\SupplierReturn;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SupplierReturnResource's screens, and which records they see (moved from the classic class, part 3). */
class SupplierReturnRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.expiry') || Erp::canAnywhere('stock.adjust.approve') || Erp::canAnywhere('payables.view');
    }

    public static function canCreate(): bool
    {
        return false; // prepared from Stock → Expiry & returns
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
        $ids = Erp::branchIds('stock.view');

        return SupplierReturn::query()->with('warehouse', 'supplier')->withCount('lines')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
