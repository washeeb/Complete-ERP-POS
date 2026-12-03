<?php

namespace App\Office\Rules;

use App\Models\Computer;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use ComputerResource's screens, and which records they see (moved from the classic class, part 3). */
class ComputerRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('audit.view');
    }

    public static function canCreate(): bool
    {
        return false;
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canViewAny(): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function canEdit(Model $record): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function canDelete(Model $record): bool
    {
        return true;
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

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return Computer::query();
    }
}
