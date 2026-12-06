<?php

namespace Modules\Fashion\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Device;
use App\Modules\Hooks\TillCatalogPart;
use Modules\Fashion\Domain\AlterationService;
use Modules\Fashion\Models\Style;

/** Styles for the till's size × colour picker, and the alteration product (null when Fashion is off at the branch). */
final class FashionCatalog implements TillCatalogPart
{
    public function for(Device $device): mixed
    {
        return app(ModuleService::class)->isEnabled($device->branch_id, 'fashion') ? [
            'styles' => Style::where('is_active', true)->orderBy('name')->get(['id', 'code', 'name', 'sizes', 'colours', 'season', 'collection'])->values(),
            'alteration_product_id' => app(AlterationService::class)->product($device->tenant_id)?->id,
        ] : null;
    }
}
