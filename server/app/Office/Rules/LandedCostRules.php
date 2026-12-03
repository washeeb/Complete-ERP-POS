<?php

namespace App\Office\Rules;

use App\Models\LandedCost;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use LandedCostResource's screens, and which records they see (moved from the classic class, part 3). */
class LandedCostRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('payables.view') || Erp::canAnywhere('purchasing.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false; // posted once; a correction is another landed cost
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(LandedCost::query()->with('charges'));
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
