<?php

namespace Modules\Pharmacy\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Pharmacy\Domain\NhisClaims;
use Modules\Pharmacy\Models\NhisClaim;

/** Who may open and use NhisClaimResource's screens, and which records they see (moved from the classic class, part 3). */
class NhisClaimRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere(NhisClaims::PERMISSION) && ModuleService::enabledAnywhere('pharmacy');
    }

    public static function canCreate(): bool
    {
        return false; // "Prepare a claim"
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    /** Only the branches the person may claim for. */
    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds(NhisClaims::PERMISSION);

        return NhisClaim::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    /** @return array<string, string> */
    public static function branches(): array
    {
        $ids = Erp::branchIds(NhisClaims::PERMISSION);

        return Branch::where('is_active', true)->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('name')->pluck('name', 'id')->all();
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
