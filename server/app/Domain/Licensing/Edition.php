<?php

namespace App\Domain\Licensing;

use InvalidArgumentException;

/**
 * Which product this copy is (config/editions.php): the Suite, or an edition such as ZionEX Pharmacy built by
 * `release:build --edition=…`. A release names its edition and the modules it contains in its signed manifest; a
 * development copy, or a release from before editions, is the Suite.
 */
final class Edition
{
    /** @return array{key: string, name: string, industry: ?string, modules: ?list<string>} modules: null = every module */
    public static function current(): array
    {
        $m = ReleaseManifest::data() ?? [];
        $key = is_string($m['edition'] ?? null) && config("editions.editions.{$m['edition']}") ? $m['edition'] : 'suite';
        $def = config("editions.editions.{$key}");

        return ['key' => $key, 'name' => $def['name'], 'industry' => $def['industry'],
            'modules' => $key === 'suite' ? null : array_values(array_filter((array) ($m['modules'] ?? []), 'is_string'))];
    }

    /**
     * An edition copy carries its own product name (owner plan 2026-12-06, part 2b): ZionEX Pharmacy on the sign-in page,
     * in "Powered by …" on receipts, in messages and licence texts, everywhere config('brand.name') is read. Only the
     * default name gives way; a reseller's own BRAND_NAME (white label) is kept. Called once at boot.
     */
    public static function applyBrand(): void
    {
        $edition = self::current();
        if ($edition['key'] === 'suite' || config('brand.name') !== config('editions.editions.suite.name')) {
            return;
        }
        config(['brand.name' => $edition['name']]);
        // Its own colour of the ZionEX artwork (owner request 2026-12-07: pos/scripts/brand-editions.mjs writes
        // public/brand/<edition>/), so the editions are told apart by colour as well as name.
        foreach (['logo', 'logo_dark', 'mark', 'mark_flat', 'logo_mono', 'favicon'] as $kind) {
            $path = '/brand/'.$edition['key'].'/'.basename((string) config("brand.{$kind}"));
            if (is_file(public_path($path))) {
                config(["brand.{$kind}" => $path]);
            }
        }
    }

    /**
     * The modules an edition copy keeps: the core ones, the edition's industry and the add-ons asked for. Null for the
     * Suite (everything).
     *
     * @param  list<string>  $addons
     * @param  list<string>  $coreKeys  the modules of kind "core" (always kept)
     * @return list<string>|null
     */
    public static function keep(string $edition, array $addons, array $coreKeys): ?array
    {
        $def = config("editions.editions.{$edition}") ?? throw new InvalidArgumentException(
            "Unknown edition \"{$edition}\". Choose one of: ".implode(', ', array_keys(config('editions.editions'))).'.');
        $unknown = array_diff($addons, config('editions.addons'));
        if ($unknown) {
            throw new InvalidArgumentException('Not an add-on: '.implode(', ', $unknown).'. Add-ons: '.implode(', ', config('editions.addons')).'.');
        }
        if ($def['industry'] === null) {
            return null;
        }

        return array_values(array_unique([...$coreKeys, $def['industry'], ...$addons]));
    }

    /** A module's name, also for one this copy does not contain. */
    public static function moduleName(string $key): string
    {
        return config("editions.module_names.{$key}") ?? ucfirst(str_replace('_', ' ', $key));
    }
}
