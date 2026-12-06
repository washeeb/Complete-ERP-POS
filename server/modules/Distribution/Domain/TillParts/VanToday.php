<?php

namespace Modules\Distribution\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Till;
use App\Models\User;
use App\Modules\Hooks\TillStartPart;
use Modules\Distribution\Http\Api\VanController;

/** The van behind this till, today's route and this month's target (null when the till is not a van). */
final class VanToday implements TillStartPart
{
    public function __construct(private readonly ModuleService $modules) {}

    public function for(Device $device, Branch $branch, ?Till $till, ?User $user): mixed
    {
        return $till && $this->modules->isEnabled($branch, 'distribution') ? VanController::today($till, $user) : null;
    }
}
