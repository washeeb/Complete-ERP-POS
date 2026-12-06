<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Models\Device;
use App\Modules\Hooks\TillCatalogPart;
use App\Support\Settings;
use Modules\Restaurant\Domain\DiningSales;
use Modules\Restaurant\Models\ModifierGroup;

/** Modifier choices, the service charge and tips (null when the Restaurant module is off at the till's branch). */
final class RestaurantCatalog implements TillCatalogPart
{
    public function for(Device $device): mixed
    {
        return app(ModuleService::class)->isEnabled($device->branch_id, 'restaurant') ? [
            'modifier_groups' => ModifierGroup::with('options')->where('is_active', true)->orderBy('name')->get()->map(fn ($g) => ['id' => $g->id, 'name' => $g->name,
                'min' => $g->min_choices, 'max' => $g->max_choices, 'options' => $g->options->map(fn ($o) => ['id' => $o->id, 'name' => $o->name, 'product_id' => $o->product_id])->values()])->values(),
            'service_charge' => ($sc = app(DiningSales::class)->serviceCharge($device->tenant_id, Branch::find($device->branch_id))) ? ['product_id' => $sc[0], 'bp' => $sc[1]] : null,
            'tips' => (bool) app(Settings::class)->get('restaurant.tips_enabled', $device->tenant_id),
        ] : null;
    }
}
