<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Modules\Hooks\ProductChoices;
use Modules\Restaurant\Models\ModifierGroup;

/** The choice groups (modifiers) a dish can offer (product form), when a branch runs a restaurant. */
final class ModifierGroupChoices implements ProductChoices
{
    public function for(): array
    {
        return ModuleService::enabledAnywhere('restaurant') ? ModifierGroup::where('is_active', true)->orderBy('name')->get(['id', 'name'])
            ->map(fn ($g) => ['id' => (string) $g->id, 'label' => (string) $g->name])->values()->all() : [];
    }
}
