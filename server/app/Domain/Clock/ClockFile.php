<?php

namespace App\Domain\Clock;

use App\Domain\Imports\CsvFile;
use App\Domain\Imports\SheetFile;
use App\Domain\Support\DomainException;
use Carbon\CarbonImmutable;

/**
 * A file of scans from any clock-in device (Excel or CSV, as its own software exports them): the person's number, when
 * (one column, or a date and a time), and in / out when the file has it. Column names vary by maker, so the usual ones
 * are recognised; anything else is matched by hand. Times are the company's (or the chosen device's) local time.
 */
final class ClockFile
{
    /** what => the headings it is known by (as CsvFile::key) */
    public const COLUMNS = [
        'number' => ['clock_no', 'clock_number', 'employee_no', 'employee_number', 'employee_id', 'emp_no', 'person_id', 'user_id', 'id', 'no', 'ac_no', 'pin',
            'badge', 'badge_no', 'enroll_no', 'enrollment_no', 'staff_id', 'staff_no', 'card_no', 'employee_code', 'code'],
        'time' => ['time', 'date_time', 'datetime', 'date_and_time', 'punch_time', 'check_time', 'clock_time', 'timestamp', 'attendance_time',
            'authentication_time', 'verify_time', 'log_time', 'event_time'],
        'date' => ['date', 'punch_date', 'attendance_date', 'log_date'],
        'state' => ['state', 'status', 'attendance_status', 'in_out', 'check_type', 'punch_state', 'punch_type', 'type', 'event', 'direction'],
        'name' => ['name', 'person_name', 'employee_name', 'full_name', 'first_name'],
    ];

    public const STATES = ['in' => 'in', 'i' => 'in', 'c_in' => 'in', 'check_in' => 'in', 'checkin' => 'in', 'clock_in' => 'in', '0' => 'in', 'entry' => 'in', 'enter' => 'in',
        'out' => 'out', 'o' => 'out', 'c_out' => 'out', 'check_out' => 'out', 'checkout' => 'out', 'clock_out' => 'out', '1' => 'out', 'exit' => 'out',
        'break_out' => 'break_out', 'break_in' => 'break_in', 'overtime_in' => 'ot_in', 'ot_in' => 'ot_in', 'overtime_out' => 'ot_out', 'ot_out' => 'ot_out'];

    private const FORMATS = ['Y-m-d H:i:s', 'Y-m-d H:i', 'Y/m/d H:i:s', 'Y/m/d H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd-m-Y H:i:s', 'd-m-Y H:i', 'd.m.Y H:i:s', 'd.m.Y H:i',
        'Y-m-d\TH:i:s', 'Y-m-d\TH:i:sP', 'Y-m-d\TH:i:s.uP', 'd/m/Y g:i:s A', 'd/m/Y g:i A', 'Y-m-d g:i:s A', 'Y-m-d g:i A'];

    /**
     * The scans in a file, with the columns used and the lines that could not be read.
     *
     * @param  array<string, string>  $mapping  what (number, time, date, state, name) => heading in the file
     * @return array{headings: list<string>, columns: array<string, ?string>, scans: list<array>, bad: list<array{line: int, reason: string}>, total: int}
     */
    public static function read(string $path, string $fileName, string $zone, array $mapping = []): array
    {
        $data = SheetFile::read($path, $fileName);
        $headings = $data['headings'];
        $columns = [];
        foreach (self::COLUMNS as $what => $names) {
            $chosen = CsvFile::key($mapping[$what] ?? '');
            $columns[$what] = $chosen !== '' && in_array($chosen, $headings, true) ? $chosen : (collect($names)->first(fn ($n) => in_array($n, $headings, true)));
        }
        if (! $columns['number'] || (! $columns['time'] && ! $columns['date'])) {
            throw new DomainException('This file has no column for the person\'s number or for the time. Choose them below.', 'columns');
        }
        $scans = $bad = [];
        foreach ($data['rows'] as $row) {
            $v = $row['values'];
            $no = trim((string) ($v[$columns['number']] ?? ''));
            $when = trim((string) ($columns['date'] && $columns['time'] && $columns['date'] !== $columns['time']
                ? self::cell($v[$columns['date']] ?? '', 'date').' '.self::cell($v[$columns['time']] ?? '', 'time')
                : self::cell($v[$columns['time'] ?? $columns['date']] ?? '', 'both')));
            if ($no === '' && $when === '') {
                continue;
            }
            $at = self::time($when, $zone);
            if ($no === '' || ! $at) {
                $bad[] = ['line' => $row['line'], 'reason' => $no === '' ? 'No number' : "Time not understood: “{$when}”"];

                continue;
            }
            $state = $columns['state'] ? (self::STATES[CsvFile::key((string) ($v[$columns['state']] ?? ''))] ?? null) : null;
            $scans[] = ['clock_no' => $no, 'at' => $at, 'state' => $state, 'name' => $columns['name'] ? trim((string) ($v[$columns['name']] ?? '')) : null];
        }

        return ['headings' => $headings, 'columns' => $columns, 'scans' => $scans, 'bad' => $bad, 'total' => count($scans) + count($bad)];
    }

    /** A cell as text: Excel keeps dates and times as numbers (days since 1899-12-30; the fraction is the time of day). */
    private static function cell(mixed $v, string $part): string
    {
        $v = trim((string) $v);
        if ($v === '' || ! is_numeric($v) || (float) $v > 2958465) {
            return $v;
        }
        $f = (float) $v;
        $at = CarbonImmutable::create(1899, 12, 30, 0, 0, 0, 'UTC')->addSeconds((int) round($f * 86400));

        return match (true) {
            $part === 'time' && $f < 1 => $at->format('H:i:s'),
            $part === 'date' => $at->format('Y-m-d'),
            default => $at->format('Y-m-d H:i:s'),
        };
    }

    private static function time(string $s, string $zone): ?CarbonImmutable
    {
        $s = preg_replace('/\s+/', ' ', trim($s));
        foreach (self::FORMATS as $f) {
            $at = \DateTimeImmutable::createFromFormat('!'.$f, $s, new \DateTimeZone($zone));
            $errors = \DateTimeImmutable::getLastErrors();
            if ($at && ! ($errors && ($errors['warning_count'] || $errors['error_count']))) {
                return CarbonImmutable::instance($at);
            }
        }

        return null;
    }
}
