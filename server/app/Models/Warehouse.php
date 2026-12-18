<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Warehouse extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    protected $fillable = ['branch_id', 'code', 'name', 'is_active', 'use_bins', 'is_van', 'vehicle_reg', 'rep_user_id', 'home_warehouse_id'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean', 'use_bins' => 'boolean', 'is_van' => 'boolean', 'is_quarantine' => 'boolean'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** The order of every list: shops and stores, then vans, the quarantine (damaged returns) last. */
    public function scopeMainFirst(Builder $q): void
    {
        $q->orderBy('is_quarantine')->orderBy('is_van')->orderBy('code');
    }

    /** Where goods may be sold from without anybody choosing a store: never a van, never the quarantine. */
    public function scopeSellable(Builder $q): void
    {
        $q->where('is_active', true)->where('is_van', false)->where('is_quarantine', false)->orderBy('code');
    }
}
