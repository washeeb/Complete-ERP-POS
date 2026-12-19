<?php

namespace App\Modules\Hooks;

use App\Models\Customer;
use Carbon\CarbonInterface;

/** Lines a module adds under a customer's statement and its message (Module::statementParts()), such as rebate progress. */
interface StatementPart
{
    /** @return list<string> short sentences for this customer at the statement's last day; empty when nothing applies */
    public function notes(Customer $customer, CarbonInterface $to): array;
}
