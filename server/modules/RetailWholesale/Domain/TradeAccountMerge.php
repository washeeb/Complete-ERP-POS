<?php

namespace Modules\RetailWholesale\Domain;

use App\Modules\Hooks\MergeStep;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\RetailWholesale\Models\TradeAccount;

/** Merging customers: the trade account moves only when the kept customer has none; otherwise the kept one's terms stand. */
final class TradeAccountMerge implements MergeStep
{
    public function moves(Model $copy, Model $keep, string $k, string $c): array
    {
        if (! TradeAccount::where('customer_id', $copy->getKey())->exists()) {
            return [];
        }

        return [TradeAccount::where('customer_id', $keep->getKey())->exists() ? "{$k}'s trade terms are kept; {$c}'s are no longer used." : "The trade account moves to {$k}."];
    }

    public function apply(Model $copy, Model $keep, Closure $move): void
    {
        if (! TradeAccount::where('customer_id', $keep->getKey())->exists()) {
            $move(TradeAccount::class, 'customer_id');
        }
    }
}
