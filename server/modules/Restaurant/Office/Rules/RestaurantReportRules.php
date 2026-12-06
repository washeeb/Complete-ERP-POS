<?php

namespace Modules\Restaurant\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;

/** Who may open and use RestaurantReport's screens, and which records they see (moved from the classic class, part 3). */
class RestaurantReportRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('restaurant.manage') && ModuleService::enabledAnywhere('restaurant');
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
