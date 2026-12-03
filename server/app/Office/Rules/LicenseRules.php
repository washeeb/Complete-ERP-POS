<?php

namespace App\Office\Rules;

use App\Support\Erp;

/** Who may open and use LicensePage's screens, and which records they see (moved from the classic class, part 3). */
class LicenseRules
{
    public static function canAccess(): bool
    {
        return Erp::user() !== null; // everyone sees why the system is locked; only the owner/GM can change it
    }

    public static function shouldRegisterNavigation(): bool
    {
        return Erp::canAnywhere('setup.company.manage');
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
