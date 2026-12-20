<?php

use App\Domain\Hr\HrService;
use App\Domain\Hr\PayslipPaper;
use App\Models\AuditEvent;
use App\Models\Department;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Security\ScopeType;

// Filters, order, export and print on the People lists, and payslips one person a page (owner 2026-12-20).

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->officer = withMfa(staff($this->owner, 'yaa', 3, 'payroll_officer'));
    $this->bm = withMfa(staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->b['HQ']->id));
    $this->other = collect($this->b)->first(fn ($b) => $b->id !== $this->b['HQ']->id);
    $this->sales = Department::create(['tenant_id' => $this->tenant->id, 'code' => 'SAL', 'name' => 'Sales']);
    $this->stores = Department::create(['tenant_id' => $this->tenant->id, 'code' => 'STO', 'name' => 'Stores']);
    $add = fn (string $name, $branch, $dept, string $type, int $pay, string $how, array $more = []) => app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, $more + ['name' => $name,
        'branch_id' => $branch->id, 'department_id' => $dept?->id, 'employment_type' => $type, 'hire_date' => '2026-01-01', 'pay_method' => $how, 'basic_salary_minor' => $pay,
        'momo_number' => $how === 'momo' ? '0244000111' : null, 'bank_name' => $how === 'bank' ? 'GCB' : null, 'bank_account_no' => $how === 'bank' ? '10203040' : null]);
    $this->ama = $add('Ama Sales', $this->b['HQ'], $this->sales, 'permanent', 300000, 'bank', ['ssnit_no' => 'C123', 'ghana_card_no' => 'GHA-1']);
    $this->esi = $add('Esi Stores', $this->b['HQ'], $this->stores, 'contract', 200000, 'momo', ['contract_end' => now()->addDays(20)->toDateString()]);
    $this->yaw = $add('Yaw Casual', $this->other, null, 'casual', 100000, 'cash');
    $this->names = fn (string $url) => collect($this->getJson($url)->assertOk()->json('rows'))->pluck('name')->all();
});

it('filters, sorts and exports the staff list', function () {
    $this->actingAs($this->hrm, 'web');
    $n = $this->names;
    expect($n('/office-api/employees?sort=name'))->toBe(['Ama Sales', 'Esi Stores', 'Yaw Casual'])
        ->and($n('/office-api/employees?sort=name&dir=desc'))->toBe(['Yaw Casual', 'Esi Stores', 'Ama Sales'])
        ->and($n("/office-api/employees?department={$this->sales->id}"))->toBe(['Ama Sales'])
        ->and($n("/office-api/employees?department[]={$this->sales->id}&department[]=none"))->toBe(['Ama Sales', 'Yaw Casual'])
        ->and($n("/office-api/employees?branch={$this->other->id}"))->toBe(['Yaw Casual'])
        ->and($n('/office-api/employees?type[]=contract&type[]=casual'))->toBe(['Esi Stores', 'Yaw Casual'])
        ->and($n('/office-api/employees?check=contract'))->toBe(['Esi Stores'])
        ->and($n('/office-api/employees?check=ids'))->toBe(['Esi Stores', 'Yaw Casual'])
        ->and($n('/office-api/employees?branch=not-an-id'))->toBe([]) // nonsense finds nobody, it does not break the list
        ->and($this->getJson('/office-api/employees')->json('filters.departments.*.label'))->toBe(['Sales', 'Stores', 'No department']);
    foreach (['number', 'branch', 'department', 'type', 'started', 'status'] as $sort) {
        expect($n("/office-api/employees?sort={$sort}&dir=desc"))->toHaveCount(3);
    }
    $csv = $this->get("/office-api/export/employees?format=csv&department={$this->sales->id}")->assertOk()->streamedContent();
    expect($csv)->toContain('Ama Sales')->toContain('GHA-1')->not->toContain('Esi Stores')->not->toContain('3,000.00')->not->toContain('3000');
    expect($this->get('/office-api/export/employees?format=pdf')->assertOk()->headers->get('content-disposition'))->toStartWith('attachment')
        ->and($this->get('/office-api/export/employees?format=pdf&print=1')->assertOk()->headers->get('content-disposition'))->toStartWith('inline');
    expect(json_encode(AuditEvent::where('action', 'data.exported')->pluck('changes')))->toContain('Department: Sales');

    // A branch manager: their own branch only, and no SSNIT or Ghana Card numbers.
    $this->actingAs($this->bm, 'web');
    expect($n('/office-api/employees?sort=name'))->toBe(['Ama Sales', 'Esi Stores'])->and($n("/office-api/employees?branch={$this->other->id}"))->toBe([])
        ->and($this->getJson('/office-api/employees')->json('filters.branches'))->toHaveCount(1);
    expect($this->get('/office-api/export/employees?format=csv')->assertOk()->streamedContent())->toContain('Ama Sales')->not->toContain('Yaw Casual')->not->toContain('GHA-1')->not->toContain('SSNIT');
    foreach (['payroll', 'loans'] as $list) {
        $this->get("/office-api/export/{$list}?format=csv")->assertForbidden();
    }
});

it('filters, groups, exports and prints a payroll, each person on their own page', function () {
    $this->actingAs($this->officer, 'web');
    $id = $this->postJson('/office-api/payroll', ['month' => now()->month, 'year' => now()->year])->assertOk()->json('id');
    $run = fn (string $q = '') => $this->getJson("/office-api/payroll/{$id}?{$q}")->assertOk()->json();
    $who = fn (string $q) => collect($run($q)['payslips'])->pluck('employee')->all();
    $all = $run();
    expect($all['people'])->toBe(3)->and($all['shown']['people'])->toBe(3)->and($all['shown']['net'])->toBe($all['net'])->and($all['filters']['types'])->toHaveCount(3);
    expect($who("department={$this->sales->name}"))->toBe(['Ama Sales'])->and($who('department=none'))->toBe(['Yaw Casual'])->and($who("branch={$this->other->id}"))->toBe(['Yaw Casual'])
        ->and($who('type=contract'))->toBe(['Esi Stores'])->and($who('pay[]=bank&pay[]=cash'))->toBe(['Ama Sales', 'Yaw Casual'])->and($who('q=esi'))->toBe(['Esi Stores'])
        ->and($who('sort=net&dir=desc'))->toBe(['Ama Sales', 'Esi Stores', 'Yaw Casual'])->and($who('sort=net'))->toBe(['Yaw Casual', 'Esi Stores', 'Ama Sales']);
    $grouped = $run('group=department&sort=net');
    expect(collect($grouped['groups'])->pluck('name')->all())->toBe(['Sales', 'Stores', ''])->and(collect($grouped['groups'])->sum('net'))->toBe($all['net']);

    // The type is kept on the payslip: changing the employee later does not move them in an old month.
    expect(PayrollRun::find($id)->payslips()->where('employee_id', $this->esi->id)->sole()->employee['employment_type'])->toBe('contract');

    $csv = $this->get("/office-api/payroll/{$id}/export?format=csv&group=branch")->assertOk()->streamedContent();
    expect($csv)->toContain('Ama Sales')->toContain('Total (3)')->toContain('Tier 2');
    expect($this->get("/office-api/payroll/{$id}/export?format=csv&type=casual")->streamedContent())->toContain('Yaw Casual')->not->toContain('Ama Sales');
    $this->get("/office-api/payroll/{$id}/export?format=pdf")->assertOk();
    $this->get("/office-api/payroll/{$id}/export?format=xlsx")->assertOk();
    $this->get('/office-api/export/payroll?format=csv')->assertOk();

    // On paper: one person a page unless two a page is chosen, and only the ones asked for.
    $print = fn (string $q = '') => $this->get("/print/payroll/{$id}/payslips?{$q}")->assertOk()->getContent();
    $sheets = fn (string $html) => substr_count($html, '<div class="sheet');
    expect($sheets($print()))->toBe(3)->and($print())->toContain('210mm 297mm')->toContain('DRAFT');
    expect($print('paper=a5'))->toContain('210mm 148mm')->and($print('paper=a5&turn=portrait'))->toContain('size: 148mm 210mm');
    expect($sheets($print('paper=two')))->toBe(2)->and(substr_count($print('paper=two'), '<section class="slip"'))->toBe(3);
    expect($print('type=contract'))->toContain('Esi Stores')->not->toContain('Ama Sales');
    $one = PayrollRun::find($id)->payslips()->where('employee_id', $this->yaw->id)->value('id');
    expect($print("ids[]={$one}"))->toContain('Yaw Casual')->not->toContain('Ama Sales')->toContain('1 payslip.');
    expect($sheets($this->get("/print/payslip/{$one}?paper=a5")->assertOk()->getContent()))->toBe(1);
    $this->get("/print/payroll/{$id}/payslips?type=nobody")->assertOk()->assertSee('No payslips match.');

    $sheet = $this->get("/print/payroll/{$id}/pay-sheet?group=department&type[]=contract&type[]=permanent")->assertOk()->getContent();
    expect($sheet)->toContain('Department: Sales')->toContain('Employment type: ')->not->toContain('Yaw Casual');
    $list = $this->get("/print/payroll/{$id}/pay-list.csv?pay=momo")->assertOk();
    expect($list->streamedContent())->toContain('0244000111')->not->toContain('10203040')->and($list->headers->get('content-disposition'))->toContain('-part.csv');
    expect(AuditEvent::whereIn('action', ['payroll.payslips_printed', 'payroll.pay_sheet_printed', 'payroll.pay_list_downloaded'])->distinct()->count('action'))->toBe(3);

    $this->actingAs($this->bm, 'web'); // time, not pay
    $this->getJson("/office-api/payroll/{$id}")->assertForbidden();
    $this->get("/office-api/payroll/{$id}/export?format=csv")->assertForbidden();
    $this->get("/print/payroll/{$id}/payslips")->assertForbidden();
});

it('turns the paper to suit a long payslip', function () {
    $way = fn (string $paper, int $lines, string $turn = 'auto') => PayslipPaper::of(['paper' => $paper, 'turn' => $turn], $lines)->turn;
    expect($way('a4', 3))->toBe('portrait')->and($way('a5', 3))->toBe('landscape')->and($way('a5', 12))->toBe('portrait')
        ->and($way('two', 3))->toBe('portrait')->and($way('two', 12))->toBe('landscape')->and($way('a4', 3, 'landscape'))->toBe('landscape')
        ->and(PayslipPaper::of(['paper' => ['x'], 'turn' => 'sideways'], 1)->paper)->toBe('a4');
});

it('filters and exports leave and loans', function () {
    $this->actingAs($this->hrm, 'web');
    $type = $this->getJson('/office-api/leave/form')->json('types.0.id');
    $mon = now()->addWeeks(2)->startOfWeek();
    foreach ([[$this->ama, 0], [$this->yaw, 3]] as [$e, $weeks]) {
        $day = $mon->copy()->addWeeks($weeks)->toDateString();
        $this->post('/office-api/leave', ['employee_id' => $e->id, 'leave_type_id' => $type, 'starts_on' => $day, 'ends_on' => $day], ['Accept' => 'application/json'])->assertOk();
        $loan = $this->getJson('/office-api/loans')->json('form.account');
        $this->postJson('/office-api/loans', ['employee_id' => $e->id, 'kind' => $weeks ? 'loan' : 'advance', 'amount' => $weeks ? '900' : '300', 'monthly' => '100', 'first_month' => now()->startOfMonth()->toDateString(),
            'account_id' => $loan, 'issued_on' => now()->toDateString()])->assertOk();
    }
    $of = fn (string $url) => collect($this->getJson($url)->assertOk()->json('rows'))->pluck('employee')->all();
    expect($of('/office-api/leave?sort=employee&dir=asc'))->toBe(['Ama Sales', 'Yaw Casual'])->and($of("/office-api/leave?department={$this->sales->id}"))->toBe(['Ama Sales'])
        ->and($of('/office-api/leave?to='.$mon->copy()->addWeek()->toDateString()))->toBe(['Ama Sales'])->and($of('/office-api/leave?from='.$mon->copy()->addWeek()->toDateString()))->toBe(['Yaw Casual'])
        ->and($of("/office-api/leave?kind={$type}&type=casual"))->toBe(['Yaw Casual']);
    expect($of('/office-api/loans?sort=amount&dir=desc'))->toBe(['Yaw Casual', 'Ama Sales'])->and($of('/office-api/loans?kind=advance'))->toBe(['Ama Sales'])
        ->and($of("/office-api/loans?branch={$this->other->id}&owing=yes"))->toBe(['Yaw Casual'])->and($of('/office-api/loans?owing=no'))->toBe([])
        ->and($this->getJson('/office-api/loans')->json('owed'))->toBe(120000);
    foreach (['type', 'from', 'to', 'days', 'status'] as $sort) {
        expect($of("/office-api/leave?sort={$sort}"))->toHaveCount(2);
    }
    expect($this->get('/office-api/export/leave?format=csv&type=casual')->assertOk()->streamedContent())->toContain('Yaw Casual')->not->toContain('Ama Sales');
    expect($this->get('/office-api/export/loans?format=csv')->assertOk()->streamedContent())->toContain('900.00');
    $this->actingAs(withMfa($this->owner->fresh()), 'web');
    expect($this->get('/office-api/export/users?format=csv&q=abena')->assertOk()->streamedContent())->toContain('abena')->not->toContain('yaa');
});
