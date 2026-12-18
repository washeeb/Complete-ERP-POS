<?php

namespace Modules\Logistics\Domain;

use App\Domain\Modules\ModuleService;
use App\Models\Device;
use App\Models\User;
use App\Modules\Hooks\DeviceKind;
use App\Security\Authorizer;

/** A delivery rider's phone: enrolled like a till, signed in on by PIN, shows only that rider's own runs. */
final class RiderPhone implements DeviceKind
{
    public function __construct(private readonly ModuleService $modules, private readonly Authorizer $authz) {}

    public function label(): string
    {
        return 'Delivery rider’s phone';
    }

    public function allowedAt(string $branchId): bool
    {
        return $this->modules->isEnabled($branchId, 'logistics');
    }

    public function refusal(User $user, Device $device): ?string
    {
        return match (true) {
            ! $this->allowedAt($device->branch_id) => 'Deliveries are not switched on at this branch.',
            ! $this->authz->allows($user, 'logistics.ride', $device->branch) => 'You are not set up as a rider at this branch. A manager can add the Delivery Rider role (People → Users → you).',
            default => null,
        };
    }
}
