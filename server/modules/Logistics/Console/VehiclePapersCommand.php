<?php

namespace Modules\Logistics\Console;

use App\Models\Tenant;
use App\Support\TenantContext;
use App\Support\Words;
use Illuminate\Console\Command;
use Modules\Logistics\Domain\FleetService;

/** Daily: insurance, roadworthy and permits that end soon or have ended go to the bell of whoever sets up deliveries. */
class VehiclePapersCommand extends Command
{
    protected $signature = 'erp:vehicle-papers';

    protected $description = 'Tell people about vehicle papers that end soon or have ended (runs daily)';

    public function handle(FleetService $fleet): int
    {
        if (config('erp.node.role') === 'branch') { // once, at head office
            return self::SUCCESS;
        }
        foreach (Tenant::all() as $tenant) {
            app(TenantContext::class)->set($tenant->id);
            $this->info("{$tenant->name}: ".Words::count($fleet->remind($tenant->id), 'vehicle paper alert').'.');
        }

        return self::SUCCESS;
    }
}
