<?php

namespace App\Domain\Hr;

use App\Domain\Banking\BankingService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Account;
use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Models\PayrollProfile;
use App\Models\PayrollRun;
use App\Security\Authorizer;
use App\Security\Reconfirm;
use App\Support\Codes;
use App\Support\Words;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Employees, leave (owner decision 2026-10-14: Ghana statutory defaults, approved by the line manager) and staff
 * loans / salary advances. Salary and bank details are kept to HR and payroll.
 */
final class HrService
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz, private readonly DocumentNumbers $numbers, private readonly PayItems $items, private readonly Salaries $salaries) {}

    public function saveEmployee(Actor $actor, Employee $e, array $data): Employee
    {
        $this->require($actor, 'hr.manage');
        if (trim((string) ($data['name'] ?? '')) === '' || empty($data['branch_id']) || empty($data['hire_date'])) {
            throw new DomainException('Enter the name, branch and start date.');
        }
        if (! array_key_exists($data['pay_method'] ?? 'bank', Employee::PAY_METHODS) || ! array_key_exists($data['employment_type'] ?? 'permanent', Employee::TYPES)) {
            throw new DomainException('Choose the employment type and how they are paid.');
        }
        if (($data['pay_method'] ?? 'bank') === 'bank' && trim((string) ($data['bank_account_no'] ?? '')) === '') {
            throw new DomainException('Enter the bank account number (or choose MoMo or cash).');
        }
        if (($data['pay_method'] ?? '') === 'momo' && trim((string) ($data['momo_number'] ?? '')) === '') {
            throw new DomainException('Enter the mobile money number.');
        }
        foreach (['basic_salary_minor', 'welfare_minor'] as $k) {
            if ((int) ($data[$k] ?? 0) < 0) {
                throw new DomainException('Amounts cannot be negative.');
            }
        }
        if ((int) ($data['commission_bp'] ?? 0) < 0 || (int) ($data['commission_bp'] ?? 0) > 10000) {
            throw new DomainException('Commission: 0 to 100 %.');
        }
        $hours = $data['standard_day_hours'] ?? null;
        if ($hours !== null && ((int) $hours < 1 || (int) $hours > 24)) {
            throw new DomainException('Standard hours a day: 1 to 24, or empty for the company\'s.');
        }
        // New bank or MoMo details for someone already paid: wages could be redirected (always confirmed).
        if ($e->exists && collect(['pay_method', 'bank_name', 'bank_account_no', 'momo_number'])->contains(fn ($f) => array_key_exists($f, $data)
            && (string) (is_string($data[$f]) ? trim($data[$f]) : $data[$f]) !== (string) $e->getOriginal($f))) {
            Reconfirm::require($actor, null, "changing {$e->name}'s bank or MoMo details", always: true);
        }
        if (! empty($data['user_id']) && Employee::where('user_id', $data['user_id'])->when($e->exists, fn ($q) => $q->whereKeyNot($e->id))->exists()) {
            throw new DomainException('That sign-in already belongs to another employee.');
        }
        $fields = ['name', 'gender', 'date_of_birth', 'phone', 'email', 'address', 'ghana_card_no', 'ssnit_no', 'department_id', 'branch_id', 'job_title', 'employment_type',
            'hire_date', 'contract_end', 'pay_method', 'bank_name', 'bank_account_no', 'momo_number',
            'overtime_rate_bp', 'standard_day_hours', 'overtime_paid', 'overtime_junior', 'tier3_bp', 'welfare_minor', 'ssnit_exempt', 'notes', 'user_id', 'takes_appointments', 'commission_bp'];

        return $this->recorder->transaction(function () use ($actor, $e, $data, $fields) {
            $values = [];
            foreach ($fields as $f) {
                if (array_key_exists($f, $data)) {
                    $values[$f] = is_string($data[$f]) ? (trim($data[$f]) === '' ? null : trim($data[$f])) : $data[$f];
                }
            }
            $e->forceFill($values + ['tenant_id' => $actor->tenantId]);
            $joined = ! $e->exists;
            if ($joined) {
                $e->number = $this->numbers->next($actor->tenantId, 'employee');
                $e->status = 'active';
            }

            $this->recorder->save($actor, $e, $e->exists ? 'employee.updated' : 'employee.hired', branchId: $e->branch_id);
            // Basic salary: a new employee's holds from when they joined; a change starts in the first month not paid yet.
            if ($joined) {
                $this->salaries->set($actor, $e, (int) ($data['basic_salary_minor'] ?? 0));
            } else {
                $this->salaries->joinedEarlier($actor, $e);
                if (isset($data['basic_salary_minor']) && Salaries::of($e, max(today(), $e->hire_date)) !== (int) $data['basic_salary_minor']) {
                    $this->salaries->set($actor, $e, (int) $data['basic_salary_minor']);
                }
            }
            if (array_key_exists('pay_items', $data)) {
                $this->items->give($actor, $e, $data['pay_items'] ?? []);
            }

            return $e;
        });
    }

    /**
     * The signed-in person's own payslip password (kept encrypted, never shown; it opens the payslips e-mailed to them).
     * Only that it was set goes in the audit log.
     */
    public function setPayslipPassword(Actor $actor, string $password): bool
    {
        $e = $actor->user ? Employee::where('user_id', $actor->user->id)->first() : null;
        if (! $e) {
            throw new AccessDenied;
        }

        return $this->recorder->transaction(function () use ($actor, $e, $password) {
            $e->forceFill(['payslip_password' => $password, 'payslip_password_set_at' => now()])->saveQuietly();
            $this->recorder->audit->record($actor, 'employee.payslip_password_set', $e, ['payslip_password' => ['[redacted]', '[set]']], null, $e->branch_id);
            $this->recorder->outbox->publishRaw($actor, 'employee', $e->id, 1, 'employee.payslip_password_set', []);

            return true;
        });
    }

    public function saveDepartment(Actor $actor, Department $d, string $code, string $name): Department
    {
        $this->require($actor, 'hr.manage');
        $code = $d->exists ? $d->code : (strtoupper(trim($code)) ?: Codes::fromName($name, Department::pluck('code'), 6, fallback: 'DEPT'));
        if (trim($name) === '') {
            throw new DomainException('Enter the department\'s name.');
        }
        if (Department::where('code', $code)->when($d->exists, fn ($q) => $q->whereKeyNot($d->id))->exists()) {
            throw new DomainException('That code is already used.');
        }
        $d->forceFill(['tenant_id' => $actor->tenantId, 'code' => $code, 'name' => mb_substr(trim($name), 0, 255)]);

        return $this->recorder->save($actor, $d, $d->exists ? 'department.updated' : 'department.created');
    }

    public function terminate(Actor $actor, Employee $e, string $date, string $reason): Employee
    {
        $this->require($actor, 'hr.manage');
        if (trim($reason) === '') {
            throw new DomainException('Give the reason (resigned, dismissed, contract ended…).');
        }
        $e->forceFill(['status' => 'terminated', 'termination_date' => Carbon::parse($date)->toDateString(), 'termination_reason' => mb_substr(trim($reason), 0, 255)]);

        return $this->recorder->save($actor, $e, 'employee.terminated', $reason, $e->branch_id);
    }

    /** Working days (Mon–Fri) between two dates, inclusive. */
    public static function workingDays(string $from, string $to): int
    {
        $n = 0;
        for ($d = Carbon::parse($from); $d->lte(Carbon::parse($to)); $d->addDay()) {
            $n += $d->isWeekday() ? 1 : 0;
        }

        return $n;
    }

    /** Days left of a leave type this calendar year (null = no fixed allowance). */
    public static function leaveBalance(Employee $e, LeaveType $type, int $year): ?int
    {
        if ($type->days_per_year === null) {
            return null;
        }
        $taken = (int) LeaveRequest::where('employee_id', $e->id)->where('leave_type_id', $type->id)->whereIn('status', ['requested', 'approved'])
            ->whereYear('starts_on', $year)->sum('days');

        return $type->days_per_year - $taken;
    }

    public function requestLeave(Actor $actor, Employee $e, LeaveType $type, string $from, string $to, ?string $reason = null, ?string $documentPath = null): LeaveRequest
    {
        $own = $e->user_id !== null && $e->user_id === $actor->id;
        // Your own leave: holding the permission anywhere is enough (cashiers are scoped to a till); for anyone else, HR.
        if (! $actor->user || ! (($own && $this->authz->allowsAnywhere($actor->user, 'leave.request')) || $this->authz->allows($actor->user, 'hr.manage'))) {
            throw new AccessDenied;
        }
        $start = Carbon::parse($from);
        $end = Carbon::parse($to);
        if ($end->lt($start) || ! $type->is_active) {
            throw new DomainException('The leave must end on or after the day it starts.');
        }
        $days = WorkPlan::leaveDays($e, $start->toDateString(), $end->toDateString()); // public holidays and days off are not taken from the allowance
        if ($days === 0) {
            throw new DomainException('None of those dates is a working day.');
        }
        if ($type->needs_document && ! $documentPath) {
            throw new DomainException("{$type->name} needs a supporting document (e.g. a doctor's note).");
        }
        $left = self::leaveBalance($e, $type, $start->year);
        if ($left !== null && $days > $left) {
            throw new DomainException('Only '.Words::count($left, 'day')." of {$type->name} left this year.");
        }
        if (LeaveRequest::where('employee_id', $e->id)->whereIn('status', ['requested', 'approved'])->where('starts_on', '<=', $end)->where('ends_on', '>=', $start)->exists()) {
            throw new DomainException('These dates overlap leave already requested.');
        }

        return $this->recorder->transaction(function () use ($actor, $e, $type, $start, $end, $days, $reason, $documentPath) {
            $r = (new LeaveRequest)->forceFill(['tenant_id' => $e->tenant_id, 'employee_id' => $e->id, 'leave_type_id' => $type->id, 'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(), 'days' => $days, 'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'document_path' => $documentPath,
                'status' => 'requested', 'requested_by_name' => $actor->name]);

            return $this->recorder->save($actor, $r, 'leave.requested', branchId: $e->branch_id);
        });
    }

    public function decideLeave(Actor $actor, LeaveRequest $r, bool $approve, ?string $note = null): LeaveRequest
    {
        $e = Employee::findOrFail($r->employee_id);
        if (! $actor->user || ! $this->authz->allows($actor->user, 'leave.approve', Branch::findOrFail($e->branch_id))) {
            throw new AccessDenied;
        }
        if ($e->user_id === $actor->id) {
            throw new DomainException('Someone else must decide on your own leave.', 'own_document');
        }
        if (! $approve && trim((string) $note) === '') {
            throw new DomainException('Give a reason for refusing.');
        }

        return $this->recorder->transaction(function () use ($actor, $r, $approve, $note, $e) {
            $r = LeaveRequest::lockForUpdate()->findOrFail($r->id);
            if ($r->status !== 'requested') {
                throw new DomainException('This request is already decided.');
            }
            $r->forceFill(['status' => $approve ? 'approved' : 'rejected', 'decided_by_name' => $actor->name, 'decided_by' => $actor->id, 'decided_at' => now(),
                'decision_note' => $note ? mb_substr($note, 0, 255) : null]);

            return $this->recorder->save($actor, $r, $approve ? 'leave.approved' : 'leave.rejected', $note, $e->branch_id);
        });
    }

    public function cancelLeave(Actor $actor, LeaveRequest $r): LeaveRequest
    {
        $e = Employee::findOrFail($r->employee_id);
        $own = $e->user_id === $actor->id;
        if (! $actor->user || ! ($own || $this->authz->allows($actor->user, 'leave.approve', Branch::findOrFail($e->branch_id)))) {
            throw new AccessDenied;
        }
        if (! in_array($r->status, ['requested', 'approved'], true) || $r->starts_on->isPast() && ! $r->starts_on->isToday()) {
            throw new DomainException('Only leave that has not started can be cancelled.');
        }
        $r->status = 'cancelled';

        return $this->recorder->save($actor, $r, 'leave.cancelled', branchId: $e->branch_id);
    }

    /** Pay out a salary advance or staff loan; repaid by the monthly deduction from the first month given. */
    public function issueLoan(Actor $actor, Employee $e, string $kind, int $principal, int $monthly, string $firstMonth, Account $paidFrom, string $issuedOn, ?string $note = null): EmployeeLoan
    {
        $this->require($actor, 'loans.manage');
        if (! array_key_exists($kind, EmployeeLoan::KINDS) || $principal <= 0 || $monthly <= 0 || $monthly > $principal) {
            throw new DomainException('Enter the amount and a monthly repayment no larger than it.');
        }
        if (! BankingService::isMoneyAccount($paidFrom)) {
            throw new DomainException("{$paidFrom->label()} is not a cash, bank or mobile money account.");
        }
        Reconfirm::require($actor, $principal, 'paying out a staff loan or advance');
        if ($e->status !== 'active') {
            throw new DomainException('Only current employees can get an advance or loan.');
        }

        return $this->recorder->transaction(function () use ($actor, $e, $kind, $principal, $monthly, $firstMonth, $paidFrom, $issuedOn, $note) {
            $loan = (new EmployeeLoan)->forceFill(['tenant_id' => $e->tenant_id, 'number' => $this->numbers->next($e->tenant_id, 'employee_loan'), 'employee_id' => $e->id,
                'kind' => $kind, 'principal_minor' => $principal, 'monthly_minor' => $monthly, 'first_month' => Carbon::parse($firstMonth)->startOfMonth()->toDateString(),
                'paid_from_account_id' => $paidFrom->id, 'issued_on' => Carbon::parse($issuedOn)->toDateString(), 'note' => $note ? mb_substr($note, 0, 255) : null,
                'issued_by_name' => $actor->name]);

            return $this->recorder->save($actor, $loan, 'employee_loan.issued', branchId: $e->branch_id);
        });
    }

    /**
     * The accountant confirms the statutory rules (PAYE bands, SSNIT rates) are current. Rules a payroll was approved with
     * can be confirmed but not changed: a change in the law is a new set from the month it starts (addProfile).
     */
    public function verifyProfile(Actor $actor, PayrollProfile $p, array $rules, ?string $from = null): PayrollProfile
    {
        $this->requireRules($actor);
        self::checkRules($rules);

        return $this->recorder->transaction(function () use ($actor, $p, $rules, $from) {
            $p = PayrollProfile::lockForUpdate()->findOrFail($p->id);
            $moved = $from !== null && $from !== $p->effective_from->toDateString();
            if (($moved || $p->rules != $rules) && ($used = $p->usedBy())) {
                throw new DomainException("The payroll of {$used->period_start->format('F Y')} was approved with these rules, so they stay as they are. Press New rules and give the month the new figures start.", 'rules_used');
            }
            if ($moved) {
                self::checkStart($from, $p);
                $p->forceFill(['effective_from' => $from, 'name' => self::rulesName($from)]);
            }
            if ($moved || $p->rules != $rules) {
                $p->rules_changed_at = now();
            }
            $p->forceFill(['rules' => $rules, 'verified_by_name' => $actor->name, 'verified_at' => now()]);

            return $this->recorder->save($actor, $p, 'payroll_profile.verified');
        });
    }

    /** New tax and SSNIT rules from the month they start; the months before keep theirs. */
    public function addProfile(Actor $actor, string $from, array $rules): PayrollProfile
    {
        $this->requireRules($actor);
        self::checkRules($rules);

        return $this->recorder->transaction(function () use ($actor, $from, $rules) {
            self::checkStart($from);

            return $this->recorder->save($actor, (new PayrollProfile)->forceFill(['tenant_id' => $actor->tenantId, 'code' => 'OWN-'.substr((string) Str::uuid7(), -12),
                'name' => self::rulesName($from), 'effective_from' => $from, 'rules' => $rules, 'verified_by_name' => $actor->name, 'verified_at' => now()]), 'payroll_profile.added');
        });
    }

    private static function rulesName(string $from): string
    {
        return 'Tax and SSNIT rules from '.Carbon::parse($from)->format('F Y');
    }

    /** Payroll is monthly, so rules start on the first of a month nobody has been paid for yet. */
    private static function checkStart(string $from, ?PayrollProfile $self = null): void
    {
        $day = Carbon::parse($from);
        if ($day->day !== 1) {
            throw new DomainException('New rules start on the first day of a month.');
        }
        if (PayrollProfile::whereDate('effective_from', $from)->when($self, fn ($q) => $q->whereKeyNot($self->id))->exists()) {
            throw new DomainException("There are already rules from {$day->format('F Y')}. Open them and press Check and confirm.");
        }
        if ($run = PayrollRun::where('status', '!=', 'draft')->where('period_start', '>=', $from)->orderByDesc('period_start')->first()) {
            throw new DomainException("The payroll of {$run->period_start->format('F Y')} is already {$run->status}. New rules can start only after it.");
        }
    }

    private static function checkRules(array $rules): void
    {
        foreach ($rules['paye_bands'] ?? [] as $i => [$width, $bp]) {
            if (($width !== null && (int) $width <= 0) || (int) $bp < 0 || (int) $bp > 10000 || ($width === null && $i !== count($rules['paye_bands']) - 1)) {
                throw new DomainException('Each PAYE band needs a width above zero and a rate from 0 to 100 %; only the last band is open-ended.');
            }
        }
    }

    /** Whoever approves payroll, or the accountant, who sees the rules but nobody's pay. */
    private function requireRules(Actor $actor): void
    {
        if (! $actor->user || ! ($this->authz->allows($actor->user, 'payroll.rules') || $this->authz->allows($actor->user, 'payroll.approve'))) {
            throw new AccessDenied;
        }
    }

    private function require(Actor $actor, string $permission): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission)) {
            throw new AccessDenied;
        }
    }
}
