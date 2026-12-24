<?php

namespace App\Office\Rules;

use App\Domain\Org\OwnLists;
use App\Support\Erp;

/** Who may add to the lists people choose from: each list its own permission, company-wide, at head office. */
class OwnListsRules
{
    /** @return list<string> the lists this person may change */
    public static function lists(): array
    {
        if (config('erp.node.role') === 'branch') {
            return []; // they come from head office
        }

        return array_values(array_filter(array_keys(OwnLists::LISTS), fn ($l) => Erp::can(OwnLists::LISTS[$l]['permission']) && OwnLists::inUse($l)));
    }

    public static function canLeaveTypes(): bool
    {
        return config('erp.node.role') !== 'branch' && Erp::can('hr.manage') && LeaveRequestRules::canViewAny();
    }

    public static function canAccess(): bool
    {
        return self::canLeaveTypes() || self::lists() !== [];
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
