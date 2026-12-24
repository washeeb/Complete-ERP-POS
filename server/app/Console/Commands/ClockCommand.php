<?php

namespace App\Console\Commands;

use App\Domain\Clock\ClockService;
use App\Domain\Clock\Fetchers;
use App\Models\ClockDevice;
use App\Models\Tenant;
use App\Support\TenantContext;
use Illuminate\Console\Command;
use Throwable;

/**
 * Every few minutes at head office (clock-in devices add-on): ask for new scans from the devices set to be asked (a
 * Hikvision device in the building, a Suprema BioStar 2 server, Anviz CrossChex Cloud), for the brands switched on.
 */
class ClockCommand extends Command
{
    protected $signature = 'erp:clock';

    protected $description = 'Clock-in devices: fetch new scans from the devices this server asks';

    public function handle(): int
    {
        if (config('erp.node.role') === 'branch' || ! ClockService::enabled() || ! array_intersect(array_keys(Fetchers::BRANDS), ClockService::brands())) {
            return self::SUCCESS;
        }
        foreach (Tenant::all() as $tenant) {
            app(TenantContext::class)->set($tenant->id);
            foreach (ClockDevice::whereIn('brand', array_keys(Fetchers::BRANDS))->whereIn('connection', ['fetch', 'both'])->where('is_active', true)->whereNull('archived_at')->get() as $d) {
                $link = Fetchers::for($d);
                if (! $link) {
                    continue;
                }
                try {
                    $n = $link->fetch($d);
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
