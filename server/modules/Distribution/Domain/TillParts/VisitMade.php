<?php

namespace Modules\Distribution\Domain\TillParts;

use App\Models\Device;
use App\Models\User;
use App\Modules\Hooks\TillEvent;
use Modules\Distribution\Domain\RouteService;

/** A rep's call on a customer, recorded on the van's till while offline and sent with the next sync. */
final class VisitMade implements TillEvent
{
    public function __construct(private readonly RouteService $routes) {}

    public function handle(Device $device, User $user, string $id, array $payload): array
    {
        return $this->routes->visit($device, $user, ['id' => $id] + $payload);
    }
}
