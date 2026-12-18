<?php

namespace Modules\Logistics\Domain\RiderParts;

use App\Domain\Support\DomainException;
use App\Models\Device;
use App\Models\User;
use App\Modules\Hooks\TillEvent;
use Illuminate\Support\Str;
use Modules\Logistics\Domain\RiderWork;

/** A delivery done without a signal: the proof and the money arrive with it. */
final class GoodsDelivered implements TillEvent
{
    public function __construct(private readonly RiderWork $work) {}

    public function handle(Device $device, User $user, string $id, array $payload): array
    {
        if (! Str::isUuid($payload['job_id'] ?? null)) {
            throw new DomainException('Malformed queued event.', 'malformed');
        }

        return ['status' => $this->work->deliver($device, $user, $payload['job_id'], $payload, late: true)];
    }
}
