<?php

namespace App\Domain\Office;

use App\Domain\Analytics\GhanaHolidays;
use App\Domain\Hr\Holidays;
use App\Domain\Hr\Timesheet;
use App\Domain\Hr\WorkPlan;
use App\Models\AttendanceRule;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\PayrollProfile;
use App\Models\PublicHoliday;
use App\Models\RotaEntry;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WorkPattern;
use App\Models\WorkPatternAssignment;
use App\Models\WorkShift;
use App\Office\Rules\RotaRules;
use App\Office\Rules\TimesheetsRules;
use App\Office\Rules\WorkingHoursRules;
use App\Support\Erp;
use App\Support\Ui\FinanceUi;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Working time in the back office (owner 2026-12-20): Timesheets (hours against the plan, overtime to approve, clock
 * corrections), the Rota per branch and week, and Working hours (shifts, fixed weeks, holidays, rules). Managers see the
 * people of their own branches, and no pay.
 */
final class WorkTimeScreen
{
    /** At most this many days in one timesheet. */
    private const LONGEST = 92;

    /** Less rest than this between two shifts is pointed out on the rota. */
    private const REST_HOURS = 12;

    public const SORTS = ['name', 'branch', 'department', 'days', 'hours', 'late', 'absent', 'overtime', 'waiting'];

    public const CHECKS = ['waiting' => 'Overtime to approve', 'missing' => 'A clock-in or clock-out is missing', 'late' => 'Came late', 'absent' => 'Absent', 'early' => 'Left early',
        'plan' => 'No working hours set', 'on_duty' => 'At work now'];

    public const KINDS = ['normal' => 'Beyond the normal day', 'rest' => 'On a day off', 'holiday' => 'On a public holiday'];

    public const OVERTIME = ['waiting' => 'To approve', 'approved' => 'Approved', 'refused' => 'Refused', 'covered' => 'Covered by the salary', 'settled' => 'Paid with that month'];

    public function __construct(private readonly User $user) {}

    public static function canTimesheets(): bool
    {
        return TimesheetsRules::canAccess();
    }

    public static function canRota(): bool
    {
        return RotaRules::canAccess();
    }

    public static function canSetup(): bool
    {
        return WorkingHoursRules::canAccess();
    }

    private static function choices(iterable $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }

    public function tz(): string
    {
        return Tenant::find($this->user->tenant_id)?->timezone ?: 'UTC';
    }

    private static function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
    }

    private static function hours(int $centi): string
    {
        return number_format($centi / 100, 2);
    }

    // -------------------------------------------------------------------------------------------- Timesheets

    /** @return array{0: string, 1: string, 2: string} month, first and last day: the month chosen, or the dates given */
    private static function period(array $p): array
    {
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', (string) ($p['month'] ?? '')) ? (string) $p['month'] : now()->format('Y-m');
        $start = CarbonImmutable::parse($month.'-01');
        $from = self::date($p['from'] ?? null) ?? $start->toDateString();
        $to = self::date($p['to'] ?? null) ?? (self::date($p['from'] ?? null) ? CarbonImmutable::parse($from)->endOfMonth()->toDateString() : $start->endOfMonth()->toDateString());
        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        return [$month, $from, min($to, CarbonImmutable::parse($from)->addDays(self::LONGEST - 1)->toDateString())];
    }

    /** The people whose time this person manages, employed at some point between two days. */
    private static function people(array $p, string $from, string $to): Collection
    {
        $ids = Erp::branchIds('attendance.manage');
        $q = PeopleFilter::apply(Employee::with('branch', 'department')->when($ids !== null, fn ($q) => $q->whereIn('employees.branch_id', $ids)), $p);
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where(fn ($w) => $w->where('employees.name', 'ilike', "%{$s}%")->orWhere('employees.number', 'ilike', "%{$s}%"));
        }

        return $q->where('hire_date', '<=', $to)->where(fn ($w) => $w->whereNull('termination_date')->orWhere('termination_date', '>=', $from))->orderBy('name')->get();
    }

    private function row(Employee $e, array $s, bool $planned): array
    {
        return ['id' => $e->id, 'name' => $e->name, 'number' => $e->number, 'branch' => $e->branch?->code, 'department' => $e->department?->name, 'left' => $e->status !== 'active',
            'days' => $s['worked_days'], 'hours' => self::hours($s['total_centi']), 'planned' => $planned ? self::hours(intdiv($s['planned_minutes'] * 100, 60)) : null,
            'late_days' => $s['late_days'], 'late_minutes' => $s['late_minutes'], 'early_minutes' => $s['early_minutes'], 'absent_days' => $s['absent_days'], 'leave_days' => $s['leave_days'],
            'overtime' => self::hours($s['overtime_centi']), 'waiting' => self::hours($s['waiting_centi']), 'approved' => self::hours($s['approved_centi']), 'overtime_paid' => $e->overtime_paid,
            'missing' => count($s['open']) + count($s['stray']), 'on_duty' => collect($s['days'])->pluck('on_duty')->filter()->last(), 'mine' => $e->user_id === $this->user->id];
    }

    /**
     * The rows after every filter, in order, with the sheet behind each.
     *
     * @return array{0: Collection<int, array{row: array, sheet: array, employee: Employee}>, 1: Timesheet, 2: int}
     */
    private function rows(array $p, string $from, string $to): array
    {
        $all = self::people($p, $from, $to);
        $people = $all->whereNotNull('user_id')->values(); // clock-ins belong to a sign-in
        $sheets = new Timesheet($people, $from, $to, $this->tz());
        $rows = $people->map(function (Employee $e) use ($sheets) {
            $s = $sheets->of($e->id);

            return ['row' => $this->row($e, $s, $sheets->plan->all($e->id) !== []), 'sheet' => $s, 'employee' => $e];
        });
        $check = (string) ($p['check'] ?? '');
        $rows = $rows->filter(fn ($r) => match ($check) {
            'waiting' => $r['sheet']['waiting_centi'] > 0,
            'missing' => $r['row']['missing'] > 0,
            'late' => $r['row']['late_days'] > 0,
            'absent' => $r['row']['absent_days'] > 0,
            'early' => $r['row']['early_minutes'] > 0,
            'plan' => $r['row']['planned'] === null,
            'on_duty' => $r['row']['on_duty'] !== null,
            default => true,
        });
        [$sort, $dir] = self::order($p);
        $by = fn ($r) => match ($sort) {
            'hours' => $r['sheet']['total_centi'], 'days' => $r['row']['days'], 'late' => $r['sheet']['late_minutes'], 'absent' => $r['row']['absent_days'],
            'overtime' => $r['sheet']['overtime_centi'], 'waiting' => $r['sheet']['waiting_centi'], default => mb_strtolower((string) $r['row'][$sort]),
        };

        return [$rows->sortBy($by, SORT_REGULAR, $dir === 'desc')->values(), $sheets, $all->count() - $people->count()];
    }

    private static function order(array $p): array
    {
        return [in_array($p['sort'] ?? '', self::SORTS, true) ? $p['sort'] : 'name', ($p['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc'];
    }

    /** @param  array<string, mixed>  $p  month or from / to, q, branch, department, type, check, sort, dir, page, per, person (an employee) */
    public function timesheets(array $p): array
    {
        [$month, $from, $to] = self::period($p);
        [$rows, , $unlinked] = $this->rows($p, $from, $to);
        $per = in_array((int) ($p['per'] ?? 0), HrScreen::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));
        [$sort, $dir] = self::order($p);
        $sum = fn (string $k) => $rows->sum(fn ($r) => $r['sheet'][$k]);
        $waiting = $rows->reject(fn ($r) => $r['row']['mine'])->flatMap(fn ($r) => collect($r['sheet']['days'])->filter(fn ($d) => ($d['overtime']['status'] ?? '') === 'waiting')
            ->map(fn ($d) => ['employee' => $r['row']['id'], 'date' => $d['date'], 'centi' => $d['overtime']['centi']]))->values();
        $person = Employee::with('branch')->find(preg_match('/^[0-9a-f-]{36}$/i', (string) ($p['person'] ?? '')) ? $p['person'] : null);

        return ['month' => $month, 'from' => $from, 'to' => $to, 'total' => $rows->count(), 'page' => $page, 'per' => $per, 'sort' => $sort, 'dir' => $dir,
            'filters' => PeopleFilter::options(Erp::branchIds('attendance.manage')), 'checks' => self::choices(self::CHECKS), 'unlinked' => $unlinked,
            'totals' => ['hours' => self::hours($sum('total_centi')), 'overtime' => self::hours($sum('overtime_centi')), 'waiting' => self::hours((int) $waiting->sum('centi')), 'waiting_days' => $waiting->count(),
                'late_days' => $sum('late_days'), 'absent_days' => $sum('absent_days'), 'missing' => $rows->sum(fn ($r) => $r['row']['missing'])],
            'waiting' => $waiting->take(500)->map(fn ($w) => ['employee' => $w['employee'], 'date' => $w['date']])->all(),
            'rows' => $rows->forPage($page, $per)->pluck('row')->values()->all(),
            'person' => $person && Erp::can('attendance.manage', $person->branch) ? $this->person($person, $from, $to) : null];
    }

    /** One person day by day, with their clock events. */
    private function person(Employee $e, string $from, string $to): array
    {
        $tz = $this->tz();
        $s = (new Timesheet(collect([$e]), $from, $to, $tz))->of($e->id);
        $list = DB::table('attendance_events')->where('user_id', $e->user_id)
            ->whereBetween('occurred_at', [CarbonImmutable::parse($from, $tz)->startOfDay()->utc(), CarbonImmutable::parse($to, $tz)->addDay()->endOfDay()->utc()])->orderBy('occurred_at')->orderBy('id')->get();
        $voided = $list->whereNotNull('voids_id')->pluck('voids_id')->flip();

        return ['id' => $e->id, 'name' => $e->name, 'branch' => $e->branch?->name, 'day_hours' => $e->dayHours(PayrollProfile::orderByDesc('effective_from')->first()?->rules),
            'mine' => $e->user_id === $this->user->id, 'days' => array_values(array_map(self::dayRow(...), $s['days'])),
            'events' => $list->map(fn ($r) => ['id' => $r->id, 'kind' => $r->kind, 'at' => CarbonImmutable::parse($r->occurred_at, 'UTC')->setTimezone($tz)->format('D j M H:i'),
                'source' => $r->source, 'reason' => $r->reason, 'by' => $r->recorded_by_name, 'voided' => isset($voided[$r->id]), 'is_void' => (bool) $r->voids_id])->values()->all()];
    }

    /** A day as the screens show it: hours as text, one note for what stands out. */
    private static function dayRow(array $d): array
    {
        $o = $d['overtime'];
        $note = array_filter([$d['leave'] ? "On leave: {$d['leave']}" : null, $d['holiday'], $d['absent'] ? 'Absent' : null, $d['late'] ? "Late {$d['late']} min" : null,
            $d['early'] ? "Left {$d['early']} min early" : null, $d['on_duty'] ? "At work since {$d['on_duty']}" : null,
            $d['open'] ? 'No clock-out after '.implode(', ', array_map(fn ($t) => substr($t, 11), $d['open'])) : null,
            $d['stray'] ? 'No clock-in before '.implode(', ', array_map(fn ($t) => substr($t, 11), $d['stray'])) : null]);

        return ['date' => $d['date'], 'plan' => $d['plan'], 'times' => $d['times'], 'hours' => $d['centi'] ? self::hours($d['centi']) : '', 'notes' => array_values($note),
            'problem' => $d['absent'] || $d['late'] || $d['open'] || $d['stray'],
            'overtime' => $o ? ['hours' => self::hours($o['centi']), 'kind' => self::KINDS[$o['kind']], 'status' => $o['status'], 'status_label' => self::OVERTIME[$o['status']],
                'approved' => self::hours($o['payable_centi']), 'by' => $o['by'], 'note' => $o['note'], 'paid' => $o['paid'], 'can_decide' => ! $o['paid'] && in_array($o['status'], ['waiting', 'approved', 'refused'], true)] : null];
    }

    /** @return array{title: string, sheet: array, count: int, filters: list<string>} the list as shown (all pages), or every person day by day */
    public function timesheetsFile(array $p, bool $daily): array
    {
        [, $from, $to] = self::period($p);
        [$rows] = $this->rows($p, $from, $to);
        $check = self::CHECKS[$p['check'] ?? ''] ?? null;
        $filters = array_merge([self::dates($from, $to)], PeopleFilter::describe($p), $check ? ["Shown: {$check}"] : []);
        if ($daily) {
            $lines = $rows->flatMap(fn ($r) => array_map(function ($d) use ($r) {
                $x = self::dayRow($d);

                return [$r['row']['name'], $d['date'], (string) $x['plan'], $x['times'], $x['hours'], $x['overtime']['hours'] ?? '', $x['overtime']['status_label'] ?? '', implode('; ', $x['notes'])];
            }, array_values($r['sheet']['days'])))->values()->all();

            return ['title' => 'Timesheets day by day', 'count' => count($lines), 'filters' => $filters,
                'sheet' => ['title' => 'Days', 'headings' => ['Employee', 'Date', 'Plan', 'In and out', 'Hours', 'Overtime', 'Overtime is', 'Notes'], 'rows' => $lines, 'numeric' => [4, 5]]];
        }
        $lines = $rows->map(fn ($r) => array_map('strval', [$r['row']['number'], $r['row']['name'], $r['row']['branch'], $r['row']['department'], $r['row']['days'], $r['row']['hours'], $r['row']['late_days'],
            $r['row']['late_minutes'], $r['row']['absent_days'], $r['row']['leave_days'], $r['row']['overtime'], $r['row']['waiting'], $r['row']['approved'], $r['row']['missing']]))->all();

        return ['title' => 'Timesheets', 'count' => count($lines), 'filters' => $filters, 'sheet' => ['title' => 'Timesheets', 'headings' => ['Number', 'Name', 'Branch', 'Department', 'Days', 'Hours', 'Late', // short headings: 14 columns fit the width of the page
            'Min late', 'Absent', 'Leave', 'Overtime', 'To approve', 'Approved', 'Missing'], 'rows' => $lines, 'numeric' => range(4, 13)]];
    }

    private static function dates(string $from, string $to): string
    {
        return CarbonImmutable::parse($from)->format('j M Y').' to '.CarbonImmutable::parse($to)->format('j M Y');
    }

    /** Days of overtime this person can decide on now, for the to-do list (this month and the one before; looked up every five minutes). */
    public function overtimeWaiting(): int
    {
        return (int) Cache::remember(self::waitingKey($this->user->id), 300, function () {
            $from = now()->startOfMonth()->subMonth()->toDateString();
            [$rows] = $this->rows([], $from, now()->toDateString());

            return $rows->reject(fn ($r) => $r['row']['mine'])->sum(fn ($r) => count(array_filter($r['sheet']['days'], fn ($d) => ($d['overtime']['status'] ?? '') === 'waiting')));
        });
    }

    public static function waitingKey(string $userId): string
    {
        return "overtime-waiting:{$userId}";
    }

    // -------------------------------------------------------------------------------------------- Rota

    /** @param  array<string, mixed>  $p  branch, week (a day in it), department, type */
    public function rota(array $p): array
    {
        $ids = Erp::branchIds('attendance.manage');
        $branches = Branch::whereNull('archived_at')->when($ids !== null, fn ($q) => $q->whereIn('id', $ids))->orderBy('code')->get()->mapWithKeys(fn ($b) => [$b->id => "{$b->code} · {$b->name}"])->all();
        $wanted = is_string($p['branch'] ?? null) ? $p['branch'] : '';
        $branch = isset($branches[$wanted]) ? $wanted : (string) (isset($branches[$hq = (string) FinanceUi::hq()]) ? $hq : array_key_first($branches));
        $start = CarbonImmutable::parse(self::date($p['week'] ?? null) ?? now($this->tz())->toDateString())->startOfWeek();
        [$from, $to] = [$start->toDateString(), $start->addDays(6)->toDateString()];
        $people = $branch === '' ? collect() : self::people(['branch' => $branch] + $p, $from, $to);
        $plan = new WorkPlan($people, $start->subDay()->toDateString(), $start->addDays(7)->toDateString(), $this->tz(), drafts: true);
        $leave = LeaveRequest::with('leaveType')->whereIn('employee_id', $people->pluck('id'))->whereIn('status', ['approved', 'requested'])->where('starts_on', '<=', $to)->where('ends_on', '>=', $from)
            ->get()->groupBy('employee_id');
        $dates = array_map(fn ($i) => $start->addDays($i)->toDateString(), range(0, 6));
        $on = array_fill_keys($dates, 0);
        $rows = $people->map(function (Employee $e) use ($plan, $leave, $dates, &$on) {
            $cells = [];
            $minutes = 0;
            foreach ($dates as $date) {
                $c = $plan->of($e->id, $date);
                $l = $leave->get($e->id)?->first(fn ($l) => $l->starts_on->toDateString() <= $date && $l->ends_on->toDateString() >= $date);
                $works = $c && ! $c['off'];
                if ($works && $l?->status !== 'approved') {
                    $minutes += $c['minutes'];
                    $on[$date]++;
                }
                $cells[] = ['date' => $date, 'shift' => $works ? $c['shift'] : null, 'name' => $works ? $c['name'] : null, 'times' => $works ? $c['times'] : null, 'colour' => $works ? $c['colour'] : null,
                    'off' => (bool) ($c['off'] ?? false), 'source' => $c['source'] ?? null, 'published' => $c['published'] ?? true,
                    'leave' => $l ? $l->leaveType?->name.($l->status === 'requested' ? ' (asked)' : '') : null, 'warning' => $works ? $this->warning($plan, $e->id, $date, $c, $l?->status === 'approved') : null];
            }

            return ['id' => $e->id, 'name' => $e->name, 'job_title' => $e->job_title, 'department' => $e->department?->name, 'hours' => self::hours(intdiv($minutes * 100, 60)), 'cells' => $cells];
        })->values()->all();
        $today = now($this->tz())->toDateString();

        return ['branch' => $branch, 'branches' => self::choices($branches), 'week' => $from, 'previous' => $start->subWeek()->toDateString(), 'next' => $start->addWeek()->toDateString(),
            'label' => self::dates($from, $to), 'filters' => ['departments' => PeopleFilter::options([])['departments'], 'types' => self::choices(Employee::TYPES)],
            'shifts' => WorkShift::inUse()->orderBy('name')->get()->map(fn (WorkShift $s) => ['id' => $s->id, 'label' => $s->label($from), 'colour' => $s->colour])->all(),
            'days' => array_map(fn ($d) => ['date' => $d, 'label' => CarbonImmutable::parse($d)->format('D j M'), 'holiday' => $plan->holidays[$d] ?? null, 'working' => $on[$d], 'today' => $d === $today], $dates),
            'rows' => $rows, 'unpublished' => $branch === '' ? 0 : RotaEntry::where('branch_id', $branch)->whereBetween('work_date', [$from, $to])->whereNull('published_at')->count(),
            'can_setup' => self::canSetup()];
    }

    private function warning(WorkPlan $plan, string $employeeId, string $date, array $c, bool $onLeave): ?string
    {
        if ($onLeave) {
            return 'On approved leave';
        }
        $before = $plan->of($employeeId, CarbonImmutable::parse($date)->subDay()->toDateString());
        if ($before && ! $before['off'] && ($rest = $before['end']->diffInMinutes($c['start'], false)) < self::REST_HOURS * 60) {
            return $rest <= 0 ? 'Overlaps the shift before' : 'Only '.round($rest / 60, 1).' hours of rest after the shift before';
        }

        return null;
    }

    /** @return array{title: string, sheet: array, count: int, filters: list<string>} */
    public function rotaFile(array $p): array
    {
        $r = $this->rota($p);
        $cell = fn (array $c) => match (true) {
            $c['leave'] && ! $c['shift'] => $c['leave'],
            $c['shift'] !== null => $c['name'].' '.$c['times'].($c['published'] ? '' : ' (draft)'),
            $c['off'] => 'Off',
            default => '',
        };
        $rows = array_map(fn ($x) => [$x['name'], ...array_map($cell, $x['cells']), $x['hours']], $r['rows']);

        return ['title' => 'Rota', 'count' => count($rows), 'filters' => array_merge(['Branch: '.(collect($r['branches'])->firstWhere('id', $r['branch'])['label'] ?? ''), 'Week: '.$r['label']], PeopleFilter::describe(['branch' => ''] + $p)),
            'sheet' => ['title' => 'Rota', 'headings' => ['Employee', ...array_map(fn ($d) => $d['label'].($d['holiday'] ? " ({$d['holiday']})" : ''), $r['days']), 'Hours'], 'rows' => $rows, 'numeric' => [8]]];
    }

    // -------------------------------------------------------------------------------------------- Working hours (setup)

    /** @param  array<string, mixed>  $p  year (of the holidays) */
    public function setup(array $p): array
    {
        $today = now($this->tz())->toDateString();
        $year = ctype_digit((string) ($p['year'] ?? '')) && (int) $p['year'] >= 2000 && (int) $p['year'] <= 2100 ? (int) $p['year'] : (int) substr($today, 0, 4);
        $archive = new CompanyScreen($this->user);
        $shifts = WorkShift::orderBy('name')->get();
        $names = $shifts->pluck('name', 'id');
        $weeks = WorkPattern::orderBy('name')->get();
        $given = WorkPatternAssignment::with('employee', 'department')->orderBy('starts_on')->get()->groupBy(fn ($a) => $a->employee_id ?? $a->department_id);
        $assigned = $given->flatMap(function (Collection $list) use ($today) {
            $now = $list->last(fn ($a) => $a->starts_on->toDateString() <= $today);

            return $list->filter(fn ($a) => $a->work_pattern_id && ($a === $now || $a->starts_on->toDateString() > $today) && ! $a->employee?->termination_date);
        });
        $soon = fn (array $versions) => collect($versions)->filter(fn ($v) => ($v['from'] ?? '') > $today)->last();
        $changes = PublicHoliday::whereYear('holiday_date', $year)->get()->keyBy(fn ($h) => $h->holiday_date->toDateString());
        $statutory = Tenant::find($this->user->tenant_id)?->country_code === 'GH' ? GhanaHolidays::named($year) : [];
        $calendar = Holidays::between("{$year}-01-01", "{$year}-12-31");
        $holidays = collect($calendar)->map(fn ($name, $date) => ['date' => $date, 'name' => $name, 'is_holiday' => true, 'statutory' => isset($statutory[$date])])
            ->concat($changes->where('is_holiday', false)->map(fn ($h, $date) => ['date' => $date, 'name' => $h->name, 'is_holiday' => false, 'statutory' => isset($statutory[$date])]))
            ->sortBy('date')->values()->all();
        $rules = AttendanceRule::current();

        return ['today' => $today, 'colours' => self::choices(WorkShift::COLOURS),
            'shifts' => $shifts->map(fn (WorkShift $s) => ['id' => $s->id, 'name' => $s->name, 'colour' => $s->colour, 'hours' => self::hours(intdiv(WorkShift::netMinutes($s->asOf($today)) * 100, 60))]
                + $s->asOf($today) + ['later' => ($v = $soon($s->versions)) ? "{$v['starts_at']}–{$v['ends_at']} from ".CarbonImmutable::parse($v['from'])->format('j M Y') : null] + $archive->archiveOf($s))->all(),
            'weeks' => $weeks->map(fn (WorkPattern $w) => ['id' => $w->id, 'name' => $w->name, 'days' => (object) ($w->asOf($today)['days'] ?? []),
                'summary' => $this->summary($w->asOf($today)['days'] ?? [], $names), 'later' => ($v = $soon($w->versions)) ? 'New days from '.CarbonImmutable::parse($v['from'])->format('j M Y') : null,
                'who' => $assigned->where('work_pattern_id', $w->id)->map(fn ($a) => ($a->employee?->name ?? "{$a->department?->name} (department)")
                    .($a->starts_on->toDateString() > $today ? ' from '.$a->starts_on->format('j M Y') : ''))->values()->all()] + $archive->archiveOf($w))->all(),
            'people' => self::choices(Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id')), 'departments' => self::choices(Department::whereNull('archived_at')->orderBy('name')->pluck('name', 'id')),
            'without' => Employee::where('status', 'active')->whereNotIn('id', $assigned->pluck('employee_id')->filter())
                ->where(fn ($q) => $q->whereNull('department_id')->orWhereNotIn('department_id', $assigned->pluck('department_id')->filter()))->count(),
            'year' => $year, 'holidays' => $holidays,
            'rules' => ['rest_rate' => $rules['rest_rate_bp'] ? (string) ($rules['rest_rate_bp'] / 10000) : '', 'holiday_rate' => $rules['holiday_rate_bp'] ? (string) ($rules['holiday_rate_bp'] / 10000) : '',
                'weekly_hours' => (string) ($rules['weekly_hours'] ?? ''), 'grace_minutes' => (string) $rules['grace_minutes'], 'minimum_overtime_minutes' => (string) $rules['minimum_overtime_minutes']]
                + array_intersect_key($rules, array_flip(['late_mode', 'absent_mode', 'count_early', 'rest_day_overtime', 'holiday_overtime'])),
            'modes' => self::choices(AttendanceRule::MODES)];
    }

    /** "Mon–Fri Morning · Sat Half day": days next to each other with the same shift together. */
    private function summary(array $days, Collection $names): string
    {
        $short = [1 => 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
        $runs = [];
        foreach (range(1, 7) as $n) {
            $shift = $days[$n] ?? null;
            $last = array_key_last($runs);
            if ($last !== null && $runs[$last][2] === $shift) {
                $runs[$last][1] = $n;
            } else {
                $runs[] = [$n, $n, $shift];
            }
        }

        return collect($runs)->filter(fn ($r) => $r[2])->map(fn ($r) => $short[$r[0]].($r[1] > $r[0] ? '–'.$short[$r[1]] : '').' '.($names[$r[2]] ?? '?'))->implode(' · ');
    }

    // -------------------------------------------------------------------------------------------- My shifts and hours

    /** For My leave & payslips: the next two weeks (what is published) and this month's own hours. */
    public function mine(Employee $e): array
    {
        $today = CarbonImmutable::now($this->tz());
        $s = (new Timesheet(collect([$e]), $today->startOfMonth()->toDateString(), $today->toDateString(), $this->tz()))->of($e->id);
        $from = $today->toDateString();
        $plan = new WorkPlan(collect([$e]), $from, $today->addDays(13)->toDateString(), $this->tz());

        return ['shifts' => collect($plan->all($e->id))->map(fn ($d, $date) => ['date' => $date, 'text' => $d['off'] ? ($plan->holidays[$date] ?? 'Day off') : "{$d['name']} {$d['times']}", 'off' => $d['off'],
            'holiday' => $d['off'] ? null : ($plan->holidays[$date] ?? null)])->values()->all(),
            'hours' => $e->user_id ? ['month' => $today->format('F'), 'worked' => self::hours($s['total_centi']), 'days' => $s['worked_days'], 'overtime' => self::hours($s['overtime_centi']), 'approved' => self::hours($s['approved_centi']),
                'late' => $s['late_days'] ? Words::count($s['late_days'], 'day') : null, 'missing' => [...$s['open'], ...$s['stray']], 'overtime_paid' => $e->overtime_paid] : null];
    }
}
