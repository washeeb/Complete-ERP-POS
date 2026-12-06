<?php

namespace Modules\Restaurant\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Restaurant\Models\DiningOrder;

/** Who may open and use DiningOrderResource's screens, and which records they see (moved from the classic class, part 3). */
class DiningOrderRules
{
    public static function canViewAny(): bool
    {
        return (Erp::canAnywhere('restaurant.manage') || Erp::canAnywhere('restaurant.void')) && ModuleService::enabledAnywhere('restaurant');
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
        $a = Erp::branchIds('restaurant.manage');
        $b = Erp::branchIds('restaurant.void');
        $all = ($a === null && Erp::canAnywhere('restaurant.manage')) || ($b === null && Erp::canAnywhere('restaurant.void'));

        return DiningOrder::query()->with(['table', 'items'])->when(! $all, fn ($q) => $q->whereIn('branch_id', array_merge($a ?? [], $b ?? [])));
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
