<?php

namespace Modules\Services\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Services\Models\Membership;

/** Who may open and use MembershipResource's screens, and which records they see (moved from the classic class, part 3). */
class MembershipRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('services.memberships') && ModuleService::enabledAnywhere('services');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('services.memberships');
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
        $ids = Erp::branchIds('services.memberships');

        return Membership::query()->with('plan:id,name,interval_months', 'customer:id,name,phone')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
