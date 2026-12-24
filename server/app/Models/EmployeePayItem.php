<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One employee's allowance or deduction: how much, from which month and until which (empty = no end). */
class EmployeePayItem extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_minor' => 'integer', 'percent_bp' => 'integer', 'starts_on' => 'date', 'ends_on' => 'date'];
    }

    public function payItem(): BelongsTo
    {
        return $this->belongsTo(PayItem::class);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
