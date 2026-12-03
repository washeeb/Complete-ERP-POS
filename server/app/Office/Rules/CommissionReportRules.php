<?php

namespace App\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;

/** Who may open and use CommissionReport's screens, and which records they see (moved from the classic class, part 3). */
class CommissionReportRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('services.commissions') && ModuleService::enabledAnywhere('services');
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
