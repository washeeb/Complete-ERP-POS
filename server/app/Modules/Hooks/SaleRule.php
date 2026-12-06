<?php

namespace App\Modules\Hooks;

use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Sale;
use App\Models\User;

/**
 * A module's rule for a till sale checked after the payments and credit are (Module::saleRules()), for example
 * Pharmacy's prescription-only medicines: the patient, the prescription and a pharmacist's approval. Coming last means a
 * pharmacist's approval is only used up by a sale that is otherwise sound. check() refuses by throwing a
 * DomainException; offline it adds a review flag ([type, summary]) instead. lines() runs once the sale row is saved and
 * before its lines are (posted sale lines cannot be changed afterwards), and gives columns for some lines, keyed by line
 * number; settle() runs after the lines are saved. Both run in the sale's transaction. $lines are as SaleStep describes them.
 */
interface SaleRule
{
    /** @return array<string, mixed> this rule's findings, handed back to settle() */
    public function check(Device $device, User $user, array $p, array $lines, ?Customer $customer, Branch $branch, bool $offline, array &$flags): array;

    /** @return array<int, array<string, mixed>> extra sale_lines columns by line number, e.g. [2 => ['prescription_id' => …]] */
    public function lines(Actor $actor, Sale $sale, array $found, array $lines, array &$flags): array;

    public function settle(Actor $actor, Sale $sale, array $found, array $p, array $lines, bool $offline, array &$flags): void;
}
