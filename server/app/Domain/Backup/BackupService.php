<?php

namespace App\Domain\Backup;

use App\Domain\Support\DomainException;
use App\Models\BackupDestination;
use App\Models\BackupRun;
use App\Support\Words;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Throwable;
use ZionEX\Platform\Backup\BackupArchive;
use ZionEX\Platform\Backup\BackupException;
use ZionEX\Platform\Backup\PgTools;

/**
 * Automatic encrypted backups with tested restores (spec §11; owner decision 2026-10-29).
 *
 * A backup holds the whole database (pg_dump, custom format), the server's .env (its keys are needed to read encrypted
 * data after a restore) and the uploaded files (receipts, documents). It is encrypted with the backup passphrase,
 * kept on the server (the last few) and copied to every active destination, which keeps its own newest N.
 *
 * "Verify" decrypts a backup and checks every part (and that PostgreSQL can read the dump). "Restore drill" goes
 * further: it restores the dump into a scratch database and compares the row counts recorded when the backup was made —
 * proof that the backup really restores, without touching the live data.
 *
 * The making, reading and restoring is the ZionEX Platform's backup engine (ZionEX\Platform\Backup, the same SYNBAK1
 * format this class wrote before, so older backups still open); this class adds the Suite's parts: the run list, the
 * destinations (USB, S3, Google Drive; off-site is a paid add-on), keeping the newest N and its own messages.
 */
final class BackupService
{
    /** Tables whose row counts are recorded in each backup and compared by the restore drill. */
    public const COUNTED = ['tenants', 'users', 'products', 'customers', 'sales', 'sale_lines', 'stock_movements', 'journal_lines', 'audit_events', 'invoices'];

    public function run(string $by = 'Scheduled backup'): BackupRun
    {
        $lock = Cache::lock('erp-backup', 3600);
        if (! $lock->get()) {
            throw new DomainException('A backup is already running.');
        }
        $base = Str::slug((string) config('brand.slug')).'-'.Str::slug((string) config('erp.node.id', 'node')).'-'.now()->format('Ymd-His');
        // Two backups in the same second (one asked for while the nightly one ends) get -2, -3: the names stay unique.
        $name = $base.'.synbak';
        for ($n = 2; BackupRun::query()->where('file_name', $name)->exists(); $n++) {
            $name = "{$base}-{$n}.synbak";
        }
        $run = BackupRun::create(['file_name' => $name, 'status' => 'running', 'started_by' => mb_substr($by, 0, 120), 'started_at' => now()]);
        try {
            $out = $this->localDir().DIRECTORY_SEPARATOR.$name;
            $made = $this->engine(fn (BackupArchive $a) => $a->make($out, $this->passphrase(), $this->workDir($run->id), [
                'files_dir' => storage_path('app/private'), 'skip' => ['backups'], 'env_file' => base_path('.env'), 'counted' => self::COUNTED,
                'manifest' => ['app' => config('app.name'), 'node' => config('erp.node.id'), 'role' => config('erp.node.role')],
            ]));
            $run->forceFill(['size_bytes' => $made['size'], 'sha256' => $made['sha256']]);

            $results = [];
            foreach (BackupDestination::where('is_active', true)->get() as $d) {
                if (! Destinations::allowed($d->type, $d)) { // the off-site add-on lapsed: say so in the run, keep the local copy
                    $results[] = ['id' => $d->id, 'name' => $d->name, 'ok' => false, 'error' => 'Not copied: off-site backups are a paid add-on, not in this licence.'];

                    continue;
                }
                try {
                    Destinations::put($d->type, $d->config, $out, $name);
                    $this->prune($d);
                    $d->forceFill(['last_ok_at' => now(), 'last_error' => null])->save();
                    $results[] = ['id' => $d->id, 'name' => $d->name, 'ok' => true, 'error' => null];
                } catch (Throwable $e) {
                    $d->forceFill(['last_error' => Str::limit($e->getMessage(), 250)])->save();
                    $results[] = ['id' => $d->id, 'name' => $d->name, 'ok' => false, 'error' => Str::limit($e->getMessage(), 250)];
                }
            }
            $this->pruneLocal();
            $failed = count(array_filter($results, fn ($r) => ! $r['ok']));
            $run->forceFill(['status' => $failed ? 'partial' : 'ok', 'destinations' => $results, 'finished_at' => now(),
                'error' => $failed ? Words::count($failed, 'destination').' failed' : null])->save();
        } catch (Throwable $e) {
            $run->forceFill(['status' => 'failed', 'error' => Str::limit($e->getMessage(), 250), 'finished_at' => now()])->save();

            throw $e instanceof DomainException ? $e : new DomainException('Backup failed: '.Str::limit($e->getMessage(), 200));
        } finally {
            $lock->release();
        }

        return $run;
    }

    /**
     * Decrypt a backup and check it: manifest, the dump's checksum, and that pg_restore can read the dump.
     *
     * @return array{manifest: array, entries: int}
     */
    public function verify(string $file): array
    {
        return $this->engine(fn (BackupArchive $a) => $a->verify($this->existing($file), $this->passphrase(), $this->workDir('verify-'.Str::random(6))));
    }

    /**
     * Restore drill: restore the dump into a scratch database and compare the row counts recorded at backup time.
     *
     * @return array{ok: bool, counts: array<string, array{0: int, 1: int}>} table => [in backup, restored]
     */
    public function drill(string $file): array
    {
        return $this->engine(fn (BackupArchive $a) => $a->drill($this->existing($file), $this->passphrase(), $this->workDir('drill-'.Str::random(6))));
    }

    /** Verify (and drill when possible) the newest backup on the server; the result is kept on its run. */
    public function verifyLatest(bool $drill = true): BackupRun
    {
        $run = BackupRun::whereIn('status', ['ok', 'partial'])->latest('started_at')->first() ?? throw new DomainException('There is no backup to check yet.');
        $file = $this->localDir().DIRECTORY_SEPARATOR.$run->file_name;
        if (! is_file($file)) {
            throw new DomainException("{$run->file_name} is no longer on the server.");
        }
        try {
            $v = $this->verify($file);
            $result = 'Readable: '.count($v['manifest']['counts'] ?? []).' tables counted';
            if ($drill) {
                try {
                    $d = $this->drill($file);
                    $result = $d['ok'] ? 'Restore drill passed: every counted table matches' : 'Restore drill: counts differ — '.collect($d['counts'])
                        ->filter(fn ($c) => $c[0] !== $c[1])->map(fn ($c, $t) => "{$t} {$c[0]}→{$c[1]}")->implode(', ');
                } catch (DomainException $e) {
                    $result .= '; restore drill not run: '.$e->getMessage();
                }
            }
        } catch (DomainException $e) {
            $result = 'FAILED: '.$e->getMessage();
        }
        $run->forceFill(['verified_at' => now(), 'verify_result' => Str::limit($result, 250)])->save();

        return $run;
    }

    /**
     * Put a backup back (replaces the live database). The site is in maintenance mode meanwhile; the backup's .env is
     * saved next to the current one as .env.from-backup to compare keys.
     */
    public function restore(string $file): array
    {
        $file = $this->existing($file);
        $passphrase = $this->passphrase();
        Artisan::call('down', ['--retry' => 60]);
        try {
            return $this->engine(fn (BackupArchive $a) => $a->restore($file, $passphrase, $this->workDir('restore-'.Str::random(6)),
                storage_path('app/private'), base_path('.env.from-backup')));
        } finally {
            Artisan::call('up');
        }
    }

    public function localDir(): string
    {
        $dir = (string) config('backup.local_dir');
        File::ensureDirectoryExists($dir);

        return $dir;
    }

    /**
     * Run the platform's engine with this server's database connection and PostgreSQL tools; its errors become the
     * Suite's DomainException (a plain message on the System screen and in the command line).
     *
     * @template T
     *
     * @param  callable(BackupArchive): T  $do
     * @return T
     */
    private function engine(callable $do): mixed
    {
        try {
            return $do(new BackupArchive(new PgTools((array) config('database.connections.pgsql'), (string) config('backup.pg_bin'))));
        } catch (BackupException $e) {
            throw new DomainException($e->getMessage());
        }
    }

    private function passphrase(): string
    {
        $passphrase = (string) config('backup.passphrase');
        if (mb_strlen($passphrase) < 12) {
            throw new DomainException('Set a backup passphrase of at least 12 characters in .env (BACKUP_PASSPHRASE) — run php artisan erp:backup:key.');
        }

        return $passphrase;
    }

    private function existing(string $file): string
    {
        if (! is_file($file)) {
            throw new DomainException('Backup file not found.');
        }

        return $file;
    }

    private function prune(BackupDestination $d): void
    {
        foreach (array_slice(Destinations::list($d->type, $d->config), max(1, $d->keep)) as $old) {
            Destinations::delete($d->type, $d->config, $old);
        }
    }

    private function pruneLocal(): void
    {
        $files = glob($this->localDir().DIRECTORY_SEPARATOR.'*.synbak') ?: [];
        usort($files, fn ($a, $b) => BackupArchive::newestFirst(basename($a), basename($b)));
        foreach (array_slice($files, max(1, (int) config('backup.keep_local'))) as $old) {
            @unlink($old);
        }
    }

    /** A work folder for one run, beside the backups (the engine removes it when done). */
    private function workDir(string $id): string
    {
        return $this->localDir().DIRECTORY_SEPARATOR.'tmp-'.$id;
    }
}
