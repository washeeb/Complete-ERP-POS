<?php

namespace Modules\Fashion\Models;

use App\Models\Product;
use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToIndustry;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A fashion style: one design in a range of sizes and colours; each size × colour is its own product (variant). */
class Style extends Model
{
    use Archivable, BelongsToIndustry, BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sizes' => 'array', 'colours' => 'array', 'is_active' => 'boolean', 'price_minor' => 'integer'];
    }

    public function variants(): HasMany
    {
        return $this->hasMany(Product::class);
    }
}
