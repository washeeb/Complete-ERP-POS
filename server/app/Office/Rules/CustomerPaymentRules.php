<?php

namespace App\Office\Rules;

use App\Models\CustomerPayment;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use CustomerPaymentResource's screens, and which records they see (moved from the classic class, part 3). */
class CustomerPaymentRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('receivables.view') || Erp::canAnywhere('receivables.collect');
    }

    public static function canCreate(): bool
    {
        return false;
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
        $a = Erp::branchIds('receivables.view');
        $b = Erp::branchIds('receivables.collect');
        $ids = $a === null || $b === null ? null : array_values(array_unique([...$a, ...$b]));

        return CustomerPayment::query()->with('customer')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
