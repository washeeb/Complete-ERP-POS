<?php

namespace Modules\Pharmacy\Domain\TillParts;

use App\Domain\Modules\ModuleService;
use App\Domain\Support\Actor;
use App\Models\Customer;
use App\Modules\Hooks\CustomerPart;
use App\Support\Erp;
use Illuminate\Validation\Rule;
use Modules\Pharmacy\Domain\PharmacyService;
use Modules\Pharmacy\Models\PatientProfile;

/** The customer page's patient record (date of birth, allergies, conditions, NHIS card), for pharmacy staff where Pharmacy runs. */
final class PatientRecordPart implements CustomerPart
{
    private static function allowed(): bool
    {
        return Erp::canAnywhere('pharmacy.patients') && ModuleService::enabledAnywhere('pharmacy');
    }

    public function show(Customer $customer): ?array
    {
        $patient = self::allowed() ? PatientProfile::find($customer->id) : null;

        return $patient ? array_filter([
            'Date of birth' => $patient->date_of_birth?->format('j M Y'), 'Sex' => $patient->sex ? ucfirst($patient->sex) : null,
            'Allergies' => $patient->allergies ? implode(', ', (array) $patient->allergies) : null, 'Conditions / notes' => $patient->conditions,
            'NHIS no.' => $patient->nhis_no, 'NHIS card expires' => $patient->nhis_expires_on?->format('j M Y'),
        ]) : null;
    }

    public function form(Customer $customer): ?array
    {
        if (! self::allowed()) {
            return null;
        }
        $patient = PatientProfile::find($customer->id);

        return [
            'date_of_birth' => $patient?->date_of_birth?->toDateString() ?? '', 'sex' => $patient?->sex ?? '', 'allergies' => array_values((array) ($patient?->allergies ?? [])),
            'conditions' => $patient?->conditions ?? '', 'nhis_no' => $patient?->nhis_no ?? '', 'nhis_expires_on' => $patient?->nhis_expires_on?->toDateString() ?? '',
        ];
    }

    public function rules(): array
    {
        return ['date_of_birth' => ['nullable', 'date', 'before_or_equal:today'], 'sex' => ['nullable', Rule::in(['female', 'male'])],
            'allergies' => ['nullable', 'array'], 'allergies.*' => ['string', 'max:80'], 'conditions' => ['nullable', 'string', 'max:2000'],
            'nhis_no' => ['nullable', 'string', 'max:30'], 'nhis_expires_on' => ['nullable', 'date']];
    }

    public function save(Actor $actor, Customer $customer, array $data): void
    {
        $blank = fn ($k) => ($data[$k] ?? '') === '' ? null : $data[$k];
        app(PharmacyService::class)->savePatient($actor, $customer, ['date_of_birth' => $blank('date_of_birth'), 'sex' => $blank('sex'),
            'allergies' => array_values($data['allergies'] ?? []), 'conditions' => $blank('conditions'), 'nhis_no' => $blank('nhis_no'),
            'nhis_expires_on' => $blank('nhis_expires_on')]);
    }
}
