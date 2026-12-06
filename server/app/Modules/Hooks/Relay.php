<?php

namespace App\Modules\Hooks;

/**
 * A delivery erp:relay runs about once a second (Module::relays()), for example new prices to electronic shelf labels.
 * A failure is logged and retried on the next run; it never stops the other deliveries.
 */
interface Relay
{
    /** @return int how many items it delivered (0 lets the relay rest a moment) */
    public function run(): int;
}
