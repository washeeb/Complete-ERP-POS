<?php

namespace App\Console\Commands;

use App\Domain\Clock\ClockService;
use App\Domain\Demo\DemoMode;
use App\Domain\Iot\Sensors;
use App\Models\ClockDevice;
use App\Models\IotSensor;
use App\Support\TenantContext;
use App\Support\Words;
use Illuminate\Console\Command;

/**
 * Keeps the sales demo's fridges and rooms reporting (a reading every few minutes, near the last one) and its clock-in
 * devices in touch. Runs every minute.
 */
class DemoLiveCommand extends Command
{
    protected $signature = 'erp:demo-live';

    protected $description = 'Keep the sales demo\'s sensors reporting (demo copy only)';

    public function handle(Sensors $sensors): int
    {
        if (! DemoMode::on()) {
            $this->error('This is not a demo copy.');

            return self::FAILURE;
        }
        $n = 0;
        foreach (IotSensor::withoutGlobalScopes()->where('is_active', true)->where(fn ($q) => $q->whereNull('last_reading_at')->orWhere('last_reading_at', '<', now()->subMinutes(4)))->get() as $s) {
            app(TenantContext::class)->set($s->tenant_id);
            $near = fn (?float $v, float $by) => $v === null ? null : round($v + random_int(-10, 10) / 10 * $by, 1);
            $temp = $near($s->last_temp === null ? null : (float) $s->last_temp, 0.3);
            if ($temp !== null && $s->min_temp !== null && $s->max_temp !== null && $s->status !== 'alarm') { // stays inside its range; an open alarm stays the presenter's to show
                $temp = round(min((float) $s->max_temp - 0.3, max((float) $s->min_temp + 0.3, $temp)), 1);
            }
            $n += $sensors->record($s, ['temperature' => $temp, 'humidity' => $s->last_humidity === null ? null : (int) $near((float) $s->last_humidity, 1),
                'power_on' => $s->last_power, 'door_open' => $s->last_door_open, 'battery' => $s->battery]) ? 1 : 0;
        }
        foreach (ClockDevice::withoutGlobalScopes()->where('is_active', true)->whereNull('archived_at')->where(fn ($q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', now()->subMinutes(5)))->get() as $d) {
            ClockService::seen($d); // a heartbeat, as a real device sends
        }
        $this->info(Words::count($n, 'reading').'.');

        return self::SUCCESS;
    }
}
