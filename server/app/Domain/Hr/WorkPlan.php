<?php

namespace App\Domain\Hr;

use App\Models\Employee;
use App\Models\RotaEntry;
use App\Models\WorkPattern;
use App\Models\WorkPatternAssignment;
use App\Models\WorkShift;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * When people are meant to work. A day on the published rota comes first; otherwise the person's own fixed week, then
 * their department's. On a public holiday the fixed week is off; only a rota shift makes it a working day. Someone with
 * none of these has no plan: their hours are counted, but nothing is late or absent.
 */
final class WorkPlan
{
    /** @var array<string, array<string, array<string, mixed>>> */
    private array $days = [];

    /** @var array<string, string> */
    public readonly array $holidays;

    /**
     * @param  Collection<int, Employee>  $people
     * @param  bool  $drafts  also what is on the rota but not published yet (the rota page itself)
     */
    public function __construct(Collection $people, string $from, string $to, private readonly string $tz, bool $drafts = false)
    {
        $this->holidays = Holidays::between($from, $to);
        $shifts = WorkShift::get()->keyBy('id');
        $patterns = WorkPattern::get()->keyBy('id');
        $given = WorkPatternAssignment::where('starts_on', '<=', $to)->orderBy('starts_on')
            ->where(fn ($q) => $q->whereIn('employee_id', $people->pluck('id'))->orWhereIn('department_id', $people->pluck('department_id')->filter()->unique()))->get();
        [$own, $departments] = [$given->whereNotNull('employee_id')->groupBy('employee_id'), $given->whereNotNull('department_id')->groupBy('department_id')];
        $rota = RotaEntry::whereIn('employee_id', $people->pluck('id'))->whereBetween('work_date', [$from, $to])
            ->when(! $drafts, fn ($q) => $q->whereNotNull('published_at'))->get()->groupBy('employee_id')->map->keyBy(fn ($r) => $r->work_date->toDateString());
        $on = fn (?Collection $list, string $date) => $list?->last(fn ($a) => $a->starts_on->toDateString() <= $date)?->work_pattern_id;

        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            $date = $d->toDateString();
            foreach ($people as $e) {
                if ($e->hire_date?->toDateString() > $date || ($e->termination_date && $e->termination_date->toDateString() < $date)) {
                    continue;
                }
                $entry = $rota->get($e->id)?->get($date);
                if ($entry) {
                    $this->days[$e->id][$date] = $this->day($date, $shifts->get($entry->work_shift_id), 'rota') + ['entry' => $entry->id, 'published' => (bool) $entry->published_at];

                    continue;
                }
                $week = $patterns->get($on($own->get($e->id), $date) ?? ($e->department_id ? $on($departments->get($e->department_id), $date) : null));
                if ($week) {
                    $this->days[$e->id][$date] = $this->day($date, isset($this->holidays[$date]) ? null : $shifts->get($week->asOf($date)['days'][$d->dayOfWeekIso] ?? ''), 'week')
                        + ['week' => $week->name];
                }
            }
        }
    }

    private function day(string $date, ?WorkShift $shift, string $source): array
    {
        if (! $shift) {
            return ['off' => true, 'source' => $source];
        }
        $v = $shift->asOf($date);
        $start = CarbonImmutable::parse("{$date} {$v['starts_at']}", $this->tz);
        $end = CarbonImmutable::parse("{$date} {$v['ends_at']}", $this->tz);

        return ['off' => false, 'source' => $source, 'shift' => $shift->id, 'name' => $shift->name, 'colour' => $shift->colour, 'times' => "{$v['starts_at']}–{$v['ends_at']}",
            'start' => $start, 'end' => $end->lte($start) ? $end->addDay() : $end, 'break' => (int) ($v['break_minutes'] ?? 0), 'minutes' => WorkShift::netMinutes($v)];
    }

    /** @return array<string, mixed>|null null = no plan for that day */
    public function of(string $employeeId, string $date): ?array
    {
        return $this->days[$employeeId][$date] ?? null;
    }

    /** @return array<string, array<string, mixed>> */
    public function all(string $employeeId): array
    {
        return $this->days[$employeeId] ?? [];
    }

    /** How many people and departments work these weekly hours now or from a later date. */
    public static function holders(WorkPattern $week): int
    {
        $today = now()->toDateString();

        return WorkPatternAssignment::orderBy('starts_on')->get()->groupBy(fn ($a) => $a->employee_id ?? $a->department_id)
            ->filter(fn ($list) => $list->last(fn ($a) => $a->starts_on->toDateString() <= $today)?->work_pattern_id === $week->id
                || $list->contains(fn ($a) => $a->starts_on->toDateString() > $today && $a->work_pattern_id === $week->id))->count();
    }

    /**
     * Days of leave from one date to another: the days of the person's fixed week (Monday to Friday for someone without
     * one), without public holidays.
     */
    public static function leaveDays(Employee $e, string $from, string $to): int
    {
        $holidays = Holidays::between($from, $to);
        $own = WorkPatternAssignment::where('starts_on', '<=', $to)->orderBy('starts_on')->where(fn ($q) => $q->where('employee_id', $e->id)
            ->when($e->department_id, fn ($q) => $q->orWhere('department_id', $e->department_id)))->with('pattern')->get();
        $n = 0;
        for ($d = CarbonImmutable::parse($from); $d->toDateString() <= $to; $d = $d->addDay()) {
            $date = $d->toDateString();
            $on = fn (string $key) => $own->whereNotNull($key)->last(fn ($a) => $a->starts_on->toDateString() <= $date)?->pattern;
            $week = $on('employee_id') ?? $on('department_id');
            $works = $week ? filled($week->asOf($date)['days'][$d->dayOfWeekIso] ?? null) : $d->isWeekday();
            $n += $works && ! isset($holidays[$date]) ? 1 : 0;
        }

        return $n;
    }
}
