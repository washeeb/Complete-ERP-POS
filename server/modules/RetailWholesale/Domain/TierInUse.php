<?php

namespace Modules\RetailWholesale\Domain;

use App\Modules\Hooks\ArchiveGuard;
use App\Support\Words;
use Illuminate\Database\Eloquent\Model;
use Modules\RetailWholesale\Models\TradeAccount;

/** A tier customers are still on is not archived: their prices would change without anyone saying so. */
final class TierInUse implements ArchiveGuard
{
    public function why(Model $record): array
    {
        $n = TradeAccount::where('tier_id', $record->getKey())->whereNull('archived_at')->count();

        return $n ? [Words::count($n, 'customer').' '.Words::verb($n, 'is', 'are').' on it. Give them another tier first.'] : [];
    }
}
