<?php

namespace App\Office\Rules;

use App\Models\StockRequest;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use StockRequestResource's screens, and which records they see (moved from the classic class, part 3). */
class StockRequestRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('stock.request') || Erp::canAnywhere('stock.request.approve') || Erp::canAnywhere('stock.transfer');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('stock.request');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // cancel and ask again instead
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('stock.view');

        return StockRequest::query()->with('fromWarehouse', 'toWarehouse')
            ->when($ids !== null, fn ($q) => $q->where(fn ($q) => $q->whereIn('from_branch_id', $ids)->orWhereIn('to_branch_id', $ids)));
    }

    /** Requests waiting on the signed-in person's branches: to send, or to approve. */
    public static function getNavigationBadge(): ?string
    {
        $send = Erp::branchIds('stock.transfer');
        $approve = Erp::branchIds('stock.request.approve');
        $n = StockRequest::whereIn('status', ['requested', 'approved'])->get()->filter(fn (StockRequest $r) => match ($r->waitingFor()) {
            'supply' => $send === null || in_array($r->from_branch_id, $send, true),
            'supplier' => $approve === null || in_array($r->from_branch_id, $approve, true),
            'requester' => $approve === null || in_array($r->to_branch_id, $approve, true),
            default => false,
        })->count();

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
}
