<?php

namespace App\Domain\Hr;

use App\Models\AttendanceRule;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\OvertimeApproval;
use App\Models\PayrollProfile;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hours from the clock events, set against when people were meant to work (WorkPlan): per person and day the hours worked,
 * overtime (and what a manager decided on it), lateness, leaving early, absence, leave and holidays.
 *
 * - A clock-in is paired with the next clock-out, also over midnight or the end of the month; the work belongs to the day
 *   its shift started. A clock-in without a clock-out (or the other way round) counts nothing and is listed to be fixed.
 * - Overtime is time beyond the person's standard day. On a day off by their plan it is all the time worked, on a public
 *   holiday too when the rules say so. Above the weekly hours (when set) the rest of the week is overtime as well.
 */
final class Timesheet
{
    /** Longer than this between in and out means one of them is missing. */
    private const LONGEST_HOURS = 20;

    /** The shift's unpaid break is taken off once someone was there this long. */
    private const BREAK_AFTER_MINUTES = 360;

    /** A clock-in this long before a shift starts still belongs to it. */
    private const EARLY_HOURS = 4;

    /** @var array<string, array<string, mixed>> per employee id */
    private array $sheets = [];

    /** @var array<string, mixed> */
    public readonly array $rules;

    public readonly WorkPlan $plan;

    /** @param  Collection<int, Employee>  $people */
    public function __construct(Collection $people, public readonly string $from, public readonly string $to, private readonly string $tz)
    {
        $this->rules = AttendanceRule::current();
        $payroll = PayrollProfile::orderByDesc('effective_from')->first()?->rules;
        // From the Monday before, so weekly hours and a night shift that began the day before are complete.
        $first = CarbonImmutable::parse($from)->startOfWeek()->subDay()->toDateString();
        $last = CarbonImmutable::parse($to)->addDay()->toDateString();
        $this->plan = new WorkPlan($people, $first, $last, $tz);
        $events = self::events($people, CarbonImmutable::parse($first, $tz)->startOfDay(), CarbonImmutable::parse($last, $tz)->addDay()->endOfDay());
        $leave = LeaveRequest::with('leaveType')->whereIn('employee_id', $people->pluck('id'))->where('status', 'approved')
            ->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)->get()->groupBy('employee_id');
        $decided = OvertimeApproval::with('run')->whereIn('employee_id', $people->pluck('id'))->whereBetween('work_date', [$from, $to])->get()
            ->groupBy('employee_id')->map->keyBy(fn ($a) => $a->work_date->toDateString());
        foreach ($people as $e) {
            $this->sheets[$e->id] = $this->sheet($e, $events->get($e->id) ?? collect(), $leave->get($e->id) ?? collect(), $decided->get($e->id) ?? collect(), $e->dayHours($payroll), $last);
        }
    }

    /** @return array<string, mixed> */
    public function of(string $employeeId): array
    {
        return $this->sheets[$employeeId];
    }

    /** Clock events that count (cancelled ones left out), oldest first, per employee. */
    private static function events(Collection $people, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $rows = self::query($people)->whereBetween('occurred_at', [$from->utc(), $to->utc()])
            ->orderBy('occurred_at')->orderBy('id')->get(['id', 'user_id', 'employee_id', 'kind', 'occurred_at', 'voids_id']);
        $voided = $rows->whereNotNull('voids_id')->pluck('voids_id')->flip();
        $byUser = $people->whereNotNull('user_id')->pluck('id', 'user_id');

        return $rows->filter(fn ($r) => ! $r->voids_id && ! isset($voided[$r->id]))->groupBy(fn ($r) => $r->employee_id ?? $byUser[$r->user_id] ?? '');
    }

    /**
     * The clock events of these people: by employee, and by sign-in for any made before the employee was linked to it.
     *
     * @param  Collection<int, Employee>  $people
     */
    public static function query(Collection $people): Builder
    {
        $users = $people->pluck('user_id')->filter()->values()->all();

        return DB::table('attendance_events')->where(fn ($q) => $q->whereIn('employee_id', $people->pluck('id')->all())
            ->when($users, fn ($q) => $q->orWhere(fn ($q) => $q->whereNull('employee_id')->whereIn('user_id', $users))));
    }

    /** Can this person clock in at all: a sign-in (the till) or a number on the clock-in devices. */
    public static function canClock(Employee $e): bool
    {
        return $e->user_id !== null || ($e->clock_no ?? '') !== '';
    }

    /**
     * @param  iterable<object>  $events
     * @return array{pairs: list<array{0: CarbonImmutable, 1: CarbonImmutable}>, open: list<CarbonImmutable>, stray: list<CarbonImmutable>, on_duty: ?CarbonImmutable}
     */
    public static function pair(iterable $events): array
    {
        $out = ['pairs' => [], 'open' => [], 'stray' => [], 'on_duty' => null];
        $in = null;
        foreach ($events as $r) {
            $at = CarbonImmutable::parse($r->occurred_at, 'UTC');
            if ($r->kind === 'in') {
                if ($in) {
                    $out['open'][] = $in;
                }
                $in = $at;
            } elseif ($in && $in->diffInHours($at) <= self::LONGEST_HOURS) {
                $out['pairs'][] = [$in, $at];
                $in = null;
            } else {
                if ($in) {
                    $out['open'][] = $in;
                    $in = null;
                }
                $out['stray'][] = $at;
            }
        }
        if ($in) {
            if ($in->diffInHours(now(), false) <= self::LONGEST_HOURS) {
                $out['on_duty'] = $in;
            } else {
                $out['open'][] = $in;
            }
        }

        return $out;
    }

    /** The day a clock-in belongs to: that of the shift it is nearest to, otherwise its own date. */
    private function workDay(string $employeeId, CarbonImmutable $in): string
    {
        $local = $in->setTimezone($this->tz);
        $best = null;
        foreach ([$local->subDay(), $local, $local->addDay()] as $d) {
            $p = $this->plan->of($employeeId, $d->toDateString());
            if ($p && ! $p['off'] && $in->gte($p['start']->subHours(self::EARLY_HOURS)) && $in->lt($p['end'])) {
                $away = abs($in->diffInSeconds($p['start']));
                if ($best === null || $away < $best[0]) {
                    $best = [$away, $d->toDateString()];
                }
            }
        }

        return $best[1] ?? $local->toDateString();
    }

    private function sheet(Employee $e, Collection $events, Collection $leave, Collection $decided, int $dayHours, string $last): array
    {
        $paired = self::pair($events);
        $work = [];
        foreach ($paired['pairs'] as [$in, $out]) {
            $work[$this->workDay($e->id, $in)]['pairs'][] = [$in, $out];
        }
        foreach ($paired['open'] as $in) {
            $work[$this->workDay($e->id, $in)]['open'][] = $in;
        }
        foreach ($paired['stray'] as $out) {
            $work[$out->setTimezone($this->tz)->toDateString()]['stray'][] = $out;
        }
        if ($paired['on_duty']) {
            $work[$this->workDay($e->id, $paired['on_duty'])]['on_duty'] = $paired['on_duty'];
        }
        $days = [];
        $week = null;
        $sum = 0;
        for ($d = CarbonImmutable::parse($this->from)->startOfWeek(); $d->toDateString() <= $this->to; $d = $d->addDay()) {
            $date = $d->toDateString();
            if ($week !== $d->isoWeek()) {
                [$week, $sum] = [$d->isoWeek(), 0];
            }
            $row = $this->day($e, $date, $work[$date] ?? [], $leave, $decided->get($date), $dayHours, $sum);
            if ($row !== null && $date >= $this->from) {
                $days[$date] = $row;
            }
        }
        $total = fn (string $k) => array_sum(array_column($days, $k));
        $flat = fn (string $k) => collect($days)->pluck($k)->flatten()->values()->all();
        $overtime = fn (string $status) => array_sum(array_map(fn ($x) => $x['overtime'] && $x['overtime']['status'] === $status ? $x['overtime'][$status === 'approved' ? 'payable_centi' : 'centi'] : 0, $days));

        return ['days' => $days, 'worked_days' => count(array_filter($days, fn ($x) => $x['centi'] > 0)), 'total_centi' => $total('centi'), 'planned_minutes' => $total('planned_minutes'),
            'late_days' => count(array_filter($days, fn ($x) => $x['late'] > 0)), 'late_minutes' => $total('late'), 'early_minutes' => $total('early'),
            'absent_days' => count(array_filter($days, fn ($x) => $x['absent'])), 'absent_minutes' => array_sum(array_map(fn ($x) => $x['absent'] ? $x['planned_minutes'] : 0, $days)),
            'leave_days' => count(array_filter($days, fn ($x) => $x['leave'] !== null)), 'overtime_centi' => array_sum(array_map(fn ($x) => $x['overtime']['centi'] ?? 0, $days)),
            'waiting_centi' => $overtime('waiting'), 'approved_centi' => $overtime('approved'), 'open' => $flat('open'), 'stray' => $flat('stray')];
    }

    /** One day, or null when there is nothing to say about it. $week: the ordinary hours of the week so far. */
    private function day(Employee $e, string $date, array $work, Collection $leave, ?OvertimeApproval $decided, int $dayHours, int &$week): ?array
    {
        $plan = $this->plan->of($e->id, $date);
        $holiday = $this->plan->holidays[$date] ?? null;
        $away = $leave->first(fn ($l) => $l->starts_on->toDateString() <= $date && $l->ends_on->toDateString() >= $date)?->leaveType?->name;
        $shift = $plan && ! $plan['off'] ? $plan : null;
        if (! $work && ! $plan && ! $away && ! $decided) {
            return null;
        }
        $pairs = $work['pairs'] ?? [];
        $seconds = 0;
        foreach ($pairs as [$in, $out]) {
            $from = $shift && ! $this->rules['count_early'] && $in->lt($shift['start']) ? $shift['start'] : $in;
            $seconds += max(0, $out->getTimestamp() - $from->getTimestamp());
        }
        if ($shift && $shift['break'] > 0 && $seconds >= self::BREAK_AFTER_MINUTES * 60) {
            $gaps = 0; // clocked out for the break: that time is already left out
            for ($i = 1; $i < count($pairs); $i++) {
                $gaps += max(0, $pairs[$i][0]->getTimestamp() - $pairs[$i - 1][1]->getTimestamp());
            }
            $seconds -= max(0, $shift['break'] * 60 - $gaps);
        }
        $centi = intdiv($seconds * 100, 3600);

        $late = $early = 0;
        $started = $pairs[0][0] ?? $work['open'][0] ?? $work['on_duty'] ?? null;
        $grace = (int) $this->rules['grace_minutes'];
        if ($shift && $started && ! $away) {
            $late = intdiv(max(0, $started->getTimestamp() - $shift['start']->getTimestamp()), 60);
            $late = $late > $grace ? min($late, $shift['minutes']) : 0;
            if ($pairs && empty($work['open']) && empty($work['on_duty'])) {
                $early = intdiv(max(0, $shift['end']->getTimestamp() - end($pairs)[1]->getTimestamp()), 60);
                $early = $early > $grace ? $early : 0;
            }
        }
        $absent = $shift && self::canClock($e) && ! $away && ! $work && $shift['end']->isPast();

        $rest = $plan && $plan['off'] && ! $holiday;
        $all = ($rest && $this->rules['rest_day_overtime']) || ($holiday && $this->rules['holiday_overtime']);
        $overtime = $all ? $centi : max(0, $centi - $dayHours * 100);
        if ($weekly = (int) ($this->rules['weekly_hours'] ?? 0)) {
            $overtime += max(0, $week + ($centi - $overtime) - $weekly * 100);
        }
        $week += $centi - $overtime;
        $overtime = $overtime * 60 < $this->rules['minimum_overtime_minutes'] * 100 ? 0 : $overtime;
        $at = fn (CarbonImmutable $t) => $t->setTimezone($this->tz);

        return ['date' => $date, 'plan' => $shift ? "{$shift['name']} {$shift['times']}" : ($plan ? ($holiday ? 'Holiday' : 'Day off') : null), 'planned_minutes' => $shift && ! $away ? $shift['minutes'] : 0,
            'times' => implode(', ', array_map(fn ($p) => $at($p[0])->format('H:i').'–'.$at($p[1])->format('H:i'), $pairs)), 'centi' => $centi, 'late' => $late, 'early' => $early,
            'absent' => $absent, 'leave' => $away, 'holiday' => $holiday, 'on_duty' => isset($work['on_duty']) ? $at($work['on_duty'])->format('H:i') : null,
            'open' => array_map(fn ($t) => $at($t)->format('Y-m-d H:i'), $work['open'] ?? []), 'stray' => array_map(fn ($t) => $at($t)->format('Y-m-d H:i'), $work['stray'] ?? []),
            'overtime' => $this->overtime($e, $date, $overtime, $holiday ? 'holiday' : ($rest ? 'rest' : 'normal'), $decided)];
    }

    /**
     * One day's overtime and where it stands: waiting for a manager, approved, refused, covered (the salary covers long
     * days) or settled (paid before approval existed). More overtime than was decided on (a later correction) waits again.
     */
    private function overtime(Employee $e, string $date, int $centi, string $kind, ?OvertimeApproval $a): ?array
    {
        if ($centi === 0 && ! $a) {
            return null;
        }
        $status = match (true) {
            $a?->payroll_run_id !== null => $a->status, // paid: nothing changes it any more
            $e->overtime_paid === false => 'covered',
            $this->rules['overtime_from'] && $date < $this->rules['overtime_from'] => 'settled',
            $a && $centi <= $a->worked_centi => $a->status,
            default => 'waiting',
        };

        return ['centi' => $centi, 'kind' => $a && $status !== 'waiting' ? $a->kind : $kind, 'status' => $status,
            'payable_centi' => $status !== 'approved' ? 0 : ($a->payroll_run_id ? $a->approved_centi : min($a->approved_centi, $centi)),
            'id' => $a?->id, 'by' => $a?->decided_by_name, 'note' => $a?->note, 'paid' => $a?->run?->number];
    }
}
