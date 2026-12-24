<?php

namespace App\Domain\Hr;

use App\Domain\Banking\BankingService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Account;
use App\Models\AttendanceDeduction;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LeaveRequest;
use App\Models\OvertimeApproval;
use App\Models\PayrollBonus;
use App\Models\PayrollProfile;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Tenant;
use App\Security\Authorizer;
use App\Security\Reconfirm;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Monthly payroll (owner decision 2026-10-14: monthly; paid by bank, MoMo or cash). A draft is prepared from the
 * employee records, the month's attendance (overtime), approved unpaid leave and outstanding loans, and can be
 * recalculated until someone other than the preparer approves it. Approval posts it to the ledger (wages, SSNIT,
 * PAYE, Tier 2/3, welfare, loan repayments, salaries payable); paying it clears salaries payable from the bank and
 * the cash box.
 */
final class PayrollService
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz, private readonly DocumentNumbers $numbers) {}

    public function prepare(Actor $actor, int $year, int $month, ?string $payDate = null): PayrollRun
    {
        $this->require($actor, 'payroll.prepare');
        $start = Carbon::create($year, $month, 1);
        $end = $start->copy()->endOfMonth();
        $profile = PayrollProfile::inForce($end)
            ?? throw new DomainException('There is no payroll profile (PAYE and SSNIT rules) for this month.');

        return $this->recorder->transaction(function () use ($actor, $year, $month, $start, $end, $profile, $payDate) {
            $run = PayrollRun::where('year', $year)->where('month', $month)->lockForUpdate()->first();
            if ($run && $run->status !== 'draft') {
                throw new DomainException("The payroll for {$start->format('F Y')} is already {$run->status}.");
            }
            $run ??= (new PayrollRun)->forceFill(['tenant_id' => $actor->tenantId, 'number' => $this->numbers->next($actor->tenantId, 'payroll_run'), 'year' => $year,
                'month' => $month, 'status' => 'draft']);
            $run->forceFill(['period_start' => $start->toDateString(), 'period_end' => $end->toDateString(),
                'pay_date' => Carbon::parse($payDate ?? $end)->toDateString(), 'payroll_profile_id' => $profile->id, 'prepared_by_name' => $actor->name, 'prepared_by' => $actor->id]);
            $run->save();
            Payslip::where('payroll_run_id', $run->id)->delete(); // a draft is recalculated from scratch

            $tz = Tenant::find($actor->tenantId)->timezone ?: 'UTC';
            $working = HrService::workingDays($start->toDateString(), $end->toDateString());
            $bonuses = PayrollBonus::where('year', $year)->where('month', $month)->orderBy('name')->get()->groupBy('employee_id');
            $bonusUsed = $bonuses->isEmpty() ? collect() : Bonuses::usedThisYear($year, $run->id);
            $employees = Employee::where('hire_date', '<=', $end)->where(fn ($q) => $q->whereNull('termination_date')->orWhere('termination_date', '>=', $start))
                ->where(fn ($q) => $q->whereExists(fn ($s) => $s->from('employee_salaries')->whereColumn('employee_salaries.employee_id', 'employees.id')->where('amount_minor', '>', 0)->where('starts_on', '<=', $end)) // and commission-only staff who earned commission or get a bonus this month
                    ->orWhereIn('id', $bonuses->keys())
                    ->orWhereExists(fn ($c) => $c->from('commissions')->whereColumn('commissions.employee_id', 'employees.id')
                        ->whereBetween('commissions.occurred_at', [$start->copy()->subDay(), $end->copy()->addDays(2)])))
                ->with('department')->orderBy('number')->get();
            $salaries = Salaries::on($employees->pluck('id'), $end);
            $sheets = new Timesheet($employees, $start->toDateString(), $end->toDateString(), $tz);
            $rules = $sheets->rules;
            // Overtime of earlier months approved after their payroll: paid now, once.
            $earlier = OvertimeApproval::whereIn('employee_id', $employees->pluck('id'))->where('status', 'approved')->whereNull('payroll_run_id')->where('work_date', '<', $start->toDateString())
                ->when($rules['overtime_from'], fn ($q, $from) => $q->where('work_date', '>=', $from))->get()->groupBy('employee_id');
            $decided = AttendanceDeduction::where('payroll_run_id', $run->id)->get()->keyBy(fn ($d) => $d->employee_id.$d->kind);
            $items = PayItems::forMonth($employees->pluck('id'), $start, $end);
            foreach ($employees as $e) {
                // Days outside employment this month, and approved unpaid leave, are not paid.
                $outside = $e->hire_date->gt($start) ? HrService::workingDays($start->toDateString(), $e->hire_date->copy()->subDay()->toDateString()) : 0;
                $outside += $e->termination_date && $e->termination_date->lt($end) ? HrService::workingDays($e->termination_date->copy()->addDay()->toDateString(), $end->toDateString()) : 0;
                $unpaid = $outside + $this->unpaidLeaveDays($e, $start, $end);
                $basic = $salaries->get($e->id, 0);
                $sheet = $sheets->of($e->id);
                $attendance = $this->attendance($e, $basic, $sheet, $earlier->get($e->id) ?? collect(), $decided, $rules, $working * $e->dayHours($profile->rules) * 60);
                $loans = EmployeeLoan::where('employee_id', $e->id)->where('first_month', '<=', $start)->orderBy('issued_on')->get()
                    ->map(fn ($l) => ['id' => $l->id, 'monthly_minor' => $l->monthly_minor, 'balance_minor' => $l->principal_minor - $l->repaidMinor()])
                    ->filter(fn ($l) => $l['balance_minor'] > 0)->values()->all();
                $c = PayrollCalculator::compute(['basic_salary_minor' => $basic] + $e->only(['overtime_rate_bp', 'standard_day_hours', 'overtime_paid', 'overtime_junior',
                    'tier3_bp', 'welfare_minor', 'ssnit_exempt']), $profile->rules, ['working_days' => $working, 'unpaid_days' => $unpaid,
                        'overtime_centi_hours' => $attendance['overtime']['normal'], 'overtime_rest_centi' => $attendance['overtime']['rest'], 'overtime_holiday_centi' => $attendance['overtime']['holiday'],
                        'rest_rate_bp' => $rules['rest_rate_bp'], 'holiday_rate_bp' => $rules['holiday_rate_bp'], 'planned_minutes' => $sheet['planned_minutes'],
                        'absent_days' => $attendance['absent']['deducted'] ? $sheet['absent_days'] : 0, 'absent_minutes' => $attendance['absent']['deducted'] ? $sheet['absent_minutes'] : 0,
                        'late_minutes' => $attendance['late']['deducted'] ? $sheet['late_minutes'] : 0, 'items' => $items->get($e->id) ?? [], 'bonus_used_minor' => $bonusUsed[$e->id] ?? 0,
                        'bonuses' => ($bonuses->get($e->id) ?? collect())->map(fn ($b) => ['name' => $b->name, 'amount_minor' => $b->amount_minor])->values()->all(), 'loans' => $loans, 'tips_minor' => $this->tips($e->user_id, $start, $end, $tz),
                        'commission_minor' => CommissionService::total($e->id, $start, $end, $tz)]);
                Payslip::create(['id' => (string) Str::uuid7(), 'tenant_id' => $e->tenant_id, 'payroll_run_id' => $run->id, 'employee_id' => $e->id, 'branch_id' => $e->branch_id,
                    'employee' => ['name' => $e->name, 'number' => $e->number, 'job_title' => $e->job_title, 'department' => $e->department?->name, 'employment_type' => $e->employment_type,
                        'ssnit_no' => $e->ssnit_no, 'ghana_card_no' => $e->ghana_card_no, 'pay_method' => $e->pay_method, 'bank_name' => $e->bank_name,
                        'bank_account_no' => $e->bank_account_no, 'momo_number' => $e->momo_number],
                    'days_worked' => $sheet['worked_days'], 'attendance' => $attendance] + collect($c)->except(['overtime_hours'])->all() + ['overtime_hours' => $c['overtime_hours']]);
            }
            $run->totals = $this->totals($run);

            return $this->recorder->save($actor, $run, 'payroll.prepared');
        });
    }

    /**
     * What the month's attendance means for one payslip: the approved overtime it pays (and which approvals), overtime
     * still waiting for a manager, and lateness and absence with what happens to them (AttendanceRule::MODES).
     */
    private function attendance(Employee $e, int $basic, array $sheet, Collection $earlier, Collection $decided, array $rules, int $usualMinutes): array
    {
        $overtime = ['normal' => 0, 'rest' => 0, 'holiday' => 0];
        $ids = [];
        if ($e->overtime_paid) {
            foreach (array_filter(array_column($sheet['days'], 'overtime')) as $o) {
                if ($o['status'] === 'approved' && ! $o['paid'] && $o['payable_centi'] > 0) {
                    $overtime[$o['kind']] += $o['payable_centi'];
                    $ids[] = $o['id'];
                }
            }
            foreach ($earlier as $a) {
                $overtime[$a->kind] += $a->approved_centi;
                $ids[] = $a->id;
            }
        }
        $deduction = function (string $kind, int $minutes) use ($basic, $e, $sheet, $decided, $rules, $usualMinutes) {
            $mode = $minutes > 0 ? $rules["{$kind}_mode"] : 'report';
            $d = $decided->get($e->id.$kind);
            $status = match (true) {
                $mode === 'report' => null,
                $d?->decision === 'removed' => 'removed',
                $mode === 'auto', $d && $minutes <= $d->minutes => 'deducted',
                default => 'suggested',
            };

            return ['minutes' => $minutes, 'status' => $status, 'deducted' => $status === 'deducted', 'by' => $d?->decided_by_name,
                'amount_minor' => PayrollCalculator::missed($basic, $minutes, $sheet['planned_minutes'], $usualMinutes)];
        };

        return ['overtime' => $overtime, 'overtime_ids' => $ids, 'waiting_centi' => $sheet['waiting_centi'], 'absent_days' => $sheet['absent_days'], 'late_days' => $sheet['late_days'],
            'absent' => $deduction('absent', $sheet['absent_minutes']), 'late' => $deduction('late', $sheet['late_minutes'])];
    }

    /**
     * Accept or remove deductions for lateness and absence in a draft, then work it out again.
     *
     * @param  list<array{employee: string, kind: string, decision: string}>  $decisions
     */
    public function decideDeductions(Actor $actor, PayrollRun $run, array $decisions): PayrollRun
    {
        $this->require($actor, 'payroll.prepare');
        if ($run->status !== 'draft') {
            throw new DomainException('This payroll is already approved.');
        }

        return $this->recorder->transaction(function () use ($actor, $run, $decisions) {
            $slips = $run->payslips()->get()->keyBy('employee_id');
            foreach ($decisions as $x) {
                $now = $slips->get($x['employee'])?->attendance[$x['kind']] ?? throw new DomainException('That person has no payslip in this payroll.');
                $d = AttendanceDeduction::firstOrNew(['payroll_run_id' => $run->id, 'employee_id' => $x['employee'], 'kind' => $x['kind']]);
                $d->forceFill(['tenant_id' => $run->tenant_id, 'decision' => $x['decision'], 'minutes' => $now['minutes'], 'decided_by_name' => $actor->name]);
                $this->recorder->save($actor, $d, "attendance_deduction.{$x['decision']}");
            }

            return $this->prepare($actor, (int) $run->year, (int) $run->month, $run->pay_date?->toDateString());
        });
    }

    /** Tips the person received on till sales this month (owed to them since; paid out with this payroll). */
    private function tips(?string $userId, Carbon $start, Carbon $end, string $tz): int
    {
        if (! $userId) {
            return 0;
        }

        return (int) DB::table('sales')->where('tip_user_id', $userId)->where('status', 'posted')
            ->where('occurred_at', '>=', $start->copy()->shiftTimezone($tz)->startOfDay()->utc())
            ->where('occurred_at', '<', $end->copy()->shiftTimezone($tz)->addDay()->startOfDay()->utc())->sum('tip_minor');
    }

    public function approve(Actor $actor, PayrollRun $run): PayrollRun
    {
        $this->require($actor, 'payroll.approve');
        if ($run->prepared_by === $actor->id) {
            throw new DomainException('Someone other than the person who prepared it must approve the payroll.', 'own_document');
        }

        return $this->recorder->transaction(function () use ($actor, $run) {
            $run = PayrollRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'draft') {
                throw new DomainException('Only a draft payroll can be approved.');
            }
            if ($run->payslips()->count() === 0) {
                throw new DomainException('This payroll has no payslips.');
            }
            if (Salaries::changedSince($run)) {
                throw new DomainException('A salary has changed since. Recalculate this payroll first.');
            }
            if (Bonuses::changedSince($run)) {
                throw new DomainException('Bonuses for this month, or this year\'s bonus tax limit, have changed since. Recalculate this payroll first.');
            }
            if (PayrollBonus::where('year', $run->year)->where('month', $run->month)->where('created_by', $actor->id)->exists()) {
                throw new DomainException('You entered bonuses in this payroll, so someone else must approve it.', 'own_document');
            }
            if ($run->rulesChanged()) {
                throw new DomainException('The tax and SSNIT rules for this month have changed since. Recalculate this payroll first.');
            }
            if ($run->payslips->contains(fn ($p) => $p->attendance === null)) { // prepared before overtime needed approval
                throw new DomainException('Recalculate this payroll first: overtime is now paid only after a manager approves it (Timesheets).');
            }
            foreach ($run->payslips as $p) {
                foreach (OvertimeApproval::lockForUpdate()->findMany($p->attendance['overtime_ids']) as $a) {
                    if ($a->payroll_run_id !== null || $a->status !== 'approved' || $a->decided_at->gt($p->created_at)) {
                        throw new DomainException('Overtime in this payroll has changed since. Recalculate it first.');
                    }
                    $this->recorder->save($actor, $a->forceFill(['payroll_run_id' => $run->id]), 'overtime.paid', branchId: $a->branch_id);
                }
                foreach ($p->loan_deductions as $d) {
                    DB::table('loan_repayments')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $run->tenant_id, 'employee_loan_id' => $d['loan_id'],
                        'payslip_id' => $p->id, 'amount_minor' => $d['amount_minor'], 'created_at' => now()]);
                }
            }
            $run->forceFill(['status' => 'approved', 'approved_by_name' => $actor->name, 'approved_at' => now()]);

            return $this->recorder->save($actor, $run, 'payroll.approved');
        });
    }

    /** Net pay handed over: bank and MoMo staff from the bank account, cash staff from the cash account. */
    public function pay(Actor $actor, PayrollRun $run, ?Account $bank, ?Account $cash, string $paidOn): PayrollRun
    {
        $this->require($actor, 'payroll.pay');
        $byCash = (int) $run->payslips()->get()->filter(fn ($p) => ($p->employee['pay_method'] ?? '') === 'cash')->sum('net_minor');
        $byBank = (int) $run->payslips()->sum('net_minor') - $byCash;
        Reconfirm::require($actor, $byBank + $byCash, 'paying wages');
        foreach ([[$bank, $byBank, 'bank or MoMo'], [$cash, $byCash, 'cash']] as [$acc, $amount, $label]) {
            if ($amount > 0 && (! $acc || ! BankingService::isMoneyAccount($acc))) {
                throw new DomainException("Choose the account the {$label} pay comes from.");
            }
        }

        return $this->recorder->transaction(function () use ($actor, $run, $bank, $cash, $paidOn, $byBank, $byCash) {
            $run = PayrollRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'approved') {
                throw new DomainException('Approve the payroll before paying it.');
            }
            $run->forceFill(['status' => 'paid', 'bank_account_id' => $byBank > 0 ? $bank->id : null, 'cash_account_id' => $byCash > 0 ? $cash->id : null,
                'paid_on' => Carbon::parse($paidOn)->toDateString(), 'paid_by_name' => $actor->name]);

            return $this->recorder->save($actor, $run, 'payroll.paid');
        });
    }

    private function unpaidLeaveDays(Employee $e, Carbon $start, Carbon $end): int
    {
        $days = 0;
        foreach (LeaveRequest::with('leaveType')->where('employee_id', $e->id)->where('status', 'approved')->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)->get() as $l) {
            if (! $l->leaveType->paid) {
                $days += HrService::workingDays(($l->starts_on->gt($start) ? $l->starts_on : $start)->toDateString(), ($l->ends_on->lt($end) ? $l->ends_on : $end)->toDateString());
            }
        }

        return $days;
    }

    private function totals(PayrollRun $run): array
    {
        $cols = ['gross_minor', 'paye_minor', 'ssnit_employee_minor', 'ssnit_employer_minor', 'tier1_minor', 'tier2_minor', 'tier3_minor', 'welfare_minor', 'loans_minor', 'net_minor', 'bonus_minor'];
        $sum = DB::table('payslips')->where('payroll_run_id', $run->id)->selectRaw('COUNT(*) AS n, '.implode(', ', array_map(fn ($c) => "COALESCE(SUM({$c}), 0) AS {$c}", $cols)))->first();

        return array_map('intval', (array) $sum);
    }

    private function require(Actor $actor, string $permission): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission)) {
            throw new AccessDenied;
        }
    }
}
