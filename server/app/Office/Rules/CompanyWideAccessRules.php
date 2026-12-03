<?php

namespace App\Office\Rules;

use App\Domain\Access\AccessService;
use App\Models\Role;
use App\Models\RoleAssignment;
use App\Security\ScopeType;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use CompanyWideAccess's screens, and which records they see (moved from the classic class, part 3). */
class CompanyWideAccessRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('admin.roles.manage');
    }

    public static function getNavigationBadge(): ?string
    {
        return ($n = self::query()->whereNotIn('role_id', self::allowedRoles())->count()) > 0 ? (string) $n : null;
    }

    private static function query(): Builder
    {
        return RoleAssignment::query()->active()->whereIn('scope_type', [ScopeType::Tenant, ScopeType::LegalEntity]);
    }

    /** @return list<string> */
    private static function allowedRoles(): array
    {
        return Role::all()->filter(fn (Role $r) => AccessService::mayBeCompanyWide($r))->modelKeys();
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
