<?php

namespace Modules\Pharmacy\Domain\TillParts;

use App\Modules\Hooks\ProductChoices;
use Modules\Pharmacy\Models\HealthReading;

/** The health checks a fee service can ask for at the till (product form). */
final class HealthCheckChoices implements ProductChoices
{
    public function for(): array
    {
        return collect(HealthReading::KINDS)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }
}
