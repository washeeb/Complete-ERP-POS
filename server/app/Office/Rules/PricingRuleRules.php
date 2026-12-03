<?php

namespace App\Office\Rules;

use App\Models\Category;
use App\Models\PricingRule;
use App\Models\Product;
use App\Support\IndustryContext;
use Illuminate\Database\Eloquent\Builder;

/** Who may open and use PricingRuleResource's screens, and which records they see (moved from the classic class, part 3). */
class PricingRuleRules extends SimpleCatalogRules
{
    protected static string $viewPermission = 'pricing.manage';

    protected static string $managePermission = 'pricing.manage';

    protected static bool $industryPricing = true;

    /** Follows the industry in view (owner 2026-11-09: every industry independent). */
    public static function getEloquentQuery(): Builder
    {
        // Rules of the industries in view: by their product, their category, or the list a whole-list rule sets.
        $ids = IndustryContext::visibleIds();

        return PricingRule::query()->when($ids !== null, fn ($q) => $q->where(fn ($w) => $w
            ->whereHas('product', fn ($p) => $p->whereIn('industry_id', $ids))
            ->orWhereHas('category', fn ($c) => $c->withoutGlobalScope('industry')->whereIn('industry_id', $ids))
            ->orWhere(fn ($x) => $x->where('scope', 'company')->whereHas('priceList', fn ($l) => $l->whereIn('industry_id', $ids)))));
    }
}
