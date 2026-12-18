<?php

namespace Modules\Logistics\Models;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A time customers can choose for a delivery, on some days of the week: "Monday to Friday, 14:00 to 16:00, at most 12". */
class DeliverySlot extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const DAYS = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['days' => 'array', 'cutoff_minutes' => 'integer', 'capacity' => 'integer', 'is_active' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
