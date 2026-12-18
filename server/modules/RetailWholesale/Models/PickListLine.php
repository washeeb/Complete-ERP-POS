<?php

namespace Modules\RetailWholesale\Models;

use App\Models\Bin;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderLine;
use App\Support\Qty;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What to take from one bin for one order line. */
class PickListLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'picked_qty' => 'decimal:3', 'factor' => 'decimal:6'];
    }

    /** Found, in thousandths of the line unit (what was asked for until picking is done). */
    public function pickedMilli(): int
    {
        return Qty::toMilli((string) ($this->picked_qty ?? $this->qty));
    }

    public function bin(): BelongsTo
    {
        return $this->belongsTo(Bin::class);
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(CustomerOrder::class, 'customer_order_id');
    }

    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(CustomerOrderLine::class, 'customer_order_line_id');
    }
}
