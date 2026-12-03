<?php

namespace App\Office\Rules;

use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use StockLevelResource's screens, and which records they see (moved from the classic class, part 3). */
class StockLevelRules
{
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

    /** @return list<string>|null warehouse ids the viewer may see (null = all) */
    public static function warehouseIds(string $permission = 'stock.view'): ?array
    {
        $branches = Erp::branchIds($permission);

        return $branches === null ? null : Warehouse::whereIn('branch_id', $branches)->pluck('id')->all();
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = self::warehouseIds();

        return StockLevel::query()->with('product.baseUom', 'warehouse')
            ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', $ids));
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
