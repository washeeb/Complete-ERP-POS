<?php

namespace Modules\Pharmacy\Office\Rules;

use App\Support\Erp;

/** Who may open and use PharmacyPanel's screens, and which records they see (moved from the classic class, part 3). */
class PharmacyPanelRules
{
    public static function canView(): bool
    {
        return Erp::canAnywhere('pharmacy.dispense') || Erp::canAnywhere('pharmacy.manage');
    }

    protected static bool $shouldRegisterNavigation = true;
}
