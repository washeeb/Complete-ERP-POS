<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Modules\Hooks\ProductChoices;
use Modules\Restaurant\Models\KitchenStation;

/** The kitchen stations a dish can be sent to (product form), when a branch runs a restaurant. */
final class KitchenStationChoices implements ProductChoices
{
    public function for(): array
    {
        return ModuleService::enabledAnywhere('restaurant') ? KitchenStation::where('is_active', true)->orderBy('code')->get()
            ->map(fn ($s) => ['id' => (string) $s->code, 'label' => "{$s->code} · {$s->name}"])->values()->all() : [];
    }
}
