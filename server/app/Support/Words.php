<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Plain wording for messages people act on: counts with the right plural ("1 line", "3 lines", never "line(s)"),
 * lists that name things ("A, B and C"; "A, B and 4 more"), and quantities as people write them ("2 BOX", "-1.5 KG",
 * never "-2.000").
 */
final class Words
{
    /**
     * "1 line", "3 lines", "2 batches", "1.5 hours"; give the plural when English does not add -s or -es. Takes what
     * the database hands back too ("3", "2.50").
     */
    public static function count(int|float|string $n, string $one, ?string $many = null): string
    {
        $v = (float) $n;
        $text = $v == (int) $v ? number_format((int) $v) : self::qty($v);

        return $text.' '.(abs($v) == 1 ? $one : ($many ?? Str::plural($one)));
    }

    /** The verb that goes with a count: Words::verb(1, 'is', 'are') is "is", Words::verb(3, 'is', 'are') is "are". */
    public static function verb(int|float|string $n, string $one, string $many): string
    {
        return abs((float) $n) == 1 ? $one : $many;
    }

    /**
     * "A", "A and B", "A, B and C"; past $max: "A, B, C and 4 more".
     *
     * @param  iterable<string>  $items
     */
    public static function list(iterable $items, int $max = 3): string
    {
        $items = array_values(array_filter(array_map('strval', is_array($items) ? $items : iterator_to_array($items)), fn ($s) => $s !== ''));
        $n = count($items);
        if ($n === 0) {
            return '';
        }
        if ($n > $max) {
            return implode(', ', array_slice($items, 0, $max)).' and '.($n - $max).' more';
        }

        return $n === 1 ? $items[0] : implode(', ', array_slice($items, 0, -1)).' and '.$items[$n - 1];
    }

    /** A stored quantity ("-2.000", -2000 thousandths, 1.5) as people write it, with its unit: "-2 BOX", "1.5 KG". */
    public static function qty(string|int|float $qty, ?string $unit = null, bool $milli = false): string
    {
        $value = $milli ? (int) $qty : (int) round(((float) $qty) * Qty::SCALE);
        $text = rtrim(rtrim(Qty::format($value), '0'), '.');
        $text = $text === '-0' ? '0' : $text;
        [$whole, $frac] = array_pad(explode('.', ltrim($text, '-')), 2, null);
        $text = (str_starts_with($text, '-') ? '-' : '').number_format((int) $whole, 0, '.', ',').($frac !== null ? '.'.$frac : '');

        return $unit ? "{$text} {$unit}" : $text;
    }

    /** Cut to fit a column, ending with "…" rather than mid-word where it can. */
    public static function fit(string $text, int $max = 255): string
    {
        if (mb_strlen($text) <= $max) {
            return $text;
        }
        $cut = mb_substr($text, 0, $max - 1);
        $space = mb_strrpos($cut, ' ');

        return ($space !== false && $space > $max * 0.7 ? mb_substr($cut, 0, $space) : $cut).'…';
    }
}
