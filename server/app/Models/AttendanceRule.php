<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** The company's rules for lateness, absence and overtime (one row; what is not set has its default). */
class AttendanceRule extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    public const MODES = ['report' => 'Only report it', 'suggest' => 'Suggest a deduction (HR accepts or removes it in the payroll)', 'auto' => 'Deduct it automatically'];

    public const DEFAULTS = ['grace_minutes' => 10, 'late_mode' => 'report', 'absent_mode' => 'report', 'minimum_overtime_minutes' => 15, 'count_early' => true,
        'rest_day_overtime' => true, 'holiday_overtime' => false, 'rest_rate_bp' => null, 'holiday_rate_bp' => null, 'weekly_hours' => null, 'overtime_from' => null];

    protected function casts(): array
    {
        return ['rules' => 'array'];
    }

    /** @return array<string, mixed> */
    public static function current(): array
    {
        return array_merge(self::DEFAULTS, static::first()?->rules ?? []);
    }
}
