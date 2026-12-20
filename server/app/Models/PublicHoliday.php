<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasOriginNode;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/** A change to the holiday calendar: a day added (Eid), renamed, or worked as usual. */
class PublicHoliday extends Model
{
    use BelongsToTenant, HasOriginNode, HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['holiday_date' => 'date', 'is_holiday' => 'boolean'];
    }
}
