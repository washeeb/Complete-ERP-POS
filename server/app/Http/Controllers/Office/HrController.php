<?php

namespace App\Http\Controllers\Office;

use App\Domain\Clock\ClockService;
use App\Domain\Hr\HrService;
use App\Domain\Hr\PayrollService;
use App\Domain\Hr\PayslipSender;
use App\Domain\Hr\Salaries;
use App\Domain\Office\HrScreen;
use App\Domain\Office\ListExport;
use App\Domain\Org\ArchiveService;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Account;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeSalary;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayItem;
use App\Models\PayrollRun;
use App\Office\Rules\EmployeeRules;
use App\Support\Erp;
use App\Support\Exports\Exporter;
use App\Support\Ui\FinanceUi;
use App\Support\Words;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * HR & payroll in the new back office (App\Domain\Office\HrScreen): Employees (save, end employment, archive),
 * Leave (approve, refuse, cancel, record for someone), Payroll
 * (prepare, recalculate, approve, record payment), Loans & advances (give one) and My leave & payslips (request, cancel)
 * — each through the same service as the current pages.
 */
class HrController extends Controller
{
    use ActsOnAccess;

    private function screen(Request $r, bool $can): HrScreen
    {
        $this->allowed($can);

        return new HrScreen($r->user());
    }

    // -------------------------------------------------------------------------------------------- Employees

    public function employees(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, HrScreen::canEmployees())->employees($request->query()));
    }

    public function employeeForm(Request $request, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, HrScreen::canEmployees() && Erp::canAnywhere('hr.manage'));

        return response()->json($screen->employeeForm($id ? $screen->employeesQuery()->findOrFail($id) : null));
    }

    public function employeeSave(Request $request, HrService $hr, ClockService $clock, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, $id ? Erp::canAnywhere('hr.manage') : EmployeeRules::canCreate());
        $money = ['nullable', 'numeric', 'min:0'];
        $d = $request->validate(['name' => ['required', 'string', 'max:255'], 'gender' => ['nullable', 'in:female,male'], 'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'phone' => ['nullable', 'string', 'max:30'], 'email' => ['nullable', 'email', 'max:255'], 'address' => ['nullable', 'string', 'max:255'],
            'ghana_card_no' => ['nullable', 'string', 'max:30'], 'ssnit_no' => ['nullable', 'string', 'max:30'], 'user_id' => ['nullable', 'uuid'],
            'branch_id' => ['required', Rule::in(array_keys(FinanceUi::branches()))], 'department_id' => ['nullable', 'uuid'], 'job_title' => ['nullable', 'string', 'max:255'],
            'employment_type' => ['required', Rule::in(array_keys(Employee::TYPES))], 'hire_date' => ['required', 'date_format:Y-m-d'], 'contract_end' => ['nullable', 'date_format:Y-m-d'],
            'basic_salary' => [$id ? 'nullable' : 'required', 'numeric', 'min:0'], 'welfare' => $money,
            'pay_items' => ['sometimes', 'array', 'max:60'], 'pay_items.*.id' => ['nullable', 'uuid'], 'pay_items.*.item' => ['required', 'uuid'], 'pay_items.*.value' => ['required', 'numeric', 'gt:0'],
            'pay_items.*.from' => ['nullable', 'date_format:Y-m'], 'pay_items.*.to' => ['nullable', 'date_format:Y-m'],
            'overtime_rate' => ['nullable', 'numeric', 'min:1'], 'standard_day_hours' => ['nullable', 'integer', 'min:1', 'max:24'], 'overtime_paid' => ['boolean'], 'overtime_junior' => ['boolean'], 'ssnit_exempt' => ['boolean'], 'tier3_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'commission_pct' => ['nullable', 'numeric', 'min:0', 'max:100'], 'takes_appointments' => ['boolean'], 'pay_method' => ['required', Rule::in(array_keys(Employee::PAY_METHODS))],
            'bank_name' => ['nullable', 'string', 'max:255'], 'bank_account_no' => ['nullable', 'string', 'max:40'], 'momo_number' => ['nullable', 'string', 'max:20'], 'notes' => ['nullable', 'string', 'max:5000'], 'clock_no' => ['nullable', 'string', 'max:32']],
            ['name.*' => 'Enter the name.', 'branch_id.*' => 'Choose the branch.', 'hire_date.*' => 'Enter the start date.', 'basic_salary.*' => 'Enter the basic salary.',
                'pay_items.*.item.*' => 'Choose the allowance or deduction.', 'pay_items.*.value.*' => 'Enter how much each allowance and deduction is (above zero).', 'pay_items.*.*' => 'Choose the month.',
                'standard_day_hours.*' => 'Standard hours a day: a whole number from 1 to 24, or empty for the company\'s.']);
        $e = $id ? $screen->employeesQuery()->findOrFail($id) : new Employee;
        $blank = fn ($k) => ($d[$k] ?? '') === '' ? null : $d[$k];
        foreach (['gender', 'date_of_birth', 'phone', 'email', 'address', 'ghana_card_no', 'ssnit_no', 'user_id', 'department_id', 'job_title', 'contract_end', 'bank_name', 'bank_account_no', 'momo_number', 'notes'] as $k) {
            $d[$k] = $blank($k);
        }
        if ($d['pay_method'] !== 'bank') {
            [$d['bank_name'], $d['bank_account_no']] = [$e->bank_name, $e->bank_account_no]; // hidden on the current form: kept as they were
        }
        if ($d['pay_method'] !== 'momo') {
            $d['momo_number'] = $e->momo_number;
        }

        $clockNo = array_key_exists('clock_no', $d) ? trim((string) $d['clock_no']) : null;
        unset($d['clock_no']);
        if (array_key_exists('pay_items', $d)) {
            $percent = PayItem::where('basis', 'percent')->pluck('id')->flip();
            $d['pay_items'] = array_map(fn ($r) => ['id' => $r['id'] ?? null, 'pay_item_id' => $r['item'], 'starts_on' => ($r['from'] ?? null) ? $r['from'].'-01' : null, 'ends_on' => ($r['to'] ?? null) ? $r['to'].'-01' : null]
                + ($percent->has($r['item']) ? ['percent_bp' => (int) round((float) $r['value'] * 100)] : ['amount_minor' => FinanceUi::toMinor($r['value'])]), $d['pay_items'] ?? []);
        }

        return $this->act(function (Actor $actor) use ($hr, $e, $d, $clockNo, $clock) {
            $data = EmployeeRules::toDomain($d);
            if (($d['basic_salary'] ?? null) === null) {
                unset($data['basic_salary_minor']); // changed with its own button, from a month
            }
            $saved = $hr->saveEmployee($actor, $e, $data);
            // The number on the clock-in devices (add-on): through ClockService, so scans already waiting with it count.
            $n = $clockNo !== null && ClockService::enabled() && Erp::canAnywhere('clock.manage') && $clockNo !== (string) $saved->clock_no ? $clock->link($actor, $saved, $clockNo) : 0;

            return ['id' => $saved->id, 'message' => $n ? 'Saved; '.trans_choice(':count waiting clock-in scan now counts.|:count waiting clock-in scans now count.', $n) : 'Saved.'];
        });
    }

    public function employeeAction(Request $request, string $id, HrService $hr, ArchiveService $archive): JsonResponse
    {
        $screen = $this->screen($request, HrScreen::canEmployees());
        $e = $screen->employeesQuery()->findOrFail($id);
        $a = $request->validate(['action' => ['required', Rule::in(['terminate', 'archive', 'restore'])]])['action'];
        $d = $request->validate(match ($a) {
            'terminate' => ['date' => ['required', 'date_format:Y-m-d'], 'reason' => ['required', 'string', 'max:255']],
            'archive' => ['reason' => ['required', 'string', 'min:3', 'max:255']],
            default => [],
        }, ['date.*' => 'Enter the last day.', 'reason.*' => 'Say why.']);
        $this->allowed($a === 'terminate' ? Erp::canAnywhere('hr.manage') : $archive->allowed($request->user(), $e));

        return $this->act(function (Actor $actor) use ($a, $d, $e, $hr, $archive) {
            match ($a) {
                'terminate' => $hr->terminate($actor, $e, $d['date'], $d['reason']),
                'archive' => $archive->archive($actor, $e, $d['reason']),
                default => $archive->restore($actor, $e),
            };

            return ['message' => ['terminate' => 'Employment ended.', 'archive' => 'Archived.', 'restore' => 'Restored.'][$a]];
        });
    }

    // -------------------------------------------------------------------------------------------- Leave

    public function leave(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, HrScreen::canLeave())->leave($request->query()));
    }

    public function leaveForm(Request $request): JsonResponse
    {
        $mine = $request->boolean('mine');
        $screen = $this->screen($request, $mine ? HrScreen::canMine() : Erp::canAnywhere('hr.manage'));

        return response()->json($screen->leaveForm(! $mine));
    }

    /** Request leave: for yourself (My leave), or by HR for anyone; a document (doctor's note) may go with it. */
    public function leaveRequest(Request $request, HrService $hr): JsonResponse
    {
        $mine = $request->boolean('mine');
        $screen = $this->screen($request, $mine ? HrScreen::canMine() : Erp::canAnywhere('hr.manage'));
        $d = $request->validate(['employee_id' => [$mine ? 'nullable' : 'required', 'uuid'], 'leave_type_id' => ['required', 'uuid'], 'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d'], 'reason' => ['nullable', 'string', 'max:255'], 'document' => ['nullable', 'file', 'mimes:jpg,jpeg,png,pdf', 'max:5120']],
            ['employee_id.*' => 'Choose the employee.', 'leave_type_id.*' => 'Choose the type of leave.', 'starts_on.*' => 'Enter the first day off.', 'ends_on.*' => 'Enter the last day off.',
                'document.*' => 'The document is a photo or PDF up to 5 MB.']);
        $e = $mine ? $screen->me() : Employee::findOrFail($d['employee_id']);
        $type = LeaveType::findOrFail($d['leave_type_id']);
        $path = $request->file('document')?->store('leave-documents', 'local');

        return $this->act(fn (Actor $actor) => ['id' => $hr->requestLeave($actor, $e, $type, $d['starts_on'], $d['ends_on'], ($d['reason'] ?? '') ?: null, $path)->id,
            'message' => 'Leave requested.']);
    }

    /** approve · refuse (reason) · cancel, as the current list's buttons; a person cancels their own from My leave. */
    public function leaveAction(Request $request, string $id, HrService $hr): JsonResponse
    {
        $mine = $request->boolean('mine');
        $screen = $this->screen($request, $mine ? HrScreen::canMine() : HrScreen::canLeave());
        $r = $mine ? LeaveRequest::where('employee_id', $screen->me()->id)->findOrFail($id) : $screen->leaveQuery()->findOrFail($id);
        $a = $request->validate(['action' => ['required', Rule::in($mine ? ['cancel'] : ['approve', 'refuse', 'cancel'])]])['action'];
        $note = $a === 'refuse' ? $request->validate(['note' => ['required', 'string', 'max:255']], ['note.*' => 'Give the reason.'])['note'] : null;

        return $this->act(function (Actor $actor) use ($a, $r, $hr, $note) {
            match ($a) {
                'approve' => $hr->decideLeave($actor, $r, true),
                'refuse' => $hr->decideLeave($actor, $r, false, $note),
                default => $hr->cancelLeave($actor, $r),
            };

            return ['message' => ['approve' => 'Leave approved.', 'refuse' => 'Leave refused.', 'cancel' => 'Leave cancelled.'][$a]];
        });
    }

    // -------------------------------------------------------------------------------------------- Payroll

    public function runs(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, HrScreen::canPayroll())->runs($request->query()));
    }

    public function runShow(Request $request, string $id): JsonResponse
    {
        $screen = $this->screen($request, HrScreen::canPayroll());

        return response()->json($screen->run(PayrollRun::findOrFail($id), $request->query()));
    }

    /** The month's payslips as Excel, CSV or PDF: every amount, with the filters, order and group of the screen. */
    public function runExport(Request $request, string $id, Exporter $exporter, ExportController $exports): StreamedResponse|JsonResponse
    {
        $this->screen($request, HrScreen::canPayroll());
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 422, 'Choose Excel, CSV or PDF.');

        return $exports->send($request, $exporter, (new ListExport($request->user()))->payslips(PayrollRun::findOrFail($id), $request->query(), $format === 'pdf'), $format);
    }

    public function prepare(Request $request, PayrollService $svc): JsonResponse
    {
        $this->screen($request, HrScreen::canPayroll() && Erp::canAnywhere('payroll.prepare'));
        $d = $request->validate(['month' => ['required', 'integer', 'min:1', 'max:12'], 'year' => ['required', 'integer', 'min:2000', 'max:2100'], 'pay_date' => ['nullable', 'date_format:Y-m-d']],
            ['month.*' => 'Choose the month.', 'year.*' => 'Enter the year.']);

        return $this->act(fn (Actor $actor) => ['id' => $svc->prepare($actor, (int) $d['year'], (int) $d['month'], ($d['pay_date'] ?? '') ?: null)->id, 'message' => 'Payroll calculated.']);
    }

    /** A new basic salary from a month, for someone already here. */
    public function salarySet(Request $request, string $id, Salaries $svc): JsonResponse
    {
        $screen = $this->screen($request, HrScreen::canEmployees() && Erp::canAnywhere('hr.manage'));
        $d = $request->validate(['amount' => ['required', 'numeric', 'min:0', 'max:1000000000'], 'from' => ['required', 'date_format:Y-m'], 'reason' => ['nullable', 'string', 'max:255']],
            ['amount.*' => 'Enter the new salary.', 'from.*' => 'Choose the month it starts.']);
        $e = $screen->employeesQuery()->findOrFail($id);

        return $this->act(function (Actor $actor) use ($svc, $screen, $e, $d) {
            $svc->set($actor, $e, FinanceUi::toMinor($d['amount']), $d['from'].'-01', $d['reason'] ?? null);

            return ['message' => 'Saved.', 'form' => $screen->employeeForm($e->fresh())];
        });
    }

    public function salaryRemove(Request $request, string $id, string $salary, Salaries $svc): JsonResponse
    {
        $screen = $this->screen($request, HrScreen::canEmployees() && Erp::canAnywhere('hr.manage'));
        $e = $screen->employeesQuery()->findOrFail($id);
        $row = EmployeeSalary::where('employee_id', $e->id)->findOrFail($salary);

        return $this->act(function (Actor $actor) use ($svc, $screen, $e, $row) {
            $svc->remove($actor, $row);

            return ['message' => 'Removed.', 'form' => $screen->employeeForm($e->fresh())];
        });
    }

    /** Accept or remove deductions for lateness and absence in a draft payroll. */
    public function runDeductions(Request $request, string $id, PayrollService $svc): JsonResponse
    {
        $screen = $this->screen($request, HrScreen::canPayroll() && Erp::canAnywhere('payroll.prepare'));
        $d = $request->validate(['decisions' => ['required', 'array', 'min:1'], 'decisions.*.employee' => ['required', 'uuid'], 'decisions.*.kind' => ['required', 'in:late,absent'], 'decisions.*.decision' => ['required', 'in:accepted,removed']]);

        return $this->act(fn (Actor $actor) => ['message' => 'Saved, and the payroll is calculated again.', 'run' => $screen->run($svc->decideDeductions($actor, PayrollRun::findOrFail($id), $d['decisions'])->fresh())]);
    }

    /** recalculate · approve · pay (accounts, date), as the current page's buttons. */
    public function runAction(Request $request, string $id, PayrollService $svc): JsonResponse
    {
        $screen = $this->screen($request, HrScreen::canPayroll());
        $run = PayrollRun::findOrFail($id);
        $a = $request->validate(['action' => ['required', 'in:recalculate,approve,pay']])['action'];
        $d = $a === 'pay' ? $request->validate(['bank_account_id' => ['nullable', 'uuid'], 'cash_account_id' => ['nullable', 'uuid'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']],
            ['paid_on.*' => 'Enter the day it was paid (not in the future).']) : [];
        $this->allowed(match ($a) {
            'recalculate' => Erp::canAnywhere('payroll.prepare'), 'approve' => Erp::canAnywhere('payroll.approve'), default => Erp::canAnywhere('payroll.pay'),
        });

        return $this->act(function (Actor $actor) use ($a, $d, $run, $svc, $screen) {
            $done = match ($a) {
                'recalculate' => $svc->prepare($actor, (int) $run->year, (int) $run->month, $run->pay_date?->toDateString()),
                'approve' => $svc->approve($actor, $run),
                default => $svc->pay($actor, $run, Account::find($d['bank_account_id'] ?? null), Account::find($d['cash_account_id'] ?? null), $d['paid_on']),
            };

            return ['message' => ['recalculate' => 'Payroll calculated.', 'approve' => 'Payroll approved.', 'pay' => 'Payroll paid.'][$a], 'run' => $screen->run($done->fresh())];
        });
    }

    /** Send the payslips of a paid payroll: everyone, or the ones ticked (payslip ids). */
    public function sendPayslips(Request $request, string $id, PayslipSender $sender): JsonResponse
    {
        $this->screen($request, HrScreen::canPayroll() && (Erp::canAnywhere('payroll.prepare') || Erp::canAnywhere('payroll.pay')));
        $d = $request->validate(['payslips' => ['nullable', 'array'], 'payslips.*' => ['uuid']]);

        return $this->act(function (Actor $actor) use ($sender, $id, $d) {
            $t = $sender->send($actor, PayrollRun::findOrFail($id), ($d['payslips'] ?? []) ?: null);
            $parts = array_filter([$t['emailed'] ? Words::count($t['emailed'], 'payslip').' e-mailed' : null, $t['noticed'] ? Words::count($t['noticed'], 'notice').' sent' : null,
                $t['skipped'] ? count($t['skipped']).' not sent' : null]);

            return ['message' => ($parts ? ucfirst(implode(', ', $parts)) : 'Nothing was sent').'.', 'skipped' => $t['skipped']];
        });
    }

    /** Who was sent what for one payroll, and how it went. */
    public function payslipSends(Request $request, string $id): JsonResponse
    {
        return response()->json($this->screen($request, HrScreen::canPayroll())->payslipSends(PayrollRun::findOrFail($id)));
    }

    /** Your own payslip password, which opens the payslips sent to you by e-mail. */
    public function myPayslipPassword(Request $request, HrService $hr): JsonResponse
    {
        $this->screen($request, HrScreen::canMine());
        $d = $request->validate(['password' => ['required', 'string', 'min:6', 'max:64', 'confirmed']],
            ['password.min' => 'Use at least 6 characters.', 'password.confirmed' => 'The two passwords are not the same.', 'password.*' => 'Enter a password of 6 to 64 characters.']);

        return $this->act(fn (Actor $actor) => ['message' => $hr->setPayslipPassword($actor, (string) $d['password']) ? 'Saved. Payslips e-mailed to you from now on open with it.' : '']);
    }

    // -------------------------------------------------------------------------------------------- Loans & advances

    public function loans(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, HrScreen::canLoans())->loans($request->query()));
    }

    public function loanIssue(Request $request, HrService $hr): JsonResponse
    {
        $this->screen($request, HrScreen::canLoans() && Erp::canAnywhere('loans.manage'));
        $d = $request->validate(['employee_id' => ['required', 'uuid'], 'kind' => ['required', Rule::in(array_keys(EmployeeLoan::KINDS))], 'amount' => ['required', 'numeric', 'min:0.01'],
            'monthly' => ['required', 'numeric', 'min:0.01'], 'first_month' => ['required', 'date_format:Y-m-d'], 'account_id' => ['required', 'uuid'],
            'issued_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'note' => ['nullable', 'string', 'max:255']],
            ['employee_id.*' => 'Choose the employee.', 'amount.*' => 'Enter the amount.', 'monthly.*' => 'Enter what is deducted each month.', 'account_id.*' => 'Choose where it was paid from.',
                'issued_on.*' => 'Enter the day it was paid (not in the future).']);
        $e = Employee::findOrFail($d['employee_id']);
        $acc = Account::findOrFail($d['account_id']);

        return $this->act(fn (Actor $actor) => ['id' => $hr->issueLoan($actor, $e, $d['kind'], FinanceUi::toMinor($d['amount']), FinanceUi::toMinor($d['monthly']), $d['first_month'], $acc,
            $d['issued_on'], ($d['note'] ?? '') ?: null)->id, 'message' => 'Loan recorded.']);
    }

    // -------------------------------------------------------------------------------------------- My leave & payslips

    public function mine(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, HrScreen::canMine())->mine());
    }
}
