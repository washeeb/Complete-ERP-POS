<?php

namespace App\Office\Rules;

use App\Domain\Licensing\Vendor\SupportConsole;
use App\Domain\Licensing\Vendor\VendorLicensing;
use App\Models\Vendor\VendorLicense;

/** Who may open the support console (Licences → Support console on the licence server), and each client's state. */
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

    /** Only SyncLytics staff on the licence server (restored 2026-12-03); a client's own server has no licences. */
    public static function canAccess(): bool
    {
        return VendorLicensing::allowed(auth()->user());
    }

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** How many clients need a call: a failing check, or no report for SILENT_HOURS. */
    public static function getNavigationBadge(): ?string
    {
        $n = SupportConsole::licences()->filter(fn (VendorLicense $l) => in_array(self::state($l), ['fail', 'silent'], true))->count();

        return $n ? (string) $n : null;
    }
}
