<?php

namespace Modules\Logistics\Office\Rules;

use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Office\FleetScreen;

/** Who may open and use Logistics' vehicles, and which records they see. */
class DeliveryVehicleRules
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

        return DeliveryVehicle::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
