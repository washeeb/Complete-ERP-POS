<?php

namespace App\Models;

use App\Support\Qty;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StockCountLine extends Model
{
    use HasUuids;

    public $timestamps = false;

    /** Why a counted quantity differs from the expected one (owner 2026-12-03). "Other" needs a note. */
    public const REASONS = [
        'miscount' => 'Miscounted earlier',
        'damaged' => 'Damaged',
        'expired' => 'Expired',
        'unrecorded_sale' => 'Sold but not recorded',
        'theft' => 'Theft suspected',
        'supplier_short' => 'Supplier delivered short or over',
        'other' => 'Other (see note)',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expected_qty' => 'decimal:3', 'counted_qty' => 'decimal:3', 'counted_at' => 'datetime', 'reason_at' => 'datetime'];
    }

    /** Counted, and not what was expected. */
    public function differs(): bool
    {
        return $this->counted_qty !== null && Qty::toMilli((string) $this->counted_qty) !== Qty::toMilli((string) $this->expected_qty);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function bin(): BelongsTo
    {
        return $this->belongsTo(Bin::class);
    }
}
