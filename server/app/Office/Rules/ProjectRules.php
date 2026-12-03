<?php

namespace App\Office\Rules;

use App\Domain\Projects\Projects;
use App\Models\Project;
use App\Support\Ui\FinanceUi;
use App\Support\Ui\IndustryScope;
use App\Support\Ui\ProjectUi;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Who may open and use ProjectResource's screens, and which records they see (moved from the classic class, part 3). */
class ProjectRules
{
    public static function canViewAny(): bool
    {
        return ProjectUi::can('projects.view');
    }

    public static function canCreate(): bool
    {
        return ProjectUi::can('projects.manage');
    }

    public static function canEdit(Model $record): bool
    {
        return ProjectUi::can('projects.view'); // the page shows the project; changing it needs projects.manage (checked on save)
    }

    public static function canDelete(Model $record): bool
    {
        return false; // finished or cancelled, never deleted
    }

    public static function getEloquentQuery(): Builder
    {
        return IndustryScope::branches(ProjectUi::scope(Project::query()->with(['customer', 'manager'])));
    }

    public static function toDomain(array $data): array
    {
        foreach (['budget_cost' => 'budget_cost_minor', 'contract' => 'contract_minor', 'hourly_rate' => 'hourly_rate_minor'] as $in => $out) {
            if (array_key_exists($in, $data)) {
                $data[$out] = $data[$in] === null || $data[$in] === '' ? null : FinanceUi::toMinor($data[$in]);
                unset($data[$in]);
            }
        }
        if (array_key_exists('markup', $data)) {
            $data['materials_markup_bp'] = (int) round(((float) $data['markup']) * 100);
            unset($data['markup']);
        }

        return $data;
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
