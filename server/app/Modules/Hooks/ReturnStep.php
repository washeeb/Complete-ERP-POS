<?php

namespace App\Modules\Hooks;

use App\Domain\Support\Actor;
use App\Models\Sale;

/** A module's part in a till return (Module::returnSteps()), inside the return's transaction after its lines are saved. */
interface ReturnStep
{
    public function settleReturn(Actor $actor, Sale $return): void;
}
