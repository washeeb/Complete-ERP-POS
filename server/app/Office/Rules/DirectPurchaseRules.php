<?php

namespace App\Office\Rules;

use App\Domain\Purchasing\DirectPurchases;
use App\Models\DirectPurchase;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use DirectPurchaseResource's screens, and which records they see (moved from the classic class, part 3). */
class DirectPurchaseRules
{
    /** Follows the industry in view (owner 2026-11-09: every industry independent). */
    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(DirectPurchase::query());
    }

    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('purchasing.direct') || Erp::canAnywhere('purchasing.direct.approve');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('purchasing.direct');
    }

    /** A draft; or, waiting for approval, by whoever prepared it or an approver (corrections without typing it again). */
    public static function canEdit(Model $record): bool
    {
        return match ($record->status) {
            'draft' => Erp::canAnywhere('purchasing.direct'),
            'submitted' => ($actor = Erp::actor()) !== null && app(DirectPurchases::class)->mayCorrect($actor, $record),
            default => false,
        };
    }

    public static function canDelete(Model $record): bool
    {
        return false;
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
