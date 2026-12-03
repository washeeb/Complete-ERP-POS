<?php

namespace App\Office\Rules;

use App\Domain\Org\MergeService;
use App\Support\Erp;

/** Who may open and use PossibleDuplicates's screens, and which records they see (moved from the classic class, part 3). */
class PossibleDuplicatesRules
{
    public static function canAccess(): bool
    {
        $merges = app(MergeService::class);

        return collect(array_keys(MergeService::KINDS))->contains(fn ($kind) => $merges->allowed(Erp::user(), $kind));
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
