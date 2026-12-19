<?php

namespace Modules\RetailWholesale\Models;

use App\Models\Branch;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What one trade customer earned on one rebate scheme in one period: worked out, then issued by a manager. */
class TradeRebate extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    public const STATUSES = ['proposed' => 'To check', 'issued' => 'Issued', 'cancelled' => 'Cancelled'];

    public const PAYOUTS = ['credit' => 'Credit on their account', 'payout' => 'Paid out (cash, MoMo, bank)', 'goods' => 'Goods on their next orders'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date', 'base_minor' => 'integer', 'rate_bp' => 'integer', 'amount_minor' => 'integer',
            'tax_minor' => 'integer', 'total_minor' => 'integer', 'invoices' => 'array', 'credit_note_ids' => 'array', 'worked_out_at' => 'datetime', 'issued_at' => 'datetime'];
    }

    public function scheme(): BelongsTo
    {
        return $this->belongsTo(TradeRebateScheme::class, 'scheme_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
