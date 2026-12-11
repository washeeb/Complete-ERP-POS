<?php

namespace Modules\Pharmacy\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Modules\Hooks\DayCloseCheck;
use App\Support\Words;
use Modules\Pharmacy\Domain\PharmacyRules;

/** Day close: medicine sales still to be signed off by a pharmacist. */
final class SignoffCheck implements DayCloseCheck
{
    public function check(Branch $branch, string $from, string $to): ?array
    {
        if (! app(ModuleService::class)->isEnabled($branch, 'pharmacy')) {
            return null;
        }
        $unsigned = PharmacyRules::unapproved($branch->tenant_id, [$branch->id], $from, $to)->whereNull('so.id')->distinct()->count('s.id');

        return ['signoffs', 'Medicine sales signed off', $unsigned ? 'warn' : 'ok', $unsigned ? Words::count($unsigned, 'sale').' to sign off (Industries → Pharmacy → Sales to sign off).' : 'Nothing to sign off.'];
    }
}
