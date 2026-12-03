<?php

namespace App\Office\Rules;

use App\Models\SalesOrder;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SalesOrderResource's screens, and which records they see (moved from the classic class, part 3). */
class SalesOrderRules
{
    public const PAYMENT_STATUSES = ['paid' => 'Paid', 'pay_at_pickup' => 'Pay at pickup', 'unpaid' => 'Unpaid', 'refunded' => 'Refunded'];

    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('orders.view');
    }

    public static function canCreate(): bool
    {
        return false; // orders come from channels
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
        $ids = Erp::branchIds('orders.view');

        return SalesOrder::query()->with('channel', 'branch')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = static::getEloquentQuery()->whereIn('status', ['pending', 'confirmed', 'ready'])->count();

        return $n ? (string) $n : null;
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
