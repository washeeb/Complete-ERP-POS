<?php

namespace App\Modules\Hooks;

use App\Models\Branch;
use App\Models\Device;
use App\Models\Till;
use App\Models\User;

/** Something the till receives when it starts (Module::tillStart()), for example the van's route for today. */
interface TillStartPart
{
    /** null when it does not apply to this till (the module is off at the branch, or the till is not a van…). */
    public function for(Device $device, Branch $branch, ?Till $till, ?User $user): mixed;
}
