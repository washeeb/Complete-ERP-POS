<?php

namespace App\Domain\Hr;

use App\Domain\Office\PeopleFilter;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * One month's payslips, narrowed, sorted and grouped the same way on the screen, in an export and on paper (owner
 * 2026-12-20). Branch, department and how the person is paid are as they were on the payslip; employment type too on
 * payrolls prepared after that day, and as it is on the employee now on older ones.
 */
final class PayslipList
{
    public const SORTS = ['name', 'number', 'department', 'branch', 'type', 'gross', 'ssnit', 'paye', 'net'];

    public const GROUPS = ['department' => 'Department', 'branch' => 'Branch', 'type' => 'Employment type', 'pay' => 'How they are paid'];

    public const WORKING = ['active' => 'Working here', 'terminated' => 'Left'];

    private Collection $all;

    public function __construct(public readonly PayrollRun $run)
    {
        $slips = $run->payslips()->get();
        $branches = Branch::whereIn('id', $slips->pluck('branch_id')->unique())->get()->keyBy('id');
        $people = Employee::whereIn('id', $slips->pluck('employee_id'))->get(['id', 'status', 'employment_type'])->keyBy('id');
        $this->all = $slips->map(function (Payslip $p) use ($branches, $people) {
            $e = $p->employee;
            $now = $people[$p->employee_id] ?? null;
            $type = (string) ($e['employment_type'] ?? $now?->employment_type ?? '');
            $branch = $branches[$p->branch_id] ?? null;
            $pay = (string) ($e['pay_method'] ?? '');

            return ['slip' => $p, 'name' => (string) ($e['name'] ?? '—'), 'number' => (string) ($e['number'] ?? ''), 'job_title' => (string) ($e['job_title'] ?? ''),
                'department' => (string) ($e['department'] ?? ''), 'branch_id' => (string) $p->branch_id, 'branch' => $branch ? "{$branch->code} · {$branch->name}" : '',
                'type_key' => $type, 'type' => Employee::TYPES[$type] ?? $type, 'status' => $now?->status ?? 'active', 'pay_key' => $pay, 'pay' => Employee::PAY_METHODS[$pay] ?? $pay,
                'gross' => (int) $p->gross_minor, 'ssnit' => (int) $p->ssnit_employee_minor, 'paye' => (int) $p->paye_minor, 'net' => (int) $p->net_minor];
        })->toBase();
    }

    /**
     * @param  array<string, mixed>  $p  q, branch, department (its name), type, status, pay, ids (the rows ticked), sort, dir, group
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(array $p): Collection
    {
        $rows = $this->all;
        foreach (['branch' => 'branch_id', 'department' => 'department', 'type' => 'type_key', 'status' => 'status', 'pay' => 'pay_key'] as $key => $field) {
            if ($chosen = PeopleFilter::chosen($p, $key)) {
                $rows = $rows->filter(fn ($r) => in_array($key === 'department' && $r[$field] === '' ? PeopleFilter::NONE : $r[$field], $chosen, true));
            }
        }
        if ($ids = PeopleFilter::chosen($p, 'ids')) {
            $rows = $rows->filter(fn ($r) => in_array($r['slip']->id, $ids, true));
        }
        if (($q = mb_strtolower(trim(PeopleFilter::chosen($p, 'q')[0] ?? ''))) !== '') {
            $rows = $rows->filter(fn ($r) => str_contains(mb_strtolower("{$r['name']} {$r['number']} {$r['job_title']}"), $q));
        }
        [$sort, $way, $group] = [self::sort($p), self::dir($p) === 'desc' ? -1 : 1, self::group($p)];
        $key = fn (array $r, string $f) => is_int($r[$f]) ? $r[$f] : mb_strtolower($r[$f]);

        // Groups are alphabetical, people without one last; inside a group people follow the chosen order.
        return $rows->sort(fn ($a, $b) => ($group ? [$a[$group] === '', $key($a, $group)] <=> [$b[$group] === '', $key($b, $group)] : 0)
            ?: (($key($a, $sort) <=> $key($b, $sort)) * $way) ?: ([$key($a, 'name'), $a['number']] <=> [$key($b, 'name'), $b['number']]))->values();
    }

    public static function sort(array $p): string
    {
        return in_array($p['sort'] ?? null, self::SORTS, true) ? $p['sort'] : 'name';
    }

    public static function dir(array $p): string
    {
        return ($p['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc';
    }

    public static function group(array $p): ?string
    {
        return is_string($p['group'] ?? null) && isset(self::GROUPS[$p['group']]) ? $p['group'] : null;
    }

    /** Whether the list is narrowed, so a bank list can say that it is not everybody. */
    public static function narrowed(array $p): bool
    {
        return collect(['q', 'branch', 'department', 'type', 'status', 'pay', 'ids'])->contains(fn ($k) => PeopleFilter::chosen($p, $k) !== []);
    }

    /** People and money of these rows. */
    public static function totals(Collection $rows): array
    {
        return ['people' => $rows->count(), 'gross' => (int) $rows->sum('gross'), 'ssnit' => (int) $rows->sum('ssnit'), 'paye' => (int) $rows->sum('paye'), 'net' => (int) $rows->sum('net')];
    }

    /** The totals of each group, in the order the rows are in. */
    public static function groups(Collection $rows, ?string $group): array
    {
        return $group === null ? [] : $rows->groupBy($group)->map(fn ($g, $name) => ['name' => (string) $name] + self::totals($g))->values()->all();
    }

    /** What the filters offer: only what this month's payslips hold. */
    public function options(): array
    {
        $of = fn (string $id, string $label) => $this->all->filter(fn ($r) => $r[$id] !== '')->unique($id)->sortBy($label)
            ->map(fn ($r) => ['id' => $r[$id], 'label' => $r[$label]])->values()->all();
        $list = fn (array $map) => collect($map)->map(fn ($l, $k) => ['id' => $k, 'label' => $l])->values()->all();
        $departments = $of('department', 'department');
        if ($departments && $this->all->contains(fn ($r) => $r['department'] === '')) {
            $departments[] = ['id' => PeopleFilter::NONE, 'label' => 'No department'];
        }

        return ['branches' => $of('branch_id', 'branch'), 'departments' => $departments, 'types' => $of('type_key', 'type'), 'pay' => $of('pay_key', 'pay'),
            'statuses' => $list(self::WORKING), 'groups' => $list(self::GROUPS)];
    }

    /** "Department: Sales" … for the top of an export or a pay sheet, and the audit row. */
    public function describe(array $p): array
    {
        $o = $this->options();
        $out = [];
        foreach (['branch' => ['Branch', 'branches'], 'department' => ['Department', 'departments'], 'type' => ['Employment type', 'types'], 'status' => ['Status', 'statuses'],
            'pay' => ['Paid by', 'pay']] as $key => [$label, $from]) {
            if ($chosen = PeopleFilter::chosen($p, $key)) {
                $out[] = "{$label}: ".implode(', ', array_map(fn ($v) => collect($o[$from])->firstWhere('id', $v)['label'] ?? $v, $chosen));
            }
        }
        if ($ids = PeopleFilter::chosen($p, 'ids')) {
            $out[] = count($ids) === 1 ? 'One person chosen' : count($ids).' people chosen';
        }
        if ($q = PeopleFilter::chosen($p, 'q')) {
            $out[] = "Search: {$q[0]}";
        }

        return $out;
    }

    /**
     * What each person earned and paid so far this year, up to this payroll (approved and paid months, and this one).
     *
     * @return array<string, array{gross: int, ssnit: int, paye: int, net: int}> by employee
     */
    public static function yearSoFar(PayrollRun $run, array $employeeIds): array
    {
        return DB::table('payslips')->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')->where('payroll_runs.tenant_id', $run->tenant_id)
            ->where('payroll_runs.year', $run->year)->where('payroll_runs.month', '<=', $run->month)
            ->where(fn ($q) => $q->whereIn('payroll_runs.status', ['approved', 'paid'])->orWhere('payroll_runs.id', $run->id))
            ->whereIn('payslips.employee_id', $employeeIds)->groupBy('payslips.employee_id')
            ->selectRaw('payslips.employee_id, SUM(payslips.gross_minor) AS gross, SUM(payslips.ssnit_employee_minor) AS ssnit, SUM(payslips.paye_minor) AS paye, SUM(payslips.net_minor) AS net')
            ->get()->mapWithKeys(fn ($r) => [$r->employee_id => ['gross' => (int) $r->gross, 'ssnit' => (int) $r->ssnit, 'paye' => (int) $r->paye, 'net' => (int) $r->net]])->all();
    }
}
