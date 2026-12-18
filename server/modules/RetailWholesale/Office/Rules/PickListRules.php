<?php

namespace Modules\RetailWholesale\Office\Rules;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\RetailWholesale\Models\PickList;
use Modules\RetailWholesale\Office\PickScreen;

/** Who may open Wholesale's picking page (whoever may deliver in a store where wholesale is on), and which pick lists they see. */
class PickListRules
{
    public static function canViewAny(): bool
    {
        return PickScreen::canView();
    }

    public static function canCreate(): bool
    {
        return PickScreen::canView();
    }

    public static function canEdit(Model $record): bool
    {
        return PickScreen::canView() && in_array($record->status, PickList::OPEN, true);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // cancel instead
    }

    public static function getEloquentQuery(): Builder
    {
        return PickScreen::lists();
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

    /** Pick lists still being picked or packed. */
    public static function getNavigationBadge(): ?string
    {
        if (! PickScreen::canView()) {
            return null;
        }
        $n = PickScreen::lists()->whereIn('status', PickList::OPEN)->count();

        return $n ? (string) $n : null;
    }
}
