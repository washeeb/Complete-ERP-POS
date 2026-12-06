<?php

namespace Modules\Fashion\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Fashion\Models\Style;

/** Who may open and use StyleResource's screens, and which records they see (moved from the classic class, part 3). */
class StyleRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('catalog.view') && ModuleService::enabledAnywhere('fashion');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('catalog.manage') && config('erp.node.role') !== 'branch';
    }

    public static function canEdit(Model $record): bool
    {
        return self::canCreate();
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
        return Style::query();
    }
}
