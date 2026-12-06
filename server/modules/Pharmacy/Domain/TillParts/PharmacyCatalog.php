<?php

namespace Modules\Pharmacy\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Models\Branch;
use App\Models\Device;
use App\Modules\Hooks\TillCatalogPart;
use App\Support\Settings;
use Modules\Pharmacy\Domain\PharmacyRules;
use Modules\Pharmacy\Models\DrugInteraction;

/**
 * Prescription-only medicines need a pharmacist; the interaction table drives the till's warnings (null when Pharmacy is
 * off at the till's branch).
 */
final class PharmacyCatalog implements TillCatalogPart
{
    public function for(Device $device): mixed
    {
        $branch = Branch::find($device->branch_id);

        return app(ModuleService::class)->isEnabled($device->branch_id, 'pharmacy') ? [
            'interactions' => DrugInteraction::orderBy('ingredient_a')->get(['ingredient_a', 'ingredient_b', 'severity', 'note'])->toArray(),
            'rules' => app(PharmacyRules::class)->forBranch($branch), // how strictly POM and controlled medicines are sold here
            'nhis' => (bool) app(Settings::class)->forBranch('pharmacy.nhis_at_till', $branch, $device->tenant_id), // the "NHIS pays" tender
        ] : null;
    }
}
