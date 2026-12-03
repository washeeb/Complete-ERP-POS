<?php

namespace App\Office\Rules;

use App\Models\Tenant;
use App\Support\Erp;

/** Who may open and use SetupWizard's screens, and which records they see (moved from the classic class, part 3). */
class SetupWizardRules
{
    public static function shouldRegisterNavigation(): bool
    {
        $user = Erp::user();

        return $user && ! Tenant::find($user->tenant_id)?->isSetUp() && Erp::can('setup.company.manage');
    }

    public static function canAccess(): bool
    {
        return Erp::can('setup.company.manage');
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
