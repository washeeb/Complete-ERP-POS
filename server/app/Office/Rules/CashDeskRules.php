<?php

namespace App\Office\Rules;

use App\Domain\Pos\CashControl;
use App\Support\Erp;

/** Who may open and use CashDesk's screens, and which records they see (moved from the classic class, part 3). */
class CashDeskRules
{
    public static function canAccess(): bool
    {
        $u = Erp::user();

        return $u && app(CashControl::class)->enabled($u->tenant_id)
            && (Erp::canAnywhere('cash.vault.issue') || Erp::canAnywhere('cash.vault.receive') || Erp::canAnywhere('cash.view'));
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
