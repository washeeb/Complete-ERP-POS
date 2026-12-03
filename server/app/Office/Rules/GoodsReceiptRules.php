<?php

namespace App\Office\Rules;

use App\Models\GoodsReceipt;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use GoodsReceiptResource's screens, and which records they see (moved from the classic class, part 3). */
class GoodsReceiptRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('purchasing.view') || Erp::canAnywhere('stock.receive');
    }

    public static function canCreate(): bool
    {
        return false; // received from a purchase order (or the handheld)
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
        $ids = Erp::branchIds('purchasing.view');
        $ids2 = Erp::branchIds('stock.receive');
        $all = $ids === null || $ids2 === null ? null : array_values(array_unique([...$ids, ...$ids2]));

        return GoodsReceipt::query()->with('supplier', 'warehouse', 'purchaseOrder')->when($all !== null, fn ($q) => $q->whereIn('branch_id', $all));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'held')->count();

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
