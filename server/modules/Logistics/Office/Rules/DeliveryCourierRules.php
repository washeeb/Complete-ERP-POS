<?php

namespace Modules\Logistics\Office\Rules;

use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Office\FleetScreen;

/** Who may open and use Logistics' couriers, and which records they see. */
class DeliveryCourierRules
{
    public static function canViewAny(): bool
    {
        return FleetScreen::canView();
    }

    public static function canCreate(): bool
    {
        return FleetScreen::canChange();
    }

    public static function canEdit(Model $record): bool
    {
        return FleetScreen::canChange();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('logistics.dispatch');

        return DeliveryCourier::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
