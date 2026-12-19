<?php

namespace Modules\RetailWholesale\Console;

use App\Models\Tenant;
use App\Support\TenantContext;
use App\Support\Words;
use Illuminate\Console\Command;
use Modules\RetailWholesale\Domain\RebateService;

/** Nightly: rebates of the period that just ended are worked out, ready for a manager to check and issue. */
class RebatesCommand extends Command
{
    protected $signature = 'erp:rebates';

    protected $description = 'Work out the volume rebates of periods that have ended (runs nightly)';

    public function handle(RebateService $rebates): int
    {
        if (config('erp.node.role') === 'branch') { // once, at head office
            return self::SUCCESS;
        }
        foreach (Tenant::all() as $tenant) {
            app(TenantContext::class)->set($tenant->id);
            $this->info("{$tenant->name}: ".Words::count($rebates->workOutDue($tenant->id), 'rebate').' worked out.');
        }

        return self::SUCCESS;
    }
}
