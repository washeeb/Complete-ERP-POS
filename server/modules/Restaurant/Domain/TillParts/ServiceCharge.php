<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Models\Branch;
use App\Modules\Hooks\ServiceChargePart;
use Modules\Restaurant\Domain\DiningSales;

/** The restaurant's service charge (Settings → Restaurant), when the branch runs a restaurant. */
final class ServiceCharge implements ServiceChargePart
{
    public function for(string $tenantId, Branch $branch): ?array
    {
        return app(DiningSales::class)->serviceCharge($tenantId, $branch);
    }
}
