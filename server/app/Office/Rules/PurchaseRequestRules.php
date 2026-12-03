<?php

namespace App\Office\Rules;

use App\Models\PurchaseRequest;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use PurchaseRequestResource's screens, and which records they see (moved from the classic class, part 3). */
class PurchaseRequestRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('purchasing.request') || Erp::canAnywhere('purchasing.manage');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('purchasing.request');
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
        $ids = [];
        foreach (['purchasing.request', 'purchasing.manage'] as $p) {
            $b = Erp::branchIds($p);
            if ($b === null) {
                $ids = null;
                break;
            }
            $ids = array_merge($ids, $b);
        }

        return PurchaseRequest::query()->with('warehouse')->withCount('lines')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
