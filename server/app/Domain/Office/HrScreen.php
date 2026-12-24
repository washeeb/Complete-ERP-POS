<?php

namespace App\Domain\Office;

use App\Domain\Clock\ClockService;
use App\Domain\Hr\AttendanceService;
use App\Domain\Hr\Bonuses;
use App\Domain\Hr\HrService;
use App\Domain\Hr\PayslipList;
use App\Domain\Hr\Salaries;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeePayItem;
use App\Models\EmployeeSalary;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\Message;
use App\Models\PayItem;
use App\Models\PayrollBonus;
use App\Models\PayrollProfile;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipSend;
use App\Models\Tenant;
use App\Models\User;
use App\Office\Rules\EmployeeLoanRules;
use App\Office\Rules\EmployeeRules;
use App\Office\Rules\LeaveRequestRules;
use App\Office\Rules\MyHrRules;
use App\Office\Rules\OwnListsRules;
use App\Office\Rules\PayItemRules;
use App\Office\Rules\PayrollRunRules;
use App\Support\Erp;
use App\Support\IndustryContext;
use App\Support\Money;
use App\Support\People;
use App\Support\Ui\FinanceUi;
use App\Support\Words;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

/**
 * HR & payroll in the new back office (part 21 of the rewrite), as the current pages: Employees, Leave,
 * Payroll, Loans & advances and My leave & payslips. Same queries (the resources' and pages') and rules: HrService,
 * PayrollService and AttendanceService (HrController). Pay and bank details only reach people who manage HR.
 */
final class HrScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public function __construct(private readonly User $user) {}

    private static function choices(array $map): array
    {
        return collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
    }

    private static function page(array $p): array
    {
        return [in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25, max(1, (int) ($p['page'] ?? 1))];
    }

    private function currency(): string
    {
        return $this->user->tenant?->currency_code ?? 'GHS';
    }

    private function m(): array
    {
        $c = $this->currency();

        return ['currency' => $c, 'exponent' => Money::exponent($c)];
    }

    /** Minor units as the plain amount a form field takes (1234.50), empty for nothing. */
    private function amount(?int $minor): string
    {
        $e = Money::exponent($this->currency());

        return $minor ? number_format($minor / (10 ** $e), $e, '.', '') : '';
    }

    private function tz(): string
    {
        return Tenant::find($this->user->tenant_id)?->timezone ?: 'UTC';
    }

    // -------------------------------------------------------------------------------------------- Employees

    public static function canEmployees(): bool
    {
        return EmployeeRules::canViewAny();
    }

    public function employeesQuery(): Builder
    {
        return EmployeeRules::getEloquentQuery();
    }

    public const EMPLOYEE_SORTS = ['number', 'name', 'branch', 'department', 'type', 'started', 'status'];

    /** People who need something done, as a filter: a contract that ends, no sign-in, details missing. */
    public const EMPLOYEE_CHECKS = ['contract' => 'Contract ended or ends within 60 days', 'sign_in' => 'No sign-in linked', 'ids' => 'No SSNIT or Ghana Card number'];

    /** @param  array<string, mixed>  $p  q (number, name, phone, job), status (active / terminated / all), branch, department, type, check, show */
    public function employeesFiltered(array $p): Builder
    {
        $q = PeopleFilter::apply($this->employeesQuery(), $p);
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where(fn ($w) => $w->where('employees.number', 'ilike', "%{$s}%")->orWhere('employees.name', 'ilike', "%{$s}%")->orWhere('employees.phone', 'ilike', "%{$s}%")
                ->orWhere('employees.job_title', 'ilike', "%{$s}%"));
        }
        $status = (string) ($p['status'] ?? 'active');
        if (in_array($status, ['active', 'terminated'], true)) {
            $q->where('employees.status', $status);
        }
        match ($p['check'] ?? '') {
            'contract' => $q->whereNotNull('employees.contract_end')->where('employees.contract_end', '<=', now()->addDays(60)->toDateString()),
            'sign_in' => $q->whereNull('employees.user_id'),
            'ids' => $q->where(fn ($w) => $w->whereRaw("COALESCE(employees.ssnit_no, '') = ''")->orWhereRaw("COALESCE(employees.ghana_card_no, '') = ''")),
            default => null,
        };
        match ($p['show'] ?? '') {
            'archived' => $q->whereNotNull('employees.archived_at'),
            'both' => null,
            default => $q->whereNull('employees.archived_at'),
        };

        return $q;
    }

    /** The same, in the order of the list (sort, dir). */
    public function employeesSorted(array $p): Builder
    {
        [$sort, $dir] = self::order($p, self::EMPLOYEE_SORTS, 'number', 'asc');
        $by = match ($sort) {
            'branch' => Branch::select('code')->whereColumn('branches.id', 'employees.branch_id'),
            'department' => Department::select('name')->whereColumn('departments.id', 'employees.department_id'),
            'type' => 'employees.employment_type',
            'started' => 'employees.hire_date',
            default => "employees.{$sort}",
        };

        return $this->employeesFiltered($p)->orderBy($by, $dir)->orderBy('employees.number')->orderBy('employees.id');
    }

    /** @return array{0: string, 1: string} the column and the direction asked for, or the list's own */
    private static function order(array $p, array $sorts, string $sort, string $dir): array
    {
        return [in_array($p['sort'] ?? null, $sorts, true) ? $p['sort'] : $sort, in_array($p['dir'] ?? null, ['asc', 'desc'], true) ? $p['dir'] : $dir];
    }

    public function employees(array $p): array
    {
        $q = $this->employeesSorted($p);
        [$per, $page] = self::page($p);
        [$sort, $dir] = self::order($p, self::EMPLOYEE_SORTS, 'number', 'asc');
        $total = (clone $q)->toBase()->getCountForPagination();
        $manage = Erp::canAnywhere('hr.manage');
        $archive = new CompanyScreen($this->user);

        return ['total' => $total, 'page' => $page, 'per' => $per, 'sort' => $sort, 'dir' => $dir, 'status' => (string) ($p['status'] ?? 'active'),
            'filters' => PeopleFilter::options($manage ? null : Erp::branchIds('hr.view')), 'checks' => self::choices(self::EMPLOYEE_CHECKS),
            'can_create' => EmployeeRules::canCreate(), 'can_manage' => $manage,
            'rows' => $q->forPage($page, $per)->get()->map(fn (Employee $e) => ['id' => $e->id, 'number' => $e->number, 'name' => $e->name,
                'job_title' => $e->job_title, 'branch' => $e->branch?->code, 'department' => $e->department?->name, 'type' => Employee::TYPES[$e->employment_type] ?? $e->employment_type,
                'hire_date' => $e->hire_date?->toDateString(), 'contract_end' => $e->contract_end?->toDateString(), 'status' => $e->status] + $archive->archiveOf($e))->all()];
    }

    /** The employee form (new or existing), with its choices: only people who manage HR open it. */
    public function employeeForm(?Employee $e): array
    {
        $users = IndustryContext::userScope(User::where('is_active', true))->orderBy('name')->get()->mapWithKeys(fn ($u) => [$u->id => "{$u->name} ({$u->username})"])->all();
        $v = $e ? $e->only(['name', 'gender', 'phone', 'email', 'address', 'ghana_card_no', 'ssnit_no', 'department_id', 'branch_id', 'job_title', 'employment_type',
            'pay_method', 'bank_name', 'bank_account_no', 'momo_number', 'notes', 'user_id', 'clock_no']) : [];
        $v = array_map(fn ($x) => (string) ($x ?? ''), $v) + ['name' => '', 'gender' => '', 'phone' => '', 'email' => '', 'address' => '', 'ghana_card_no' => '', 'ssnit_no' => '',
            'department_id' => '', 'branch_id' => (string) FinanceUi::hq(), 'job_title' => '', 'employment_type' => 'permanent', 'pay_method' => 'bank', 'bank_name' => '',
            'bank_account_no' => '', 'momo_number' => '', 'notes' => '', 'user_id' => '', 'clock_no' => ''];

        return $this->m() + ['clock' => ClockService::enabled() && Erp::canAnywhere('clock.manage'), 'id' => $e?->id, 'number' => $e?->number, 'status' => $e?->status ?? 'active', 'can_terminate' => $e && $e->status === 'active' && Erp::canAnywhere('hr.manage'),
            'values' => $v + ['date_of_birth' => (string) $e?->date_of_birth?->toDateString(), 'hire_date' => $e?->hire_date?->toDateString() ?? now()->toDateString(),
                'contract_end' => (string) $e?->contract_end?->toDateString(), 'basic_salary' => $this->amount($e ? Salaries::of($e, max(today(), $e->hire_date)) : null),
                'welfare' => $this->amount($e?->welfare_minor), 'overtime_rate' => $e ? (string) ($e->overtime_rate_bp / 10000) : '1.5',
                'tier3_pct' => $e ? (string) ($e->tier3_bp / 100) : '0', 'commission_pct' => $e ? (string) ($e->commission_bp / 100) : '0',
                'standard_day_hours' => (string) ($e?->standard_day_hours ?? ''), 'overtime_paid' => (bool) ($e?->overtime_paid ?? true),
                'overtime_junior' => (bool) $e?->overtime_junior, 'ssnit_exempt' => (bool) $e?->ssnit_exempt, 'takes_appointments' => (bool) $e?->takes_appointments],
            'salaries' => $e ? $this->salaries($e) : [], 'salary_from' => Salaries::openMonth($e)->format('Y-m'),
            'pay_items' => $this->payItems($e), 'can_add_items' => PayItemRules::canManage(),
            'company_day_hours' => (int) (PayrollProfile::inForce()?->rules['standard_day_hours'] ?? 8),
            'genders' => self::choices(['female' => 'Female', 'male' => 'Male']), 'users' => self::choices($users), 'branches' => self::choices(FinanceUi::branches()),
            'departments' => self::choices(Department::where(fn ($q) => $q->whereNull('archived_at')->orWhere('id', $e?->department_id))->orderBy('name')->pluck('name', 'id')->all()),
            'types' => self::choices(Employee::TYPES), 'pay_methods' => self::choices(Employee::PAY_METHODS)]
            + ($e ? (new CompanyScreen($this->user))->archiveOf($e) : ['archived' => false, 'can_archive' => false, 'archive_blockers' => [], 'can_restore' => false]);
    }

    /** Their basic salary over time, the newest first. */
    private function salaries(Employee $e): array
    {
        $rows = EmployeeSalary::where('employee_id', $e->id)->orderByDesc('starts_on')->get();
        $now = $rows->first(fn ($r) => $r->starts_on->lte(today()))?->id;
        $paid = Salaries::openMonth();

        return $rows->map(fn (EmployeeSalary $r) => ['id' => $r->id, 'from' => $r->starts_on->format('F Y'), 'amount' => $r->amount_minor, 'reason' => $r->reason, 'by' => $r->created_by_name,
            'when' => $r->id === $now ? 'now' : ($r->starts_on->gt(today()) ? 'later' : 'past'), 'can_remove' => $r->starts_on->gte($paid) && $r->isNot($rows->last())])->all();
    }

    /** The allowances and deductions this employee has, and the ones that can be given. */
    private function payItems(?Employee $e): array
    {
        $rows = $e ? EmployeePayItem::with('payItem')->where('employee_id', $e->id)->get()->sortBy(fn ($r) => [$r->payItem->kind, mb_strtolower($r->payItem->name), (string) $r->starts_on?->toDateString()]) : collect();

        return ['rows' => $rows->map(fn ($r) => ['id' => $r->id, 'item' => $r->pay_item_id, 'value' => $r->percent_bp !== null ? (string) ($r->percent_bp / 100) : $this->amount($r->amount_minor),
            'from' => (string) $r->starts_on?->format('Y-m'), 'to' => (string) $r->ends_on?->format('Y-m')])->values()->all(),
            'choices' => PayItem::where(fn ($q) => $q->whereNull('archived_at')->orWhereIn('id', $rows->pluck('pay_item_id')))->orderBy('kind')->orderBy('name')->get()
                ->map(fn (PayItem $i) => ['id' => $i->id, 'label' => $i->name, 'kind' => $i->kind, 'percent' => $i->basis === 'percent',
                    'value' => $i->default_bp ? (string) ($i->default_bp / 100) : ($i->default_minor ? $this->amount($i->default_minor) : '')])->all()];
    }

    // -------------------------------------------------------------------------------------------- Leave

    public static function canLeave(): bool
    {
        return LeaveRequestRules::canViewAny();
    }

    public function leaveQuery(): Builder
    {
        return LeaveRequestRules::getEloquentQuery();
    }

    public const LEAVE_TONE = ['approved' => 'success', 'rejected' => 'subtle', 'cancelled' => 'subtle', 'requested' => 'warning'];

    public const LEAVE_SORTS = ['employee', 'type', 'from', 'to', 'days', 'status'];

    /** @param  array<string, mixed>  $p  q (employee), status, kind (type of leave), branch, department, type, from / to (days off in these dates) */
    public function leaveFiltered(array $p): Builder
    {
        $q = $this->leaveQuery();
        $s = trim((string) ($p['q'] ?? ''));
        if ($s !== '' || PeopleFilter::any($p)) {
            $q->whereHas('employee', fn ($e) => PeopleFilter::apply($e, $p)->when($s !== '', fn ($e) => $e->where('employees.name', 'ilike', "%{$s}%")));
        }
        if (array_key_exists($p['status'] ?? '', LeaveRequest::STATUSES)) {
            $q->where('leave_requests.status', $p['status']);
        }
        if (in_array($p['kind'] ?? '', LeaveType::pluck('id')->all(), true)) {
            $q->where('leave_requests.leave_type_id', $p['kind']);
        }
        $date = fn (string $k) => is_string($p[$k] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $p[$k]) ? $p[$k] : null;
        if ($from = $date('from')) {
            $q->where('leave_requests.ends_on', '>=', $from);
        }
        if ($to = $date('to')) {
            $q->where('leave_requests.starts_on', '<=', $to);
        }

        return $q;
    }

    public function leaveSorted(array $p): Builder
    {
        [$sort, $dir] = self::order($p, self::LEAVE_SORTS, 'from', 'desc');
        $by = match ($sort) {
            'employee' => Employee::select('name')->whereColumn('employees.id', 'leave_requests.employee_id'),
            'type' => LeaveType::select('name')->whereColumn('leave_types.id', 'leave_requests.leave_type_id'),
            'from' => 'leave_requests.starts_on',
            'to' => 'leave_requests.ends_on',
            default => "leave_requests.{$sort}",
        };

        return $this->leaveFiltered($p)->with('employee.branch', 'employee.department', 'leaveType')->orderBy($by, $dir)->orderByDesc('leave_requests.starts_on')->orderBy('leave_requests.id');
    }

    public function leave(array $p): array
    {
        $q = $this->leaveSorted($p);
        [$per, $page] = self::page($p);
        [$sort, $dir] = self::order($p, self::LEAVE_SORTS, 'from', 'desc');
        $total = (clone $q)->toBase()->getCountForPagination();
        $waiting = $this->leaveFiltered($p)->where('leave_requests.status', 'requested')->count();
        $manage = Erp::canAnywhere('hr.manage');

        return ['total' => $total, 'waiting' => $waiting, 'page' => $page, 'per' => $per, 'sort' => $sort, 'dir' => $dir, 'statuses' => self::choices(LeaveRequest::STATUSES),
            'filters' => PeopleFilter::options($manage ? null : Erp::branchIds('leave.approve')), 'kinds' => self::choices(LeaveType::orderBy('name')->pluck('name', 'id')->all()),
            'can_record' => $manage, 'can_types' => OwnListsRules::canLeaveTypes(), 'rows' => $q->forPage($page, $per)->get()->map(fn (LeaveRequest $r) => $this->leaveRow($r))->all()];
    }

    private function leaveRow(LeaveRequest $r): array
    {
        $mine = $r->employee?->user_id === $this->user->id;

        return ['id' => $r->id, 'employee' => $r->employee?->name, 'branch' => $r->employee?->branch?->code, 'department' => $r->employee?->department?->name, 'type' => $r->leaveType?->name, 'starts_on' => $r->starts_on?->toDateString(), 'ends_on' => $r->ends_on?->toDateString(),
            'days' => (int) $r->days, 'reason' => $r->reason, 'note' => $r->decision_note, 'status' => $r->status, 'status_label' => LeaveRequest::STATUSES[$r->status] ?? $r->status,
            'tone' => self::LEAVE_TONE[$r->status] ?? 'informative', 'document' => (bool) $r->document_path,
            'can_decide' => $r->status === 'requested' && ! $mine, 'can_cancel' => in_array($r->status, ['requested', 'approved'], true) && ! $r->starts_on->isPast()];
    }

    /** What Request leave and Record leave for someone offer. */
    public function leaveForm(bool $chooseEmployee): array
    {
        return ['types' => self::choices(LeaveType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            'employees' => $chooseEmployee ? self::choices(Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id')->all()) : []];
    }

    // -------------------------------------------------------------------------------------------- Payroll

    public static function canPayroll(): bool
    {
        return PayrollRunRules::canViewAny();
    }

    public const RUN_TONE = ['paid' => 'success', 'approved' => 'informative', 'draft' => 'warning'];

    public const RUN_SORTS = ['number', 'month', 'status'];

    /** @param  array<string, mixed>  $p  status, year, sort, dir */
    public function runsSorted(array $p): Builder
    {
        [$sort, $dir] = self::order($p, self::RUN_SORTS, 'month', 'desc');

        return PayrollRun::query()->when(array_key_exists($p['status'] ?? '', PayrollRun::STATUSES), fn ($q) => $q->where('status', $p['status']))
            ->when(ctype_digit((string) ($p['year'] ?? '')), fn ($q) => $q->where('year', (int) $p['year']))->orderBy($sort === 'month' ? 'period_start' : $sort, $dir)->orderByDesc('period_start');
    }

    public function runs(array $p): array
    {
        $q = $this->runsSorted($p);
        [$per, $page] = self::page($p);
        [$sort, $dir] = self::order($p, self::RUN_SORTS, 'month', 'desc');
        $total = (clone $q)->toBase()->getCountForPagination();
        $t = fn (PayrollRun $r, string $k) => (int) ($r->totals[$k] ?? 0);

        return $this->m() + ['total' => $total, 'page' => $page, 'per' => $per, 'sort' => $sort, 'dir' => $dir, 'statuses' => self::choices(PayrollRun::STATUSES),
            'years' => PayrollRun::distinct()->orderByDesc('year')->pluck('year')->map(fn ($y) => ['id' => (string) $y, 'label' => (string) $y])->all(),
            'can_items' => PayItemRules::canAccess(), 'can_prepare' => Erp::canAnywhere('payroll.prepare'), 'months' => self::choices(collect(range(1, 12))->mapWithKeys(fn ($m) => [$m => date('F', mktime(0, 0, 0, $m, 1))])->all()),
            'now' => ['month' => (string) now()->month, 'year' => (string) now()->year, 'pay_date' => now()->endOfMonth()->toDateString()],
            'rows' => $q->forPage($page, $per)->get()->map(fn (PayrollRun $r) => ['id' => $r->id, 'number' => $r->number,
                'month' => $r->period_start?->format('F Y'), 'people' => (int) ($r->totals['n'] ?? 0), 'gross' => $t($r, 'gross_minor'), 'paye' => $t($r, 'paye_minor'),
                'net' => $t($r, 'net_minor'), 'status' => $r->status, 'status_label' => PayrollRun::STATUSES[$r->status] ?? $r->status, 'tone' => self::RUN_TONE[$r->status] ?? 'informative'])->all()];
    }

    /** @param  array<string, mixed>  $p  the payslips' filters, order and group (PayslipList) */
    public function run(PayrollRun $r, array $p = []): array
    {
        $r->loadMissing('profile');
        $list = new PayslipList($r);
        $rows = $list->rows($p);
        $t = fn (string $k) => (int) ($r->totals[$k] ?? 0);
        $pay = $r->status === 'approved' && Erp::canAnywhere('payroll.pay');

        return $this->m() + ['id' => $r->id, 'number' => $r->number, 'month' => $r->period_start?->format('F Y'), 'status' => $r->status,
            'status_label' => PayrollRun::STATUSES[$r->status] ?? $r->status, 'tone' => self::RUN_TONE[$r->status] ?? 'informative', 'pay_date' => $r->pay_date?->toDateString(),
            'gross' => $t('gross_minor'), 'paye' => $t('paye_minor'), 'ssnit' => $t('ssnit_employee_minor') + $t('ssnit_employer_minor'), 'net' => $t('net_minor'),
            'prepared_by' => $r->prepared_by_name, 'renamed' => People::renamed(['prepared_by' => [$r->prepared_by, $r->prepared_by_name]]), 'approved_by' => $r->approved_by_name, 'paid' => $r->paid_by_name ? "{$r->paid_by_name}, ".$r->paid_on?->format('j M Y') : null,
            'profile' => $r->profile?->name, 'checked' => $r->profile?->verified_at ? "Checked by {$r->profile->verified_by_name}" : null, 'rules_changed' => $r->status === 'draft' && $r->rulesChanged(),
            'print' => ['payslips' => "/print/payroll/{$r->id}/payslips", 'sheet' => "/print/payroll/{$r->id}/pay-sheet", 'list' => "/print/payroll/{$r->id}/pay-list.csv"],
            'people' => (int) ($r->totals['n'] ?? 0), 'filters' => $list->options(), 'shown' => PayslipList::totals($rows), 'group' => PayslipList::group($p) ?? '',
            'groups' => PayslipList::groups($rows, PayslipList::group($p)), 'sort' => PayslipList::sort($p), 'dir' => PayslipList::dir($p),
            'payslips' => $rows->map(fn (array $x) => ['id' => $x['slip']->id, 'employee' => $x['name'], 'number' => $x['number'], 'job_title' => $x['job_title'], 'branch' => $x['branch'],
                'department' => $x['department'], 'type' => $x['type'], 'left' => $x['status'] !== 'active', 'gross' => $x['gross'], 'ssnit' => $x['ssnit'], 'paye' => $x['paye'], 'net' => $x['net'],
                'paid_by' => $x['pay'], 'in_group' => ($g = PayslipList::group($p)) ? $x[$g] : '', 'open' => "/print/payslip/{$x['slip']->id}"])->all(),
            'attendance' => $this->attendance($r), 'changes' => $this->payChanges($r), 'bonuses' => $this->bonusesOf($r),
            'actions' => ['recalculate' => $r->status === 'draft' && Erp::canAnywhere('payroll.prepare'),
                'approve' => $r->status === 'draft' && Erp::canAnywhere('payroll.approve') && $r->prepared_by !== $this->user->id,
                'pay' => $pay ? ['accounts' => self::choices(FinanceUi::moneyAccounts()), 'bank' => (string) Account::where('system_key', 'bank')->value('id'),
                    'cash' => (string) Account::where('system_key', 'cash_office')->value('id'), 'today' => now()->toDateString()] : null]];
    }

    /** The bonuses this payroll pays, for whoever approves it. */
    private function bonusesOf(PayrollRun $r): array
    {
        $rows = $r->payslips()->where('bonus_minor', '>', 0)->get(['employee', 'bonus_minor', 'lines', 'bonus_low_minor']);

        return ['people' => $rows->count(), 'total' => (int) $rows->sum('bonus_minor'), 'changed' => $r->status === 'draft' && Bonuses::changedSince($r), 'month' => $r->period_start->format('Y-m'),
            'names' => $rows->flatMap(fn ($p) => $p->lines)->where('code', 'BONUS')->groupBy('label')->map(fn ($l, $name) => ['name' => (string) $name, 'people' => $l->count(), 'total' => (int) $l->sum('amount_minor')])->values()->all()];
    }

    /** The bonuses of one month (2026-12), and what is needed to add more. */
    public function bonuses(string $month): array
    {
        [$y, $m] = array_map('intval', explode('-', $month));
        $run = PayrollRun::where('year', $y)->where('month', $m)->first();
        $can = Erp::canAnywhere('payroll.prepare');
        $open = ! $run || $run->status === 'draft';
        $rows = PayrollBonus::with('employee.branch', 'employee.department')->where('year', $y)->where('month', $m)->get()->sortBy([fn ($a, $b) => strcasecmp($a->name, $b->name) ?: strcasecmp($a->employee->name, $b->employee->name)]);
        $end = Carbon::create($y, $m, 1)->endOfMonth();

        return $this->m() + ['month' => $month, 'label' => $end->format('F Y'), 'open' => $open, 'can_manage' => $can && $open, 'run' => $run ? ['id' => $run->id, 'number' => $run->number, 'status' => PayrollRun::STATUSES[$run->status]] : null,
            'total' => (int) $rows->sum('amount_minor'), 'bases' => self::choices(Bonuses::BASES), 'filters' => $can ? PeopleFilter::options(null) : ['branches' => [], 'departments' => [], 'types' => []],
            'people' => $can && $open ? self::choices(Employee::where('status', 'active')->whereNull('archived_at')->where('hire_date', '<=', $end->toDateString())->orderBy('name')->get(['id', 'name', 'number'])->mapWithKeys(fn ($e) => [$e->id => "{$e->name} ({$e->number})"])->all()) : [],
            'rows' => $rows->map(fn (PayrollBonus $b) => ['id' => $b->id, 'name' => $b->name, 'employee' => $b->employee->name, 'number' => $b->employee->number, 'branch' => $b->employee->branch?->code,
                'department' => $b->employee->department?->name, 'amount' => $b->amount_minor, 'how' => $b->how, 'by' => $b->created_by_name])->values()->all()];
    }

    /**
     * What differs from the payroll before it: who is new or gone, and each salary, allowance or deduction that changed, so
     * whoever approves sees every change without comparing two months by hand.
     */
    private function payChanges(PayrollRun $r): ?array
    {
        $before = PayrollRun::where('period_start', '<', $r->period_start)->orderByDesc('period_start')->first();
        if (! $before) {
            return null;
        }
        $pay = fn (PayrollRun $x) => $x->payslips()->get(['employee_id', 'employee', 'lines'])->keyBy('employee_id')->map(fn ($p) => ['name' => (string) ($p->employee['name'] ?? ''),
            'lines' => collect($p->lines)->filter(fn ($l) => isset($l['item']) || in_array($l['code'], ['BASIC', 'TRANSPORT', 'MEAL', 'WELFARE'], true))
                ->mapWithKeys(fn ($l) => [$l['code'] => ['what' => $l['name'] ?? $l['label'], 'amount' => (int) $l['amount_minor']]])]);
        [$old, $new] = [$pay($before), $pay($r)];
        $rows = $new->intersectByKeys($old)->flatMap(fn ($n, $id) => $n['lines']->keys()->merge($old[$id]['lines']->keys())->unique()
            ->map(fn ($c) => ['name' => $n['name'], 'what' => ($n['lines'][$c] ?? $old[$id]['lines'][$c])['what'], 'before' => $old[$id]['lines'][$c]['amount'] ?? null, 'after' => $n['lines'][$c]['amount'] ?? null])
            ->filter(fn ($x) => $x['before'] !== $x['after']))->sortBy([['name', 'asc'], ['what', 'asc']])->values();

        return ['since' => $before->period_start->format('F Y'), 'total' => $rows->count(), 'rows' => $rows->take(200)->all(),
            'joined' => $new->diffKeys($old)->pluck('name')->sort()->values()->all(), 'left' => $old->diffKeys($new)->pluck('name')->sort()->values()->all()];
    }

    /**
     * What attendance means for this payroll: overtime nobody has decided on yet (it is not in the payslips), and the
     * lateness and absence that is deducted, suggested or removed.
     */
    private function attendance(PayrollRun $r): array
    {
        $slips = $r->payslips()->get(['employee_id', 'employee', 'attendance'])->filter(fn ($p) => $p->attendance !== null);
        $waiting = $r->status === 'draft' ? $slips->filter(fn ($p) => $p->attendance['waiting_centi'] > 0) : collect();
        $rows = $slips->flatMap(fn ($p) => collect(['absent', 'late'])->filter(fn ($k) => $p->attendance[$k]['status'] !== null)->map(fn ($k) => ['employee' => $p->employee_id, 'name' => $p->employee['name'] ?? '', 'kind' => $k,
            'what' => $k === 'absent' ? 'Absent '.Words::count($p->attendance['absent_days'], 'day') : 'Late on '.Words::count($p->attendance['late_days'], 'day').", {$p->attendance[$k]['minutes']} min",
            'amount' => (int) $p->attendance[$k]['amount_minor'], 'status' => $p->attendance[$k]['status'], 'by' => $p->attendance[$k]['by']]))->sortBy('name')->values()->all();

        return ['waiting' => $waiting->isEmpty() ? null : ['people' => Words::count($waiting->count(), 'person', 'people'), 'hours' => number_format($waiting->sum(fn ($p) => $p->attendance['waiting_centi']) / 100, 2),
            'month' => $r->period_start?->format('Y-m'), 'can_open' => WorkTimeScreen::canTimesheets()], 'rows' => $rows, 'can_decide' => $r->status === 'draft' && Erp::canAnywhere('payroll.prepare')];
    }

    // -------------------------------------------------------------------------------------------- Loans & advances

    public static function canLoans(): bool
    {
        return EmployeeLoanRules::canViewAny();
    }

    public const LOAN_SORTS = ['number', 'employee', 'kind', 'issued', 'amount', 'monthly'];

    private const REPAID = '(SELECT COALESCE(SUM(r.amount_minor), 0) FROM loan_repayments r WHERE r.employee_loan_id = employee_loans.id)';

    /** @param  array<string, mixed>  $p  q (number, employee), kind, owing (yes / no), branch, department, type */
    public function loansFiltered(array $p): Builder
    {
        $q = EmployeeLoanRules::getEloquentQuery();
        if (($s = trim((string) ($p['q'] ?? ''))) !== '') {
            $q->where(fn ($w) => $w->where('employee_loans.number', 'ilike', "%{$s}%")->orWhereHas('employee', fn ($e) => $e->where('name', 'ilike', "%{$s}%")));
        }
        if (PeopleFilter::any($p)) {
            $q->whereHas('employee', fn ($e) => PeopleFilter::apply($e, $p));
        }
        if (array_key_exists($p['kind'] ?? '', EmployeeLoan::KINDS)) {
            $q->where('employee_loans.kind', $p['kind']);
        }
        match ($p['owing'] ?? '') {
            'yes' => $q->whereRaw('employee_loans.principal_minor > '.self::REPAID),
            'no' => $q->whereRaw('employee_loans.principal_minor <= '.self::REPAID),
            default => null,
        };

        return $q;
    }

    public function loansSorted(array $p): Builder
    {
        [$sort, $dir] = self::order($p, self::LOAN_SORTS, 'issued', 'desc');
        $by = match ($sort) {
            'employee' => Employee::select('name')->whereColumn('employees.id', 'employee_loans.employee_id'),
            'issued' => 'employee_loans.issued_on',
            'amount' => 'employee_loans.principal_minor',
            'monthly' => 'employee_loans.monthly_minor',
            default => "employee_loans.{$sort}",
        };

        return $this->loansFiltered($p)->with('employee.branch', 'employee.department')->select('employee_loans.*')->selectRaw(self::REPAID.' AS repaid_minor')
            ->orderBy($by, $dir)->orderByDesc('employee_loans.number')->orderBy('employee_loans.id');
    }

    public function loanRow(EmployeeLoan $l): array
    {
        return ['id' => $l->id, 'number' => $l->number, 'employee' => $l->employee?->name, 'branch' => $l->employee?->branch?->code, 'department' => $l->employee?->department?->name,
            'kind' => EmployeeLoan::KINDS[$l->kind] ?? $l->kind, 'issued_on' => $l->issued_on?->toDateString(), 'amount' => (int) $l->principal_minor, 'monthly' => (int) $l->monthly_minor,
            'owed' => (int) $l->principal_minor - (int) $l->repaid_minor];
    }

    public function loans(array $p): array
    {
        $q = $this->loansSorted($p);
        [$per, $page] = self::page($p);
        [$sort, $dir] = self::order($p, self::LOAN_SORTS, 'issued', 'desc');
        $total = $this->loansFiltered($p)->count();
        $owed = (int) $this->loansFiltered($p)->toBase()->selectRaw('COALESCE(SUM(employee_loans.principal_minor - '.self::REPAID.'), 0) AS owed')->value('owed');
        $issue = Erp::canAnywhere('loans.manage');

        return $this->m() + ['total' => $total, 'owed' => $owed, 'page' => $page, 'per' => $per, 'sort' => $sort, 'dir' => $dir, 'can_issue' => $issue,
            'filters' => PeopleFilter::options(), 'kinds' => self::choices(EmployeeLoan::KINDS),
            'form' => $issue ? ['employees' => self::choices(Employee::where('status', 'active')->orderBy('name')->pluck('name', 'id')->all()), 'kinds' => self::choices(EmployeeLoan::KINDS),
                'accounts' => self::choices(FinanceUi::moneyAccounts()), 'account' => (string) Account::where('system_key', 'cash_office')->value('id'),
                'first_month' => now()->startOfMonth()->toDateString(), 'today' => now()->toDateString()] : null,
            'rows' => $q->forPage($page, $per)->get()->map(fn (EmployeeLoan $l) => $this->loanRow($l))->all()];
    }

    // -------------------------------------------------------------------------------------------- My leave & payslips

    public static function canMine(): bool
    {
        return MyHrRules::canAccess();
    }

    public function me(): Employee
    {
        return Employee::where('user_id', $this->user->id)->firstOrFail();
    }

    public function mine(): array
    {
        $e = $this->me();

        return $this->m() + (new WorkTimeScreen($this->user))->mine($e) + ['name' => $e->name, 'types' => self::choices(LeaveType::where('is_active', true)->orderBy('name')->pluck('name', 'id')->all()),
            'balances' => LeaveType::where('is_active', true)->orderBy('name')->get()->map(fn ($t) => ['name' => $t->name, 'left' => HrService::leaveBalance($e, $t, now()->year),
                'allowance' => $t->days_per_year])->all(),
            'requests' => LeaveRequest::with('leaveType', 'employee')->where('employee_id', $e->id)->orderByDesc('starts_on')->limit(20)->get()
                ->map(fn (LeaveRequest $r) => ['can_decide' => false] + $this->leaveRow($r))->all(),
            'payslips' => Payslip::with('run')->where('employee_id', $e->id)->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->orderByDesc('created_at')->limit(24)->get()
                ->map(fn (Payslip $p) => ['id' => $p->id, 'month' => $p->run?->period_start?->format('F Y'), 'net' => (int) $p->net_minor, 'open' => "/print/payslip/{$p->id}"])->all(),
            'payslip_password' => ['set' => (string) $e->payslip_password !== '', 'set_on' => $e->payslip_password_set_at?->format('j M Y'),
                'birth' => $e->date_of_birth !== null]];
    }

    /** Who was sent what for one payroll (newest first), and how each message went. */
    public function payslipSends(PayrollRun $run): array
    {
        $tz = $this->tz();
        $rows = PayslipSend::where('payroll_run_id', $run->id)->orderByDesc('created_at')->limit(2000)->get();
        $messages = Message::whereIn('id', $rows->pluck('email_message_id')->merge($rows->pluck('notice_message_id'))->filter()->unique())->get(['id', 'status', 'error'])->keyBy('id');
        $names = Employee::whereIn('id', $rows->pluck('employee_id'))->pluck('name', 'id');
        $how = fn (?string $id, string $status, ?string $note) => $id && isset($messages[$id])
            ? (Message::STATUSES[$messages[$id]->status] ?? $messages[$id]->status).($messages[$id]->status === 'failed' && $messages[$id]->error ? ': '.mb_substr((string) $messages[$id]->error, 0, 120) : '')
            : ($note ?: 'Not sent');

        return ['can_send' => $run->status === 'paid' && (Erp::canAnywhere('payroll.prepare') || Erp::canAnywhere('payroll.pay')),
            'rows' => $rows->map(fn (PayslipSend $s) => ['id' => $s->id, 'payslip_id' => $s->payslip_id, 'name' => $names[$s->employee_id] ?? '—',
                'when' => $s->created_at->setTimezone($tz)->format('j M Y H:i'), 'by' => $s->sent_by_name,
                'email' => $s->email_to ? $s->email_to.' · '.$how($s->email_message_id, $s->email_status, $s->email_note) : $how(null, $s->email_status, $s->email_note),
                'notice' => $s->notice_to ? (Message::CHANNELS[$s->notice_channel] ?? $s->notice_channel).' '.$s->notice_to.' · '.$how($s->notice_message_id, $s->notice_status, $s->notice_note) : $how(null, $s->notice_status, $s->notice_note),
                'password' => ['own' => 'Their own', 'birth' => 'Date of birth'][$s->password_kind] ?? '—'])->all()];
    }
}
