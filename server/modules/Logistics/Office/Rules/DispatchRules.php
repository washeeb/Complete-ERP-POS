<?php

namespace Modules\Logistics\Office\Rules;

use Modules\Logistics\Office\LogisticsScreen;

/** Who may open Logistics' dispatch board. */
class DispatchRules
{
    public static function canAccess(): bool
    {
        return LogisticsScreen::canView();
    }

    public static function shouldRegisterNavigation(): bool
    {
        return true;
    }

    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
