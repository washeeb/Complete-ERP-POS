<?php

namespace App\Office\Rules;

use App\Models\SavedReport;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SavedReportResource's screens, and which records they see (moved from the classic class, part 3). */
class SavedReportRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('reports.build');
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
        $me = Erp::user()?->id;

        return SavedReport::query()->where(fn ($q) => $q->where('owner_id', $me)->orWhere('shared', true));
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
