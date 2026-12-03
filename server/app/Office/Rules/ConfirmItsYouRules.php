<?php

namespace App\Office\Rules;

use App\Domain\Support\Actor;
use App\Domain\Support\AuditLog;
use App\Models\User;
use App\Security\Reconfirm;
use App\Support\Erp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Who may open and use ConfirmItsYou's screens, and which records they see (moved from the classic class, part 3). */
class ConfirmItsYouRules
{
    public static function canAccess(): bool
    {
        return Erp::user() !== null;
    }

    public static function confirmed(User $user, string $how): void
    {
        Reconfirm::mark();
        DB::transaction(fn () => app(AuditLog::class)->record(Actor::user($user, 'web'), 'auth.reconfirmed', $user, [], 'Confirmed it is them before a payment ('.Str::lower($how).')'));
    }

    protected static bool $shouldRegisterNavigation = false;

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
