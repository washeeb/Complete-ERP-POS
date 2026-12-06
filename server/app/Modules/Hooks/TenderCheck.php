<?php

namespace App\Modules\Hooks;

use App\Models\Branch;
use App\Models\Customer;
use Illuminate\Support\Carbon;

/**
 * Checks a module's own tender before the sale is saved (Module::tenderChecks()), for example NHIS paying for medicines:
 * the patient's card and the medicines' NHIS prices. It may fill in the payment (the card number as its reference).
 * Online it refuses by throwing a DomainException; offline it adds a review flag ([type, summary]) instead.
 */
interface TenderCheck
{
    /**
     * @param  array<string, array<string, mixed>>  $results  each line's figures from the promotion engine, by line key
     * @param  list<array<string, mixed>>  $payments  the sale's payments, changed in place
     */
    public function check(Branch $branch, ?Customer $customer, array $lines, array $results, array &$payments, Carbon $at, bool $offline, array &$flags): void;
}
