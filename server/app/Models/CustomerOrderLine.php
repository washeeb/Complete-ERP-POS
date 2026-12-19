<?php

namespace App\Models;

use App\Support\Qty;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerOrderLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'decimal:3', 'delivered_qty' => 'decimal:3', 'closed_qty' => 'decimal:3', 'factor' => 'decimal:6', 'unit_price_minor' => 'integer', 'list_price_minor' => 'integer', 'net_minor' => 'integer', 'tax_minor' => 'integer', 'total_minor' => 'integer', 'tax_breakdown' => 'array'];
    }

    /** Still to deliver, in thousandths of the line's unit: ordered − delivered − let go. */
    public function openMilli(): int
    {
        return max(0, Qty::toMilli((string) $this->qty) - Qty::toMilli((string) $this->delivered_qty) - Qty::toMilli((string) ($this->closed_qty ?? '0')));
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function unit(): BelongsTo
    {
        return $this->belongsTo(ProductUom::class, 'product_uom_id');
    }
}
