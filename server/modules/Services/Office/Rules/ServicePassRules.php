<?php

namespace Modules\Services\Office\Rules;

use App\Domain\Modules\ModuleService;
use Modules\Services\Models\ServicePass;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use ServicePassResource's screens, and which records they see (moved from the classic class, part 3). */
class ServicePassRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('services.passes') && ModuleService::enabledAnywhere('services');
    }

    public static function canCreate(): bool
    {
        return false; // passes come from packs sold at the till and from memberships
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
        return IndustryScope::branches(ServicePass::query()->with('customer:id,name,phone'));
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
