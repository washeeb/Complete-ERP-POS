<?php

use App\Domain\Branding\Branding;
use App\Domain\Licensing\Edition;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Licensing\LicenseService;
use App\Domain\Licensing\ReleaseManifest;
use App\Domain\Licensing\Signer;
use App\Domain\Licensing\Vendor\LicenseIssuer;
use App\Domain\Support\Actor;
use App\Office\Reports\LicensePage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

// Editions (owner decisions 2026-12-06): one codebase, one product per industry. release:build --edition leaves the
// other modules' code out; the copy's signed manifest names its edition, and its licence must agree with it.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->licenses = app(LicenseService::class);
    $pair = sodium_crypto_sign_keypair();
    $this->prod = ['kid' => 'syn-test', 'secret' => sodium_crypto_sign_secretkey($pair)];
    config(['license.public_keys' => ['syn-test' => base64_encode(sodium_crypto_sign_publickey($pair))]]);
});

it('builds an edition with only the core, its industry and the add-ons asked for, and names it in the signed manifest', function () {
    $keyFile = tempnam(sys_get_temp_dir(), 'synkey');
    file_put_contents($keyFile, json_encode(['kid' => 'syn-test', 'secret' => base64_encode($this->prod['secret'])]));
    $out = sys_get_temp_dir().DIRECTORY_SEPARATOR.'synrel'.bin2hex(random_bytes(4));
    try {
        $this->artisan('release:build', ['--customer' => 'Kofi Chemists', '--key' => $keyFile, '--out' => $out, '--without-assets' => true, '--without-libraries' => true,
            '--edition' => 'pharmacy', '--addons' => 'storefront'])
            ->expectsOutputToContain('npm run manual -- --edition=pharmacy')
            ->expectsOutputToContain('/DEdition=pharmacy "/DDisplay=ZionEX Pharmacy"')->assertSuccessful();
        $build = DB::table('vendor_builds')->sole();
        $root = "{$out}/{$build->id}/server";
        $manifest = json_decode(file_get_contents("{$root}/".ReleaseManifest::PATH), true);
        $body = $manifest;
        unset($body['sig']);
        $folders = array_map('basename', glob("{$root}/modules/*", GLOB_ONLYDIR));
        sort($folders);
        expect($folders)->toBe(['Core', 'Pharmacy', 'Storefront'])
            ->and($manifest['edition'])->toBe('pharmacy')
            ->and($manifest['modules'])->toEqualCanonicalizing(['core', 'pharmacy', 'storefront'])
            ->and(Signer::verify($body, $manifest['sig'], sodium_crypto_sign_publickey(sodium_crypto_sign_seed_keypair(random_bytes(32)))))->toBeFalse()
            ->and(Signer::verifyWithTrusted($body, $manifest['sig'], 'syn-test'))->toBeTrue()
            ->and($manifest['files'])->toBe(ReleaseManifest::hashes($root))->toHaveKey('config/editions.php')
            ->and(glob("{$out}/zionex-pharmacy-kofi-chemists-{$build->id}.zip"))->toHaveCount(1);

        // An edition or add-on that does not exist is refused before anything is built.
        $this->artisan('release:build', ['--customer' => 'X', '--key' => $keyFile, '--out' => $out, '--edition' => 'bakery'])
            ->expectsOutputToContain('Unknown edition "bakery"')->assertFailed();
        $this->artisan('release:build', ['--customer' => 'X', '--key' => $keyFile, '--out' => $out, '--edition' => 'pharmacy', '--addons' => 'restaurant'])
            ->expectsOutputToContain('Not an add-on: restaurant')->assertFailed();
        expect(DB::table('vendor_builds')->count())->toBe(1);
    } finally {
        @unlink($keyFile);
        File::deleteDirectory($out);
    }
});

it('refuses a licence without the edition\'s industry, and asks for the update when the licence has modules the copy lacks', function () {
    $path = base_path(ReleaseManifest::PATH);
    @mkdir(dirname($path), 0755, true);
    $m = ['build_id' => 'BTEST1234', 'customer' => 'Test', 'kid' => 'syn-test', 'edition' => 'pharmacy', 'modules' => ['core', 'pharmacy'],
        'files' => ReleaseManifest::hashes(base_path())];
    $m['sig'] = Signer::sign($m, $this->prod['secret']);
    $license = function (?array $modules, array $more = []): array {
        $issued = LicenseIssuer::issue(['customer' => 'Test', 'request_code' => LicenseService::installationCode(), 'expires_at' => now()->addYear()->toDateString(),
            'modules' => $modules] + $more, $this->prod, record: false);
        $this->licenses->activate(Actor::system($this->tenant->id, 'Test', 'system'), $issued['key']);
        LicenseManager::forget();

        return app(LicenseManager::class)->status();
    };
    try {
        file_put_contents($path, json_encode($m));
        ReleaseManifest::forget();
        expect(Edition::current())->toBe(['key' => 'pharmacy', 'name' => 'ZionEX Pharmacy', 'industry' => 'pharmacy', 'modules' => ['core', 'pharmacy']]);

        // The copy is named after its edition wherever the product name shows (sign-in, receipts, messages); a
        // reseller's own name (BRAND_NAME) is kept.
        config(['brand.name' => 'Acme POS']);
        Edition::applyBrand();
        expect(config('brand.name'))->toBe('Acme POS');
        config(['brand.name' => 'ZionEX Suite']);
        Edition::applyBrand();
        expect(config('brand.name'))->toBe('ZionEX Pharmacy')
            ->and(Branding::poweredBy())->toBe('ZionEX Pharmacy · Powered by SES Labs')
            // ...and its own colour of the artwork (pos/scripts/brand-editions.mjs): green where the Suite is teal.
            ->and(config('brand.logo'))->toBe('/brand/pharmacy/logo.svg')
            ->and(config('brand.favicon'))->toBe('/brand/pharmacy/favicon.svg')
            ->and(file_get_contents(public_path('brand/pharmacy/logo.svg')))->toContain('#16A34A')->not->toContain('#06AAAA');
        foreach (array_keys(config('editions.editions')) as $key) { // every edition has its colour, generated and committed
            expect($key === 'suite' || is_file(public_path("brand/{$key}/mark.svg")))->toBeTrue($key);
        }

        $s = $license(['restaurant']);
        expect($s['state'])->toBe('read_only')->and($s['message'])->toStartWith('This copy is ZionEX Pharmacy, but the licence does not include Pharmacy.');

        $s = $license(['pharmacy', 'restaurant', 'storefront']);
        expect($s['state'])->toBe('warning')->and($s['message'])
            ->toStartWith('Your licence includes Restaurant, Online Storefront, which this copy of ZionEX Pharmacy does not contain yet.')
            ->toEndWith('for the update that adds them.');

        expect($license(['pharmacy'])['state'])->toBe('active')
            ->and($license(null)['state'])->toBe('active'); // a licence for every module: the Pharmacy copy runs as Pharmacy

        // A key names its product and edition (licences per product): another product's key never runs here, nor
        // another edition's key on an edition copy; the Pharmacy key, and a Suite key, do.
        $s = $license(null, ['product' => 'zoe']);
        expect($s['state'])->toBe('read_only')->and($s['message'])->toStartWith('This licence key is for ZionEX Zoe, not ZionEX Pharmacy.');
        $s = $license(null, ['product' => 'zionex', 'edition' => 'restaurant']);
        expect($s['state'])->toBe('read_only')->and($s['message'])->toStartWith('This licence is for ZionEX Restaurant, but this copy is ZionEX Pharmacy.');
        $s = $license(['pharmacy'], ['product' => 'zionex', 'edition' => 'pharmacy']);
        expect($s['state'])->toBe('active')->and($s['edition'])->toBe('pharmacy')
            ->and((new LicensePage)->covers()['Licensed for'])->toBe('ZionEX Pharmacy')
            ->and($license(null, ['product' => 'zionex', 'edition' => 'suite'])['state'])->toBe('active');
        expect(fn () => $license(null, ['edition' => 'bakery']))->toThrow(InvalidArgumentException::class, 'Unknown edition');
    } finally {
        @unlink($path);
        ReleaseManifest::forget();
        LicenseManager::forget();
    }
    expect(Edition::current()['key'])->toBe('suite')->and(Edition::current()['modules'])->toBeNull(); // a development copy is the Suite
    config(['brand.name' => 'ZionEX Suite']);
    Edition::applyBrand();
    expect(config('brand.name'))->toBe('ZionEX Suite');
});

it('suggests only the edition\'s industry in the setup wizard', function () {
    withMfa($this->owner);
    $this->actingAs($this->owner, 'web');
    $layout = fn () => collect($this->getJson('/office-api/setup-wizard')->assertOk()->json('values.branches'))
        ->map(fn ($b) => [$b['name'], $b['modules']])->all();
    expect($layout())->toBe([['Head Office & Warehouse', ['retail_wholesale']], ['Branch A — Grocery', ['grocery']],
        ['Branch B — Restaurant', ['restaurant']], ['Branch C — Pharmacy', ['pharmacy']]]); // the Suite: one of each

    $path = base_path(ReleaseManifest::PATH);
    try {
        file_put_contents($path, json_encode(['build_id' => 'BTEST1234', 'edition' => 'pharmacy', 'modules' => ['core', 'pharmacy']]));
        expect($layout())->toBe([['Head Office', ['pharmacy']], ['Branch A', ['pharmacy']]]);
    } finally {
        @unlink($path);
        ReleaseManifest::forget();
        LicenseManager::forget();
    }
});

it('lists the editions and add-ons, and keeps what an edition is made of', function () {
    expect(Edition::keep('suite', [], ['core']))->toBeNull()
        ->and(Edition::keep('restaurant', ['distribution'], ['core']))->toBe(['core', 'restaurant', 'distribution'])
        ->and(fn () => Edition::keep('bakery', [], ['core']))->toThrow(InvalidArgumentException::class, 'Unknown edition')
        ->and(Edition::moduleName('retail_wholesale'))->toBe('Retail & Wholesale');
    // An edition's guide (npm run manual -- --edition=…) drops the other industries' sections: every marked section
    // names a real industry and is closed, or the rest of the guide would vanish from that edition's copy.
    $industries = array_filter(array_column(config('editions.editions'), 'industry'));
    foreach (glob(base_path('../docs/manual/*.md')) as $chapter) {
        $md = file_get_contents($chapter);
        preg_match_all('/<!-- industry: (\w+) -->/', $md, $open);
        expect(substr_count($md, '<!-- /industry -->'))->toBe(count($open[1]), basename($chapter))
            ->and(array_diff($open[1], $industries))->toBe([], basename($chapter));
    }
    foreach (config('editions.editions') as $key => $e) { // every edition's industry is a real module
        expect($e['industry'] === null || is_file(base_path('modules/'.str_replace(' ', '', ucwords(str_replace('_', ' ', $e['industry']))).'/module.json')))->toBeTrue($key);
    }
});

it('license:issue names the edition and always includes its industry', function () {
    $keyFile = tempnam(sys_get_temp_dir(), 'synkey');
    file_put_contents($keyFile, json_encode(['kid' => 'syn-test', 'secret' => base64_encode($this->prod['secret'])]));
    try {
        $this->artisan('license:issue', ['--key' => $keyFile, '--customer' => 'Test', '--code' => LicenseService::installationCode(),
            '--until' => now()->addYear()->toDateString(), '--modules' => 'storefront', '--edition' => 'pharmacy', '--checkin' => 0])->assertSuccessful();
        $p = DB::table('vendor_licenses')->orderByDesc('id')->value('payload');
        $p = is_string($p) ? json_decode($p, true) : (array) $p;
        expect($p['product'])->toBe('zionex')->and($p['edition'])->toBe('pharmacy')->and($p['modules'])->toBe(['storefront', 'pharmacy']);

        $this->artisan('license:issue', ['--key' => $keyFile, '--customer' => 'Test', '--code' => LicenseService::installationCode(),
            '--until' => now()->addYear()->toDateString(), '--checkin' => 0])->assertSuccessful();
        $p = DB::table('vendor_licenses')->orderByDesc('id')->value('payload');
        $p = is_string($p) ? json_decode($p, true) : (array) $p;
        expect($p)->not->toHaveKey('product')->not->toHaveKey('edition');
    } finally {
        @unlink($keyFile);
    }
});
