<?php

namespace Modules\Logistics\Models;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One delivery to one address: for an online order, a delivery note, or an errand with no document. */
class DeliveryJob extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const SOURCES = ['sales_order' => 'Online order', 'delivery' => 'Delivery note', 'errand' => 'Errand'];

    public const STATUSES = ['waiting' => 'To send', 'planned' => 'On a run', 'out' => 'On the way', 'delivered' => 'Delivered', 'failed' => 'Not delivered', 'cancelled' => 'Cancelled'];

    protected $guarded = [];

    protected $hidden = ['code', 'track_token'];

    /** The customer's code proves who received the goods: whoever reads the audit log must not be able to use it. */
    public function auditRedacted(): array
    {
        return ['code', 'track_token'];
    }

    protected function casts(): array
    {
        return ['items' => 'array', 'promised_at' => 'datetime', 'slot_start' => 'datetime', 'slot_end' => 'datetime', 'out_at' => 'datetime', 'done_at' => 'datetime', 'collect_minor' => 'integer', 'collected_minor' => 'integer',
            'packages' => 'integer', 'attempts' => 'integer', 'sequence' => 'integer', 'code_tries' => 'integer', 'code_ok' => 'boolean', 'lat' => 'float', 'lng' => 'float'];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(DeliveryRun::class, 'run_id');
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'zone_id');
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
