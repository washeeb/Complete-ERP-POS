<?php

namespace App\Office\Rules;

use App\Models\LegalEntity;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use LegalEntityResource's screens, and which records they see (moved from the classic class, part 3). */
class LegalEntityRules
{
    public static function canViewAny(): bool
    {
        return Erp::can('setup.company.manage') || Erp::canAnywhere('finance.view');
    }

    public static function canCreate(): bool
    {
        return Erp::can('setup.company.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('setup.company.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // its books and receipts point at it; switch it off instead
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

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return LegalEntity::query();
    }
}
