<?php

namespace App\Office\Rules;

use App\Models\Vendor\VendorLicense;

/** Who may open and use SupportConsole's screens, and which records they see (moved from the classic class, part 3). */
class SupportConsoleRules
{
    /** A report older than this means the server (or its internet, or its scheduler) is down. */
    public const SILENT_HOURS = 3;

    /** 'fail', 'silent', 'warning', 'ok' or 'none' (never reported: an older version, or sharing switched off). */
    public static function state(VendorLicense $l): string
    {
        if (! $l->health_at) {
            return 'none';
        }
        if ($l->health_at->lt(now()->subHours(self::SILENT_HOURS))) {
            return 'silent';
        }
        $statuses = collect($l->health['checks'] ?? [])->pluck('status');

        return $statuses->contains('fail') ? 'fail' : ($statuses->contains('warning') || ($l->health['devices']['with_problems'] ?? 0) > 0 ? 'warning' : 'ok');
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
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
