<?php

namespace Modules\Logistics\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A paper a vehicle must have to be on the road, and when it ends. */
class VehiclePaper extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const KINDS = ['insurance' => 'Insurance', 'roadworthy' => 'Roadworthy certificate', 'permit' => 'Permit', 'other' => 'Other paper'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['starts_on' => 'date', 'expires_on' => 'date', 'cost_minor' => 'integer'];
    }

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(DeliveryVehicle::class, 'vehicle_id');
    }
}
