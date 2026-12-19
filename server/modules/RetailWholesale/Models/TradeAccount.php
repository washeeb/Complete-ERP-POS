<?php

namespace Modules\RetailWholesale\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer who buys on trade terms. Their price list, credit limit and payment terms stay on the customer (core). */
class TradeAccount extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['min_order_minor' => 'integer', 'backorders' => 'boolean', 'statement_sent_for' => 'date', 'statement_sent_at' => 'datetime'];
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withoutGlobalScopes(['industry']);
    }

    public function tier(): BelongsTo
    {
        return $this->belongsTo(TradeTier::class, 'tier_id');
    }

    public function rep(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rep_id');
    }

    /** The tier, unless it has been archived. */
    public function activeTier(): ?TradeTier
    {
        return $this->tier && ! $this->tier->archived_at ? $this->tier : null;
    }

    /** Their own minimum, else the tier's; null or 0 for none. */
    public function minimum(): int
    {
        return (int) ($this->min_order_minor ?? $this->activeTier()?->min_order_minor ?? 0);
    }
}
