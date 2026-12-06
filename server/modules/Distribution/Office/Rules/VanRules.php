<?php

namespace Modules\Distribution\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Models\Warehouse;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use VanResource's screens, and which records they see (moved from the classic class, part 3). */
class VanRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.view') && ModuleService::enabledAnywhere('distribution');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('setup.company.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('setup.company.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('stock.view');

        return Warehouse::query()->where('is_van', true)->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
