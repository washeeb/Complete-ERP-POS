<?php

use App\Domain\Hr\HrBaseline;
use App\Domain\Hr\PayrollCalculator;

/** Worked by hand on the seeded Ghana 2024 profile (monthly bands), so the accountant can follow each figure. */
function emp(array $over = []): array
{
    return $over + ['basic_salary_minor' => 300000, 'transport_allowance_minor' => 0, 'meal_allowance_minor' => 0, 'overtime_rate_bp' => 15000,
        'overtime_junior' => false, 'tier3_bp' => 0, 'welfare_minor' => 0, 'ssnit_exempt' => false];
}

it('applies the monthly PAYE bands progressively', function () {
    $bands = HrBaseline::GHANA_2024['paye_bands'];
    expect(PayrollCalculator::paye(49000, $bands))->toBe(0)               // first GHS 490 free
        ->and(PayrollCalculator::paye(60000, $bands))->toBe(550)          // next 110 at 5 %
        ->and(PayrollCalculator::paye(500000, $bands))->toBe(84850)       // GHS 5,000 → GHS 848.50
        ->and(PayrollCalculator::paye(6000000, $bands))->toBe(1708284);   // GHS 60,000 reaches the 35 % band
});

it('works out a salaried month: allowances, SSNIT tiers, Tier 3 relief, welfare', function () {
    $r = PayrollCalculator::compute(emp(['transport_allowance_minor' => 30000, 'meal_allowance_minor' => 20000, 'tier3_bp' => 500, 'welfare_minor' => 2000]),
        HrBaseline::GHANA_2024, ['working_days' => 22]);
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
