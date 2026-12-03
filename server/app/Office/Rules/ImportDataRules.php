<?php

namespace App\Office\Rules;

use App\Domain\Imports\ImportService;
use App\Support\Erp;

/** Who may open and use ImportData's screens, and which records they see (moved from the classic class, part 3). */
class ImportDataRules
{
    public static function canAccess(): bool
    {
        $user = Erp::user();

        return $user !== null && app(ImportService::class)->available($user) !== [];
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
