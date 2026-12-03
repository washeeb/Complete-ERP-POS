<?php

namespace App\Office\Rules;

use App\Models\Supplier;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SupplierResource's screens, and which records they see (moved from the classic class, part 3). */
class SupplierRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('purchasing.view') || Erp::can('suppliers.manage');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('suppliers.manage'); // suppliers serve the whole company
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('suppliers.manage'); // suppliers serve the whole company
    }

    public static function canDelete(Model $record): bool
    {
        return false; // set inactive instead: orders and receipts refer to suppliers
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
        return Supplier::query();
    }
}
