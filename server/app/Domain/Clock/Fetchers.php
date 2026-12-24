<?php

namespace App\Domain\Clock;

use App\Models\ClockDevice;

/**
 * The brands this server asks for scans (a Hikvision device in the building, a Suprema BioStar 2 server, Anviz
 * CrossChex Cloud), each with fetch() and about(). ZKTeco devices only ever send theirs.
 */
final class Fetchers
{
    public const BRANDS = ['hikvision' => Hikvision::class, 'suprema' => Suprema::class, 'anviz' => Anviz::class];

    /** Brands that are only ever asked (never send by themselves). */
    public const FETCH_ONLY = ['suprema', 'anviz'];

    /** The link for a device this server may ask now (its brand switched on), else null. */
    public static function for(ClockDevice $d): Hikvision|Suprema|Anviz|null
    {
        $class = self::BRANDS[$d->brand] ?? null;
        if (! $class || ! in_array($d->connection, ['fetch', 'both'], true) || ! in_array($d->brand, ClockService::brands(), true)) {
            return null;
        }

        return app($class);
    }
}
