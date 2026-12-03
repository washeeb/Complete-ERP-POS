<?php

namespace App\Office\Rules;

use App\Models\TimeEntry;
use App\Support\Erp;
use App\Support\Ui\ProjectUi;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use TimeApprovals's screens, and which records they see (moved from the classic class, part 3). */
class TimeApprovalsRules
{
    public static function canAccess(): bool
    {
        return ProjectUi::can('projects.approve');
    }

    public static function getNavigationBadge(): ?string
    {
        if (! self::canAccess()) {
            return null;
        }
        $n = self::waiting()->distinct('user_id')->count('user_id');

        return $n ? (string) $n : null;
    }

    /** Sent time on projects of the branches the person approves for, not their own. */
    public static function waiting(): Builder
    {
        $b = Erp::branchIds('projects.approve');

        return TimeEntry::query()->where('status', 'submitted')->where('user_id', '<>', Erp::user()?->id)
            ->when($b !== null, fn ($q) => $q->whereHas('project', fn ($p) => $p->whereIn('branch_id', $b)));
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
