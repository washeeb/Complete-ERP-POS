<?php

namespace App\Office\Rules;

use App\Domain\Service\Maintenance;
use App\Models\MaintenanceAsset;
use App\Support\Ui\IndustryScope;
use App\Support\Ui\ServiceUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use MaintenanceAssetResource's screens, and which records they see (moved from the classic class, part 3). */
class MaintenanceAssetRules
{
    public static function canViewAny(): bool
    {
        return ServiceUi::can('maintenance.view');
    }

    public static function canCreate(): bool
    {
        return ServiceUi::can('maintenance.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return ServiceUi::can('maintenance.view'); // saving needs maintenance.manage (checked on save)
    }

    public static function canDelete(Model $record): bool
    {
        return false; // retired, kept with its history
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(ServiceUi::maintenance(MaintenanceAsset::query()->with(['branch', 'customer'])));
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
