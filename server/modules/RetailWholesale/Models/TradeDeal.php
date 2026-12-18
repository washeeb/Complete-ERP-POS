<?php

namespace Modules\RetailWholesale\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A mixed deal: buy enough of these products together, in any mix, and each gets a percentage off. */
class TradeDeal extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    public const COUNT_IN = ['pack' => 'Cartons and other packs', 'base' => 'Single pieces, however they are packed'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['steps' => 'array', 'product_ids' => 'array', 'category_ids' => 'array', 'tier_ids' => 'array', 'starts_on' => 'date', 'ends_on' => 'date'];
    }
}
