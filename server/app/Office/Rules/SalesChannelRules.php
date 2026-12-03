<?php

namespace App\Office\Rules;

use App\Models\SalesChannel;
use App\Support\Erp;
use App\Support\Ui\IndustryScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SalesChannelResource's screens, and which records they see (moved from the classic class, part 3). */
class SalesChannelRules
{
    /** Follows the industry in view (owner 2026-11-09: every industry independent). */
    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(SalesChannel::query());
    }

    public static function canViewAny(): bool
    {
        return Erp::can('channels.manage');
    }

    public static function canCreate(): bool
    {
        return Erp::can('channels.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::can('channels.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false; // pause instead: orders and mappings refer to the channel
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
