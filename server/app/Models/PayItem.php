<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An allowance or a deduction the company pays or takes each month (Payroll → Allowances and deductions). */
class PayItem extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    public const KINDS = ['allowance' => 'Allowance (added to pay)', 'deduction' => 'Deduction (taken from pay)'];

    public const BASES = ['amount' => 'An amount', 'percent' => '% of basic salary'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['default_minor' => 'integer', 'default_bp' => 'integer', 'taxable' => 'boolean', 'follows_leave' => 'boolean'];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
