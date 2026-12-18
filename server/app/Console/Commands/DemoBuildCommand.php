<?php

namespace App\Console\Commands;

use App\Domain\Demo\DemoBuilder;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\DomainException;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Builds the sales demo (owner 2026-12-17) in a database set aside for it (ERP_DEMO=true). --fresh wipes that database
 * first; the installation id is kept, so a licence issued for the demo copy stays valid.
 */
class DemoBuildCommand extends Command
{
    protected $signature = 'erp:demo-build
        {--fresh : wipe the demo database and build it again}
        {--licence= : file holding the licence key issued for this demo copy}
        {--key= : signing key file to issue the licence here instead (on SyncLytics\' PC: the development key)}
        {--days=180 : days of trading history, up to today}
        {--density=1 : how busy the tills are (1 = a normal shop; lower builds faster)}';

    protected $description = 'Build the sales demo: every industry in two or more branches, every paid feature (demo database only)';

    public function handle(DemoBuilder $builder): int
    {
        try {
            DemoBuilder::assertDemoDatabase();
            if ($this->option('fresh')) {
                $this->wipe();
            }
            $licence = $this->option('licence');
            $key = $this->option('key') ?: (is_readable($dev = base_path('../.local-secrets/license-dev.json')) ? $dev : null);
            $result = $builder->onProgress(fn (string $step) => $this->line("  {$step}"))
                ->build($licence ? trim((string) @file_get_contents($licence)) ?: null : null, $licence ? null : $key, max(0, (int) $this->option('days')), max(0.05, (float) $this->option('density')));
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Built {$result['tenant']->name}. Every sign-in uses the password in config/demo.php; tills use the PIN.");
        $this->table(['Who', 'Username', 'Till PIN', 'Where'], array_map(fn ($l) => [$l['who'], $l['username'], $l['pin'] ?? '', $l['where']], $result['logins']));

        return self::SUCCESS;
    }

    private function wipe(): void
    {
        $installation = DB::table('system_meta')->where('key', 'installation_id')->value('value');
        $this->line('  Wiping the demo database…');
        $this->callSilently('migrate:fresh', ['--force' => true]);
        if ($installation) { // the same copy: a licence issued for it still fits
            DB::table('system_meta')->updateOrInsert(['key' => 'installation_id'], ['value' => $installation, 'updated_at' => now()]);
        }
        LicenseManager::forget();
    }
}
