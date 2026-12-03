<?php

namespace App\Office\Rules;

use App\Domain\Remote\RemoteAccess;
use App\Models\Branch;
use App\Models\Device;
use App\Support\Erp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use DeviceResource's screens, and which records they see (moved from the classic class, part 3). */
class DeviceRules
{
    public static function canViewAny(): bool
    {
        return Erp::canAnywhere('admin.devices.manage');
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('admin.devices.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return false; // devices change through register / re-issue / revoke actions only
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::branchIds('admin.devices.manage');

        return Device::query()->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    /** 'control', 'view' or null: what the signed-in person may do on this device through the relay right now. */
    public static function remoteLevel(Device $device): ?string
    {
        $user = Erp::user();
        if (! $user || config('remote.relay_url') === '' || ! $device->isActive() || empty($device->last_client['computer'])) {
            return null;
        }
        $branch = Branch::find($device->branch_id);
        if (! $branch) {
            return null;
        }
        $remote = app(RemoteAccess::class);

        return $user->isSupport() ? $remote->supportLevel($branch) : $remote->staffLevel($user, $branch);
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
