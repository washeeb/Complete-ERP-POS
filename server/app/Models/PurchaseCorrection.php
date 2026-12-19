<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A posted supplier bill or direct purchase put right. See App\Domain\Payables\PurchaseCorrections. */
class PurchaseCorrection extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $fillable = [];

    protected function casts(): array
    {
        return ['before' => 'array', 'after' => 'array', 'net_change_minor' => 'integer', 'tax_change_minor' => 'integer', 'total_change_minor' => 'integer', 'paid_change_minor' => 'integer'];
    }

    public function correctionBill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'correction_bill_id');
    }

    public function correctionPayment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'correction_payment_id');
    }
}
