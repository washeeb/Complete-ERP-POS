<?php

namespace Modules\RetailWholesale\Office\Rules;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\RetailWholesale\Office\RebateScreen;

/** Who may open Wholesale's rebates page (trade.view where wholesale is on), and which rebates they see. */
class RebateRules
{
    public static function canViewAny(): bool
    {
        return RebateScreen::canView();
    }

    public static function canCreate(): bool
    {
        return RebateScreen::canChange();
    }

    public static function canEdit(Model $record): bool
    {
        return RebateScreen::canChange() && $record->status === 'proposed';
    }

    public static function canDelete(Model $record): bool
    {
        return false; // cancel instead
    }

    public static function getEloquentQuery(): Builder
    {
        return RebateScreen::rebates();
    }

    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    public static function canView(Model $record): bool
    {
        return true;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return true;
    }

    /** Rebates worked out and waiting for a manager. */
    public static function getNavigationBadge(): ?string
    {
        if (! RebateScreen::canChange()) {
            return null;
        }
        $n = RebateScreen::rebates()->where('status', 'proposed')->count();

        return $n ? (string) $n : null;
    }
}
