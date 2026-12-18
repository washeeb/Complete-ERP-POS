<?php

namespace App\Console\Commands;

use App\Domain\Demo\DemoBuilder;
use App\Domain\Demo\DemoMode;
use App\Domain\Demo\DemoPairings;
use App\Domain\Demo\DemoSwap;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\DomainException;
use App\Models\Tenant;
use App\Support\Words;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Builds the sales demo (owner 2026-12-17) in a database set aside for it (ERP_DEMO=true). --fresh wipes that database
 * first; --swap builds beside it and changes over at the end. The installation id is kept, so a licence issued for the
 * demo copy stays valid, and so are the tills the presenter paired.
 */
class DemoBuildCommand extends Command
{
    protected $signature = 'erp:demo-build
        {--fresh : wipe the demo database and build it again}
        {--swap : build a new demo beside the one in use and put it in its place when it is finished (the nightly rebuild)}
        {--licence= : file holding the licence key issued for this demo copy}
        {--key= : signing key file to issue the licence here instead (on SyncLytics\' PC: the development key)}
        {--days=180 : days of trading history, up to today}
        {--density=1 : how busy the tills are (1 = a normal shop; lower builds faster)}';

    protected $description = 'Build the sales demo: every industry in two or more branches, every paid feature (demo database only)';

    public function handle(DemoBuilder $builder, DemoSwap $swap): int
    {
        ini_set('memory_limit', '2G'); // months of trading in one process
        try {
            DemoBuilder::assertDemoDatabase();
            $paired = DemoPairings::read();
            $old = Schema::hasTable('tenants') ? DB::table('tenants')->pluck('id')->all() : [];
            $licence = $this->option('licence') ?: config('demo.licence_file');
            $key = $this->option('key') ?: (is_readable($dev = base_path('../.local-secrets/license-dev.json')) ? $dev : null);
            $result = [];
            $build = function () use ($builder, $licence, $key, $paired, &$result) {
                $result = $this->build($builder, $licence, $key, $paired);
            };
            if ($this->option('swap')) {
                $installation = $this->installation();
                $swap->beside(function () use ($build, $installation) {
                    $this->callSilently('migrate', ['--force' => true]);
                    $this->keep($installation);
                    $build();
                });
                $swap->swap();
                LicenseManager::forget();
                $this->line('  The new demo is in place.');
            } else {
                if ($this->option('fresh')) {
                    $this->wipe();
                }
                $build();
            }
            foreach (array_diff($old, [$result['tenant']->id]) as $id) {
                Storage::disk('local')->deleteDirectory("online-prescriptions/{$id}"); // the old demo's pictures
            }
        } catch (DomainException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info("Built {$result['tenant']->name}. Every sign-in uses the password in config/demo.php; tills use the PIN.");
        $this->table(['Who', 'Username', 'Till PIN', 'Where'], array_map(fn ($l) => [$l['who'], $l['username'], $l['pin'] ?? '', $l['where']], $result['logins']));

        return self::SUCCESS;
    }

    /** @return array{tenant: Tenant, logins: list<array{who: string, username: string, pin: ?string, where: string}>} */
    private function build(DemoBuilder $builder, ?string $licence, ?string $key, array $paired): array
    {
        $result = $builder->onProgress(fn (string $step) => $this->line("  {$step}"))
            ->build($licence ? trim((string) @file_get_contents($licence)) ?: null : null, $licence ? null : $key, max(0, (int) $this->option('days')), max(0.05, (float) $this->option('density')));
        DemoMode::rememberSignIns($result['logins']);
        DemoPairings::built();
        if ($n = DemoPairings::restore($paired)) {
            $this->line('  Kept '.Words::count($n, 'paired device').'.');
        }
        DB::statement('ANALYZE'); // months of rows arrived at once: without this the first pages of the day are slow
        $this->line('  Insights and entry checks');
        $this->callSilently('erp:insights');
        $this->callSilently('erp:entry-checks');

        return $result;
    }

    private function installation(): ?string
    {
        return DB::table('system_meta')->where('key', 'installation_id')->value('value');
    }

    /** The same copy: a licence issued for it still fits. */
    private function keep(?string $installation): void
    {
        if ($installation) {
            DB::table('system_meta')->updateOrInsert(['key' => 'installation_id'], ['value' => $installation, 'updated_at' => now()]);
        }
        LicenseManager::forget();
    }

    private function wipe(): void
    {
        $installation = $this->installation();
        $this->line('  Wiping the demo database…');
        $this->callSilently('migrate:fresh', ['--force' => true]);
        $this->keep($installation);
    }
}
