<?php

namespace App\Office\Rules;

use App\Models\Employee;
use App\Support\Erp;
use App\Support\Ui\FinanceUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use EmployeeResource's screens, and which records they see (moved from the classic class, part 3). */
class EmployeeRules
{
    public static function canViewAny(): bool
    {
        return (Erp::canAnywhere('hr.view') || Erp::canAnywhere('hr.manage')) && config('erp.node.role') !== 'branch';
    }

    public static function canCreate(): bool
    {
        return Erp::canAnywhere('hr.manage') && config('erp.node.role') !== 'branch';
    }

    public static function canEdit(Model $record): bool
    {
        return Erp::canAnywhere('hr.manage');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = Erp::canAnywhere('hr.manage') ? null : Erp::branchIds('hr.view');

        return Employee::query()->with('branch', 'department')->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids));
    }

    public static function toDomain(array $d): array
    {
        $out = collect($d)->except(['basic_salary', 'transport_allowance', 'meal_allowance', 'welfare', 'overtime_rate', 'standard_day_hours', 'overtime_paid', 'tier3_pct', 'commission_pct'])->all();

        return $out + ['basic_salary_minor' => FinanceUi::toMinor($d['basic_salary'] ?? 0), 'transport_allowance_minor' => FinanceUi::toMinor($d['transport_allowance'] ?? 0),
            'meal_allowance_minor' => FinanceUi::toMinor($d['meal_allowance'] ?? 0), 'welfare_minor' => FinanceUi::toMinor($d['welfare'] ?? 0),
            'overtime_rate_bp' => (int) round((float) ($d['overtime_rate'] ?? 1.5) * 10000), 'standard_day_hours' => ((int) ($d['standard_day_hours'] ?? 0)) ?: null,
            'overtime_paid' => (bool) ($d['overtime_paid'] ?? true), 'tier3_bp' => (int) round((float) ($d['tier3_pct'] ?? 0) * 100),
            'overtime_junior' => (bool) ($d['overtime_junior'] ?? false), 'ssnit_exempt' => (bool) ($d['ssnit_exempt'] ?? false),
            'takes_appointments' => (bool) ($d['takes_appointments'] ?? false), 'commission_bp' => (int) round((float) ($d['commission_pct'] ?? 0) * 100)];
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function canAccess(): bool
    {
        return static::canViewAny();
    }

    /** The classic framework's default. */
    public static function canView(Model $record): bool
    {
        return true;
    }

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
