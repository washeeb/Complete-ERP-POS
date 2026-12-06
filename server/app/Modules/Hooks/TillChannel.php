<?php

namespace App\Modules\Hooks;

use App\Models\Branch;
use App\Models\Device;

/** A live-update channel the till listens on (Module::tillChannels()), for example the Restaurant floor plan's bills. */
interface TillChannel
{
    /** The channel name, or null when this till has no use for it (the module is off at its branch). */
    public function for(Device $device, Branch $branch): ?string;
}
