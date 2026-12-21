<?php

namespace App\Office\Rules;

use App\Domain\Office\ClockDevicesScreen;
use App\Models\ClockDevice;
use App\Models\ClockScan;
use App\Support\Erp;

/** Who sees the clock-in devices (paid add-on): HR sets them up; branch managers see their branches' devices and scans. */
class ClockDevicesRules
{
    public static function canAccess(): bool
    {
        return ClockDevicesScreen::canView();
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** Devices not working (quiet, or this server cannot reach them), and numbers waiting for an employee (for HR). */
    public static function getNavigationBadge(): ?string
    {
        if (! self::canAccess()) {
            return null;
        }
        $b = Erp::canAnywhere('clock.manage') ? Erp::branchIds('clock.manage') : Erp::branchIds('attendance.manage');
        $devices = ClockDevice::where('is_active', true)->whereNull('archived_at')->when($b !== null, fn ($q) => $q->whereIn('branch_id', $b))->get()
            ->filter(fn (ClockDevice $d) => in_array($d->state(), ['quiet', 'error'], true))->count();
        $waiting = ClockDevicesScreen::canManage() ? ClockScan::where('status', 'unknown')->distinct()->count('clock_no') : 0;
        $n = $devices + $waiting;

        return $n ? (string) $n : null;
    }
}
