<?php

namespace App\Office\Rules;

use App\Models\StockTransfer;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use StockTransferResource's screens, and which records they see (moved from the classic class, part 3). */
class StockTransferRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.transfer') || Erp::canAnywhere('stock.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('stock.transfer');
    }

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && Erp::can('stock.transfer', $record->fromWarehouse);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('stock.view');

        return StockTransfer::query()->with('fromWarehouse', 'toWarehouse')
            ->when($ids !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('from_branch_id', $ids)->orWhereIn('to_branch_id', $ids)));
    }

    public static function getNavigationBadge(): ?string
    {
        $ids = Erp::branchIds('stock.transfer');
        $n = StockTransfer::where('status', 'in_transit')->when($ids !== null, fn ($q) => $q->whereIn('to_branch_id', $ids))->count();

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
