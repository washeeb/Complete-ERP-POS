<?php

namespace App\Domain\Hr;

use App\Support\Qty;
use App\Support\Words;

/**
 * One employee's month, in integer pesewas (no floats), on a statutory profile:
 *
 *   basic earned  = basic − unpaid leave (basic ÷ working days × unpaid days) − absence and lateness when they are deducted
 *                   (basic ÷ the month's planned minutes × the minutes missed)
 *   overtime      = basic ÷ (working days × standard hours) × overtime hours × overtime rate (none when not paid to them;
 *                   days off and public holidays may have their own rate)
 *   gross         = basic earned + transport + meal + overtime
 *   SSNIT (5.5 %) on basic earned, up to the maximum insurable earnings; Tier 3 relieved up to the profile's % of basic
 *   taxable       = gross − SSNIT − relieved Tier 3 (− overtime of qualifying junior staff, taxed separately at 5 % / 10 %)
 *   PAYE          = monthly bands on taxable
 *   net           = gross − SSNIT − PAYE − overtime tax − Tier 3 − welfare − loan repayments (never below zero)
 *   employer      = SSNIT 13 %; remitted as Tier 1 (13.5 %) and Tier 2 (5 %) of basic earned
 */
final class PayrollCalculator
{
    /**
     * @param  array{basic_salary_minor: int, transport_allowance_minor: int, meal_allowance_minor: int, overtime_rate_bp: int, standard_day_hours?: ?int, overtime_paid?: ?bool, overtime_junior: bool, tier3_bp: int, welfare_minor: int, ssnit_exempt: bool}  $e
     * @param  array{working_days: int, unpaid_days?: int, overtime_centi_hours?: int, overtime_rest_centi?: int, overtime_holiday_centi?: int, rest_rate_bp?: ?int, holiday_rate_bp?: ?int, planned_minutes?: int, absent_minutes?: int, absent_days?: int, late_minutes?: int, tips_minor?: int, commission_minor?: int, loans?: list<array{id: string, monthly_minor: int, balance_minor: int}>}  $month
     */
    public static function compute(array $e, array $rules, array $month): array
    {
        $basic = (int) $e['basic_salary_minor'];
        $working = max(1, (int) $month['working_days']);
        $unpaidDays = min($working, (int) ($month['unpaid_days'] ?? 0));
        $unpaid = Qty::divRound($basic * $unpaidDays, $working);
        $hours = (int) (($e['standard_day_hours'] ?? null) ?: $rules['standard_day_hours'] ?? 8); // straight-day staff have their own
        $absentDays = (int) ($month['absent_days'] ?? 0);
        $lateMinutes = max(0, (int) ($month['late_minutes'] ?? 0));
        $missed = fn ($minutes) => self::missed($basic, (int) $minutes, (int) ($month['planned_minutes'] ?? 0), $working * $hours * 60);
        $absent = min($basic - $unpaid, $missed($month['absent_minutes'] ?? 0));
        $late = min($basic - $unpaid - $absent, $missed($lateMinutes));
        $basicEarned = $basic - $unpaid - $absent - $late;
        $otPaid = (bool) ($e['overtime_paid'] ?? true); // not paid: the salary covers the long day
        $own = (int) $e['overtime_rate_bp'];
        $otLines = [];
        $otCenti = $overtime = 0;
        foreach ([['OVERTIME', 'Overtime', 'overtime_centi_hours', $own], ['OVERTIME_REST', 'Overtime on days off', 'overtime_rest_centi', $month['rest_rate_bp'] ?? $own],
            ['OVERTIME_HOLIDAY', 'Overtime on public holidays', 'overtime_holiday_centi', $month['holiday_rate_bp'] ?? $own]] as [$code, $label, $key, $rate]) {
            $centi = $otPaid ? max(0, (int) ($month[$key] ?? 0)) : 0;
            $amount = Qty::divRound($basic * $centi * (int) $rate, $working * $hours * 100 * 10000);
            $otLines[] = ['code' => $code, 'label' => $label.' ('.number_format($centi / 100, 2).' h)', 'kind' => 'earning', 'amount_minor' => $amount];
            $otCenti += $centi;
            $overtime += $amount;
        }
        $transport = (int) $e['transport_allowance_minor'];
        $meal = (int) $e['meal_allowance_minor'];
        $tips = max(0, (int) ($month['tips_minor'] ?? 0)); // Restaurant: tips received through the till, taxable income
        $commission = (int) ($month['commission_minor'] ?? 0); // Services: commission on work done (net of returns), taxable income
        $gross = $basicEarned + $transport + $meal + $overtime + $tips + $commission;

        $s = $rules['ssnit'];
        $insured = $e['ssnit_exempt'] ? 0 : min($basicEarned, (int) ($s['max_basic_minor'] ?? 0) ?: $basicEarned); // SSNIT's maximum insurable earnings
        $ssnitEmp = self::pct($insured, $s['employee_bp']);
        $ssnitEr = self::pct($insured, $s['employer_bp']);
        $tier1 = self::pct($insured, $s['tier1_bp']);
        $tier2 = $ssnitEmp + $ssnitEr - $tier1; // the rest of the 18.5 %, so the split always adds up
        $tier3 = self::pct($basicEarned, (int) $e['tier3_bp']);
        $tier3Relief = min($tier3, self::pct($basicEarned, (int) ($rules['tier3_relief_bp'] ?? 0)));

        $otTax = 0;
        $taxableOt = $overtime;
        if ($e['overtime_junior'] && $overtime > 0) {
            $j = $rules['overtime_junior'];
            $cap = self::pct($basic, $j['threshold_bp']);
            $otTax = self::pct(min($overtime, $cap), $j['low_bp']) + self::pct(max(0, $overtime - $cap), $j['high_bp']);
            $taxableOt = 0;
        }
        $allowances = ($rules['allowances_taxable'] ?? true) ? $transport + $meal : 0;
        $taxable = max(0, $basicEarned + $allowances + $taxableOt + $tips + $commission - $ssnitEmp - $tier3Relief);
        $paye = self::paye($taxable, $rules['paye_bands']);

        $welfare = (int) $e['welfare_minor'];
        $available = $gross - $ssnitEmp - $paye - $otTax - $tier3 - $welfare;
        $loanDeductions = [];
        foreach ($month['loans'] ?? [] as $l) {
            $take = max(0, min((int) $l['monthly_minor'], (int) $l['balance_minor'], $available));
            if ($take > 0) {
                $loanDeductions[] = ['loan_id' => $l['id'], 'amount_minor' => $take];
                $available -= $take;
            }
        }
        $loans = array_sum(array_column($loanDeductions, 'amount_minor'));
        $net = $gross - $ssnitEmp - $paye - $otTax - $tier3 - $welfare - $loans;

        $lines = array_values(array_filter([
            ['code' => 'BASIC', 'label' => 'Basic salary', 'kind' => 'earning', 'amount_minor' => $basic],
            ['code' => 'UNPAID', 'label' => 'Unpaid leave ('.Words::count($unpaidDays, 'day').')', 'kind' => 'earning', 'amount_minor' => -$unpaid],
            ['code' => 'ABSENT', 'label' => 'Absence ('.Words::count($absentDays, 'day').')', 'kind' => 'earning', 'amount_minor' => -$absent],
            ['code' => 'LATE', 'label' => "Lateness ({$lateMinutes} min)", 'kind' => 'earning', 'amount_minor' => -$late],
            ['code' => 'TRANSPORT', 'label' => 'Transport allowance', 'kind' => 'earning', 'amount_minor' => $transport],
            ['code' => 'MEAL', 'label' => 'Meal allowance', 'kind' => 'earning', 'amount_minor' => $meal],
            ...$otLines,
            ['code' => 'TIPS', 'label' => 'Tips', 'kind' => 'earning', 'amount_minor' => $tips],
            ['code' => 'COMMISSION', 'label' => 'Commission', 'kind' => 'earning', 'amount_minor' => $commission],
            ['code' => 'SSNIT', 'label' => 'SSNIT (employee '.($s['employee_bp'] / 100).' %)', 'kind' => 'deduction', 'amount_minor' => $ssnitEmp],
            ['code' => 'PAYE', 'label' => 'Income tax (PAYE)', 'kind' => 'deduction', 'amount_minor' => $paye],
            ['code' => 'OT_TAX', 'label' => 'Tax on overtime', 'kind' => 'deduction', 'amount_minor' => $otTax],
            ['code' => 'TIER3', 'label' => 'Provident fund (Tier 3)', 'kind' => 'deduction', 'amount_minor' => $tier3],
            ['code' => 'WELFARE', 'label' => 'Staff welfare', 'kind' => 'deduction', 'amount_minor' => $welfare],
            ['code' => 'LOANS', 'label' => 'Loan / advance repayment', 'kind' => 'deduction', 'amount_minor' => $loans],
            ['code' => 'SSNIT_ER', 'label' => 'SSNIT (employer '.($s['employer_bp'] / 100).' %)', 'kind' => 'employer', 'amount_minor' => $ssnitEr],
        ], fn ($l) => $l['amount_minor'] !== 0 || $l['code'] === 'BASIC'));

        return ['basic_minor' => $basicEarned, 'gross_minor' => $gross, 'taxable_minor' => $taxable, 'paye_minor' => $paye + $otTax,
            'ssnit_employee_minor' => $ssnitEmp, 'ssnit_employer_minor' => $ssnitEr, 'tier1_minor' => $tier1, 'tier2_minor' => $tier2, 'tier3_minor' => $tier3,
            'welfare_minor' => $welfare, 'loans_minor' => $loans, 'net_minor' => $net, 'tips_minor' => $tips, 'commission_minor' => $commission, 'lines' => $lines, 'loan_deductions' => $loanDeductions,
            'unpaid_leave_days' => $unpaidDays, 'overtime_hours' => $otCenti / 100];
    }

    /**
     * The basic pay for minutes missed. Never dearer than in an ordinary month ($usual minutes): a rota not yet made for the
     * last week would otherwise make each minute cost more.
     */
    public static function missed(int $basic, int $minutes, int $planned, int $usual): int
    {
        return Qty::divRound($basic * max(0, $minutes), max($planned, $usual, 1));
    }

    /** Progressive monthly PAYE: each band's width taxed at its rate, rounded per band. */
    public static function paye(int $taxable, array $bands): int
    {
        $tax = 0;
        $left = $taxable;
        foreach ($bands as [$width, $bp]) {
            if ($left <= 0) {
                break;
            }
            $slice = $width === null ? $left : min($left, (int) $width);
            $tax += self::pct($slice, (int) $bp);
            $left -= $slice;
        }

        return $tax;
    }

    private static function pct(int $amount, int $bp): int
    {
        return Qty::divRound($amount * $bp, 10000);
    }
}
