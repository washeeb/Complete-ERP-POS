<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Domain\Support\DomainException;
use App\Modules\Hooks\ProductField;
use Modules\Restaurant\Models\ModifierGroup;

/** The choices offered with a dish (modifier groups), checked when the product is saved. */
final class ModifierGroupsField implements ProductField
{
    public function normalise(mixed $value): mixed
    {
        $ids = array_values(array_unique(array_filter((array) $value)));
        if (ModifierGroup::whereIn('id', $ids)->count() !== count($ids)) {
            throw new DomainException('Choose modifier groups from the list.');
        }

        return $ids ?: null;
    }
}
