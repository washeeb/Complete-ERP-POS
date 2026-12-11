<?php

namespace App\Console\Commands;

use App\Domain\Analytics\EntryChecks;
use App\Models\Tenant;
use App\Support\TenantContext;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/** Nightly entry checks (no AI model needed), then the morning summary on the bell for whoever sees Check entries. */
class EntryChecksCommand extends Command
{
    protected $signature = 'erp:entry-checks {--days=7 : How many days back to look} {--quiet-bell : Do not send the bell summary}';

    protected $description = 'Check recent entries (till shortfalls, refunds, discounts, stock, timing) and tell the people who look at them';

    public function handle(EntryChecks $checks): int
    {
        foreach (Tenant::all() as $tenant) {
            app(TenantContext::class)->set($tenant->id);
            $started = CarbonImmutable::now();
            $r = $checks->run($tenant->id, max(1, min(90, (int) $this->option('days'))));
            $told = $this->option('quiet-bell') ? 0 : $checks->digest($tenant->id, $started);
            $this->info("{$tenant->name}: {$r['new']} new, {$r['open']} to check; ".Words::count($told, 'person', 'people').' told.');
        }

        return self::SUCCESS;
    }
}
