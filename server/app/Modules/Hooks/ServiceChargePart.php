<?php

namespace App\Modules\Hooks;

use App\Models\Branch;

/**
 * A service charge added to the bill as one line of its own (Module::serviceCharge()), for example Restaurant's. The
 * till adds the line; SaleService prices it from the rest of the bill and refuses one the branch does not charge.
 */
interface ServiceChargePart
{
    /** @return array{0: string, 1: int}|null the service-charge product and its rate (basis points); null when the branch charges none */
    public function for(string $tenantId, Branch $branch): ?array;
}
