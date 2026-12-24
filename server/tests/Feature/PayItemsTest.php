<?php

use App\Domain\Finance\AutoPoster;
use App\Domain\Hr\HrService;
use App\Domain\Hr\PayItems;
use App\Domain\Hr\PayrollService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeePayItem;
use App\Models\PayItem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// The company's own allowances and deductions (owner 2026-12-24).
beforeEach(function () {
    Carbon::setTestNow('2026-10-10 09:00:00');
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->officer = withMfa(staff($this->owner, 'yaa', 3, 'payroll_officer'));
    $this->fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->accountant = withMfa(staff($this->owner, 'efua', 4, 'accountant'));
    $this->hr = app(HrService::class);
    $this->hire = fn (string $name, array $more = []) => $this->hr->saveEmployee(actorFor($this->hrm), new Employee, $more + ['name' => $name, 'branch_id' => $this->hq->id, 'hire_date' => '2026-01-01',
        'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 300000]);
    $this->type = fn (string $name, array $d) => app(PayItems::class)->save(actorFor($this->officer), new PayItem, $d + ['name' => $name, 'kind' => 'allowance', 'basis' => 'amount']);
});
afterEach(fn () => Carbon::setTestNow());

it('starts with transport and meal, and lets payroll add more on the page', function () {
    $this->actingAs($this->officer, 'web');
    $list = $this->getJson('/office-api/pay-items')->assertOk()->json();
    expect(array_column($list['rows'], 'code'))->toBe(['MEAL', 'TRANSPORT'])->and($list['can_manage'])->toBeTrue();
    $id = $this->postJson('/office-api/pay-items', ['name' => 'Housing allowance', 'kind' => 'allowance', 'basis' => 'percent', 'value' => '12.5', 'taxable' => true])->assertOk()->json('id');
    expect(PayItem::find($id))->code->toBe('HOUSING_ALLOWANCE')->default_bp->toBe(1250)->default_minor->toBeNull();
    $this->postJson('/office-api/pay-items', ['name' => 'housing ALLOWANCE', 'kind' => 'allowance', 'basis' => 'amount'])->assertStatus(422); // the same name
    $this->postJson('/office-api/pay-items', ['name' => 'Rent', 'kind' => 'allowance', 'basis' => 'percent', 'value' => '140'])->assertStatus(422);
    expect(($this->type)('PAYE', ['kind' => 'deduction'])->code)->not->toBe('PAYE'); // payslips use that code themselves

    $payables = Account::where('system_key', 'payables')->sole();
    $this->postJson('/office-api/pay-items', ['name' => 'Union', 'kind' => 'deduction', 'basis' => 'amount', 'account_id' => $payables->id])->assertStatus(422); // suppliers' own account

    // HR gives them but does not need to be told what they are; the teller sees nothing.
    $this->actingAs(withMfa(staff($this->owner, 'esi', 2, 'teller')), 'web')->getJson('/office-api/pay-items')->assertForbidden();
    expect(fn () => app(PayItems::class)->save(actorFor($this->accountant), new PayItem, ['name' => 'X', 'kind' => 'allowance', 'basis' => 'amount']))->toThrow(AccessDenied::class);
});

it('gives people items by the month and refuses the same one twice for a month', function () {
    $transport = PayItem::where('code', 'TRANSPORT')->sole();
    $row = fn (int $minor, ?string $from, ?string $to = null) => ['pay_item_id' => $transport->id, 'amount_minor' => $minor, 'starts_on' => $from, 'ends_on' => $to];
    $ama = ($this->hire)('Ama', ['pay_items' => [$row(10000, null, '2026-08-05'), $row(15000, '2026-09-01')]]);
    expect(EmployeePayItem::orderBy('amount_minor')->first()->ends_on->toDateString())->toBe('2026-08-31'); // whole months
    expect(fn () => $this->hr->saveEmployee(actorFor($this->hrm), $ama, ['name' => 'Ama', 'branch_id' => $this->hq->id, 'hire_date' => '2026-01-01', 'pay_method' => 'cash', 'basic_salary_minor' => 300000,
        'pay_items' => [$row(10000, null), $row(15000, '2026-09-01')]]))->toThrow(DomainException::class, 'twice');
    expect(EmployeePayItem::count())->toBe(2); // the refused save changed nothing

    $pay = app(PayrollService::class);
    $gross = fn (int $m) => $pay->prepare(actorFor($this->officer), 2026, $m)->payslips()->sole()->gross_minor;
    expect($gross(8))->toBe(310000)->and($gross(9))->toBe(315000);

    // Saving the employee without the list leaves it; an emptied list removes it, and the audit keeps what went.
    $base = ['name' => 'Ama', 'branch_id' => $this->hq->id, 'hire_date' => '2026-01-01', 'pay_method' => 'cash', 'basic_salary_minor' => 300000];
    $this->hr->saveEmployee(actorFor($this->hrm), $ama->fresh(), $base);
    expect(EmployeePayItem::count())->toBe(2);
    $this->hr->saveEmployee(actorFor($this->hrm), $ama->fresh(), $base + ['pay_items' => []]);
    expect(EmployeePayItem::count())->toBe(0)->and(DB::table('audit_events')->where('action', 'employee.pay_item_removed')->count())->toBe(2)
        ->and(fn () => app(PayItems::class)->give(actorFor($this->officer), $ama, []))->toThrow(AccessDenied::class);
});

it('keeps an item people have as it is, and archives it only when nobody has it', function () {
    $phone = ($this->type)('Phone', []);
    $ama = ($this->hire)('Ama', ['pay_items' => [['pay_item_id' => $phone->id, 'amount_minor' => 5000]]]);
    expect(fn () => app(PayItems::class)->save(actorFor($this->officer), $phone, ['name' => 'Phone', 'kind' => 'deduction', 'basis' => 'amount']))->toThrow(DomainException::class, 'already have it');
    $this->actingAs($this->officer, 'web');
    $this->postJson("/office-api/pay-items/{$phone->id}/archive", ['reason' => 'Not paid now'])->assertStatus(422);
    app(PayItems::class)->give(actorFor($this->hrm), $ama, []);
    $this->postJson("/office-api/pay-items/{$phone->id}/archive", ['reason' => 'Not paid now'])->assertOk();
    expect(fn () => app(PayItems::class)->give(actorFor($this->hrm), $ama, [['pay_item_id' => $phone->id, 'amount_minor' => 5000]]))->toThrow(DomainException::class, 'archived');
});

it('posts deductions to the account they are owed on and shows the approver what changed', function () {
    $dues = Account::create(['tenant_id' => $this->tenant->id, 'code' => '2239', 'name' => 'Union dues payable', 'type' => 'liability', 'is_header' => false]);
    $union = ($this->type)('Union dues', ['kind' => 'deduction', 'basis' => 'percent', 'default_bp' => 100, 'account_id' => $dues->id]);
    $credit = ($this->type)('Credit union', ['kind' => 'deduction']);
    $fuel = ($this->type)('Fuel', ['taxable' => false]);
    $row = fn (PayItem $i, array $d) => ['pay_item_id' => $i->id] + $d;
    $ama = ($this->hire)('Ama', ['pay_items' => [$row($union, ['percent_bp' => 100]), $row($credit, ['amount_minor' => 20000]), $row($fuel, ['amount_minor' => 30000, 'starts_on' => '2026-10-01'])]]);
    $pay = app(PayrollService::class);
    $pay->prepare(actorFor($this->officer), 2026, 9);
    ($this->hire)('Kojo', ['hire_date' => '2026-10-01']);
    $run = $pay->prepare(actorFor($this->officer), 2026, 10);
    $slip = $run->payslips()->where('employee_id', $ama->id)->sole();
    expect($slip->gross_minor)->toBe(330000)->and($slip->taxable_minor)->toBe(300000 - 16500)
        ->and($slip->net_minor)->toBe(330000 - 16500 - $slip->paye_minor - 3000 - 20000);

    $this->actingAs($this->fm, 'web');
    $changes = $this->getJson("/office-api/payroll/{$run->id}")->assertOk()->json('changes');
    expect($changes)->toMatchArray(['since' => 'September 2026', 'total' => 1, 'joined' => ['Kojo'], 'left' => []])
        ->and($changes['rows'][0])->toMatchArray(['name' => 'Ama', 'what' => 'Fuel', 'before' => null, 'after' => 30000]);

    $pay->approve(actorFor($this->fm), $run);
    app(AutoPoster::class)->run($this->tenant->id);
    $balance = fn (string $id) => (int) DB::table('journal_lines')->where('account_id', $id)->sum('amount_minor');
    expect($balance($dues->id))->toBe(-3000)->and($balance(Account::where('system_key', 'staff_deductions')->sole()->id))->toBe(-20000);

    // The spreadsheet has a column for each; the account cannot be archived under the deduction.
    $sheet = $this->get("/office-api/payroll/{$run->id}/export?format=csv")->assertOk()->streamedContent();
    expect($sheet)->toContain('Union dues')->toContain('Fuel')->toContain('Credit union');
});

it('lets the accountant confirm the tax rules without seeing anyone\'s pay', function () {
    $this->actingAs($this->accountant, 'web');
    $d = $this->getJson('/office-api/payroll-rules')->assertOk()->json();
    expect($d['can_verify'])->toBeTrue()->and($d['can_payroll'])->toBeFalse();
    $this->postJson('/office-api/payroll-rules/verify', $d['profile']['values'] + ['id' => $d['profile']['id'], 'from' => $d['profile']['from']])->assertOk();
    expect($this->getJson('/office-api/payroll-rules')->json('profile.verified'))->not->toBeNull();
    foreach (['payroll', 'employees', 'pay-items'] as $page) {
        $this->getJson("/office-api/{$page}")->assertForbidden();
    }
    $this->actingAs($this->officer, 'web');
    expect($this->getJson('/office-api/payroll-rules')->assertOk()->json('can_verify'))->toBeFalse(); // sees them, does not confirm
});

it('moves the old transport and meal amounts into items when a company upgrades, and back', function () {
    [$ama, $kojo] = [($this->hire)('Ama'), ($this->hire)('Kojo')];
    $upgrade = require database_path('migrations/2027_02_16_100001_pay_items.php');
    $upgrade->down();
    DB::table('employees')->where('id', $ama->id)->update(['transport_allowance_minor' => 20000, 'meal_allowance_minor' => 15000]);
    $upgrade->up();
    $items = EmployeePayItem::with('payItem')->get();
    expect($items->mapWithKeys(fn ($r) => [$r->payItem->code => $r->amount_minor])->sortKeys()->all())->toBe(['MEAL' => 15000, 'TRANSPORT' => 20000])
        ->and($items->pluck('employee_id')->unique()->all())->toBe([$ama->id])->and($items->whereNotNull('starts_on'))->toBeEmpty();
    $gross = app(PayrollService::class)->prepare(actorFor($this->officer), 2026, 9)->payslips()->pluck('gross_minor', 'employee_id');
    expect($gross[$ama->id])->toBe(335000)->and($gross[$kojo->id])->toBe(300000); // as before the upgrade
    $upgrade->down();
    expect((int) DB::table('employees')->where('id', $ama->id)->value('transport_allowance_minor'))->toBe(20000);
});
