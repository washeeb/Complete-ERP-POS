<?php

namespace App\Domain\Hr;

use App\Domain\Analytics\GhanaHolidays;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\AttendanceRule;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\OvertimeApproval;
use App\Models\PublicHoliday;
use App\Models\RotaEntry;
use App\Models\WorkPattern;
use App\Models\WorkPatternAssignment;
use App\Models\WorkShift;
use App\Security\Authorizer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Working hours (owner 2026-12-20). HR sets up the shifts, the fixed weeks and who works them, the holidays and the rules
 * (hr.manage); whoever manages a branch's attendance makes its rota and decides its overtime (attendance.manage there).
 * Nobody decides their own overtime. New times count from a date, so a past month never changes by itself.
 */
final class WorkTimeService
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    // -------------------------------------------------------------------------------------------- Shifts and fixed weeks

    /** @param  array{name: string, colour?: string, starts_at: string, ends_at: string, break_minutes?: int}  $d */
    public function saveShift(Actor $actor, WorkShift $s, array $d, ?string $from = null): WorkShift
    {
        $this->hr($actor);
        $time = '/^([01]\d|2[0-3]):[0-5]\d$/';
        if (! preg_match($time, $d['starts_at']) || ! preg_match($time, $d['ends_at'])) {
            throw new DomainException('Enter when the shift starts and ends.');
        }
        $v = ['starts_at' => $d['starts_at'], 'ends_at' => $d['ends_at'], 'break_minutes' => (int) ($d['break_minutes'] ?? 0)];
        if ($v['break_minutes'] < 0 || WorkShift::netMinutes($v) < 30) {
            throw new DomainException('The break leaves less than half an hour of work in this shift.');
        }
        $s->forceFill(['tenant_id' => $actor->tenantId, 'name' => $this->name(WorkShift::class, $s, $d['name']),
            'colour' => array_key_exists($d['colour'] ?? '', WorkShift::COLOURS) ? $d['colour'] : 'brand', 'versions' => self::version($s, $v, $from)]);

        return $this->recorder->save($actor, $s, $s->exists ? 'work_shift.updated' : 'work_shift.created');
    }

    /** @param  array<int|string, ?string>  $days  1 (Monday) to 7 => a shift, or nothing for a day off */
    public function savePattern(Actor $actor, WorkPattern $w, string $name, array $days, ?string $from = null): WorkPattern
    {
        $this->hr($actor);
        $clean = [];
        foreach (range(1, 7) as $n) {
            $clean[$n] = ($days[$n] ?? '') ?: null;
        }
        $known = WorkShift::inUse()->pluck('id')->all();
        if (! array_filter($clean) || array_diff(array_filter($clean), $known)) {
            throw new DomainException('Choose a shift for at least one day.');
        }
        $w->forceFill(['tenant_id' => $actor->tenantId, 'name' => $this->name(WorkPattern::class, $w, $name), 'versions' => self::version($w, ['days' => $clean], $from)]);

        return $this->recorder->save($actor, $w, $w->exists ? 'work_pattern.updated' : 'work_pattern.created');
    }

    private function name(string $class, Model $r, string $name): string
    {
        $name = mb_substr(trim($name), 0, 60);
        if ($name === '') {
            throw new DomainException('Give it a name.');
        }
        if ($class::whereRaw('lower(name) = ?', [mb_strtolower($name)])->when($r->exists, fn ($q) => $q->whereKeyNot($r->getKey()))->exists()) {
            throw new DomainException('That name is already used (perhaps by an archived one).');
        }

        return $name;
    }

    /** The history with these values from a date on (today unless given): what comes later is replaced, the past stays. */
    private static function version(Model $r, array $v, ?string $from): array
    {
        $old = $r->exists ? $r->versions : [];
        if ($old === []) {
            return [['from' => null] + $v];
        }
        $from = CarbonImmutable::parse($from ?: now())->toDateString();
        if (array_diff_key($r->asOf($from), ['from' => 1]) == $v && ! collect($old)->contains(fn ($x) => ($x['from'] ?? '') > $from)) {
            return $old;
        }

        return [...array_values(array_filter($old, fn ($x) => ($x['from'] ?? '') < $from)), ['from' => $from] + $v];
    }

    /**
     * Give people and departments a fixed week from a day on; null = none of their own from then (a person follows their
     * department again).
     *
     * @param  list<string>  $employees
     * @param  list<string>  $departments
     */
    public function assign(Actor $actor, ?WorkPattern $week, array $employees, array $departments, string $from): int
    {
        $this->hr($actor);
        if (! $employees && ! $departments) {
            throw new DomainException('Choose the people or departments.');
        }
        if ($week?->archived_at) {
            throw new DomainException('These weekly hours are archived.');
        }
        $from = CarbonImmutable::parse($from)->toDateString();

        return $this->recorder->transaction(function () use ($actor, $week, $employees, $departments, $from) {
            $n = 0;
            foreach ([['employee_id', Employee::whereIn('id', $employees)->get()], ['department_id', Department::whereIn('id', $departments)->get()]] as [$key, $list]) {
                foreach ($list as $who) {
                    foreach (WorkPatternAssignment::where($key, $who->id)->where('starts_on', '>', $from)->get() as $later) {
                        $this->remove($actor, $later, 'work_pattern_assignment.removed', 'Replaced by hours from an earlier day');
                    }
                    $a = WorkPatternAssignment::firstOrNew([$key => $who->id, 'starts_on' => $from]);
                    $a->forceFill(['tenant_id' => $actor->tenantId, 'work_pattern_id' => $week?->id]);
                    $this->recorder->save($actor, $a, 'work_pattern_assignment.saved', branchId: $who->branch_id ?? null);
                    $n++;
                }
            }

            return $n;
        });
    }

    // -------------------------------------------------------------------------------------------- Holidays and rules

    /** Add or rename a holiday, or (not a holiday) work as usual on one of Ghana's. */
    public function saveHoliday(Actor $actor, string $date, string $name, bool $isHoliday): PublicHoliday
    {
        $this->hr($actor);
        $date = CarbonImmutable::parse($date)->toDateString();
        $name = mb_substr(trim($name), 0, 80) ?: (GhanaHolidays::named((int) substr($date, 0, 4))[$date] ?? '');
        if ($name === '') {
            throw new DomainException('Name the holiday.');
        }
        $h = PublicHoliday::firstOrNew(['holiday_date' => $date]);
        $h->forceFill(['tenant_id' => $actor->tenantId, 'name' => $name, 'is_holiday' => $isHoliday]);

        return $this->recorder->save($actor, $h, 'public_holiday.saved');
    }

    public function saveRules(Actor $actor, array $d): AttendanceRule
    {
        $this->hr($actor);
        foreach (['late_mode', 'absent_mode'] as $k) {
            if (! array_key_exists($d[$k] ?? '', AttendanceRule::MODES)) {
                throw new DomainException('Choose what happens with lateness and absence.');
            }
        }
        $r = AttendanceRule::first() ?? new AttendanceRule;
        $own = array_diff_key(AttendanceRule::DEFAULTS, ['overtime_from' => 1]); // when approval began is not a choice
        $r->forceFill(['tenant_id' => $actor->tenantId, 'rules' => array_intersect_key($d, $own) + ($r->rules ?? [])]);

        return $this->recorder->save($actor, $r, 'attendance_rules.saved');
    }

    // -------------------------------------------------------------------------------------------- Rota

    /**
     * Put people on a shift (or a day off) on some days; $clear takes the day off the rota, back to their fixed week.
     *
     * @param  list<array{employee: string, date: string}>  $cells
     */
    public function setRota(Actor $actor, Branch $branch, array $cells, ?string $shiftId, bool $clear = false): int
    {
        $this->manager($actor, $branch);
        $shift = $shiftId ? WorkShift::inUse()->find($shiftId) ?? throw new DomainException('Choose a shift that is in use.') : null;

        return $this->recorder->transaction(function () use ($actor, $branch, $cells, $shift, $clear) {
            $n = 0;
            foreach ($cells as $c) {
                $e = Employee::where('branch_id', $branch->id)->findOrFail($c['employee']);
                $date = CarbonImmutable::parse($c['date']);
                $r = RotaEntry::firstOrNew(['employee_id' => $e->id, 'work_date' => $date->toDateString()]);
                if ($clear) {
                    if ($r->exists) {
                        $this->remove($actor, $r, 'rota.cleared', null, $branch->id);
                        $n++;
                    }

                    continue;
                }
                // Once the week is published a change shows at once, so nobody works from an old rota.
                $r->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch->id, 'work_shift_id' => $shift?->id,
                    'published_at' => $r->published_at ?? ($this->published($branch, $date) ? now() : null)]);
                $this->recorder->save($actor, $r, 'rota.set', branchId: $branch->id);
                $n++;
            }

            return $n;
        });
    }

    /** @return Collection<int, RotaEntry> */
    private function week(Branch $branch, CarbonImmutable $date): Collection
    {
        return RotaEntry::where('branch_id', $branch->id)->whereBetween('work_date', [$date->startOfWeek()->toDateString(), $date->endOfWeek()->toDateString()])->get();
    }

    public function published(Branch $branch, CarbonImmutable $date): bool
    {
        return $this->week($branch, $date)->contains(fn ($r) => $r->published_at !== null);
    }

    /** The week before, day for day, where this week has nothing yet (people who left and archived shifts are skipped). */
    public function copyRota(Actor $actor, Branch $branch, string $week): int
    {
        $this->manager($actor, $branch);
        $start = CarbonImmutable::parse($week)->startOfWeek();
        $taken = $this->week($branch, $start)->map(fn ($r) => $r->employee_id.$r->work_date->toDateString())->flip();
        $shifts = WorkShift::inUse()->pluck('id')->flip();
        $people = Employee::where('branch_id', $branch->id)->where('status', 'active')->pluck('id')->flip();

        return $this->recorder->transaction(function () use ($actor, $branch, $start, $taken, $shifts, $people) {
            $n = 0;
            foreach ($this->week($branch, $start->subWeek()) as $old) {
                $date = CarbonImmutable::parse($old->work_date->toDateString())->addWeek()->toDateString();
                if (isset($taken[$old->employee_id.$date]) || ! isset($people[$old->employee_id]) || ($old->work_shift_id && ! isset($shifts[$old->work_shift_id]))) {
                    continue;
                }
                $n += $this->setRota($actor, $branch, [['employee' => $old->employee_id, 'date' => $date]], $old->work_shift_id);
            }

            return $n;
        });
    }

    public function publishRota(Actor $actor, Branch $branch, string $week): int
    {
        $this->manager($actor, $branch);

        return $this->recorder->transaction(function () use ($actor, $branch, $week) {
            $waiting = $this->week($branch, CarbonImmutable::parse($week))->whereNull('published_at');
            foreach ($waiting as $r) {
                $this->recorder->save($actor, $r->forceFill(['published_at' => now()]), 'rota.published', branchId: $branch->id);
            }

            return $waiting->count();
        });
    }

    // -------------------------------------------------------------------------------------------- Overtime

    /**
     * Approve (all of it, or fewer hours) or refuse the overtime of some days. The hours are worked out again here, never
     * taken from the screen. A decision can change until a payroll has paid it.
     *
     * @param  list<array{employee: string, date: string, centi?: ?int}>  $days
     */
    public function decideOvertime(Actor $actor, array $days, bool $approve, ?string $note, string $tz): int
    {
        $note = mb_substr(trim((string) $note), 0, 255) ?: null;
        if (! $approve && ! $note) {
            throw new DomainException('Give a reason for refusing.');
        }

        return $this->recorder->transaction(function () use ($actor, $days, $approve, $note, $tz) {
            $people = Employee::with('branch')->whereIn('id', array_column($days, 'employee'))->get()->keyBy('id');
            $dates = array_map(fn ($d) => CarbonImmutable::parse($d['date'])->toDateString(), $days);
            $sheets = new Timesheet($people->values(), min($dates), max($dates), $tz);
            foreach ($days as $i => $d) {
                $e = $people->get($d['employee']) ?? throw new DomainException('That employee does not exist.');
                $this->manager($actor, $e->branch);
                if ($e->user_id !== null && $e->user_id === $actor->id) {
                    throw new DomainException('Someone else must decide on your own overtime.', 'own_document');
                }
                $o = $sheets->of($e->id)['days'][$dates[$i]]['overtime'] ?? null;
                $on = CarbonImmutable::parse($dates[$i])->format('j M Y');
                if ($why = match (true) {
                    ! $o || $o['centi'] === 0 => "{$e->name} has no overtime on {$on}.",
                    $o['paid'] !== null => "The overtime of {$e->name} on {$on} is already paid with {$o['paid']}.",
                    $o['status'] === 'covered' => "{$e->name} is not paid overtime: the salary covers long days.",
                    $o['status'] === 'settled' => "The overtime of {$on} was paid with that month's payroll.",
                    default => null,
                }) {
                    throw new DomainException($why);
                }
                $centi = $approve ? (int) ($d['centi'] ?? $o['centi']) : 0;
                if ($approve && ($centi <= 0 || $centi > $o['centi'])) {
                    throw new DomainException('Approve more than 0 and at most the '.number_format($o['centi'] / 100, 2)." hours worked by {$e->name} on {$on}.");
                }
                $a = OvertimeApproval::firstOrNew(['employee_id' => $e->id, 'work_date' => $dates[$i]]);
                $a->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $e->branch_id, 'kind' => $o['kind'], 'worked_centi' => $o['centi'], 'approved_centi' => $centi,
                    'status' => $approve ? 'approved' : 'refused', 'note' => $note, 'decided_by' => $actor->id, 'decided_by_name' => $actor->name, 'decided_at' => now()]);
                $this->recorder->save($actor, $a, $approve ? 'overtime.approved' : 'overtime.refused', $note, $e->branch_id);
            }

            return count($days);
        });
    }

    // -------------------------------------------------------------------------------------------- Shared

    private function remove(Actor $actor, Model $r, string $action, ?string $why = null, ?string $branchId = null): void
    {
        $this->recorder->audit->record($actor, $action, $r, collect($r->getAttributes())->only(['work_date', 'starts_on', 'work_shift_id', 'work_pattern_id', 'employee_id', 'department_id'])
            ->map(fn ($v) => [$v, null])->all(), $why, $branchId);
        $this->recorder->outbox->publish($actor, $r, $action);
        $r->delete();
    }

    private function hr(Actor $actor): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'hr.manage')) {
            throw new AccessDenied;
        }
    }

    private function manager(Actor $actor, Branch $branch): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'attendance.manage', $branch)) {
            throw new AccessDenied;
        }
    }
}
