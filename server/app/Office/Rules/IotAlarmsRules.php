<?php

namespace App\Office\Rules;

use App\Models\IotAlarm;

/** Who may open and use IotAlarms's screens, and which records they see (moved from the classic class, part 3). */
class IotAlarmsRules
{
    public static function canAccess(): bool
    {
        return IotSensorRules::allowed('iot.view');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! self::canAccess()) {
            return null;
        }
        $n = IotSensorRules::scoped(IotAlarm::query())->where('status', 'open')->count();

        return $n ? (string) $n : null;
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
