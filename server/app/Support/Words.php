<?php

namespace App\Support;

use ZionEX\Platform\Support\Words as Shared;

/**
 * Plain wording for messages people act on: counts with the right plural ("1 line", "3 lines", never "line(s)"),
 * lists that name things ("A, B and C"; "A, B and 4 more"), and quantities as people write them ("2 BOX", "-1.5 KG",
 * never "-2.000"). The rules are ZionEX Platform's, shared with every ZionEX product (owner 2026-12-11); quantities
 * add the Suite's own stored form (thousandths, Qty).
 */
final class Words
{
    /** "1 line", "3 lines", "2 batches", "1.5 hours"; give the plural when English does not add -s or -es. Takes "3" and "2.50" too. */
    public static function count(int|float|string $n, string $one, ?string $many = null): string
    {
        return Shared::count($n, $one, $many);
    }

    /** The verb that goes with a count: Words::verb(1, 'is', 'are') is "is", Words::verb(3, 'is', 'are') is "are". */
    public static function verb(int|float|string $n, string $one, string $many): string
    {
        return Shared::verb($n, $one, $many);
    }

    /**
     * "A", "A and B", "A, B and C"; past $max: "A, B, C and 4 more".
     *
     * @param  iterable<string>  $items
     */
    public static function list(iterable $items, int $max = 3): string
    {
        return Shared::list($items, $max);
    }

    /** A stored quantity ("-2.000", -2000 thousandths with $milli, 1.5) as people write it, with its unit: "-2 BOX", "1.5 KG". */
    public static function qty(string|int|float $qty, ?string $unit = null, bool $milli = false): string
    {
        return Shared::qty($milli ? (int) $qty : $qty, $unit, $milli ? Qty::SCALE : 1);
    }

    /** Cut to fit a column, ending with "…" rather than mid-word where it can. */
    public static function fit(string $text, int $max = 255): string
    {
        return Shared::fit($text, $max);
    }
}
