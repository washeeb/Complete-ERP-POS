<?php

namespace Modules\Restaurant\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Restaurant\Models\ModifierGroup;

/** Who may open and use ModifierGroupResource's screens, and which records they see (moved from the classic class, part 3). */
class ModifierGroupRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('restaurant.manage') && ModuleService::enabledAnywhere('restaurant') && config('erp.node.role') !== 'branch';
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('restaurant.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('restaurant.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // switch it off instead; past bills keep the choices they were sold with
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

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return ModifierGroup::query();
    }
}
