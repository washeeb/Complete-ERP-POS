<?php

namespace App\Support;

use App\Domain\Support\Actor;
use App\Models\User;
use App\Security\Authorizer;
use Illuminate\Database\Eloquent\Model;

/** Who is signed in and what they may do, for any screen (the new back office, the classic one until it goes). */
class Erp
{
    public static function user(): ?User
    {
        $user = auth()->guard('web')->user(); // the back office's sign-in (as the classic panel's guard)

        return $user instanceof User ? $user : null;
    }

    public static function actor(): Actor
    {
        return Actor::user(self::user(), 'web');
    }

    /** With a target: allowed on it. Without: allowed company-wide. */
    public static function can(string $permission, ?Model $target = null): bool
    {
        $user = self::user();

        return $user !== null && app(Authorizer::class)->allows($user, $permission, $target);
    }

    /** For an industry's record (its price lists, product prices…); null = company-level, needs a company-wide grant. */
    public static function canForIndustry(string $permission, ?string $industryId): bool
    {
        $user = self::user();

        return $user !== null && app(Authorizer::class)->allowsForIndustry($user, $permission, $industryId);
    }

    /** For showing a menu item; every write re-checks the exact scope in the domain service. */
    public static function canAnywhere(string $permission): bool
    {
        $user = self::user();

        return $user !== null && app(Authorizer::class)->allowsAnywhere($user, $permission);
    }

    /**
     * Branches this person may see for $permission, narrowed to the industry chosen in the switcher.
     *
     * @return list<string>|null null = all branches
     */
    /**
     * Whether the person's grant for this covers the whole company: a question of rights, so the industry and branch
     * chosen at the top do not change it (pages and actions stay available; what they show still follows the choice).
     */
    public static function companyWide(string $permission): bool
    {
        $user = self::user();

        return $user !== null && app(Authorizer::class)->branchIds($user, $permission) === null;
    }

    public static function branchIds(string $permission): ?array
    {
        $user = self::user();
        if (! $user) {
            return [];
        }
        $ids = app(Authorizer::class)->branchIds($user, $permission);
        // The industry and the branch chosen at the top narrow it further (never widen it).
        foreach ([IndustryContext::branchIds(), BranchContext::branchIds()] as $chosen) {
            if ($chosen !== null) {
                $ids = $ids === null ? $chosen : array_values(array_intersect($ids, $chosen));
            }
        }

        return $ids;
    }
}
