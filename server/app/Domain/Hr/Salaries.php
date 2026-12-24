<?php

namespace App\Domain\Hr;

use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Employee;
use App\Models\EmployeeSalary;
use App\Models\PayrollRun;
use App\Security\Authorizer;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Basic salaries by the month they start (owner 2026-12-24). Payroll is monthly, so a salary holds for whole months; a
 * month whose payroll is approved keeps the salary it was paid with.
 */
final class Salaries
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /**
     * The basic salary of each of these people in the month of this day.
     *
     * @return Collection<string, int> by employee; someone with none yet is left out
     */
    public static function on(iterable $employeeIds, Carbon|string $day): Collection
    {
        return EmployeeSalary::whereIn('employee_id', collect($employeeIds)->all())->where('starts_on', '<=', Carbon::parse($day)->endOfMonth()->toDateString())
            ->selectRaw('DISTINCT ON (employee_id) employee_id, amount_minor')->orderBy('employee_id')->orderByDesc('starts_on')->pluck('amount_minor', 'employee_id')->map(fn ($n) => (int) $n);
    }

    public static function of(Employee $e, Carbon|string $day): int
    {
        return self::on([$e->id], $day)->get($e->id, 0);
    }

    /** The first month a change can start: this one or later, after the last approved payroll and not before they joined. */
    public static function openMonth(?Employee $e = null): Carbon
    {
        $last = PayrollRun::where('status', '!=', 'draft')->orderByDesc('period_start')->value('period_start');

        return collect([now()->startOfMonth(), $last ? Carbon::parse($last)->addMonthNoOverflow()->startOfMonth() : null, $e?->hire_date?->copy()->startOfMonth()])->filter()->max();
    }

    /** Their basic salary from the month of $from (empty = the first open month) until the next change. */
    public function set(Actor $actor, Employee $e, int $amount, ?string $from = null, ?string $reason = null): EmployeeSalary
    {
        $this->require($actor);
        if ($amount < 0) {
            throw new DomainException('Amounts cannot be negative.');
        }

        return $this->recorder->transaction(function () use ($actor, $e, $amount, $from, $reason) {
            Employee::lockForUpdate()->findOrFail($e->id);
            $first = ! EmployeeSalary::where('employee_id', $e->id)->exists();
            // The first salary holds from the day they joined, also when they are entered late.
            $month = $first ? $e->hire_date->copy()->startOfMonth() : ($from ? Carbon::parse($from)->startOfMonth() : self::openMonth($e));
            if (! $first) {
                if ($month->lt($e->hire_date->copy()->startOfMonth())) {
                    throw new DomainException("{$e->name} joined in {$e->hire_date->format('F Y')}, so a salary cannot start before that.");
                }
                $this->open($month);
            }
            $row = EmployeeSalary::where('employee_id', $e->id)->whereDate('starts_on', $month)->first();
            if (! $row && ! $first && self::of($e, $month) === $amount) {
                throw new DomainException("That is already {$e->name}'s salary in {$month->format('F Y')}.");
            }
            $new = ! $row;
            $row ??= (new EmployeeSalary)->forceFill(['tenant_id' => $actor->tenantId, 'employee_id' => $e->id, 'starts_on' => $month->toDateString()]);
            $row->forceFill(['amount_minor' => $amount, 'reason' => mb_substr(trim((string) $reason), 0, 255) ?: null, 'created_by' => $actor->user?->id, 'created_by_name' => $actor->name]);

            return $this->recorder->save($actor, $row, $new ? 'employee.salary_set' : 'employee.salary_changed', "{$e->name}: from {$month->format('F Y')}", $e->branch_id);
        });
    }

    /** Take back a change that no approved payroll used. The first salary can be changed, not removed. */
    public function remove(Actor $actor, EmployeeSalary $row): void
    {
        $this->require($actor);
        $this->recorder->transaction(function () use ($actor, $row) {
            $e = Employee::lockForUpdate()->findOrFail($row->employee_id);
            if (! EmployeeSalary::where('employee_id', $e->id)->where('starts_on', '<', $row->starts_on)->exists()) {
                throw new DomainException('This is their first salary. Change it instead.');
            }
            $this->open($row->starts_on);
            $this->recorder->audit->record($actor, 'employee.salary_removed', $row, ['amount_minor' => [$row->amount_minor, null]], "{$e->name}: from {$row->starts_on->format('F Y')}", $e->branch_id);
            $this->recorder->outbox->publish($actor, $row, 'employee.salary_removed');
            $row->delete();
        });
    }

    /** They turn out to have joined earlier: the first salary holds from then. */
    public function joinedEarlier(Actor $actor, Employee $e): void
    {
        $first = EmployeeSalary::where('employee_id', $e->id)->orderBy('starts_on')->first();
        if ($first && $first->starts_on->gt($start = $e->hire_date->copy()->startOfMonth())) {
            $this->recorder->save($actor, $first->forceFill(['starts_on' => $start->toDateString()]), 'employee.salary_changed', "{$e->name}: from {$start->format('F Y')}", $e->branch_id);
        }
    }

    /** A draft payroll was worked out with a salary that has changed since. */
    public static function changedSince(PayrollRun $run): bool
    {
        $slips = $run->payslips()->get(['employee_id', 'lines']);
        $now = self::on($slips->pluck('employee_id'), $run->period_end);

        return $slips->contains(fn ($p) => (int) (collect($p->lines)->firstWhere('code', 'BASIC')['amount_minor'] ?? 0) !== ($now[$p->employee_id] ?? 0));
    }

    /** No payroll from this month on is approved; the drafts are held so none is approved meanwhile. */
    private function open(Carbon $month): void
    {
        $run = PayrollRun::where('period_end', '>=', $month->toDateString())->orderByDesc('period_start')->lockForUpdate()->get()->firstWhere('status', '!=', 'draft');
        if ($run) {
            throw new DomainException("The payroll of {$run->period_start->format('F Y')} is already {$run->status}. A change can start from ".self::openMonth()->format('F Y').'.');
        }
    }

    private function require(Actor $actor): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'hr.manage')) {
            throw new AccessDenied;
        }
    }
}
