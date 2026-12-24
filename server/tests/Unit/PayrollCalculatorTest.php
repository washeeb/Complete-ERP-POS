<?php

use App\Domain\Hr\HrBaseline;
use App\Domain\Hr\PayrollCalculator;

/** Worked by hand on the seeded Ghana 2024 profile (monthly bands), so the accountant can follow each figure. */
function emp(array $over = []): array
{
    return $over + ['basic_salary_minor' => 300000, 'overtime_rate_bp' => 15000,
        'overtime_junior' => false, 'tier3_bp' => 0, 'welfare_minor' => 0, 'ssnit_exempt' => false];
}

function item(string $code, ?int $amount, array $over = []): array
{
    return $over + ['item' => $code, 'code' => $code, 'name' => ucfirst(strtolower($code)), 'kind' => 'allowance', 'amount_minor' => $amount, 'percent_bp' => null, 'taxable' => true, 'follows_leave' => false, 'account' => null];
}

it('applies the monthly PAYE bands progressively', function () {
    $bands = HrBaseline::GHANA_2024['paye_bands'];
    expect(PayrollCalculator::paye(49000, $bands))->toBe(0)               // first GHS 490 free
        ->and(PayrollCalculator::paye(60000, $bands))->toBe(550)          // next 110 at 5 %
        ->and(PayrollCalculator::paye(500000, $bands))->toBe(84850)       // GHS 5,000 → GHS 848.50
        ->and(PayrollCalculator::paye(6000000, $bands))->toBe(1708284);   // GHS 60,000 reaches the 35 % band
});

it('works out a salaried month: allowances, SSNIT tiers, Tier 3 relief, welfare', function () {
    $r = PayrollCalculator::compute(emp(['tier3_bp' => 500, 'welfare_minor' => 2000]),
        HrBaseline::GHANA_2024, ['working_days' => 22, 'items' => [item('TRANSPORT', 30000), item('MEAL', 20000)]]);
    // gross 3,500; SSNIT 5.5 % of 3,000 = 165; Tier 3 5 % = 150 (relieved); taxable 3,500 − 165 − 150 = 3,185 → PAYE 448.13
    expect($r)->toMatchArray(['gross_minor' => 350000, 'ssnit_employee_minor' => 16500, 'tier3_minor' => 15000, 'taxable_minor' => 318500, 'paye_minor' => 44813,
        'net_minor' => 350000 - 16500 - 44813 - 15000 - 2000, 'ssnit_employer_minor' => 39000, 'tier1_minor' => 40500, 'tier2_minor' => 15000]);
    expect($r['tier1_minor'] + $r['tier2_minor'])->toBe($r['ssnit_employee_minor'] + $r['ssnit_employer_minor']); // 18.5 % in full
});

it('docks unpaid days, taxes junior staff overtime separately and never takes loans below zero pay', function () {
    $unpaid = PayrollCalculator::compute(emp(), HrBaseline::GHANA_2024, ['working_days' => 22, 'unpaid_days' => 2]);
    expect($unpaid['basic_minor'])->toBe(300000 - 27273)->and($unpaid['unpaid_leave_days'])->toBe(2);

    $ot = PayrollCalculator::compute(emp(['basic_salary_minor' => 200000, 'overtime_junior' => true]), HrBaseline::GHANA_2024, ['working_days' => 22, 'overtime_centi_hours' => 1000]);
    // hourly 2,000 ÷ (22 × 8) = 11.36; 10 h × 1.5 = 170.45 overtime, taxed 5 % = 8.52 and kept out of PAYE income
    expect($ot['gross_minor'])->toBe(217045)->and($ot['taxable_minor'])->toBe(200000 - 11000)
        ->and($ot['paye_minor'])->toBe(PayrollCalculator::paye(189000, HrBaseline::GHANA_2024['paye_bands']) + 852);

    // A straight day: the hourly rate comes from their own 12 hours (2,000 ÷ (22 × 12) = 7.58; 10 h × 1.5 = 113.64), or nothing when the salary covers it.
    $month = ['working_days' => 22, 'overtime_centi_hours' => 1000];
    $own = PayrollCalculator::compute(emp(['basic_salary_minor' => 200000, 'standard_day_hours' => 12]), HrBaseline::GHANA_2024, $month);
    $covered = PayrollCalculator::compute(emp(['basic_salary_minor' => 200000, 'standard_day_hours' => 12, 'overtime_paid' => false]), HrBaseline::GHANA_2024, $month);
    expect($own['gross_minor'])->toBe(211364)->and($covered['gross_minor'])->toBe(200000)->and($covered['overtime_hours'])->toEqual(0);

    $loan = PayrollCalculator::compute(emp(['basic_salary_minor' => 60000]), HrBaseline::GHANA_2024,
        ['working_days' => 22, 'loans' => [['id' => 'a', 'monthly_minor' => 100000, 'balance_minor' => 100000], ['id' => 'b', 'monthly_minor' => 5000, 'balance_minor' => 5000]]]);
    expect($loan['net_minor'])->toBe(0)->and($loan['loan_deductions'])->toHaveCount(1)->and($loan['loans_minor'])->toBe(60000 - 3300 - $loan['paye_minor']);
});

it('uses the bands of Act 1178 from September 2026, as GRA lists them', function () {
    [$jan, $sep] = HrBaseline::GHANA_CHANGES;
    $bands = $sep['paye_bands'];
    expect(array_sum(array_column($bands, 0)))->toBe(5000000) // the 35 % band starts above GHS 50,000
        ->and(PayrollCalculator::paye(58800, $bands))->toBe(0)
        ->and(PayrollCalculator::paye(66800, $bands))->toBe(400)
        ->and(PayrollCalculator::paye(76800, $bands))->toBe(1400)
        ->and(PayrollCalculator::paye(366800, $bands))->toBe(52150)
        ->and(PayrollCalculator::paye(1966800, $bands))->toBe(452150)
        ->and(PayrollCalculator::paye(5000000, $bands))->toBe(1362110)
        ->and(PayrollCalculator::paye(5100000, $bands))->toBe(1397110);
    // basic 3,000: SSNIT 165, taxable 2,835, tax 14 + 17.5 % of 2,067 = 375.73
    $r = PayrollCalculator::compute(emp(), HrBaseline::changed(HrBaseline::GHANA_2024, $sep), ['working_days' => 22]);
    expect($r['paye_minor'])->toBe(37573)->and($r['net_minor'])->toBe(245927);
});

it('stops SSNIT at the maximum insurable earnings', function () {
    $rules = HrBaseline::changed(HrBaseline::GHANA_2024, HrBaseline::GHANA_CHANGES[0]);
    $r = PayrollCalculator::compute(emp(['basic_salary_minor' => 8000000]), $rules, ['working_days' => 22]);
    expect($r['tier1_minor'])->toBe(931500) // SSNIT's own figure: GHS 9,315.00
        ->and($r['ssnit_employee_minor'])->toBe(379500)->and($r['tier1_minor'] + $r['tier2_minor'])->toBe($r['ssnit_employee_minor'] + $r['ssnit_employer_minor']);
    expect(PayrollCalculator::compute(emp(['basic_salary_minor' => 6900000]), $rules, ['working_days' => 22])['tier1_minor'])->toBe(931500);
});

it('pays and takes the company\'s own items: untaxed, a share of basic, smaller with unpaid leave, never below zero pay', function () {
    $r = PayrollCalculator::compute(emp(), HrBaseline::GHANA_2024, ['working_days' => 20, 'unpaid_days' => 2, 'items' => [
        item('FUEL', 10000, ['taxable' => false]), item('HOUSING', null, ['percent_bp' => 1000, 'follows_leave' => true]), item('PHONE', null, ['percent_bp' => 200]),
        item('UNION', null, ['kind' => 'deduction', 'percent_bp' => 100]), item('CREDIT', 25000, ['kind' => 'deduction']),
    ], 'loans' => [['id' => 'a', 'monthly_minor' => 5000, 'balance_minor' => 5000]]]);
    // basic 3,000 less 2 of 20 days = 2,700; fuel 100 (not taxed); housing 300 less 2 days = 270; phone 60
    expect($r['gross_minor'])->toBe(270000 + 10000 + 27000 + 6000)->and($r['ssnit_employee_minor'])->toBe(14850)
        ->and($r['taxable_minor'])->toBe(270000 + 27000 + 6000 - 14850)
        ->and($r['net_minor'])->toBe(313000 - 14850 - $r['paye_minor'] - 3000 - 25000 - 5000);
    $sum = fn (string $kind) => collect($r['lines'])->where('kind', $kind)->sum('amount_minor');
    expect($sum('earning'))->toBe($r['gross_minor'])->and($sum('earning') - $sum('deduction'))->toBe($r['net_minor'])
        ->and(collect($r['lines'])->firstWhere('code', 'HOUSING')['label'])->toBe('Housing (10 % of basic)');

    $poor = PayrollCalculator::compute(emp(['basic_salary_minor' => 40000]), HrBaseline::GHANA_2024, ['working_days' => 20,
        'items' => [item('A', 30000, ['kind' => 'deduction']), item('B', 30000, ['kind' => 'deduction'])], 'loans' => [['id' => 'a', 'monthly_minor' => 5000, 'balance_minor' => 5000]]]);
    expect($poor['net_minor'])->toBe(0)->and($poor['loans_minor'])->toBe(0)->and(collect($poor['lines'])->firstWhere('code', 'B')['amount_minor'])->toBe(7800);

    $rules = ['allowances_taxable' => false] + HrBaseline::GHANA_2024; // the company-wide rule still wins
    expect(PayrollCalculator::compute(emp(), $rules, ['working_days' => 20, 'items' => [item('PHONE', 5000)]])['taxable_minor'])->toBe(300000 - 16500);
});
