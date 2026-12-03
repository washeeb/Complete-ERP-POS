<?php

namespace App\Office\Rules;

use App\Models\SupplierInvoice;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SupplierInvoiceResource's screens, and which records they see (moved from the classic class, part 3). */
class SupplierInvoiceRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('payables.view') || Erp::canAnywhere('payables.manage');
    }

    public static function canCreate(): bool
    {
        return false; // they come from the supplier portal
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $n = SupplierInvoice::where('status', 'received')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::owner(SupplierInvoice::query()->with(['supplier', 'purchaseOrder', 'bill']), 'supplier');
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
}
