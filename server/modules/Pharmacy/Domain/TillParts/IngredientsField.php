<?php

namespace Modules\Pharmacy\Domain\TillParts;

use App\Modules\Hooks\ProductField;
use Modules\Pharmacy\Domain\PharmacyService;

/** A medicine's active ingredients (they drive the interaction warnings), tidied when the product is saved. */
final class IngredientsField implements ProductField
{
    public function normalise(mixed $value): mixed
    {
        return PharmacyService::names($value);
    }
}
