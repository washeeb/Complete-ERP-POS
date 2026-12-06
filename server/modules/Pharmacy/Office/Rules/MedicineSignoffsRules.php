<?php

namespace Modules\Pharmacy\Office\Rules;

/** Who may open and use MedicineSignoffs's screens, and which records they see (moved from the classic class, part 3). */
class MedicineSignoffsRules
{
    public static function canAccess(): bool
    {
        return PrescriptionRules::canViewAny();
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
