<?php

namespace App\Office\Rules;

use App\Models\SupportAccessGrant;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SupportAccessGrantResource's screens, and which records they see (moved from the classic class, part 3). */
class SupportAccessGrantRules
{
    public static function canViewAny(): bool
    {
        return Erp::can('support.access.grant') || Erp::can('support.view');
    }

    public static function canCreate(): bool
    {
        return false; // the "Give support access" action, with its own form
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

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return SupportAccessGrant::query();
    }
}
