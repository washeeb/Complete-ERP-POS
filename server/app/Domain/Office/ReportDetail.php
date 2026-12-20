<?php

namespace App\Domain\Office;

use App\Support\Words;
use Carbon\CarbonImmutable;

/**
 * What is behind a figure on a report (2026-12-20): click a month, a supplier, a cashier… and a side panel shows its key
 * figures and the documents it adds up from, each opening where the person may open it. Every report answers in this one
 * shape, so the panel, its Export and its Print are the same everywhere. Rows are ReportTables rows; the panel shows the
 * first ROWS of a table, the export all of them.
 */
final class ReportDetail
{
    public const ROWS = 200;

    /**
     * @param  list<array{label: string, value: string, hint?: ?string, tone?: ?string}>  $cards
     * @param  list<array<string, mixed>|null>  $tables  ReportTables tables (null = left out)
     * @param  array{detail: string, label: string}|null  $prev
     * @param  array{detail: string, label: string}|null  $next
     * @param  list<array{label: string, to: string}|null>  $links  whole pages to open
     */
    public static function make(string $title, string $period, array $cards, array $tables, ?array $prev = null, ?array $next = null, array $links = [], ?string $note = null): array
    {
        return ['title' => $title, 'period' => $period, 'cards' => array_map(fn ($c) => $c + ['hint' => null, 'tone' => null], $cards),
            'tables' => array_values(array_filter($tables)), 'prev' => $prev, 'next' => $next, 'links' => array_values(array_filter($links)), 'note' => $note];
    }

    /** "month:2026-08" as ['month', '2026-08']; null when it is not one of the kinds this report opens. */
    public static function parse(mixed $detail, array $kinds): ?array
    {
        $parts = is_string($detail) ? explode(':', $detail, 2) : [];

        return count($parts) === 2 && in_array($parts[0], $kinds, true) ? $parts : null;
    }

    /** The first day of "2026-08", or null. */
    public static function month(string $key, ?string $tz = null): ?CarbonImmutable
    {
        return preg_match('/^(19|20)\d{2}-(0[1-9]|1[0-2])$/', $key) ? CarbonImmutable::parse("{$key}-01", $tz ?? config('app.timezone'))->startOfDay() : null;
    }

    /**
     * The months before and after, for the panel's arrows (none after the current month).
     *
     * @return array{0: array{detail: string, label: string}, 1: array{detail: string, label: string}|null}
     */
    public static function around(CarbonImmutable $month): array
    {
        $to = fn (CarbonImmutable $m) => ['detail' => 'month:'.$m->format('Y-m'), 'label' => $m->format('F Y')];

        return [$to($month->subMonthNoOverflow()), $month->addMonthNoOverflow()->isAfter(CarbonImmutable::now($month->tz)) ? null : $to($month->addMonthNoOverflow())];
    }

    /**
     * The last day to compare the month before to: the whole of it, or only to the same day while this month still runs.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable, 2: string} first day, last day, "July 2026" or "July 2026 to the same day"
     */
    public static function before(CarbonImmutable $month): array
    {
        $from = $month->subMonthNoOverflow();
        $now = CarbonImmutable::now($month->tz);

        return $now->isSameMonth($month, true) ? [$from, $now->subMonthNoOverflow()->startOfDay(), $from->format('F Y').' to the same day'] : [$from, $from->endOfMonth()->startOfDay(), $from->format('F Y')];
    }

    /** A card comparing with the time before: "+12.4 %", "new" when there was nothing, with the figure before under it. */
    public static function against(string $label, int $now, int $before, callable $money): array
    {
        $value = match (true) {
            $before === 0 => $now === 0 ? 'No change' : 'New',
            default => sprintf('%+.1f %%', round(($now - $before) * 100 / abs($before), 1)),
        };

        return ['label' => "Against {$label}", 'value' => $value, 'hint' => $money($before).' then'];
    }

    /** A cell that opens a page, or plain text when the person may not open it. */
    public static function link(?string $text, ?string $to): array|string
    {
        return $to === null ? ($text ?? '—') : ['t' => $text ?? '—', 'to' => $to];
    }

    /** For the panel: long tables are cut, saying so; Export has every row. */
    public static function shown(array $d): array
    {
        foreach ($d['tables'] as &$t) {
            if (($n = count($t['rows'])) > self::ROWS) {
                $t['rows'] = array_slice($t['rows'], 0, self::ROWS);
                $t['hint'] = trim(($t['hint'] ?? '').' The first '.self::ROWS.' of '.Words::count($n, 'line').' are shown; Export has them all.');
            }
        }

        return $d;
    }

    /** @return array{title: string, sheets: list<array<string, mixed>>, filters: list<string>} for the Exporter */
    public static function sheets(string $report, array $d): array
    {
        $summary = ['title' => 'Summary', 'headings' => ['Measure', 'Value', 'Note'], 'rows' => array_map(fn ($c) => [$c['label'], $c['value'], $c['hint'] ?? ''], $d['cards'])];

        return ['title' => "{$report}: {$d['title']}", 'sheets' => [$summary, ...ReportTables::sheets($d['tables'], $d['title'])], 'filters' => [$d['period']]];
    }
}
