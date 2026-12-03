<?php

namespace App\Office\Rules;

use App\Models\MomoCharge;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use MomoChargeResource's screens, and which records they see (moved from the classic class, part 3). */
class MomoChargeRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('payments.momo.manage') || Erp::canAnywhere('cash.view');
    }

    public static function canCreate(): bool
    {
        return false; // sent from the till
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
        $ids = Erp::canAnywhere('payments.momo.manage') ? Erp::branchIds('payments.momo.manage') : Erp::branchIds('cash.view');

        return MomoCharge::query()->with(['branch', 'device', 'sale'])->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
