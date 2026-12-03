<?php

namespace App\Office\Rules;

use App\Domain\Purchasing\ReorderLevels;
use App\Models\Product;
use App\Models\ReorderRule;
use App\Models\Warehouse;
use App\Support\Erp;
use App\Support\Qty;
use App\Support\Ui\Fields;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use ReorderRuleResource's screens, and which records they see (moved from the classic class, part 3). */
class ReorderRuleRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('warehouse.manage') || Erp::canAnywhere('stock.levels') || Erp::canAnywhere('purchasing.manage');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('warehouse.manage') || Erp::canAnywhere('stock.levels');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('warehouse.manage', $record->warehouse) || Erp::can('stock.levels', $record->warehouse);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('stock.view');

        return ReorderRule::query()->with('product', 'warehouse')->where('source', '<>', 'default') // rows back on the default are history only
            ->when($ids !== null, fn ($q) => $q->whereIn('warehouse_id', Warehouse::whereIn('branch_id', $ids)->pluck('id')));
    }

    /** A level in base units shown in the product's buying unit, with the base figure after it. */
    public static function inBuyingUnit(string $productId, $state, ?array $u = null): string
    {
        $u ??= ReorderLevels::buyingUnit($productId);
        if ($u['factor'] === 1_000_000) {
            return Fields::qty((string) $state);
        }

        return Fields::qty(Qty::format((int) round(Qty::toMilli((string) $state) * 1_000_000 / $u['factor'])), $u['code']).' ('.Fields::qty((string) $state).')';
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
