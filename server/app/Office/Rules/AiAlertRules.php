<?php

namespace App\Office\Rules;

use App\Models\AiAlert;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use AiAlertResource's screens, and which records they see (moved from the classic class, part 3). */
class AiAlertRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('insights.view');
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
        $n = self::getEloquentQuery()->where('status', 'open')->whereIn('severity', ['high', 'warning'])->count();

        return $n ? (string) $n : null;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('insights.view');

        return AiAlert::query()
            ->when(! Erp::canAnywhere('insights.loss_prevention'), fn ($q) => $q->where('kind', '<>', 'loss'))
            ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids)); // company-wide alerts (margins, cash, staff) need a company-wide grant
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
