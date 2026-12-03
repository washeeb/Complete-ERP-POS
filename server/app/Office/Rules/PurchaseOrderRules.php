<?php

namespace App\Office\Rules;

use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierProduct;
use App\Support\Erp;
use App\Support\Ui\Fields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use PurchaseOrderResource's screens, and which records they see (moved from the classic class, part 3). */
class PurchaseOrderRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('purchasing.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('purchasing.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'draft' && Erp::can('purchasing.manage', $record->warehouse);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // cancel instead
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('purchasing.view');

        return PurchaseOrder::query()->with('supplier', 'warehouse')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'pending_approval')->count();

        return $n ? (string) $n : null;
    }

    /** "Supplier sells at least 2, in multiples of 5" for the chosen supplier and pack; null when they set no rule. */
    public static function packRule(?string $supplierId, ?string $productUomId): ?string
    {
        $sp = $supplierId && $productUomId ? SupplierProduct::where('supplier_id', $supplierId)->where('product_uom_id', $productUomId)->first() : null;
        $min = $sp ? (float) $sp->min_order_qty : 0;
        $step = $sp ? (float) $sp->order_multiple : 0;

        return $min > 0 || $step > 0 ? 'Supplier sells '.implode(', ', array_filter([$min > 0 ? 'at least '.Fields::qty($sp->min_order_qty) : null,
            $step > 0 ? 'in multiples of '.Fields::qty($sp->order_multiple) : null])) : null;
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
