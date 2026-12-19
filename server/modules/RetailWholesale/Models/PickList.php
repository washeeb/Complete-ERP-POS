<?php

namespace Modules\RetailWholesale\Models;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One walk through the store for several orders: lines in bin order, then the cartons and pallets they are packed in,
 * then each order's delivery. picking → packing → done, or cancelled before anything is delivered.
 */
class PickList extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const STATUSES = ['picking' => 'Picking', 'packing' => 'Packing', 'done' => 'Delivered', 'cancelled' => 'Cancelled'];

    public const KINDS = ['carton' => 'Carton', 'pallet' => 'Pallet', 'bag' => 'Bag', 'crate' => 'Crate'];

    /** Still holding stock for its orders. */
    public const OPEN = ['picking', 'packing'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['packages' => 'array', 'deliveries' => 'array', 'picked_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function lines(): HasMany
    {
        return $this->hasMany(PickListLine::class)->orderBy('line_no');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
