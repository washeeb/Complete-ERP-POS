<?php

namespace App\Office\Rules;

use App\Models\MaintenanceOrder;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use App\Support\Ui\ServiceUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use MaintenanceOrderResource's screens, and which records they see (moved from the classic class, part 3). */
class MaintenanceOrderRules
{
    public static function canViewAny(): bool
    {
        return ServiceUi::can('maintenance.view');
    }

    public static function canCreate(): bool
    {
        return ServiceUi::can('maintenance.work');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // worked from its page
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        if (! ServiceUi::can('maintenance.work')) {
            return null;
        }
        $n = MaintenanceOrder::where('assigned_to', Erp::user()?->id)->whereIn('status', ['open', 'working', 'waiting'])->count();

        return $n ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(ServiceUi::maintenance(MaintenanceOrder::query()->with(['asset', 'assignee'])));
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
}
