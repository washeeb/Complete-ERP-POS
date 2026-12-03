<?php

namespace App\Office\Rules;

use App\Models\Employee;
use App\Support\Erp;

/** Who may open and use MyHr's screens, and which records they see (moved from the classic class, part 3). */
class MyHrRules
{
    public static function canAccess(): bool
    {
        $user = Erp::user();

        return $user && Erp::canAnywhere('leave.request') && Employee::where('user_id', $user->id)->exists() && config('erp.node.role') !== 'branch';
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
