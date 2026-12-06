<?php

namespace Modules\Fashion\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Fashion\Models\Alteration;

/** Who may open and use AlterationResource's screens, and which records they see (moved from the classic class, part 3). */
class AlterationRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('fashion.alterations') && ModuleService::enabledAnywhere('fashion');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('fashion.alterations');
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
        $ids = Erp::branchIds('fashion.alterations');

        return Alteration::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
