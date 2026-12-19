<?php

namespace Modules\RetailWholesale\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A volume rebate: buy this much (before tax) in a month, quarter or year, and get a percentage of all of it back. */
class TradeRebateScheme extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    public const PERIODS = ['month' => 'Each month', 'quarter' => 'Each quarter', 'year' => 'Each year'];

    public const VAT = ['lower' => 'Lowers VAT: part-credits on the invoices, sent to GRA', 'outside' => 'Outside VAT: credit on the account'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['steps' => 'array', 'product_ids' => 'array', 'category_ids' => 'array', 'tier_ids' => 'array', 'starts_on' => 'date', 'ends_on' => 'date'];
    }
}
