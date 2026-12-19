<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Credit note: a whole invoice (with or without goods coming back), part of one (a later price cut such as a volume
 * rebate, tax in the invoice's proportion), or none (credit on the account, outside VAT). Held credit is used only
 * against the customer's next invoices, not their older debts.
 */
class CreditNote extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    public const KINDS = ['credit' => 'Credit note', 'rebate' => 'Rebate'];

    protected function casts(): array
    {
        return ['goods_returned' => 'boolean', 'held' => 'boolean', 'net_minor' => 'integer', 'tax_minor' => 'integer', 'total_minor' => 'integer'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
