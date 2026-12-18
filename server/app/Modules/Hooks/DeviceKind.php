<?php

namespace App\Modules\Hooks;

use App\Models\Device;
use App\Models\User;

/**
 * A kind of device a module adds (Module::deviceKinds()), for example a delivery rider's phone. People sign in on it by
 * PIN like on a till; their sign-in is good only for the module's own routes (device.token:<kind>). Its offline work is
 * sent with the till's queue (TillEvent).
 */
interface DeviceKind
{
    public function label(): string;

    /** May a device of this kind be registered and used at the branch? (the module is on there) */
    public function allowedAt(string $branchId): bool;

    /** Why this person may not sign in on this device, or null when they may. */
    public function refusal(User $user, Device $device): ?string;
}
