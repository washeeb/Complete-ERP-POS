<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** Statutory rules for payroll (PAYE bands, SSNIT tiers) — accountant-verified. */
class PayrollProfile extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['rules' => 'array', 'effective_from' => 'date', 'verified_at' => 'datetime', 'rules_changed_at' => 'datetime'];
    }

    /** The rules in force on a day (a month uses the ones in force on its last day). */
    public static function inForce(DateTimeInterface|string|null $day = null): ?self
    {
        return self::where('effective_from', '<=', $day ?? now()->endOfMonth())->orderByDesc('effective_from')->first();
    }

    /** The latest month approved or paid with these rules: from then on they stay as they are. */
    public function usedBy(): ?PayrollRun
    {
        return PayrollRun::where('payroll_profile_id', $this->id)->where('status', '!=', 'draft')->orderByDesc('period_start')->first();
    }
}
