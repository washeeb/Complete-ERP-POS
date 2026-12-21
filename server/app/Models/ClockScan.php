<?php

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One scan as a device (or a file) gave it: the person's number on the device and the time; never a fingerprint or face. */
class ClockScan extends Model
{
    use BelongsToTenant, HasUuids;

    public const STATUSES = ['counted' => 'Counted', 'unknown' => 'Number not linked to anyone', 'repeat' => 'Scanned again within a minute or two', 'ahead' => 'Device clock is fast'];

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['occurred_at' => 'datetime', 'received_at' => 'datetime'];
    }

    public function device(): BelongsTo
    {
        return $this->belongsTo(ClockDevice::class, 'device_id');
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
