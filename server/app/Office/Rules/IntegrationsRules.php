<?php

namespace App\Office\Rules;

use App\Domain\Licensing\LicenseManager;
use App\Support\Erp;

/** Who may open and use IntegrationsPage's screens, and which records they see (moved from the classic class, part 3). */
class IntegrationsRules
{
    public const ADDON = 'integrations';

    public static function canAccess(): bool
    {
        return app(LicenseManager::class)->hasAddon(self::ADDON) && (Erp::can('admin.settings.manage') || Erp::can('messaging.manage'));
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
