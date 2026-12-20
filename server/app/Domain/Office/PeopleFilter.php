<?php

namespace App\Domain\Office;

use App\Models\Branch;
use App\Models\Department;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Builder;

/**
 * The same staff filters on every People list (owner 2026-12-20): branch, department and employment type, one or several
 * of each. The list's own rules decide whose records are seen; these only narrow them.
 */
final class PeopleFilter
{
    /** Department: people without one. */
    public const NONE = 'none';

    /** @return list<string> the values chosen for one filter (a single value or name[]=…), only plain text */
    public static function chosen(array $p, string $key): array
    {
        return array_values(array_unique(array_filter((array) ($p[$key] ?? []), fn ($v) => is_string($v) && $v !== '')));
    }

    /** @return list<string> only the ids among the values chosen */
    private static function ids(array $values): array
    {
        return array_values(array_filter($values, fn ($v) => preg_match('/^[0-9a-f]{8}(-[0-9a-f]{4}){3}-[0-9a-f]{12}$/i', $v)));
    }

    /** Narrow a query on employees. */
    public static function apply(Builder $q, array $p): Builder
    {
        if ($branches = self::chosen($p, 'branch')) {
            $q->whereIn('employees.branch_id', self::ids($branches));
        }
        if ($departments = self::chosen($p, 'department')) {
            $q->where(fn ($w) => $w->whereIn('employees.department_id', self::ids($departments))
                ->when(in_array(self::NONE, $departments, true), fn ($w) => $w->orWhereNull('employees.department_id')));
        }
        if ($types = self::chosen($p, 'type')) {
            $q->whereIn('employees.employment_type', $types);
        }

        return $q;
    }

    public static function any(array $p): bool
    {
        return self::chosen($p, 'branch') || self::chosen($p, 'department') || self::chosen($p, 'type');
    }

    /** What the filters offer: the branches this person sees (null = all), the departments and the kinds of employment. */
    public static function options(?array $branchIds = null): array
    {
        $choices = fn (array $map) => collect($map)->map(fn ($l, $k) => ['id' => (string) $k, 'label' => (string) $l])->values()->all();
        $branches = Branch::choices(null, 'both');

        return ['branches' => $choices($branchIds === null ? $branches : array_intersect_key($branches, array_flip($branchIds))),
            'departments' => $choices(Department::whereNull('archived_at')->orderBy('name')->pluck('name', 'id')->all() + [self::NONE => 'No department']),
            'types' => $choices(Employee::TYPES)];
    }

    /** "Branch: Head office", "Department: Sales" … for the top of an export or a printout. */
    public static function describe(array $p): array
    {
        $out = [];
        if ($b = self::ids(self::chosen($p, 'branch'))) {
            $out[] = 'Branch: '.Branch::whereIn('id', $b)->orderBy('code')->pluck('name')->implode(', ');
        }
        if ($d = self::chosen($p, 'department')) {
            $names = Department::whereIn('id', self::ids($d))->orderBy('name')->pluck('name')->all();
            $out[] = 'Department: '.implode(', ', array_merge($names, in_array(self::NONE, $d, true) ? ['No department'] : []));
        }
        if ($t = self::chosen($p, 'type')) {
            $out[] = 'Employment type: '.implode(', ', array_map(fn ($x) => Employee::TYPES[$x] ?? $x, $t));
        }

        return $out;
    }
}
