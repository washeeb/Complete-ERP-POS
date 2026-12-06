<?php

namespace Modules\Pharmacy\Domain\TillParts;

use App\Models\User;
use App\Modules\Hooks\TillCustomerFields;
use App\Security\Authorizer;
use Illuminate\Support\Facades\DB;
use Modules\Pharmacy\Models\PatientProfile;

/** Allergies and NHIS numbers are health data: only pharmacy staff's tills receive them with the customer list. */
final class PatientFields implements TillCustomerFields
{
    public function for(User $user, string $tenantId): ?array
    {
        $authz = app(Authorizer::class);
        if (! $authz->allowsAnywhere($user, 'pharmacy.patients') && ! $authz->allowsAnywhere($user, 'pharmacy.dispense')) {
            return null;
        }
        $patients = PatientProfile::get(['customer_id', 'allergies', 'nhis_no', 'nhis_expires_on'])->keyBy('customer_id');

        return [
            'version' => 'health:'.json_encode(DB::table('patient_profiles')->where('tenant_id', $tenantId)->selectRaw('count(*) as c, max(updated_at) as u')->first()),
            'fields' => function (string $customerId) use ($patients): array {
                $p = $patients->get($customerId);

                return ['allergies' => $p?->allergies ?? [], 'nhis_no' => $p?->nhis_no, 'nhis_expires_on' => $p?->nhis_expires_on?->toDateString()];
            },
        ];
    }
}
