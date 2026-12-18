<?php

namespace Modules\Logistics\Models;

use App\Models\Branch;
use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use App\Models\MaintenanceAsset;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A vehicle that delivers. Its servicing is in the service desk, on the equipment record it points at. */
class DeliveryVehicle extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    public const KINDS = ['motorbike' => 'Motorbike', 'tricycle' => 'Tricycle', 'car' => 'Car', 'van' => 'Van or pickup', 'truck' => 'Truck', 'bicycle' => 'Bicycle'];

    public const FUELS = ['petrol' => 'Petrol', 'diesel' => 'Diesel', 'gas' => 'Gas', 'electric' => 'Electric', 'none' => 'None'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['odometer_km' => 'integer'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(MaintenanceAsset::class, 'asset_id');
    }

    public function papers(): HasMany
    {
        return $this->hasMany(VehiclePaper::class, 'vehicle_id');
    }

    public function fuel(): HasMany
    {
        return $this->hasMany(FuelLog::class, 'vehicle_id');
    }

    /** @return Collection<int, VehiclePaper> the latest paper of each kind */
    public function current(): Collection
    {
        return $this->papers->sortByDesc('expires_on')->unique('kind')->values();
    }

    /** @return list<VehiclePaper> papers that have ended and were not renewed */
    public function lapsed(): array
    {
        return $this->current()->filter(fn (VehiclePaper $p) => $p->expires_on->lt(today()))->values()->all();
    }
}
