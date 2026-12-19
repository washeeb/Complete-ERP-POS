<?php

namespace Modules\RetailWholesale\Domain;

use App\Models\Customer;
use App\Models\Tenant;
use App\Modules\Hooks\StatementPart;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/** Under a trade customer's statement: how close they are to their next rebate step in the running period. */
final class RebateNotes implements StatementPart
{
    public function __construct(private readonly RebateService $rebates) {}

    public function notes(Customer $customer, CarbonInterface $to): array
    {
        $currency = Tenant::withoutGlobalScopes()->findOrFail($customer->tenant_id)->currency_code;
        $out = [];
        foreach ($this->rebates->progress($customer, CarbonImmutable::parse($to->toDateString())) as $p) {
            $by = CarbonImmutable::parse($p['period_end'])->format('j M Y');
            if ($p['next']) {
                $out[] = "{$p['scheme']}: buy ".Money::display($p['next']['short'], $currency)." more by {$by} to get ".TradeTerms::percent($p['next']['bp']).' back.';
            } elseif ($p['bp'] > 0) {
                $out[] = "{$p['scheme']}: you have reached ".TradeTerms::percent($p['bp'])." back on what you buy until {$by}.";
            }
        }

        return $out;
    }
}
