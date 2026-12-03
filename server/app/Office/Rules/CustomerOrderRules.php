<?php

namespace App\Office\Rules;

use App\Models\CustomerOrder;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use CustomerOrderResource's screens, and which records they see (moved from the classic class, part 3). */
class CustomerOrderRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('sales.orders.view');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('sales.orders.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return $record->status === 'quotation' && Erp::can('sales.orders.manage', $record->warehouseModel());
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('sales.orders.view');

        return CustomerOrder::query()->with('customer')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'on_hold')->count();

        return $n ? (string) $n : null;
    }

    public static function label(CustomerOrder $o): string
    {
        return $o->number ? "{$o->number} (from {$o->quote_number})" : $o->quote_number;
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
