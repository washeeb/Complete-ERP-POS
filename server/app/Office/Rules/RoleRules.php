<?php

namespace App\Office\Rules;

use App\Models\Role;
use App\Models\RoleAssignment;
use App\Security\RoleCatalog;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use RoleResource's screens, and which records they see (moved from the classic class, part 3). */
class RoleRules
{
    public static function canViewAny(): bool
    {
        return Erp::can('admin.users.view');
    }

    public static function canCreate(): bool
    {
        return Erp::can('admin.roles.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('admin.roles.manage') && $record->security_level <= Erp::user()->security_level;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Roles of industries not switched on here are left out, unless someone already holds them. */
    public static function getEloquentQuery(): Builder
    {
        $hidden = RoleCatalog::hiddenKeys();

        return Role::query()->when($hidden, fn ($q) => $q->where(fn ($q) => $q->whereNotIn('key', $hidden)
            ->orWhereIn('id', RoleAssignment::query()->select('role_id'))));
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
