<?php

namespace App\Office\Rules;

use App\Domain\Access\OwnerSeparation;
use App\Models\AuditEvent;
use App\Models\User;
use App\Security\SecurityLevel;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Who may open and use ItActivity's screens, and which records they see (moved from the classic class, part 3). */
class ItActivityRules
{
    /** Technical changes, whoever made them (audit actions). */
    public const TECHNICAL = ['access.%', 'access_request.%', 'api_client.%', 'backup.%', 'computer.%', 'device.%', 'license.%', 'module.%', 'remote.%',
        'role.%', 'setting.changed', 'support.%', 'sync.%', 'user.%', 'auth.mfa_%', 'auth.passkey_added', 'auth.passkey_removed', 'auth.not_me', 'auth.new_computer'];

    /** A person's own screen preferences: not a technical change. */
    private const PERSONAL = ['user.dashboard_changed', 'user.favourites_changed'];

    public static function canAccess(): bool
    {
        $u = Erp::user();

        return $u !== null && ($u->isSupport() || OwnerSeparation::isOwnerAccount($u) || Erp::can('audit.view'));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = self::query()->where('occurred_at', '>=', now()->subDays(7))->count();

        return $n ? (string) $n : null;
    }

    /** IT and support accounts: the support account, and anyone who holds or held a technical role. */
    public static function technicalPeople(): array
    {
        $tenant = Erp::user()?->tenant_id;

        return User::where('tenant_id', $tenant)->where(fn ($q) => $q->where('security_level', '>=', SecurityLevel::Platform->value)
            ->orWhereIn('id', DB::table('role_assignments as g')->join('roles as r', 'r.id', '=', 'g.role_id')->where('r.is_technical', true)->select('g.user_id')))
            ->pluck('id')->all();
    }

    public static function query(): Builder
    {
        $people = self::technicalPeople();

        return AuditEvent::query()->whereNotIn('action', self::PERSONAL)
            ->where(fn ($q) => $q->whereIn('actor_id', $people ?: ['00000000-0000-0000-0000-000000000000'])
                ->orWhere(fn ($t) => collect(self::TECHNICAL)->each(fn ($a) => $t->orWhere('action', 'like', $a))));
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
