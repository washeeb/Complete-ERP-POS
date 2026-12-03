<?php

namespace App\Office\Rules;

use App\Models\AccessRequest;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use AccessRequestResource's screens, and which records they see (moved from the classic class, part 3). */
class AccessRequestRules
{
    public static function canViewAny(): bool
    {
        return Erp::can('admin.users.view') || Erp::can('admin.users.manage') || Erp::can('admin.roles.manage');
    }

    public static function canCreate(): bool
    {
        return false; // asked for from the user and role screens
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = AccessRequest::query()->waiting()->count();

        return $n ? (string) $n : null;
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
    public static function getEloquentQuery(): Builder
    {
        return AccessRequest::query();
    }
}
