<?php

namespace Modules\Electronics\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Device;
use App\Modules\Hooks\TillCatalogPart;

/** Whether this till takes trade-ins and repairs (Electronics on at its branch). */
final class ElectronicsCatalog implements TillCatalogPart
{
    public function for(Device $device): mixed
    {
        return app(ModuleService::class)->isEnabled($device->branch_id, 'electronics');
    }
}
