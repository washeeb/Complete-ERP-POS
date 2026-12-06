<?php

namespace App\Modules\Hooks;

use App\Domain\Support\Actor;
use App\Models\Sale;

/**
 * What a module does when a sale is paid by one of its tenders (Module::tenderUses()), for example spending a
 * Restaurant booking deposit. Called inside the sale's transaction, after its payments are saved. Online it refuses
 * by throwing a DomainException (the whole sale rolls back); offline it adds a review flag ([type, summary]) instead.
 */
interface TenderUse
{
    /** @param  array{method: string, amount_minor: int, reference: ?string}  $pay  one payment of the sale */
    public function spend(Actor $actor, Sale $sale, array $pay, bool $offline, array &$flags): void;
}
