<?php

namespace App\Console\Commands;

use App\Domain\Clock\ClockService;
use App\Domain\Clock\Hikvision;
use App\Models\ClockDevice;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Throwable;

/** Every few minutes at head office (clock-in devices add-on): ask the devices set to be asked (same building) for new scans. */
class ClockCommand extends Command
{
    protected $signature = 'erp:clock';

    protected $description = 'Clock-in devices: fetch new scans from the devices this server asks';

    public function handle(Hikvision $hik): int
    {
        if (config('erp.node.role') === 'branch' || ! ClockService::enabled() || ! in_array('hikvision', ClockService::brands(), true)) {
            return self::SUCCESS;
        }
        foreach (Tenant::all() as $tenant) {
            app(TenantContext::class)->set($tenant->id);
            foreach (ClockDevice::where('brand', 'hikvision')->whereIn('connection', ['fetch', 'both'])->where('is_active', true)->whereNull('archived_at')->get() as $d) {
                try {
                    $n = $hik->fetch($d);
                    if ($n) {
                        $this->info("{$d->name}: {$n} scans.");
                    }
                } catch (Throwable $e) {
                    $this->warn("{$d->name}: {$d->fresh()->last_error}");
                }
            }
        }

        return self::SUCCESS;
    }
}
