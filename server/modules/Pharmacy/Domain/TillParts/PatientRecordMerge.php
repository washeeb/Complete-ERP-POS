<?php

namespace Modules\Pharmacy\Domain\TillParts;

use App\Modules\Hooks\MergeStep;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Modules\Pharmacy\Models\PatientProfile;

/** Merging customers: the patient record moves only when the kept customer has none; otherwise it stays with the copy. */
final class PatientRecordMerge implements MergeStep
{
    public function moves(Model $copy, Model $keep, string $k, string $c): array
    {
        if (! PatientProfile::where('customer_id', $copy->getKey())->exists()) {
            return [];
        }

        return [PatientProfile::where('customer_id', $keep->getKey())->exists()
            ? "{$k}'s patient record is kept; {$c}'s stays with the archived copy (open it from {$k}'s page)." : "The patient record moves to {$k}."];
    }

    public function apply(Model $copy, Model $keep, Closure $move): void
    {
        if (! PatientProfile::where('customer_id', $keep->getKey())->exists()) {
            $move(PatientProfile::class, 'customer_id');
        }
    }
}
