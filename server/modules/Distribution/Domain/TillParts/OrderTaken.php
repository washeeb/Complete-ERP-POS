<?php

namespace Modules\Distribution\Domain\TillParts;

use App\Models\Device;
use App\Models\User;
use App\Modules\Hooks\TillEvent;
use Modules\Distribution\Domain\RouteService;

/** An order taken on the road while offline, sent with the next sync (credit-checked then, like one taken online). */
final class OrderTaken implements TillEvent
{
    public function __construct(private readonly RouteService $routes) {}

    public function handle(Device $device, User $user, string $id, array $payload): array
    {
        $r = $this->routes->takeOrder($device, $user, ['id' => $id] + $payload);

        return ['status' => $r['status'], 'number' => $r['order']->number];
    }
}
