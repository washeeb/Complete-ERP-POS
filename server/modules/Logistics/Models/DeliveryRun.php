<?php

namespace Modules\Logistics\Models;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A rider's trip: several deliveries in order, and the cash they bring back. */
class DeliveryRun extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const STATUSES = ['planned' => 'Planned', 'out' => 'On the road', 'back' => 'Cash to hand in', 'closed' => 'Closed', 'cancelled' => 'Cancelled'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'finished_at' => 'datetime', 'settled_at' => 'datetime', 'seen_at' => 'datetime', 'lat' => 'float', 'lng' => 'float', 'cash_expected_minor' => 'integer', 'cash_counted_minor' => 'integer', 'courier_charge_minor' => 'integer'];
    }

    public function jobs(): HasMany
    {
        return $this->hasMany(DeliveryJob::class, 'run_id')->orderBy('sequence');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
