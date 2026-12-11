<?php

namespace App\Console\Commands;

use App\Domain\Licensing\Edition;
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
 *  4. optionally the till app, built with the same stamp into the release's public/pos (served by the server at /pos/);
 *  5. the PHP libraries (vendor/, exactly composer.lock, no development tools), so installing or updating needs no
 *     download from GitHub or Packagist: `composer install` on the server then finds everything in place and works
 *     with no internet (owner 2026-12-11; the online route stays the usual one, this is the fallback that is always there).
 *
 * --edition (config/editions.php, owner decision 2026-12-06) builds one product, such as ZionEX Pharmacy: the core, that
 * industry and the --addons asked for. Every other module's code, server side and back-office screens, is left out;
 * the manifest names the edition and its modules, and the copy refuses a licence without its industry.
 */
class ReleaseBuildCommand extends Command
{
    protected $signature = 'release:build {--customer= : who this copy is for} {--license= : their licence id, if known}
        {--key= : path to the private key file} {--out= : output folder (default ../dist)} {--with-pos : also build the till app}
        {--without-assets : skip building the server\'s own assets (tests only; the online shop needs them)}
        {--without-libraries : leave out vendor/ (tests only; installs would then download the libraries)}
        {--composer=composer : how to run Composer here (a composer.phar path is run with this PHP)}
        {--edition=suite : the product: suite, or one industry edition (config/editions.php)} {--addons= : add-ons in an edition, comma-separated}';

    protected $description = 'Vendor only: build a stamped, signed release for one customer';

    public function handle(): int
    {
        $customer = trim((string) $this->option('customer'));
        if ($customer === '') {
            $this->error('Give --customer.');

            return self::FAILURE;
        }
        $edition = (string) $this->option('edition');
        $addons = array_values(array_filter(array_map('trim', explode(',', (string) $this->option('addons')))));
        try {
            $keep = Edition::keep($edition, $addons, ['core']);
        } catch (\InvalidArgumentException $e) {
            $this->error($e->getMessage());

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

        // An edition keeps only its own modules: the other modules' folders (code, routes, tests, module.json) go.
        $kept = [];
        foreach (glob($root.'/modules/*/module.json') ?: [] as $json) {
            $module = json_decode((string) file_get_contents($json), true);
            if ($keep === null || $module['kind'] === 'core' || in_array($module['key'], $keep, true)) {
                $kept[basename(dirname($json))] = $module['key'];
            } else {
                File::deleteDirectory(dirname($json));
            }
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
            'edition' => $edition, 'modules' => $keep === null ? null : array_values($kept),
            'created_at' => now()->toIso8601String(), 'kid' => $keys['kid'], 'files' => ReleaseManifest::hashes($root)];
        $manifest['sig'] = Signer::sign($manifest, $keys['secret']);
        @mkdir(dirname($root.DIRECTORY_SEPARATOR.ReleaseManifest::PATH), 0755, true);
        file_put_contents($root.DIRECTORY_SEPARATOR.ReleaseManifest::PATH, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        // 4. Till app with the same stamp.
        if ($this->option('with-pos')) {
            $pos = $repo.DIRECTORY_SEPARATOR.'pos';
            // An edition's till and back office carry its name and colour (window title, home-screen name and icon).
            $named = $keep === null ? [] : ['PRODUCT_NAME' => config("editions.editions.{$edition}.name"), 'PRODUCT_EDITION' => $edition];
            $b = Process::path($pos)->env(['VITE_BUILD_STAMP' => $build, 'POS_OUT_DIR' => $root.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'pos'] + $named)
                ->timeout(600)->run(['npm', 'run', 'build:server']);
            if (! $b->successful()) {
                $this->error('Till build failed: '.$b->errorOutput());

                return self::FAILURE;
            }
            // The new back office (/office), from the same folder, with the same stamp.
            // An edition's back office holds only its modules' screens (OFFICE_MODULES: vite.office.config.ts).
            $b = Process::path($pos)->env(['VITE_BUILD_STAMP' => $build, 'OFFICE_OUT_DIR' => $root.DIRECTORY_SEPARATOR.'public'.DIRECTORY_SEPARATOR.'office']
                + ($keep === null ? [] : ['OFFICE_MODULES' => implode(',', array_keys($kept))]) + $named)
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

        // 6. The PHP libraries, so the server needs no download to install or update (see 5 above).
        if (! $this->option('without-libraries')) {
            $composer = (string) $this->option('composer');
            $cmd = str_ends_with(strtolower($composer), '.phar') ? [PHP_BINARY, $composer] : [$composer];
            $b = Process::path($root)->timeout(1800)
                ->run([...$cmd, 'install', '--no-dev', '--optimize-autoloader', '--no-interaction', '--no-progress']);
            if (! $b->successful() || ! is_file($root.'/vendor/autoload.php')) {
                $this->error('Adding the PHP libraries failed (or give --composer=<path to composer.phar>): '.$b->errorOutput());

                return self::FAILURE;
            }
            // Made on this PC: the server makes its own when it installs.
            foreach (glob($root.'/bootstrap/cache/*.php') ?: [] as $cached) {
                @unlink($cached);
            }
        }

        $product = $edition === 'suite' ? (string) config('brand.slug') : config("editions.editions.{$edition}.name");
        $zip = $out.DIRECTORY_SEPARATOR.Str::slug($product).'-'.Str::slug($customer).'-'.$build.'.zip';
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
        if ($keep !== null) {
            $name = config("editions.editions.{$edition}.name");
            $this->line("{$name}: modules ".implode(', ', $kept).'.');
            // Its own guide and Windows installer (part 2c): the product's name, colour and only its industry's sections.
            $this->line("Its guide: cd pos && npm run manual -- --edition={$edition}");
            $this->line("Its Windows installer: iscc \"/DReleaseZip={$zip}\" /DEdition={$edition} \"/DDisplay={$name}\" /DAppVersion=<version> installer\\windows\\server-setup.iss");
        }
        $this->line('Install it with the installer (or `composer install --no-dev`, which needs no download when vendor/ is in the ZIP), then `php artisan migrate --force`; the customer activates with their licence key.');

        return self::SUCCESS;
    }
}
