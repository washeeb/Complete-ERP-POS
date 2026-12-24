<?php

use App\Domain\Finance\AutoPoster;
use App\Domain\Hr\Bonuses;
use App\Domain\Hr\HrService;
use App\Domain\Hr\PayrollCalculator;
use App\Domain\Hr\PayrollService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\Account;
use App\Models\Employee;
use App\Models\PayrollBonus;
use App\Models\PayrollProfile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

// Bonuses and 13th month pay (owner 2026-12-24). GRA: a year's bonuses at 5 % up to 15 % of the annual basic, the rest in the bands.
beforeEach(function () {
    Carbon::setTestNow('2026-10-10 09:00:00');
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->officer = withMfa(staff($this->owner, 'yaa', 3, 'payroll_officer'));
    $this->fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->hire = fn (string $name, array $more = []) => app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, $more + ['name' => $name, 'branch_id' => $this->hq->id, 'hire_date' => '2025-01-01',
        'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 300000]);
    $this->give = fn (string $name, int $month, string $basis, int $value, bool $share = false) => app(Bonuses::class)->give(actorFor($this->officer), Employee::orderBy('number')->get(), $name, 2026, $month, $basis, $value, $share);
    $this->pay = app(PayrollService::class);
});
afterEach(fn () => Carbon::setTestNow());

it('taxes the year\'s bonuses at 5 % up to 15 % of annual basic, then in the bands, across payrolls', function () {
    $ama = ($this->hire)('Ama'); // 3,000 a month: the limit is 15 % of 36,000 = 5,400
    $bands = PayrollProfile::inForce(Carbon::parse('2026-10-31'))->rules['paye_bands'];
    ($this->give)('Bonus', 10, 'amount', 400000);
    $oct = $this->pay->prepare(actorFor($this->officer), 2026, 10);
    $slip = $oct->payslips()->sole();
    expect($slip->gross_minor)->toBe(700000)->and($slip->bonus_low_minor)->toBe(400000)->and($slip->ssnit_employee_minor)->toBe(16500) // SSNIT on basic only
        ->and($slip->taxable_minor)->toBe(283500)->and($slip->paye_minor)->toBe(37573 + 20000)->and($slip->net_minor)->toBe(700000 - 16500 - 57573);

    // November prepared before October is approved: it assumes the whole limit, so it must be worked out again.
    ($this->give)('13th month', 11, 'percent', 10000);
    $nov = $this->pay->prepare(actorFor($this->officer), 2026, 11);
    expect($nov->payslips()->sole()->bonus_low_minor)->toBe(300000);
    $this->pay->approve(actorFor($this->fm), $oct);
    expect(fn () => $this->pay->approve(actorFor($this->fm), $nov))->toThrow(DomainException::class, 'Recalculate');
    $slip = $this->pay->prepare(actorFor($this->officer), 2026, 11)->payslips()->sole();
    expect($slip->bonus_low_minor)->toBe(140000)->and($slip->taxable_minor)->toBe(283500 + 160000)
        ->and($slip->paye_minor)->toBe(PayrollCalculator::paye(443500, $bands) + 7000)
        ->and(collect($slip->lines)->firstWhere('code', 'BONUS')['label'])->toBe('13th month');
    $this->pay->approve(actorFor($this->fm), $nov->fresh());

    app(AutoPoster::class)->run($this->tenant->id);
    $sum = fn (string $key) => (int) DB::table('journal_lines')->where('account_id', Account::where('system_key', $key)->sole()->id)->sum('amount_minor');
    expect($sum('salaries'))->toBe(700000 + 600000)->and($sum('paye'))->toBe(-(57573 + $slip->paye_minor));
    $sheet = $this->actingAs($this->fm, 'web')->get("/office-api/payroll/{$nov->id}/export?format=csv")->assertOk()->streamedContent();
    expect($sheet)->toContain('Bonus');
});

it('gives new staff their share, skips who has it, and leaves approved payrolls alone', function () {
    ($this->hire)('Ama');
    ($this->hire)('Kojo', ['hire_date' => '2026-10-05']);
    ($this->hire)('Esi', ['hire_date' => '2027-01-01']);
    expect(($this->give)('13th month', 12, 'percent', 10000, true))->toBe(['given' => 2, 'had' => 0, 'none' => 1]);
    expect(PayrollBonus::with('employee')->get()->pluck('amount_minor', 'employee.name')->all())->toBe(['Ama' => 300000, 'Kojo' => 75000]) // October to December
        ->and(($this->give)('13TH Month', 12, 'percent', 10000))->toBe(['given' => 0, 'had' => 2, 'none' => 1]);

    $dec = $this->pay->prepare(actorFor($this->officer), 2026, 12);
    $kojo = PayrollBonus::whereHas('employee', fn ($q) => $q->where('name', 'Kojo'))->sole();
    app(Bonuses::class)->change(actorFor($this->officer), $kojo, 90000);
    expect(fn () => $this->pay->approve(actorFor($this->fm), $dec))->toThrow(DomainException::class, 'Recalculate');
    $this->pay->prepare(actorFor($this->officer), 2026, 12);
    $this->pay->approve(actorFor($this->fm), $dec->fresh());
    expect(fn () => app(Bonuses::class)->change(actorFor($this->officer), $kojo->fresh(), 50000))->toThrow(DomainException::class, 'already approved')
        ->and(fn () => ($this->give)('Extra', 12, 'amount', 1000))->toThrow(DomainException::class, 'already approved')
        ->and(fn () => app(Bonuses::class)->remove(actorFor($this->fm), PayrollBonus::all()))->toThrow(AccessDenied::class);
});

it('keeps whoever entered a bonus from approving it', function () {
    ($this->hire)('Ama');
    app(Bonuses::class)->give(actorFor($this->owner), Employee::all(), 'Bonus', 2026, 10, 'amount', 5000, false);
    $run = $this->pay->prepare(actorFor($this->officer), 2026, 10);
    expect(fn () => $this->pay->approve(actorFor($this->owner), $run))->toThrow(DomainException::class, 'someone else');
    expect($this->pay->approve(actorFor($this->fm), $run)->status)->toBe('approved');
});

it('works on the page: give, change, remove, and the approver sees them', function () {
    $ama = ($this->hire)('Ama');
    ($this->hire)('Kojo', ['employment_type' => 'casual']);
    $this->actingAs($this->officer, 'web');
    $give = fn (array $d) => $this->postJson('/office-api/bonuses', $d + ['name' => 'Bonus', 'month' => '2026-10', 'basis' => 'percent', 'value' => '50', 'who' => 'everyone']);
    $give(['who' => 'some'])->assertStatus(422); // nobody chosen
    $give(['who' => 'people', 'people' => []])->assertStatus(422);
    $give(['who' => 'some', 'type' => ['casual']])->assertOk();
    expect($give([])->assertOk()->json('message'))->toContain('1 person already had it');
    $d = $this->getJson('/office-api/bonuses?month=2026-10')->assertOk()->json();
    expect($d['total'])->toBe(300000)->and($d['can_manage'])->toBeTrue()->and($d['rows'][0])->toMatchArray(['employee' => 'Ama', 'amount' => 150000, 'name' => 'Bonus']);
    $this->postJson("/office-api/bonuses/{$d['rows'][0]['id']}", ['amount' => '1000'])->assertOk();
    $this->postJson('/office-api/bonuses/remove', ['ids' => [$d['rows'][1]['id']]])->assertOk();
    $run = $this->pay->prepare(actorFor($this->officer), 2026, 10);
    $this->actingAs($this->fm, 'web');
    expect($this->getJson("/office-api/payroll/{$run->id}")->json('bonuses'))->toMatchArray(['people' => 1, 'total' => 100000, 'changed' => false]);
    expect($this->getJson('/office-api/bonuses?month=2026-10')->assertOk()->json('can_manage'))->toBeFalse();
    $this->postJson('/office-api/bonuses/remove', ['ids' => [$d['rows'][0]['id']]])->assertForbidden();
    $this->actingAs(withMfa(staff($this->owner, 'efua', 4, 'accountant')), 'web')->getJson('/office-api/bonuses')->assertForbidden();
});
