<?php

namespace Modules\Pharmacy\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Pharmacy\Models\Prescription;

/** Who may open and use PrescriptionResource's screens, and which records they see (moved from the classic class, part 3). */
class PrescriptionRules
{
    public static function canViewAny(): bool
    {
        return (Erp::canAnywhere('pharmacy.dispense') || Erp::canAnywhere('pharmacy.manage')) && ModuleService::enabledAnywhere('pharmacy');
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

    /** Branches where the person dispenses or manages the pharmacy (null = every branch). */
    public static function branchIds(): ?array
    {
        $ids = [];
        foreach (['pharmacy.dispense', 'pharmacy.manage'] as $p) {
            if (! Erp::canAnywhere($p)) {
                continue;
            }
            $b = Erp::branchIds($p);
            if ($b === null) {
                return null;
            }
            $ids = array_merge($ids, $b);
        }

        return array_values(array_unique($ids));
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = self::branchIds();

        return Prescription::query()->with('customer', 'sale')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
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
