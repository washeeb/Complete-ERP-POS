<?php

namespace App\Modules\Hooks;

use App\Domain\Support\Actor;

/** Sample records a module adds with `erp:demo-records` (Module::demoParts()), never on a live system. */
interface DemoPart
{
    /** @return array<string, \Closure(): string> step label => adds its records and says what it did */
    public function steps(Actor $actor): array;
}
