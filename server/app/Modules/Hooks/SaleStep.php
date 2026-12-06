<?php

namespace App\Modules\Hooks;

use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;

/**
 * A module's part in a till sale (Module::saleSteps()), for example Electronics' trade-ins. SaleService calls check()
 * before the payments are checked and settle() after the sale is recorded, both inside the sale's one transaction.
 * A step refuses the sale by throwing a DomainException; offline it adds a review flag ([type, summary]) instead.
 */
interface SaleStep
{
    /** @return array<string, mixed> this step's findings for this sale, handed back to tenders() and settle() */
    public function check(Device $device, User $user, array $p, Branch $branch, bool $offline, array &$flags): array;

    /**
     * Tenders this step accounts for, from its findings: method => amount (minor units). The sale's payments by such a
     * method must add up to exactly this (for example, the "trade_in" tender equals the value of the items handed in).
     *
     * @return array<string, int>
     */
    public function tenders(array $found): array;

    /** After the sale is recorded, in the same transaction. */
    public function settle(Actor $actor, Sale $sale, Warehouse $warehouse, array $found, array $p, bool $offline, array &$flags): void;
}
