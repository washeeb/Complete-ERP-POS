<?php

namespace App\Office\Rules;

use App\Models\Rfq;
use App\Models\Supplier;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use RfqResource's screens, and which records they see (moved from the classic class, part 3). */
class RfqRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('purchasing.manage') || Erp::canAnywhere('purchasing.approve');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('purchasing.manage');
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
        $ids = [];
        foreach (['purchasing.manage', 'purchasing.approve'] as $p) {
            $b = Erp::branchIds($p);
            if ($b === null) {
                $ids = null;
                break;
            }
            $ids = array_merge($ids, $b);
        }

        return Rfq::query()->with('warehouse')->withCount(['lines', 'invitations', 'invitations as quoted_count' => fn ($q) => $q->where('status', 'quoted')])
            ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    /** Suppliers that may be asked: active, and approved when supplier controls are on (the service checks again). */
    public static function supplierOptions(): array
    {
        return Supplier::where('is_active', true)->where('status', '!=', 'blocked')->orderBy('name')->pluck('name', 'id')->all();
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
