<?php

namespace Modules\RetailWholesale\Office\Rules;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Office\TradeScreen;

/** Who may open and use Wholesale's trade accounts, and which records they see. */
class TradeAccountRules
{
    public static function canViewAny(): bool
    {
        return TradeScreen::canView();
    }

    public static function canCreate(): bool
    {
        return TradeScreen::canChange();
    }

    public static function canEdit(Model $record): bool
    {
        return TradeScreen::canChange();
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        return TradeAccount::query();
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

    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
