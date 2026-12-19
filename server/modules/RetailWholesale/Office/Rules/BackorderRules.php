<?php

namespace Modules\RetailWholesale\Office\Rules;

use App\Models\CustomerOrder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\RetailWholesale\Office\PickScreen;

/** Who may open Wholesale's back-orders page: the same people as picking. It lists order lines, so nothing is added or changed here. */
class BackorderRules
{
    public static function canViewAny(): bool
    {
        return PickScreen::canView();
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
        return CustomerOrder::query()->where('status', 'partially_delivered')->whereIn('warehouse_id', array_keys(PickScreen::stores()));
    }

    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        return true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return true;
    }

    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
