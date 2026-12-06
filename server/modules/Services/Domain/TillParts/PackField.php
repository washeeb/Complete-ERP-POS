<?php

namespace Modules\Services\Domain\TillParts;

use App\Modules\Hooks\ProductField;
use Modules\Services\Domain\PassService;

/** A product's prepaid pack (sessions per service, how long it is valid), checked when the product is saved. */
final class PackField implements ProductField
{
    public function normalise(mixed $value): mixed
    {
        return PassService::normalisePack($value);
    }
}
