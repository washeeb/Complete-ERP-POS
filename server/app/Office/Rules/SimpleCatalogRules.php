<?php

namespace App\Office\Rules;

use App\Support\Erp;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SimpleCatalogResource's screens, and which records they see (moved from the classic class, part 3). */
abstract class SimpleCatalogRules
{
    protected static string $viewPermission = 'catalog.view';

    protected static string $managePermission = 'catalog.manage';

    /** Price lists and pricing rules: an industry's price managers work on their industry's (owner 2026-11-09). */
    protected static bool $industryPricing = false;

    /** The industry a record belongs to, for $industryPricing (null = company-level). */
    public static function recordIndustry(Model $record): ?string
    {
        return $record->getAttribute('industry_id');
    }

    public static function canViewAny(): bool
    {
        return self::allowed(static::$viewPermission);
    }

    public static function canCreate(): bool
    {
        return self::allowed(static::$managePermission);
    }

    public static function canEdit(Model $record): bool
    {
        return static::$industryPricing ? Erp::canForIndustry(static::$managePermission, static::recordIndustry($record)) : self::allowed(static::$managePermission);
    }

    /**
     * Catalogue work (categories, brands, units) is open to stock people of any branch (owner 2026-11-03); pricing and
     * tax set-up stay with people who hold them for the whole company.
     */
    private static function allowed(string $permission): bool
    {
        return str_starts_with($permission, 'catalog.') || static::$industryPricing ? Erp::canAnywhere($permission) : Erp::can($permission);
    }

    public static function canDelete(Model $record): bool
    {
        return false; // referenced by products and history; deactivate or rename instead
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    /** The classic framework's default. */
    public static function canView(Model $record): bool
    {
        return true;
    }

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
