<?php

namespace App\Office\Rules;

use App\Models\OfficeReturn;
use App\Models\Sale;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use OfficeReturnResource's screens, and which records they see (moved from the classic class, part 3). */
class OfficeReturnRules
{
    /** Follows the industry in view (owner 2026-11-09: every industry independent). */
    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(OfficeReturn::query());
    }

    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('returns.office') || Erp::canAnywhere('returns.office.approve');
    }

    public static function canCreate(): bool
    {
        return false; // started from the sale
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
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
