<?php

namespace Modules\Services\Office\Rules;

use App\Domain\Modules\ModuleService;
use Modules\Services\Models\LicenceKey;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use LicenceKeyResource's screens, and which records they see (moved from the classic class, part 3). */
class LicenceKeyRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('services.licence_keys') && (ModuleService::enabledAnywhere('services') || ModuleService::enabledAnywhere('electronics'));
    }

    public static function canCreate(): bool
    {
        return false;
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
        $ids = Erp::branchIds('services.licence_keys');

        return LicenceKey::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
