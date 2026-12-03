<?php

namespace App\Office\Rules;

use App\Models\CrmDeal;
use App\Support\Ui\CrmUi;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use CrmDealResource's screens, and which records they see (moved from the classic class, part 3). */
class CrmDealRules
{
    public static function canViewAny(): bool
    {
        return CrmUi::canView();
    }

    public static function canCreate(): bool
    {
        return CrmUi::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        return CrmUi::canManage() && $record->status === 'open';
    }

    public static function canDelete(Model $record): bool
    {
        return false; // closed as won or lost
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(CrmUi::scope(CrmDeal::query()->with(['stage', 'customer', 'lead', 'owner', 'order'])));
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
