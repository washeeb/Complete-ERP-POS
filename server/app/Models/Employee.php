<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A person on the payroll. Salary and bank details are visible only to HR and payroll. */
class Employee extends Model
{
    use Archivable, BelongsToTenant, HasOriginNode, HasUuids;

    public const TYPES = ['permanent' => 'Permanent', 'contract' => 'Fixed-term contract', 'casual' => 'Casual'];

    public const PAY_METHODS = ['bank' => 'Bank transfer', 'momo' => 'Mobile money', 'cash' => 'Cash'];

    protected $guarded = [];

    /** The payslip password the person set (encrypted), never sent to a screen. */
    protected $hidden = ['payslip_password'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'hire_date' => 'date', 'contract_end' => 'date', 'termination_date' => 'date', 'overtime_junior' => 'boolean',
            'ssnit_exempt' => 'boolean', 'basic_salary_minor' => 'integer', 'transport_allowance_minor' => 'integer', 'meal_allowance_minor' => 'integer',
            'welfare_minor' => 'integer', 'tier3_bp' => 'integer', 'overtime_rate_bp' => 'integer', 'standard_day_hours' => 'integer', 'overtime_paid' => 'boolean', 'takes_appointments' => 'boolean', 'commission_bp' => 'integer',
            'payslip_password' => 'encrypted', 'payslip_password_set_at' => 'datetime'];
    }

    /** Hours a day before overtime: their own (straight-day staff), else the payroll rules'. */
    public function dayHours(?array $rules): int
    {
        return (int) ($this->standard_day_hours ?: $rules['standard_day_hours'] ?? 8);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
