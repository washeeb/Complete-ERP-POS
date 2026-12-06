<?php

namespace App\Modules\Hooks;

use App\Models\Sale;

/** Something printed on a till receipt (Module::receipt()), for example the licence keys a sale handed out. */
interface ReceiptPart
{
    public function for(Sale $sale): mixed;
}
