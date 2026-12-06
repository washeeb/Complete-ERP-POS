<?php

namespace Modules\Distribution\Office\Rules;

use App\Domain\Modules\ModuleService;
use Modules\Distribution\Models\RepTarget;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use RepTargetResource's screens, and which records they see (moved from the classic class, part 3). */
class RepTargetRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('distribution.routes') && ModuleService::enabledAnywhere('distribution');
    }

    public static function canCreate(): bool
    {
        return self::canViewAny();
    }

    public static function canEdit(Model $record): bool
    {
        return self::canViewAny();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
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
        return RepTarget::query();
    }
}
