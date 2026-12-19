<?php

namespace Modules\RetailWholesale\Console;

use App\Models\Tenant;
use App\Support\TenantContext;
use App\Support\Words;
use Illuminate\Console\Command;
use Modules\RetailWholesale\Domain\TradeStatements;

/** Each morning in the first days of a month: last month's statements to trade customers with a balance, once each. */
class StatementsCommand extends Command
{
    protected $signature = 'erp:trade-statements';

    protected $description = 'Send trade customers last month\'s statement (first ten days of the month, once each)';

    public function handle(TradeStatements $statements): int
    {
        if (config('erp.node.role') === 'branch') { // once, at head office
            return self::SUCCESS;
        }
        foreach (Tenant::all() as $tenant) {
            app(TenantContext::class)->set($tenant->id);
            $this->info("{$tenant->name}: ".Words::count($statements->monthly($tenant->id), 'statement').' sent.');
        }

        return self::SUCCESS;
    }
}
