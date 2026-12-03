<?php

namespace App\Office\Rules;

use App\Models\SupportReport;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SupportReportResource's screens, and which records they see (moved from the classic class, part 3). */
class SupportReportRules
{
    public static function canViewAny(): bool
    {
        return Erp::can('support.view');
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
        $n = SupportReport::where('status', 'open')->count();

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

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return SupportReport::query();
    }
}
