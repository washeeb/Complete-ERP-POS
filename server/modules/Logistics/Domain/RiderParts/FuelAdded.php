<?php

namespace Modules\Logistics\Domain\RiderParts;

use App\Domain\Support\DomainException;
use App\Models\Device;
use App\Models\User;
use App\Modules\Hooks\TillEvent;
use Illuminate\Support\Str;
use Modules\Logistics\Domain\RiderWork;

/** Fuel a rider put in, recorded without a signal. */
final class FuelAdded implements TillEvent
{
    public function __construct(private readonly RiderWork $work) {}

    public function handle(Device $device, User $user, string $id, array $payload): array
    {
        if (! Str::isUuid($payload['vehicle_id'] ?? null) || ! Str::isUuid($payload['id'] ?? null)) {
            throw new DomainException('Malformed queued event.', 'malformed');
        }

        return ['status' => $this->work->fuel($device, $user, $payload)];
    }
}
