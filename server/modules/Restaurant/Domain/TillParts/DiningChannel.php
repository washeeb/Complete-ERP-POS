<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Models\Device;
use App\Modules\Hooks\TillChannel;

/** The branch's bills, live: the floor plan and open bills update as soon as another till or tablet changes them. */
final class DiningChannel implements TillChannel
{
    public function for(Device $device, Branch $branch): ?string
    {
        return app(ModuleService::class)->isEnabled($branch, 'restaurant') ? 'tenant.'.$device->tenant_id.'.dining.'.$branch->id : null;
    }
}
