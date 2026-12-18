<?php

namespace Modules\Logistics\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Fuel put in a vehicle, with the kilometres on the clock at that moment. */
class FuelLog extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['filled_on' => 'date', 'litres' => 'decimal:2', 'amount_minor' => 'integer', 'odometer_km' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(DeliveryVehicle::class, 'vehicle_id');
    }
}
