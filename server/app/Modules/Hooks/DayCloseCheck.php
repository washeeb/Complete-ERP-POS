<?php

namespace App\Modules\Hooks;

use App\Models\Branch;

/** A check on the branch's day-close list (Module::dayCloseChecks()), for example medicine sales still to sign off. */
interface DayCloseCheck
{
    /** @return array{0: string, 1: string, 2: string, 3: string}|null [key, label, ok|warn|stop, what to do]; null when it does not apply here */
    public function check(Branch $branch, string $from, string $to): ?array;
}
