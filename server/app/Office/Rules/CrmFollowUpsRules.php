<?php

namespace App\Office\Rules;

use App\Models\CrmActivity;
use App\Support\Erp;
use App\Support\Ui\CrmUi;

/** Who may open and use CrmFollowUps's screens, and which records they see (moved from the classic class, part 3). */
class CrmFollowUpsRules
{
    public static function canAccess(): bool
    {
        return CrmUi::canView();
    }

    public static function getNavigationBadge(): ?string
    {
        if (! CrmUi::canView()) {
            return null;
        }
        $n = CrmActivity::whereNull('done_at')->where('assigned_to', Erp::user()?->id)->where('due_at', '<=', now()->endOfDay())->count();

        return $n ? (string) $n : null;
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
