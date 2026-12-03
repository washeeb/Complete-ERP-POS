<?php

namespace App\Office\Rules;

/** Who may open and use IotClouds's screens, and which records they see (moved from the classic class, part 3). */
class IotCloudsRules
{
    public static function canAccess(): bool
    {
        return IotSensorRules::allowed('iot.manage');
    }

    protected static bool $shouldRegisterNavigation = true;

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
