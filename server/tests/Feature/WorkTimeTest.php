<?php

use App\Domain\Hr\AttendanceService;
use App\Domain\Hr\HrService;
use App\Domain\Hr\PayrollService;
use App\Domain\Hr\Timesheet;
use App\Domain\Hr\WorkPlan;
use App\Domain\Hr\WorkTimeService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\AttendanceRule;
use App\Models\Department;
use App\Models\Employee;
use App\Models\LeaveType;
use App\Models\OvertimeApproval;
use App\Models\RotaEntry;
use App\Models\WorkPattern;
use App\Models\WorkShift;
use App\Security\ScopeType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

// Shifts, fixed weeks, the rota, holidays, lateness and absence, and overtime that a manager approves (HR part 2).
// March 2027: the 1st is a Monday; Independence Day is Saturday the 6th; Good Friday is the 26th.
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = $this->branches['HQ'];
    $this->travelTo(CarbonImmutable::parse('2027-03-31 20:00', 'UTC'));
    $this->hrm = staff($this->owner, 'abena', 4, 'hr_manager');
    $this->officer = staff($this->owner, 'yaa', 3, 'payroll_officer');
    $this->fm = staff($this->owner, 'kwame', 5, 'finance_manager');
    $this->bm = staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->hq->id);
    $this->time = app(WorkTimeService::class);
    $this->shop = app(HrService::class)->saveDepartment(actorFor($this->hrm), new Department, 'SHOP', 'Shop');
    $mk = fn (string $name, ?string $login, array $more = []) => app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, $more + ['name' => $name, 'branch_id' => $this->hq->id,
        'hire_date' => '2027-01-01', 'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 230000, 'department_id' => $this->shop->id,
        'user_id' => $login ? staff($this->owner, $login, 2, 'teller', ScopeType::Branch, $this->hq->id)->id : null]);
    $this->mk = $mk;
    $this->esi = $mk('Esi Cashier', 'esi');
    $this->day = $this->time->saveShift(actorFor($this->hrm), new WorkShift, ['name' => 'Day', 'starts_at' => '08:00', 'ends_at' => '17:00', 'break_minutes' => 60]);
    $this->night = $this->time->saveShift(actorFor($this->hrm), new WorkShift, ['name' => 'Night', 'starts_at' => '22:00', 'ends_at' => '06:00']);
    $this->clock = function (Employee $e, string $in, ?string $out) {
        foreach (array_filter(['in' => $in, 'out' => $out]) as $kind => $at) {
            app(AttendanceService::class)->addManual(actorFor($this->bm), $e->user, $this->hq, $kind, $at, 'test');
        }
    };
    $this->sheet = fn (Employee $e, string $from = '2027-03-01', string $to = '2027-03-31') => (new Timesheet(collect([$e->fresh()]), $from, $to, 'UTC'))->of($e->id);
    $this->week = fn (array $days = [1, 2, 3, 4, 5]) => $this->time->savePattern(actorFor($this->hrm), new WorkPattern, 'Office', array_fill_keys($days, $this->day->id));
});

it('counts a night shift on the day it starts, over midnight and the end of the month', function () {
    $this->time->setRota(actorFor($this->bm), $this->hq, [['employee' => $this->esi->id, 'date' => '2027-03-09'], ['employee' => $this->esi->id, 'date' => '2027-02-28']], $this->night->id);
    foreach (['2027-03-08', '2027-02-28'] as $week) {
        $this->time->publishRota(actorFor($this->bm), $this->hq, $week);
    }
    ($this->clock)($this->esi, '2027-02-28 21:55', '2027-03-01 06:05');
    ($this->clock)($this->esi, '2027-03-10 00:20', '2027-03-10 06:00'); // late for the 9th, though it is already the 10th

    $march = ($this->sheet)($this->esi);
    expect($march['open'])->toBe([])->and($march['stray'])->toBe([]) // the clock-out of 1 March belongs to February
        ->and(array_keys(array_filter($march['days'], fn ($d) => $d['centi'] > 0)))->toBe(['2027-03-09'])
        ->and($march['days']['2027-03-09'])->toMatchArray(['late' => 140, 'absent' => false, 'centi' => 566]);
    expect(($this->sheet)($this->esi, '2027-02-01', '2027-02-28')['total_centi'])->toBe(816);
});

it('compares the clock with the fixed week: late, early, absent, the break, leave and holidays', function () {
    $week = ($this->week)();
    $this->time->assign(actorFor($this->hrm), $week, [], [$this->shop->id], '2027-03-01');
    ($this->clock)($this->esi, '2027-03-01 07:55', '2027-03-01 17:00'); // on time: 9 h 5 less the hour's break
    ($this->clock)($this->esi, '2027-03-02 08:09', '2027-03-02 17:00'); // within the grace period
    ($this->clock)($this->esi, '2027-03-03 08:30', '2027-03-03 15:00'); // late and early
    ($this->clock)($this->esi, '2027-03-04 08:00', '2027-03-04 12:00');
    ($this->clock)($this->esi, '2027-03-04 13:00', '2027-03-04 17:00'); // clocked out for the break: not taken off twice
    ($this->clock)($this->esi, '2027-03-05 08:00', null); // forgot to clock out
    $annual = LeaveType::where('code', 'ANNUAL')->sole();
    $hr = app(HrService::class);
    $l = $hr->requestLeave(actorFor($this->hrm), $this->esi, $annual, '2027-03-25', '2027-03-30');
    expect($l->days)->toBe(2); // Good Friday, the weekend and Easter Monday are not taken from the allowance
    $hr->decideLeave(actorFor($this->bm), $l, true);

    $s = ($this->sheet)($this->esi);
    expect($s['days']['2027-03-01'])->toMatchArray(['centi' => 808, 'late' => 0])
        ->and($s['days']['2027-03-02']['late'])->toBe(0)
        ->and($s['days']['2027-03-03'])->toMatchArray(['late' => 30, 'early' => 120])
        ->and($s['days']['2027-03-04']['centi'])->toBe(800)
        ->and($s['open'])->toBe(['2027-03-05 08:00'])->and($s['days']['2027-03-05']['absent'])->toBeFalse()
        ->and($s['days']['2027-03-08']['absent'])->toBeTrue()
        ->and($s['days']['2027-03-26'])->toMatchArray(['absent' => false, 'holiday' => 'Good Friday'])
        ->and($s['days']['2027-03-25'])->toMatchArray(['absent' => false, 'leave' => $annual->name])
        ->and($s['days']['2027-03-06']['plan'])->toBe('Holiday')->and($s['days']['2027-03-07']['plan'])->toBe('Day off')
        ->and($s['absent_days'])->toBe(14); // the 8th to the 24th, and the 31st

    // New times from a date leave the past alone; a person's own hours come before the department's.
    $this->time->saveShift(actorFor($this->hrm), $this->day->fresh(), ['name' => 'Day', 'starts_at' => '09:00', 'ends_at' => '18:00', 'break_minutes' => 60], '2027-03-03');
    $s = ($this->sheet)($this->esi);
    expect($s['days']['2027-03-03']['late'])->toBe(0)->and($s['days']['2027-03-01']['plan'])->toBe('Day 08:00–17:00')->and($s['days']['2027-03-08']['plan'])->toBe('Day 09:00–18:00');
    $six = $this->time->savePattern(actorFor($this->hrm), new WorkPattern, 'Saturdays', [6 => $this->day->id]);
    $this->time->assign(actorFor($this->hrm), $six, [$this->esi->id], [], '2027-03-08');
    $s = ($this->sheet)($this->esi);
    expect($s['days']['2027-03-08']['absent'])->toBeFalse()->and($s['days']['2027-03-13']['absent'])->toBeTrue()
        ->and(WorkPlan::holders($six))->toBe(1);
});

it('follows the published rota before the fixed week, and the holiday calendar with Eid added', function () {
    $this->time->assign(actorFor($this->hrm), ($this->week)(), [$this->esi->id], [], '2027-03-01');
    $this->time->saveHoliday(actorFor($this->hrm), '2027-03-10', 'Eid al-Fitr', true);
    $this->time->saveHoliday(actorFor($this->hrm), '2027-03-26', '', false); // this company works on Good Friday
    $bm = actorFor($this->bm);
    $this->time->setRota($bm, $this->hq, [['employee' => $this->esi->id, 'date' => '2027-03-09']], null);
    $s = ($this->sheet)($this->esi);
    expect($s['days']['2027-03-09']['absent'])->toBeTrue() // not published yet
        ->and($s['days']['2027-03-10'])->toMatchArray(['absent' => false, 'holiday' => 'Eid al-Fitr'])->and($s['days']['2027-03-26']['absent'])->toBeTrue();
    $this->time->publishRota($bm, $this->hq, '2027-03-08');
    expect(($this->sheet)($this->esi)['days']['2027-03-09'])->toMatchArray(['absent' => false, 'plan' => 'Day off']);

    expect($this->time->copyRota($bm, $this->hq, '2027-03-15'))->toBe(1)->and($this->time->copyRota($bm, $this->hq, '2027-03-15'))->toBe(0)
        ->and(RotaEntry::where('work_date', '2027-03-16')->sole()->published_at)->toBeNull();
    $this->time->setRota($bm, $this->hq, [['employee' => $this->esi->id, 'date' => '2027-03-11']], $this->night->id);
    expect(RotaEntry::where('work_date', '2027-03-11')->sole()->published_at)->not->toBeNull(); // the week is already published
    $this->time->setRota($bm, $this->hq, [['employee' => $this->esi->id, 'date' => '2027-03-11']], null, clear: true);
    expect(RotaEntry::where('work_date', '2027-03-11')->exists())->toBeFalse();

    $other = staff($this->owner, 'ama', 4, 'branch_manager', ScopeType::Branch, collect($this->branches)->first(fn ($b) => $b->id !== $this->hq->id)->id);
    expect(fn () => $this->time->publishRota(actorFor($other), $this->hq, '2027-03-08'))->toThrow(AccessDenied::class)
        ->and(fn () => $this->time->saveShift($bm, new WorkShift, ['name' => 'X', 'starts_at' => '08:00', 'ends_at' => '12:00']))->toThrow(AccessDenied::class);
});

it('pays overtime only once and only as a manager approved it, with the rates for days off and holidays', function () {
    $bm = actorFor($this->bm);
    $this->time->assign(actorFor($this->hrm), ($this->week)(), [$this->esi->id], [], '2027-03-01');
    $rules = ['grace_minutes' => 10, 'late_mode' => 'report', 'absent_mode' => 'report', 'holiday_overtime' => true, 'rest_rate_bp' => 20000, 'holiday_rate_bp' => 25000];
    $this->time->saveRules(actorFor($this->hrm), $rules);
    ($this->clock)($this->esi, '2027-03-01 08:00', '2027-03-01 20:00'); // 11 h worked: 3 over
    ($this->clock)($this->esi, '2027-03-02 08:00', '2027-03-02 17:10'); // 10 minutes: too little to count
    ($this->clock)($this->esi, '2027-03-06 09:00', '2027-03-06 11:00'); // Independence Day
    ($this->clock)($this->esi, '2027-03-07 09:00', '2027-03-07 13:00'); // Sunday, a day off
    $s = ($this->sheet)($this->esi);
    expect(array_map(fn ($d) => [$d['overtime']['centi'], $d['overtime']['kind']], array_filter($s['days'], fn ($d) => $d['overtime'])))
        ->toBe(['2027-03-01' => [300, 'normal'], '2027-03-06' => [200, 'holiday'], '2027-03-07' => [400, 'rest']]);

    $day = fn (string $d, ?int $centi = null) => array_filter(['employee' => $this->esi->id, 'date' => $d, 'centi' => $centi]);
    $this->time->decideOvertime($bm, [$day('2027-03-01', 250)], true, 'Half an hour was lunch', 'UTC');
    $this->time->decideOvertime($bm, [$day('2027-03-06'), $day('2027-03-07')], true, null, 'UTC');
    expect(fn () => $this->time->decideOvertime($bm, [$day('2027-03-01', 400)], true, null, 'UTC'))->toThrow(DomainException::class, 'at most')
        ->and(fn () => $this->time->decideOvertime($bm, [$day('2027-03-02')], true, null, 'UTC'))->toThrow(DomainException::class, 'no overtime')
        ->and(fn () => $this->time->decideOvertime($bm, [$day('2027-03-01')], false, '', 'UTC'))->toThrow(DomainException::class, 'reason')
        ->and(fn () => $this->time->decideOvertime(actorFor($this->esi->user), [$day('2027-03-01')], true, null, 'UTC'))->toThrow(AccessDenied::class);

    $pay = app(PayrollService::class);
    $run = $pay->prepare(actorFor($this->officer), 2027, 3);
    $lines = collect($run->payslips()->sole()->lines)->pluck('amount_minor', 'code');
    $hour = 230000 / (23 * 8); // 12.50
    expect($lines['OVERTIME'])->toBe(4688)->and($lines['OVERTIME_REST'])->toEqual($hour * 4 * 2)->and($lines['OVERTIME_HOLIDAY'])->toEqual($hour * 2 * 2.5);

    // A change after the draft must be in it before anyone approves; after approval it is closed.
    $this->travel(1)->minutes();
    $this->time->decideOvertime($bm, [$day('2027-03-07')], false, 'Not asked for', 'UTC');
    expect(fn () => $pay->approve(actorFor($this->fm), $run->fresh()))->toThrow(DomainException::class, 'Recalculate');
    $pay->approve(actorFor($this->fm), $pay->prepare(actorFor($this->officer), 2027, 3));
    expect(OvertimeApproval::whereNotNull('payroll_run_id')->count())->toBe(2)
        ->and(fn () => $this->time->decideOvertime($bm, [$day('2027-03-01')], true, null, 'UTC'))->toThrow(DomainException::class, 'already paid');

    // Approved after its month was paid: it comes with the next payroll, once.
    $this->time->decideOvertime($bm, [$day('2027-03-07')], true, null, 'UTC');
    $this->travelTo(CarbonImmutable::parse('2027-04-30 20:00', 'UTC'));
    $april = $pay->prepare(actorFor($this->officer), 2027, 4);
    expect($april->payslips()->sole()->overtime_hours)->toEqual(4);
    $pay->approve(actorFor($this->fm), $april);
    $this->travelTo(CarbonImmutable::parse('2027-05-31 20:00', 'UTC'));
    expect($pay->prepare(actorFor($this->officer), 2027, 5)->payslips()->sole()->overtime_hours)->toEqual(0);
});

it('counts hours above the weekly limit as overtime, and leaves days paid before approval existed alone', function () {
    foreach (range(1, 6) as $d) {
        ($this->clock)($this->esi, "2027-03-0{$d} 08:00", "2027-03-0{$d} 16:00");
    }
    expect(($this->sheet)($this->esi)['overtime_centi'])->toBe(0);
    AttendanceRule::query()->delete();
    (new AttendanceRule)->forceFill(['tenant_id' => $this->tenant->id, 'rules' => ['weekly_hours' => 40, 'overtime_from' => '2027-03-06']])->save();
    expect(($this->sheet)($this->esi)['days']['2027-03-06']['overtime'])->toMatchArray(['centi' => 800, 'status' => 'waiting']);
    AttendanceRule::sole()->forceFill(['rules' => ['weekly_hours' => 40, 'overtime_from' => '2027-04-01']])->save();
    expect(($this->sheet)($this->esi)['days']['2027-03-06']['overtime']['status'])->toBe('settled')
        ->and(fn () => $this->time->decideOvertime(actorFor($this->bm), [['employee' => $this->esi->id, 'date' => '2027-03-06']], true, null, 'UTC'))->toThrow(DomainException::class, 'that month');
});

it('suggests or makes deductions for lateness and absence, and HR decides in the draft', function () {
    $this->time->assign(actorFor($this->hrm), ($this->week)(), [$this->esi->id], [], '2027-03-29'); // three planned days
    ($this->clock)($this->esi, '2027-03-30 09:00', '2027-03-30 17:00');
    ($this->clock)($this->esi, '2027-03-31 08:00', '2027-03-31 17:00');
    $this->time->saveHoliday(actorFor($this->hrm), '2027-03-29', 'Easter Monday', false); // worked as usual, and Esi was absent
    $pay = app(PayrollService::class);
    $slip = fn () => $pay->prepare(actorFor($this->officer), 2027, 3)->payslips()->sole();
    expect($slip()->basic_minor)->toBe(230000)->and($slip()->attendance['absent']['status'])->toBeNull(); // report only

    $rules = ['grace_minutes' => 10, 'late_mode' => 'suggest', 'absent_mode' => 'suggest'];
    $this->time->saveRules(actorFor($this->hrm), $rules);
    expect($slip()->basic_minor)->toBe(230000)->and($slip()->attendance['absent'])->toMatchArray(['status' => 'suggested', 'amount_minor' => 10000]);

    $this->actingAs(withMfa($this->hrm->fresh()), 'web');
    $run = $slip()->run;
    $shown = $this->getJson("/office-api/payroll/{$run->id}")->assertOk()->json('attendance');
    expect($shown['can_decide'])->toBeTrue()->and(collect($shown['rows'])->pluck('amount', 'kind')->all())->toBe(['absent' => 10000, 'late' => 1250]);
    $this->postJson("/office-api/payroll/{$run->id}/deductions", ['decisions' => [['employee' => $this->esi->id, 'kind' => 'absent', 'decision' => 'accepted'],
        ['employee' => $this->esi->id, 'kind' => 'late', 'decision' => 'removed']]])->assertOk();
    $lines = collect($slip()->lines)->pluck('amount_minor', 'code');
    expect($lines['ABSENT'])->toBe(-10000)->and($lines->has('LATE'))->toBeFalse()->and($slip()->basic_minor)->toBe(220000);

    DB::table('attendance_deductions')->delete();
    $this->time->saveRules(actorFor($this->hrm), ['late_mode' => 'auto', 'absent_mode' => 'report'] + $rules);
    expect(collect($slip()->lines)->pluck('amount_minor', 'code')->only('LATE', 'ABSENT')->all())->toBe(['LATE' => -1250]);
});

it('shows managers the time of their own branch without pay, and lets HR set it all up', function () {
    ($this->mk)('Ama Other', 'amao', ['branch_id' => collect($this->branches)->first(fn ($b) => $b->id !== $this->hq->id)->id]);
    ($this->clock)($this->esi, '2027-03-01 08:00', '2027-03-01 19:00');
    $this->actingAs(withMfa($this->bm->fresh()), 'web');
    $t = $this->getJson('/office-api/timesheets?month=2027-03&check=waiting')->assertOk()->json();
    expect($t['total'])->toBe(1)->and($t['rows'][0])->toMatchArray(['name' => 'Esi Cashier', 'hours' => '11.00', 'waiting' => '3.00'])->and(json_encode($t))->not->toContain('salary')->not->toContain('230000')
        ->and($t['waiting'])->toBe([['employee' => $this->esi->id, 'date' => '2027-03-01']]);
    expect(collect($this->getJson('/office-api/timesheets?month=2027-03')->json('rows'))->pluck('name')->all())->toBe(['Esi Cashier']);
    expect(collect($this->getJson('/office-api/todo')->assertOk()->json('groups'))->firstWhere('key', 'overtime')['count'])->toBe(1);
    $this->postJson('/office-api/timesheets/overtime', ['approve' => true, 'days' => $t['waiting']])->assertOk()->assertJson(['message' => 'Overtime approved for 1 day.']);
    expect(collect($this->getJson('/office-api/todo')->json('groups'))->firstWhere('key', 'overtime'))->toBeNull();
    expect($this->get('/office-api/timesheets/export?month=2027-03&format=csv')->assertOk()->streamedContent())->toContain('Esi Cashier')->not->toContain('Ama Other');
    expect($this->get('/office-api/timesheets/export?month=2027-03&format=csv&daily=1')->assertOk()->streamedContent())->toContain('08:00–19:00')->toContain('Approved');
    $this->getJson('/office-api/working-hours')->assertForbidden();

    $cell = ['employee' => $this->esi->id, 'date' => '2027-04-06'];
    $this->postJson('/office-api/rota', ['action' => 'set', 'branch' => $this->hq->id, 'shift' => $this->night->id, 'cells' => [$cell]])->assertOk();
    $this->postJson('/office-api/rota', ['action' => 'set', 'branch' => $this->hq->id, 'shift' => $this->day->id, 'cells' => [['date' => '2027-04-07'] + $cell]])->assertOk();
    $r = $this->getJson("/office-api/rota?branch={$this->hq->id}&week=2027-04-05")->assertOk()->json();
    expect($r['unpublished'])->toBe(2)->and($r['rows'][0]['hours'])->toBe('16.00')->and($r['rows'][0]['cells'][2]['warning'])->toContain('2 hours of rest')
        ->and($r['days'][0]['date'])->toBe('2027-04-05')->and($r['days'][1]['working'])->toBe(1);
    $this->postJson('/office-api/rota', ['action' => 'publish', 'branch' => $this->hq->id, 'week' => '2027-04-05'])->assertOk();
    expect($this->get("/office-api/rota/export?branch={$this->hq->id}&week=2027-04-05&format=csv")->assertOk()->streamedContent())->toContain('Night 22:00–06:00');
    $this->postJson('/office-api/rota', ['action' => 'publish', 'branch' => collect($this->branches)->first(fn ($b) => $b->id !== $this->hq->id)->id, 'week' => '2027-04-05'])->assertForbidden();

    $this->actingAs(withMfa($this->hrm->fresh()), 'web');
    $shift = $this->postJson('/office-api/working-hours/shifts', ['name' => 'Half day', 'starts_at' => '08:00', 'ends_at' => '13:00'])->assertOk()->json('id');
    $week = $this->postJson('/office-api/working-hours/weeks', ['name' => 'Six days', 'days' => [1 => $this->day->id, 2 => $this->day->id, 6 => $shift]])->assertOk()->json('id');
    $this->postJson('/office-api/working-hours/assign', ['week' => $week, 'departments' => [$this->shop->id], 'from' => '2027-04-01'])->assertOk();
    $this->postJson('/office-api/working-hours/holidays', ['date' => '2027-05-16', 'name' => 'Eid al-Adha', 'is_holiday' => true])->assertOk();
    $this->postJson('/office-api/working-hours/rules', ['grace_minutes' => 5, 'late_mode' => 'auto', 'absent_mode' => 'report', 'minimum_overtime_minutes' => 0, 'count_early' => false, 'rest_day_overtime' => true,
        'holiday_overtime' => true, 'rest_rate' => '2', 'holiday_rate' => '', 'weekly_hours' => ''])->assertOk();
    $this->travelTo(CarbonImmutable::parse('2027-04-02 09:00', 'UTC'));
    $s = $this->getJson('/office-api/working-hours')->assertOk()->json();
    expect(collect($s['weeks'])->sole())->toMatchArray(['summary' => 'Mon–Tue Day · Sat Half day', 'who' => ['Shop (department)']])->and($s['rules'])->toMatchArray(['grace_minutes' => '5', 'rest_rate' => '2', 'count_early' => false])
        ->and(collect($s['holidays'])->pluck('name'))->toContain('Eid al-Adha', 'Good Friday')->and(AttendanceRule::sole()->rules['late_mode'])->toBe('auto');
    $this->postJson("/office-api/working-hours/shift/{$shift}/archive", ['reason' => 'No longer used'])->assertStatus(422);
    $this->postJson("/office-api/working-hours/week/{$week}/archive", ['reason' => 'No longer used'])->assertStatus(422);

    $mine = $this->actingAs($this->esi->user->fresh(), 'web')->getJson('/office-api/my-hr')->assertOk()->json();
    expect($mine['shifts'][0]['date'])->toBe(now()->toDateString())->and($mine['shifts'])->toHaveCount(14); // from today, not from the 1st
    expect(collect($mine['shifts'])->firstWhere('date', '2027-04-06')['text'])->toBe('Night 22:00–06:00')->and(collect($mine['shifts'])->firstWhere('date', '2027-04-05')['text'])->toBe('Day 08:00–17:00');
});
