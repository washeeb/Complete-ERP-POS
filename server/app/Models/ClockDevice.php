<?php

namespace App\Models;

use App\Models\Concerns\Archivable;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A clock-in terminal (face, fingerprint, card) at a branch: Hikvision or ZKTeco and lookalikes. */
class ClockDevice extends Model
{
    use Archivable, BelongsToTenant, HasUuids;

    public const BRANDS = ['hikvision' => 'Hikvision', 'zkteco' => 'ZKTeco (and devices using its ADMS / push: eSSL, and others)',
        'suprema' => 'Suprema (through the BioStar 2 server)', 'anviz' => 'Anviz (through CrossChex Cloud)'];

    public const CONNECTIONS = ['push' => 'The device sends each scan to this server', 'fetch' => 'This server asks the device (same building)', 'both' => 'Both'];

    public const STATUSES = ['waiting' => 'Not heard from yet', 'ok' => 'Working', 'quiet' => 'Quiet', 'error' => 'Cannot reach it', 'off' => 'Switched off'];

    /** No word from a device for this long during the day: it is quiet (a device sends a heartbeat every minute or so). */
    public const QUIET_MINUTES = 30;

    protected $guarded = [];

    protected $hidden = ['token', 'secret'];

    protected function casts(): array
    {
        return ['secret' => 'encrypted', 'info' => 'array', 'is_active' => 'boolean', 'port' => 'integer', 'last_seen_at' => 'datetime',
            'last_scan_at' => 'datetime', 'fetched_until' => 'datetime'];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** What the page shows: waiting, ok, quiet, error, off (quiet is worked out, never stored). */
    public function state(): string
    {
        if (! $this->is_active) {
            return 'off';
        }
        if ($this->status === 'error' || ! $this->last_seen_at) {
            return $this->status === 'error' ? 'error' : 'waiting';
        }

        return $this->last_seen_at->lt(now()->subMinutes(self::QUIET_MINUTES)) ? 'quiet' : 'ok';
    }
}
