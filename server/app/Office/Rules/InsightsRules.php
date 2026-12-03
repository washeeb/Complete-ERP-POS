<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use Insights's screens, and which records they see (moved from the classic class, part 3). */
class InsightsRules
{
    public const TABS = ['forecast' => 'Forecast & reorder', 'stock' => 'Stock health', 'customers' => 'Customers', 'pricing' => 'Pricing',
        'cash' => 'Cash flow', 'loss' => 'Loss prevention'];

    public static function canAccess(): bool
    {
        return Erp::canAnywhere('insights.view');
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
