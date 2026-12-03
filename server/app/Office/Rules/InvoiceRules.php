<?php

namespace App\Office\Rules;

use App\Models\Invoice;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use InvoiceResource's screens, and which records they see (moved from the classic class, part 3). */
class InvoiceRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('sales.orders.view') || Erp::canAnywhere('receivables.view');
    }

    public static function canCreate(): bool
    {
        return false; // raised by deliveries
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $a = Erp::branchIds('sales.orders.view');
        $b = Erp::branchIds('receivables.view');
        $ids = $a === null || $b === null ? null : array_values(array_unique([...$a, ...$b]));

        return Invoice::query()->with('customer')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
