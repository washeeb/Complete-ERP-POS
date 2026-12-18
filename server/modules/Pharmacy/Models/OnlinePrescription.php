<?php

namespace Modules\Pharmacy\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Customer;
use App\Models\SalesOrder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The prescription behind an online order: the files the customer sent and what the pharmacist read from them. It becomes
 * a Prescription (numbered, in the register) when the medicine is handed over. Kept apart from the order, whose details
 * go out to web shops and integrations.
 */
class OnlinePrescription extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUSES = ['waiting' => 'To check', 'accepted' => 'Accepted', 'dispensed' => 'Dispensed', 'refused' => 'Refused'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['files' => 'array', 'warnings' => 'array', 'issued_on' => 'date', 'checked_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }
}
