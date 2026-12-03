<?php

namespace App\Office\Rules;

use App\Models\User;
use App\Support\Erp;
use App\Support\IndustryContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use UserResource's screens, and which records they see (moved from the classic class, part 3). */
class UserRules
{
    public static function canViewAny(): bool
    {
        return Erp::can('admin.users.view');
    }

    public static function canCreate(): bool
    {
        return Erp::can('admin.users.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('admin.users.manage') && $record->security_level <= Erp::user()->security_level;
    }

    public static function canDelete(Model $record): bool
    {
        return false; // deactivate instead: users are named on audit history
    }

    public static function getEloquentQuery(): Builder
    {
        // Users are not tenant-scoped by a global scope (auth needs them first), so filter here.
        // An industry shows only its own staff; company-wide people only under "All industries" (owner 2026-11-09).
        return IndustryContext::userScope(User::query()->where('tenant_id', Erp::user()?->tenant_id));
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
