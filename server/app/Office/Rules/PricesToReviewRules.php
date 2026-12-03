<?php

namespace App\Office\Rules;

use App\Models\PriceSuggestion;
use App\Security\Authorizer;
use App\Support\Erp;

/** Who may open and use PricesToReview's screens, and which records they see (moved from the classic class, part 3). */
class PricesToReviewRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('pricing.manage');
    }

    /** Suggestions for products of the industries this person prices (all for company-wide ones). */
    private static function mine()
    {
        $ids = ($u = Erp::user()) ? app(Authorizer::class)->industryIds($u, 'pricing.manage') : [];

        return PriceSuggestion::query()->where('status', 'pending')->when($ids !== null, fn ($q) => $q->whereHas('product', fn ($p) => $p->whereIn('industry_id', $ids)));
    }

    public static function getNavigationBadge(): ?string
    {
        $n = self::mine()->count();

        return $n ? (string) $n : null;
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }
}
