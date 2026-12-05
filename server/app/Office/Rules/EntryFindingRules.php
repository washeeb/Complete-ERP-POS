<?php

namespace App\Office\Rules;

use App\Domain\Analytics\EntryChecks;
use App\Models\EntryFinding;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Who may open Insights → Check entries, and which findings they see: Owner and Superadmin always and everything;
 * others with insights.entry_checks unless the owner switched them off, for their branches (company-level findings,
 * with no branch, need a company-wide grant).
 */
class EntryFindingRules
{
    private static function checks(): EntryChecks
    {
        return app(EntryChecks::class);
    }

    public static function canViewAny(): bool
    {
        $u = auth()->user();

        return $u !== null && self::checks()->canSee($u);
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
        if (! self::canViewAny()) {
            return null;
        }
        $n = self::getEloquentQuery()->where('status', 'open')->where('severity', 'high')->count();

        return $n ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        $u = auth()->user();
        $ids = $u ? self::checks()->branchIds($u) : [];

        return EntryFinding::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids ?: ['00000000-0000-0000-0000-000000000000']));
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
