<?php

namespace App\Office\Rules;

use App\Models\Project;
use App\Support\Erp;
use App\Support\Ui\ProjectUi;

/** Who may open and use MyTime's screens, and which records they see (moved from the classic class, part 3). */
class MyTimeRules
{
    public static function canAccess(): bool
    {
        return ProjectUi::can('projects.time');
    }

    /** @return array<string, string> open projects the person may log time on */
    public static function projects(): array
    {
        $b = Erp::branchIds('projects.time'); // people who log time need not see the projects pages

        return Project::query()->whereIn('status', ['planned', 'active', 'on_hold'])->when($b !== null, fn ($q) => $q->whereIn('branch_id', $b))
            ->orderBy('number')->get()->mapWithKeys(fn ($p) => [$p->id => "{$p->number} {$p->name}"])->all();
    }

    protected static bool $shouldRegisterNavigation = true;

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
