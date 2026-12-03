<?php

namespace App\Office\Rules;

use App\Models\OutboxEvent;
use App\Models\SyncPeer;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use SyncPeerResource's screens, and which records they see (moved from the classic class, part 3). */
class SyncPeerRules
{
    public static function canViewAny(): bool
    {
        return Erp::can('sync.manage');
    }

    public static function canCreate(): bool
    {
        return false; // pairing is done with the "Add branch server" action
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function unsent(SyncPeer $p): int
    {
        return OutboxEvent::withoutGlobalScopes()->where('tenant_id', $p->tenant_id)->where('origin_node', (string) config('erp.node.id'))
            ->where('seq', '>', $p->role === 'hq' ? $p->last_pushed_seq : 0)->whereIn('sync_group', $p->groupsWeSend())
            ->when($p->role !== 'hq', fn ($q) => $q->whereRaw('1 = 0')) // HQ does not track what branches pulled; branches report it
            ->count();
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

    /** The classic framework's default. */
    public static function getEloquentQuery(): Builder
    {
        return SyncPeer::query();
    }
}
