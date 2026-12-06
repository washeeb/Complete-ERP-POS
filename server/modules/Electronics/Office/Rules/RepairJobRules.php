<?php

namespace Modules\Electronics\Office\Rules;

use App\Domain\Modules\ModuleService;
use Modules\Electronics\Models\RepairJob;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use RepairJobResource's screens, and which records they see (moved from the classic class, part 3). */
class RepairJobRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('electronics.repairs') && ModuleService::enabledAnywhere('electronics');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('electronics.repairs');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // progress through the actions; the log keeps the story
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('electronics.repairs');

        return RepairJob::query()->with('lines')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
