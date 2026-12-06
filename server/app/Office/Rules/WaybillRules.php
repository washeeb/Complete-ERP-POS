<?php

namespace App\Office\Rules;

use App\Domain\Inventory\WaybillService;
use App\Models\Waybill;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use WaybillResource's screens, and which records they see (moved from the classic class, part 3). */
class WaybillRules
{
    public static function canViewAny(): bool
    {
        return collect(WaybillService::PERMISSIONS)->contains(fn ($p) => Erp::canAnywhere($p)) || Erp::canAnywhere('stock.view');
    }

    public static function canCreate(): bool
    {
        return collect(WaybillService::PERMISSIONS)->contains(fn ($p) => Erp::canAnywhere($p));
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

        return Waybill::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
