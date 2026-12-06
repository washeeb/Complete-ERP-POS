<?php

namespace Modules\Restaurant\Domain\TillParts;

use App\Models\Sale;
use App\Modules\Hooks\ReceiptPart;
use Modules\Restaurant\Models\DiningOrder;

/** The bill's order number, printed on the receipt so the customer can collect their food. */
final class OrderNumberOnReceipt implements ReceiptPart
{
    public function for(Sale $sale): mixed
    {
        return $sale->dining_order_id ? DiningOrder::whereKey($sale->dining_order_id)->value('number') : null;
    }
}
