<?php

namespace Modules\RetailWholesale\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use App\Models\PriceList;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A kind of trade customer ("Gold", "Distributor"): the price list they buy from, what they get off it, and the least they may order. */
class TradeTier extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['discount_bp' => 'integer', 'min_order_minor' => 'integer'];
    }

    public function priceList(): BelongsTo
    {
        return $this->belongsTo(PriceList::class);
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(TradeAccount::class, 'tier_id');
    }
}
