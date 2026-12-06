<?php

namespace Modules\Fashion\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;

/** Who may open and use StyleReport's screens, and which records they see (moved from the classic class, part 3). */
class StyleReportRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('sales.view') && ModuleService::enabledAnywhere('fashion');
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
