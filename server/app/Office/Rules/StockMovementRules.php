<?php

namespace App\Office\Rules;

use App\Models\StockMovement;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use StockMovementResource's screens, and which records they see (moved from the classic class, part 3). */
class StockMovementRules
{
    /** What a movement can be, for the filter. */
    public const TYPES = ['sale' => 'Sale', 'sale_return' => 'Return from a customer', 'receipt' => 'Goods received', 'receipt_reversal' => 'Goods received, reversed', 'adjustment' => 'Adjustment',
        'count' => 'Stock count', 'opening' => 'Opening', 'transfer_out' => 'Transfer out', 'transfer_in' => 'Transfer in', 'supplier_return' => 'Return to supplier', 'delivery' => 'Delivery to customer',
        'customer_return' => 'Customer return', 'oversold_cost' => 'Cost of goods sold below zero', 'batch_assign' => 'Batch tracking started', 'unit_conversion' => 'Unit changed', 'cost_set' => 'Cost set by a cost run', 'cost_change' => 'Cost changed by a cost run',
        'stock_received' => 'Received with a cost'];

    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.view');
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
        $ids = StockLevelRules::warehouseIds();

        return IndustryScope::branches(StockMovement::query()->with('product', 'warehouse', 'uom')
            ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids)));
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
