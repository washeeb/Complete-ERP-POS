<?php

namespace App\Modules\Hooks;

use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Support\Carbon;

/**
 * A module's look at each cart line of a till sale, before the line is priced (Module::saleLines()), for example
 * Fashion's alteration charge or a session paid from a Services pass. SaleService calls it for every line; a part
 * that has nothing to say about the line returns []. Refuse a line by throwing a DomainException (online), or add a
 * review flag ([type, summary]) offline.
 */
interface SaleLinePart
{
    /**
     * What this module says about the line, all optional:
     * - price: the line's own unit price (minor units), outside price lists and promotions, like a markdown sticker;
     * - key: how the promotion engine knows a line with its own price (for example "alteration:<id>");
     * - columns: the sale_lines columns this part fills (for example alteration_id), saved with the line;
     * - note: what the line's note becomes (for example a test result that never prints, only "done").
     *
     * @return array{price?: int, key?: string, columns?: array<string, mixed>, note?: ?string}
     */
    public function line(array $l, ?Customer $customer, Product $product, int $qtyMilli, Branch $branch, Carbon $at, bool $offline, array &$flags): array;
}
