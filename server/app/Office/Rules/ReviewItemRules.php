<?php

namespace App\Office\Rules;

use App\Models\ReviewItem;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use ReviewItemResource's screens, and which records they see (moved from the classic class, part 3). */
class ReviewItemRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('sync.review');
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

    public static function getNavigationBadge(): ?string
    {
        $ids = Erp::branchIds('sync.review');
        $n = ReviewItem::where('status', 'open')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))->count();

        return $n ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('sync.review');

        return ReviewItem::query()->with('branch')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
