<?php

use App\Domain\Hr\HrService;
use App\Domain\Hr\Salaries;
use App\Models\Employee;
use App\Models\EmployeePayItem;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayItem;
use App\Models\PayrollProfile;
use App\Models\PayrollRun;
use App\Security\ScopeType;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->actingAs($this->hrm);
});

it('adds an employee and prepares, approves and shows the payroll on screen', function () {
    $this->postJson('/office-api/employees', ['name' => 'Akosua Mensah', 'branch_id' => $this->branches['HQ']->id, 'employment_type' => 'permanent',
        'hire_date' => now()->startOfMonth()->toDateString(), 'basic_salary' => '2500', 'pay_items' => [['item' => PayItem::where('code', 'TRANSPORT')->sole()->id, 'value' => '200']], 'overtime_rate' => '1.5', 'tier3_pct' => '0',
        'pay_method' => 'momo', 'momo_number' => '0244000111', 'ssnit_no' => 'C123456789012'])->assertOk();
    $e = Employee::sole();
    expect(Salaries::of($e, today()))->toBe(250000)->and(EmployeePayItem::sole()->amount_minor)->toBe(20000)->and($e->overtime_rate_bp)->toBe(15000);
    expect(collect($this->getJson('/office-api/employees')->assertOk()->json('rows'))->pluck('name'))->toContain('Akosua Mensah');
    $this->postJson('/office-api/payroll', ['month' => now()->month, 'year' => now()->year, 'pay_date' => now()->endOfMonth()->toDateString()])->assertOk();
    $run = PayrollRun::sole();
    expect(json_encode($this->getJson("/office-api/payroll/{$run->id}")->assertOk()->json()))->toContain('Akosua Mensah');
    expect($this->getJson('/office-api/payroll-rules')->assertOk()->json('profile.verified'))->toBeNull(); // not yet checked by an accountant
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($this->fm, 'web');
    $this->postJson("/office-api/payroll/{$run->id}/action", ['action' => 'approve'])->assertOk();
    expect($run->fresh()->status)->toBe('approved');
    $this->get(route('print.payslips', $run))->assertOk()->assertSee('Akosua Mensah')->assertSee('NET PAY');
    $this->get(route('print.pay-sheet', $run))->assertOk()->assertSee('0244000111');
    // The accountant (finance manager) checks the rules and confirms them.
    $this->postJson('/office-api/payroll-rules/verify', $this->getJson('/office-api/payroll-rules')->assertOk()->json('profile.values'))->assertOk();
    expect(PayrollProfile::inForce()->verified_by_name)->toBe('Kwame')->and($this->getJson('/office-api/payroll-rules')->json('profile.verified'))->toStartWith('Checked by Kwame');
});

it('lets staff request leave and see payslips themselves, and managers approve it', function () {
    $staff = withMfa(staff($this->owner, 'esi', 2, 'teller', ScopeType::Branch, $this->branches['HQ']->id));
    app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, ['name' => 'Esi', 'user_id' => $staff->id, 'branch_id' => $this->branches['HQ']->id,
        'hire_date' => now()->subYear()->toDateString(), 'pay_method' => 'cash', 'employment_type' => 'permanent', 'basic_salary_minor' => 150000]);
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($staff, 'web');
    $mon = now()->addWeeks(2)->startOfWeek();
    expect(json_encode($this->getJson('/office-api/my-hr')->assertOk()->json()))->toContain('Annual leave');
    $this->postJson('/office-api/leave', ['mine' => true, 'leave_type_id' => LeaveType::where('code', 'ANNUAL')->value('id'), 'starts_on' => $mon->toDateString(),
        'ends_on' => $mon->copy()->addDays(1)->toDateString()])->assertOk();
    expect(LeaveRequest::sole()->days)->toBe(2);
    $this->getJson('/office-api/employees')->assertForbidden();
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs(withMfa(staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->branches['HQ']->id)), 'web');
    expect(json_encode($this->getJson('/office-api/leave')->assertOk()->json()))->toContain('Esi');
    $this->postJson('/office-api/leave/'.LeaveRequest::sole()->id.'/action', ['action' => 'approve'])->assertOk();
    expect(LeaveRequest::sole()->status)->toBe('approved');
    expect(json_encode($this->getJson('/office-api/timesheets')->assertOk()->json()))->toContain('Esi');
});

it('keeps HR and payroll from people without access, including IT admin', function () {
    $teller = staff($this->owner, 'cash', 2, 'teller'); // before IT Admin: after that the owner no longer adds users
    foreach ([staff($this->owner, 'it', 4, 'it_admin'), $teller] as $u) {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->actingAs(withMfa($u), 'web');
        $this->getJson('/office-api/employees')->assertForbidden();
        $this->getJson('/office-api/payroll')->assertForbidden();
        $this->getJson('/office-api/loans')->assertForbidden();
    }
});
