<?php

namespace Modules\Pharmacy\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Pharmacy\Models\DrugInteraction;

/** Who may open and use DrugInteractionResource's screens, and which records they see (moved from the classic class, part 3). */
class DrugInteractionRules
{
    public static function canViewAny(): bool
    {
        return (Erp::canAnywhere('pharmacy.manage') || Erp::canAnywhere('pharmacy.dispense')) && ModuleService::enabledAnywhere('pharmacy');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('pharmacy.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('pharmacy.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // a rule that no longer applies is set to "minor" with a note, so past warnings stay explainable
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
        return DrugInteraction::query();
    }
}
