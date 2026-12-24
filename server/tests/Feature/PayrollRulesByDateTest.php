<?php

use App\Domain\Hr\HrBaseline;
use App\Domain\Hr\HrService;
use App\Domain\Hr\PayrollService;
use App\Domain\Support\DomainException;
use App\Models\Employee;
use App\Models\PayrollProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2026-08-10 09:00:00');
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->ama = app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, ['name' => 'Ama', 'branch_id' => $this->hq->id, 'hire_date' => '2025-01-01',
        'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 300000]);
    $this->pay = app(PayrollService::class);
});
afterEach(fn () => Carbon::setTestNow());

it('pays each month on the rules of that month', function () {
    $tax = fn (int $y, int $m) => $this->pay->prepare(actorFor($this->hrm), $y, $m)->payslips()->sole()->paye_minor;
    expect($tax(2025, 12))->toBe(38688)->and($tax(2026, 8))->toBe(38688) // the 2024 bands until August 2026
        ->and($tax(2026, 9))->toBe(37573)->and($tax(2027, 1))->toBe(37573); // Act 1178
    $this->actingAs($this->fm, 'web');
    expect($this->getJson('/office-api/payroll-rules')->json('profile.from'))->toBe('2026-01'); // in force in August, not the newest
    Carbon::setTestNow('2026-09-03 09:00:00');
    expect($this->getJson('/office-api/payroll-rules')->json('profile.from'))->toBe('2026-09');
});

it('gives an installed company the new rules once, on top of its own figures', function () {
    DB::table('payroll_profiles')->where('code', '!=', 'GH-2024')->delete();
    $old = PayrollProfile::sole();
    $old->update(['rules' => ['standard_day_hours' => 9, 'tier3_relief_bp' => 1000] + $old->rules]);
    HrBaseline::ensure($this->tenant->fresh());
    HrBaseline::ensure($this->tenant->fresh());
    expect(PayrollProfile::count())->toBe(3);
    $sep = PayrollProfile::firstWhere('code', 'GH-2026-09');
    expect($sep->rules['standard_day_hours'])->toBe(9)->and($sep->rules['tier3_relief_bp'])->toBe(1000)->and($sep->rules['paye_bands'][0])->toBe([58800, 0])
        ->and($sep->rules['ssnit']['max_basic_minor'])->toBe(6900000)->and($sep->verified_at)->toBeNull();

    // An accountant who already entered their own from that month keeps it.
    DB::table('payroll_profiles')->where('code', 'GH-2026-09')->update(['code' => 'OWN-1']);
    HrBaseline::ensure($this->tenant->fresh());
    expect(PayrollProfile::whereDate('effective_from', '2026-09-01')->sole()->code)->toBe('OWN-1');
});

it('makes a draft be recalculated when its rules changed, and keeps used rules as they were', function () {
    $run = $this->pay->prepare(actorFor($this->hrm), 2026, 8);
    $jan = PayrollProfile::inForce('2026-08-31');
    Carbon::setTestNow('2026-08-10 10:00:00');
    $this->actingAs($this->fm, 'web');
    $v = $this->getJson("/office-api/payroll-rules?id={$jan->id}")->assertOk()->json('profile.values');
    expect($v['max_basic'])->toBe('69000.00');
    $this->postJson('/office-api/payroll-rules/verify', ['id' => $jan->id] + $v)->assertOk(); // confirmed as it was: the draft still stands
    expect($run->fresh()->rulesChanged())->toBeFalse();
    $this->postJson('/office-api/payroll-rules/verify', ['id' => $jan->id, 'tier3_relief' => '10'] + $v)->assertOk();
    expect($this->getJson("/office-api/payroll/{$run->id}")->json('rules_changed'))->toBeTrue();
    expect(fn () => $this->pay->approve(actorFor($this->fm), $run))->toThrow(DomainException::class, 'Recalculate');
    Carbon::setTestNow('2026-08-10 11:00:00');
    $this->pay->prepare(actorFor($this->hrm), 2026, 8);
    $this->pay->approve(actorFor($this->fm), $run->fresh());

    $this->postJson('/office-api/payroll-rules/verify', ['id' => $jan->id, 'employee' => '6'] + $v)->assertStatus(422)->assertJsonFragment(['error' => 'rules_used']);
    expect($jan->fresh()->rules['ssnit']['employee_bp'])->toBe(550);
});

it('adds new rules from a month, for later months only', function () {
    $this->pay->approve(actorFor($this->fm), $this->pay->prepare(actorFor($this->hrm), 2026, 8));
    $this->actingAs($this->fm, 'web');
    $sep = PayrollProfile::firstWhere('code', 'GH-2026-09');
    $v = $this->getJson("/office-api/payroll-rules?id={$sep->id}")->json('profile.values');
    $add = fn (string $from) => $this->postJson('/office-api/payroll-rules', ['id' => $sep->id, 'from' => $from, 'employee' => '6'] + $v);
    $add('')->assertStatus(422);
    $add('2026-09')->assertStatus(422); // there are rules from that month
    $add('2026-07')->assertStatus(422); // August is approved
    $id = $add('2027-01')->assertOk()->json('id');
    $new = PayrollProfile::findOrFail($id);
    expect($new->rules['ssnit']['employee_bp'])->toBe(600)->and($new->verified_by_name)->toBe('Kwame')
        ->and(PayrollProfile::inForce('2026-12-31')->id)->toBe($sep->id)->and(PayrollProfile::inForce('2027-01-31')->id)->toBe($id);
    // The month was typed wrongly: it can be moved while nobody has been paid with it.
    $this->postJson('/office-api/payroll-rules/verify', ['id' => $id, 'from' => '2027-02'] + $v)->assertOk();
    expect($new->fresh()->effective_from->toDateString())->toBe('2027-02-01');

    $this->actingAs($this->hrm, 'web'); // prepares payroll, does not approve it
    $add('2027-05')->assertForbidden();
});
