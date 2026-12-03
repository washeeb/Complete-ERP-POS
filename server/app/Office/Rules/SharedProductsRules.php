<?php

namespace App\Office\Rules;

use App\Models\Industry;
use App\Support\Erp;
use App\Support\IndustryContext;

/** Who may open and use SharedProductsPage's screens, and which records they see (moved from the classic class, part 3). */
class SharedProductsRules
{
    public static function canAccess(): bool
    {
        $user = Erp::user();

        return $user !== null && Erp::canAnywhere('catalog.manage') && IndustryContext::companyWide($user) && Industry::licensed()->exists();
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
