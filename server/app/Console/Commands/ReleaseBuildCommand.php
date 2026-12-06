<?php

namespace App\Console\Commands;

use App\Domain\Licensing\ReleaseManifest;
use App\Domain\Licensing\Signer;
use App\Domain\Licensing\Vendor\VendorKeys;
use App\Domain\Licensing\Watermark;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use PharData;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ZipArchive;

/**
 * Vendor only: build the copy delivered to one customer (owner decision 2026-10-15).
 *
 *  1. the committed server code (git HEAD — nothing uncommitted, no .env, no secrets);
 *  2. a hidden build stamp in every PHP file of app/ (zero-width characters in a trailing comment), so a leaked
 *     copy names the customer it was given to (`license:trace`);
 *  3. a release manifest: the hashes of the files that enforce licensing, signed with the vendor's key —
 *     the installation refuses to run normally if they are changed, and only trusts production keys;
 *  4. optionally the till app, built with the same stamp into the release's public/pos (served by the server at /pos/).
 */
class ReleaseBuildCommand extends Command
{
    protected $signature = 'release:build {--customer= : who this copy is for} {--license= : their licence id, if known}
        {--key= : path to the private key file} {--out= : output folder (default ../dist)} {--with-pos : also build the till app}
        {--without-assets : skip building the server\'s own assets (tests only; the online shop needs them)}';

    protected $description = 'Vendor only: build a stamped, signed release for one customer';

    public function handle(): int
    {
        $customer = trim((string) $this->option('customer'));
        if ($customer === '') {
            $this->error('Give --customer.');

            return self::FAILURE;
        }
        $keys = VendorKeys::load($this->option('key'));
        if ($keys['kid'] === 'dev' || ! array_key_exists($keys['kid'], (array) config('license.public_keys'))) {
            $this->error("Key {$keys['kid']} is not a production key listed in config/license.php; installations would not trust this build.");

            return self::FAILURE;
        }
        $build = 'B'.strtoupper(Str::random(8));
        $repo = dirname(base_path());
        $out = rtrim((string) ($this->option('out') ?: $repo.DIRECTORY_SEPARATOR.'dist'), '/\\');
        $dir = $out.DIRECTORY_SEPARATOR.$build;
        @mkdir($dir, 0755, true);

        // 1. Committed code only.
        $tar = $dir.DIRECTORY_SEPARATOR.'server.tar';
        $r = Process::path($repo)->run(['git', 'archive', '--format=tar', '-o', $tar, 'HEAD:server']);
        if (! $r->successful()) {
            $this->error('git archive failed: '.$r->errorOutput());

            return self::FAILURE;
        }
        $root = $dir.DIRECTORY_SEPARATOR.'server';
        (new PharData($tar))->extractTo($root);
        unlink($tar);
        $commit = trim(Process::path($repo)->run(['git', 'rev-parse', 'HEAD'])->output());

        // The licence server's parts (its prints, routes and the SES Licensing app's sync) never go to customers.
        foreach (['app/Http/Controllers/VendorPrintController.php',
            'resources/views/licensing-vendor', 'routes/vendor.php', 'routes/license-sync.php', 'app/Http/Controllers/LicenseSyncController.php',
            'app/Http/Middleware/VerifySyncSignature.php', 'app/Domain/Licensing/Vendor/LicenseSync.php', 'app/Domain/Licensing/Vendor/SyncDevices.php',
            'app/Console/Commands/LicenseSyncDeviceCommand.php'] as $vendorOnly) {
            File::isDirectory($root.'/'.$vendorOnly) ? File::deleteDirectory($root.'/'.$vendorOnly) : File::delete($root.'/'.$vendorOnly);
        }

        // 2. Hidden stamp in the code.
        $stamp = "\n// ".Watermark::hide("{$build}|{$customer}")."\n";
        $n = 0;
        foreach (['app', 'modules'] as $codeDir) { // modules/ holds the industry and add-on modules' code (ModuleParts)
            foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.DIRECTORY_SEPARATOR.$codeDir, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
                if ($f->isFile() && str_ends_with($f->getFilename(), '.php')) {
                    file_put_contents($f->getPathname(), rtrim((string) file_get_contents($f->getPathname()))."\n".$stamp, LOCK_EX);
                    $n++;
                }
            }
        }

        // 3. Signed manifest of the protected files.
        $manifest = ['build_id' => $build, 'customer' => $customer, 'license_id' => $this->option('license') ?: null, 'commit' => $commit,
            'created_at' => now()->toIso8601String(), 'kid' => $keys['kid'], 'files' => ReleaseManifest::hashes($root)];
        $manifest['sig'] = Signer::sign($manifest, $keys['secret']);
        @mkdir(dirname($root.DIRECTORY_SEPARATOR.ReleaseManifest::PATH), 0755, true);
        file_put_contents($root.DIRECTORY_SEPARATOR.ReleaseManifest::PATH, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // 4. Till app with the same stamp.
        if ($this->option('with-pos')) {
            $pos = $repo.DIRECTORY_SEPARATOR.'pos';
            $b = Process::path($pos)->env(['VITE_BUILD_STAMP' => $build, 'POS_OUT_DIR' => $root.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'pos'])
                ->timeout(600)->run(['npm', 'run', 'build:server']);
            if (! $b->successful()) {
                $this->error('Till build failed: '.$b->errorOutput());

                return self::FAILURE;
            }
            // The new back office (/office), from the same folder, with the same stamp.
            $b = Process::path($pos)->env(['VITE_BUILD_STAMP' => $build, 'OFFICE_OUT_DIR' => $root.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'office'])
                ->timeout(600)->run(['npm', 'run', 'build:office']);
            if (! $b->successful()) {
                $this->error('New back office build failed: '.$b->errorOutput());

                return self::FAILURE;
            }
        }

        // 5. The server's own built assets (the online shop's live updates), which git does not hold.
        if (! $this->option('without-assets')) {
            $b = Process::path(base_path())->timeout(600)->run(['npm', 'run', 'build']);
            if (! $b->successful() || ! is_dir(public_path('build'))) {
                $this->error('Building the server assets failed (run npm ci in server/ first): '.$b->errorOutput());

                return self::FAILURE;
            }
            File::copyDirectory(public_path('build'), $root.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'build');
        }

        $zip = $out.DIRECTORY_SEPARATOR.Str::slug((string) config('brand.slug')).'-'.Str::slug($customer).'-'.$build.'.zip';
        $z = new ZipArchive;
        $z->open($zip, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, RecursiveDirectoryIterator::SKIP_DOTS)) as $f) {
            if ($f->isFile()) {
                $z->addFile($f->getPathname(), str_replace('\\', '/', substr($f->getPathname(), strlen($dir) + 1)));
            }
        }
        $z->close();
        DB::table('vendor_builds')->insert(['id' => $build, 'customer' => $customer, 'license_id' => $this->option('license') ?: null, 'commit' => $commit,
            'built_by' => get_current_user(), 'created_at' => now()]);
        $this->info("Build {$build} for {$customer}: {$zip} ({$n} files stamped, ".count($manifest['files']).' files guarded).');
        $this->line('Install it with `composer install --no-dev`, then `php artisan migrate --force`; the customer activates with their licence key.');

        return self::SUCCESS;
    }
}
