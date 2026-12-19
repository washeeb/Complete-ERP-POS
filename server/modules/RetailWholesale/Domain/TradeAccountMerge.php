<?php

namespace Modules\RetailWholesale\Domain;

use App\Modules\Hooks\MergeStep;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradePortalContact;

/** Merging customers: the trade account moves only when the kept customer has none, otherwise the kept one's terms stand; trade portal people always move. */
final class TradeAccountMerge implements MergeStep
{
    public function moves(Model $copy, Model $keep, string $k, string $c): array
    {
        $out = [];
        if (TradeAccount::where('customer_id', $copy->getKey())->exists()) {
            $out[] = TradeAccount::where('customer_id', $keep->getKey())->exists() ? "{$k}'s trade terms are kept; {$c}'s are no longer used." : "The trade account moves to {$k}.";
        }
        if (TradePortalContact::where('customer_id', $copy->getKey())->whereNull('archived_at')->exists()) {
            $out[] = "The people who sign in to the trade portal for {$c} sign in for {$k}.";
        }

        return $out;
    }

    public function apply(Model $copy, Model $keep, Closure $move): void
    {
        if (! TradeAccount::where('customer_id', $keep->getKey())->exists()) {
            $move(TradeAccount::class, 'customer_id');
        }
        $move(TradePortalContact::class, 'customer_id');
    }
}
