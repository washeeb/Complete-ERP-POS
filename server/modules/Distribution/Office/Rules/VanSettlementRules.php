<?php

namespace Modules\Distribution\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Distribution\Models\VanSettlement;

/** Who may open and use VanSettlementResource's screens, and which records they see (moved from the classic class, part 3). */
class VanSettlementRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.view') && ModuleService::enabledAnywhere('distribution');
    }

    public static function canCreate(): bool
    {
        return false; // started from the van (Distribution → Vans → Start end-of-day settlement)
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

        return VanSettlement::query()->with('van')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    /** @return array{headings: list<string>, rows: list<list<string>>} */
    public static function lineRows(VanSettlement $r): array
    {
        $q = fn ($v) => $v === null ? '' : Qty::format(Qty::toMilli((string) $v));
        $rows = $r->lines()->with('product')->get()->sortBy(fn ($l) => $l->product->name)->map(fn ($l) => [$l->product->sku, $l->product->name, $q($l->expected_qty),
            $q($l->counted_qty), $l->counted_qty === null ? '' : Qty::format(Qty::toMilli((string) $l->counted_qty) - Qty::toMilli((string) $l->expected_qty)), $q($l->unload_qty),
            $l->counted_qty === null ? '' : Qty::format(Qty::toMilli((string) $l->counted_qty) - Qty::toMilli((string) $l->unload_qty))])->values()->all();

        return ['headings' => ['SKU', 'Product', 'Should be on van', 'Counted', 'Difference', 'Unload to warehouse', 'Stays on van'], 'rows' => $rows];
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
