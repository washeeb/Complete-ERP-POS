<?php

namespace Modules\Pharmacy\Domain;

use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\PriceList;
use App\Modules\Hooks\TenderCheck;
use App\Support\Money;
use App\Support\Qty;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Modules\Pharmacy\Models\PatientProfile;

/** NHIS paying its part of a till sale (the "nhis" tender), claimed from the NHIA later. */
final class NhisTender implements TenderCheck
{
    public function __construct(private readonly Settings $settings) {}

    /**
     * NHIS pays only where the branch takes it, for a patient whose NHIS card is on record and valid on the day, and no
     * more than the NHIS price of the medicines on its list (each line at most its own total). The card number goes on
     * the payment for the claim. Offline, a problem is flagged for review instead of refusing a sale already made.
     */
    public function check(Branch $branch, ?Customer $customer, array $lines, array $results, array &$payments, Carbon $occurredAt, bool $offline, array &$flags): void
    {
        $amount = array_sum(array_map(fn ($x) => $x['method'] === 'nhis' ? $x['amount_minor'] : 0, $payments));
        if (! $this->settings->forBranch('pharmacy.nhis_at_till', $branch, $branch->tenant_id)) {
            throw new DomainException('NHIS is not taken at this branch (Setup → Settings → Pharmacy).', 'nhis_refused');
        }
        $patient = $customer ? PatientProfile::find($customer->id) : null;
        if (! $patient?->nhis_no) {
            throw new DomainException('Choose the patient: NHIS needs their NHIS number on their record.', 'nhis_refused');
        }
        $cover = 0;
        foreach ($lines as $l) {
            if ($l['product']->nhis_price_minor !== null && $results[$l['key']]['total'] > 0) {
                $base = Qty::toBaseMilli($l['qty'], Qty::factorMicro((string) $l['unit']->factor));
                $cover += min($results[$l['key']]['total'], Qty::divRound($base * $l['product']->nhis_price_minor, 1000));
            }
        }
        $problems = [];
        if ($patient->nhis_expires_on && $patient->nhis_expires_on->lt($occurredAt->copy()->startOfDay())) {
            $problems[] = "{$customer->name}'s NHIS card expired on {$patient->nhis_expires_on->format('j M Y')}";
        }
        if ($amount > $cover) {
            $problems[] = $cover > 0 ? 'NHIS pays at most '.Money::display($cover, (string) PriceList::where('is_default', true)->value('currency_code')).' for these medicines (their NHIS prices)' : 'none of these medicines has an NHIS price';
        }
        if ($problems && ! $offline) {
            throw new DomainException(ucfirst(implode('; ', $problems)).'.', 'nhis_refused');
        }
        if ($problems) {
            $flags[] = ['nhis_problem', 'NHIS taken offline: '.implode('; ', $problems)];
        }
        foreach ($payments as &$pay) {
            if ($pay['method'] === 'nhis') {
                $pay['reference'] = $patient->nhis_no;
            }
        }
    }
}
