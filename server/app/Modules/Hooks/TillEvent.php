<?php

namespace App\Modules\Hooks;

use App\Models\Device;
use App\Models\User;

/**
 * Work a till queues while offline and sends with the next sync (Module::tillEvents()), for example a van rep's
 * visits. PosSyncService has already checked the device's signature and the person's offline sign-in. The handler
 * must be idempotent on $id: the till resends a batch it did not hear back about.
 */
interface TillEvent
{
    /** @return array{status: string}&array<string, mixed> status accepted or duplicate, plus anything the till shows */
    public function handle(Device $device, User $user, string $id, array $payload): array;
}
