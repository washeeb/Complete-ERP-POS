<?php

namespace Modules\Restaurant\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Restaurant\Models\DiningTable;

/** Who may open and use DiningTableResource's screens, and which records they see (moved from the classic class, part 3). */
class DiningTableRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('restaurant.manage') && ModuleService::enabledAnywhere('restaurant');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('restaurant.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('restaurant.manage', $record->branch_id ? Branch::find($record->branch_id) : null);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // bills reference tables; switch a table off instead
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('restaurant.manage');

        return DiningTable::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
