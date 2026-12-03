<?php

namespace App\Office\Rules;

use App\Models\StockCount;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use StockCountResource's screens, and which records they see (moved from the classic class, part 3). */
class StockCountRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.count') || Erp::canAnywhere('stock.count.approve');
    }

    public static function canCreate(): bool
    {
        return false; // started with the "Start a count" action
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
        $a = Erp::branchIds('stock.count');
        $b = Erp::branchIds('stock.count.approve');
        $ids = $a === null || $b === null ? null : array_values(array_unique([...$a, ...$b]));

        return StockCount::query()->with('warehouse', 'bin')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->where('status', 'submitted')->count();

        return $n ? (string) $n : null;
    }

    /** Expected figures are hidden from counters on a blind count until it is submitted. */
    public static function showsExpected(StockCount $c): bool
    {
        return ! $c->blind || $c->status !== 'counting' || Erp::can('stock.count.approve', $c->warehouse);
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
