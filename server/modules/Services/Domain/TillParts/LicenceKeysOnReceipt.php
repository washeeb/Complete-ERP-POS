<?php

namespace Modules\Services\Domain\TillParts;

use App\Models\Sale;
use App\Modules\Hooks\ReceiptPart;
use Modules\Services\Domain\LicenceKeyService;

/** The licence keys a sale handed out, printed on the receipt under their line. */
final class LicenceKeysOnReceipt implements ReceiptPart
{
    public function for(Sale $sale): mixed
    {
        return LicenceKeyService::forSale($sale->id);
    }
}
