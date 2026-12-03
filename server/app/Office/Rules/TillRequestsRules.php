<?php

namespace App\Office\Rules;

use App\Domain\Pos\TillApprovals;
use App\Models\Branch;
use App\Models\TillApproval;
use App\Security\Authorizer;
use App\Support\Erp;

/** Who may open and use TillRequests's screens, and which records they see (moved from the classic class, part 3). */
class TillRequestsRules
{
    /** @return list<string> */
    private static function permissions(): array
    {
        return array_values(array_unique(array_map(fn ($k) => $k[1], TillApproval::KINDS)));
    }

    /** @return list<string> branches where this person approves something at the tills */
    private static function branches(): array
    {
        $u = Erp::user();
        $authz = app(Authorizer::class);

        return Branch::all()->filter(fn (Branch $b) => collect(self::permissions())->contains(fn ($p) => $authz->allows($u, $p, $b)))->modelKeys();
    }

    public static function canAccess(): bool
    {
        $u = Erp::user();

        return $u !== null && collect(self::permissions())->contains(fn ($p) => app(Authorizer::class)->allowsAnywhere($u, $p));
    }

    public static function getNavigationBadge(): ?string
    {
        $u = Erp::user();
        if (! $u) {
            return null;
        }
        $svc = app(TillApprovals::class);
        $n = TillApproval::whereIn('branch_id', self::branches())->where('status', 'pending')->where('expires_at', '>', now())->get()->filter(fn ($r) => $svc->mayDecide($u, $r))->count();

        return $n ? (string) $n : null;
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
