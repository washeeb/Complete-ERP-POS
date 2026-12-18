<?php

namespace Modules\Logistics\Office\Rules;

use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Logistics\Models\DeliveryZone;
use Modules\Logistics\Office\LogisticsScreen;

/** Who may open and use Logistics' delivery zones, and which records they see. */
class DeliveryZoneRules
{
    public static function canViewAny(): bool
    {
        return LogisticsScreen::canZones();
    }

    public static function canCreate(): bool
    {
        return LogisticsScreen::canZones();
    }

    public static function canEdit(Model $record): bool
    {
        return LogisticsScreen::canZones();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('logistics.setup');

        return DeliveryZone::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
