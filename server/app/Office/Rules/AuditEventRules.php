<?php

namespace App\Office\Rules;

use App\Models\AuditEvent;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use AuditEventResource's screens, and which records they see (moved from the classic class, part 3). */
class AuditEventRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('audit.view');
    }

    public static function canView(Model $record): bool
    {
        return Erp::can('audit.view') || ($record->branch_id && in_array($record->branch_id, Erp::branchIds('audit.view') ?? [], true));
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
        // Branch-scoped viewers see their branches' rows only; company-wide rows need a company-wide grant.
        $ids = Erp::branchIds('audit.view');

        return AuditEvent::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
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
