<?php

namespace Modules\Pharmacy\Domain;

use App\Domain\Modules\ModuleService;
use App\Domain\Pos\SupervisorApproval;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Modules\Hooks\SaleLinePart;
use App\Modules\Hooks\SaleRule;
use App\Security\Authorizer;
use App\Support\Qty;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Modules\Pharmacy\Models\HealthReading;
use Modules\Pharmacy\Models\Prescription;

/**
 * How a till sale meets the pharmacy: prescription-only and controlled medicines (the patient, the prescription, a
 * pharmacist's approval) and the health readings taken at the counter. NHIS paying its part is NhisTender. Moved out of the shared
 * sale unchanged (industry walls, part 1e).
 */
final class PharmacySales implements SaleLinePart, SaleRule
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly SupervisorApproval $approvals,
        private readonly Settings $settings,
        private readonly ModuleService $modules,
        private readonly DocumentNumbers $numbers,
    ) {}

    /** An HIV test's result never prints: the receipt only says it was done. */
    public function line(array $l, ?Customer $customer, Product $product, int $qtyMilli, Branch $branch, Carbon $at, bool $offline, array &$flags): array
    {
        return isset(HealthReading::RECEIPT_ONLY_DONE[$product->reading_kind ?? '']) ? ['note' => HealthReading::RECEIPT_ONLY_DONE[$product->reading_kind]] : [];
    }

    public function check(Device $device, User $user, array $p, array $lines, ?Customer $customer, Branch $branch, bool $offline, array &$flags): array
    {
        $rx = $this->prescription($device, $user, $p, $lines, $customer, $branch, $offline, $flags);

        return $rx ? ['rx' => $rx] : [];
    }

    /** After the sale is recorded: the prescription is numbered and filed against its medicines; readings are kept. */
    /** The prescription is filed (numbered, against the sale) before the lines are saved, and each medicine line points at it. */
    public function lines(Actor $actor, Sale $sale, array $found, array $lines, array &$flags): array
    {
        $rx = $found['rx'] ?? null;
        if (! $rx) {
            return [];
        }
        $rx->forceFill(['number' => $this->numbers->next($sale->tenant_id, 'prescription'), 'sale_id' => $sale->id])->save();
        $this->recorder->audit->record($actor, 'prescription.dispensed', $rx, ['number' => [null, $rx->number], 'pharmacist_name' => [null, $rx->pharmacist_name]], null, $sale->branch_id);
        $this->recorder->outbox->publish($actor, $rx, 'prescription.dispensed');
        $columns = [];
        foreach ($lines as $l) {
            if ($l['product']->needsPrescription()) {
                $columns[$l['no']] = ['prescription_id' => $rx->id];
            }
        }

        return $columns;
    }

    public function settle(Actor $actor, Sale $sale, array $found, array $p, array $lines, bool $offline, array &$flags): void
    {
        app(HealthReadings::class)->fromSale($actor, $sale, $p['lines'] ?? []);
    }

    /**
     * Prescription-only and controlled medicines. How strict depends on the branch (PharmacyRules, Settings → Pharmacy):
     * a pharmacist approves with the prescription (default; owner decision 2026-10-16), the teller records the prescription,
     * the patient only, or sells freely; above the quantity limit or with a major warning a pharmacist is needed anyway.
     * The pharmacist approves with their username and PIN, or is the cashier. Offline the till checked the pharmacist's PIN
     * against their offline sign-in; anything missing becomes a review item instead of a refusal.
     */
    private function prescription(Device $device, User $user, array $p, array $lines, ?Customer $customer, Branch $branch, bool $offline, array &$flags): ?Prescription
    {
        $medicines = array_values(array_filter($lines, fn ($l) => $l['product']->needsPrescription()));
        if ($medicines === [] || ! $this->modules->isEnabled($branch, 'pharmacy')) {
            return null;
        }
        $names = implode(', ', array_unique(array_map(fn ($l) => $l['product']->name, $medicines)));
        $warnings = PharmacyService::warningsFor(array_map(fn ($l) => $l['product']->id, $lines), $customer?->id);
        $level = PharmacyRules::saleLevel(app(PharmacyRules::class)->forBranch($branch),
            array_map(fn ($l) => ['schedule' => $l['product']->drug_schedule, 'qty_base' => Qty::toBaseMilli($l['qty'], Qty::factorMicro((string) $l['unit']->factor))], $medicines),
            collect($warnings)->contains('severity', 'major'));
        $data = is_array($p['prescription'] ?? null) ? $p['prescription'] : [];
        $prescriber = trim((string) ($data['prescriber_name'] ?? ''));
        $issued = ($data['issued_on'] ?? null) ? Carbon::parse($data['issued_on'])->toDateString() : null;
        $needsPatient = $level !== 'free';
        $needsDetails = in_array($level, ['approve', 'details'], true);
        if (! $offline) {
            if ($needsPatient && ! $customer) {
                throw new DomainException("{$names}: choose the patient.", 'prescription_required');
            }
            if ($needsDetails && ($prescriber === '' || ! $issued)) {
                throw new DomainException("{$names} need a prescription: enter the prescriber and the date it was written.", 'prescription_required');
            }
            if ($issued && $issued > now()->toDateString()) {
                throw new DomainException('The prescription date cannot be in the future.', 'prescription_required');
            }
        } elseif (($needsPatient && ! $customer) || ($needsDetails && ($prescriber === '' || ! $issued))) {
            $flags[] = ['pharmacy_unapproved', "{$names} sold offline without the patient or prescription details"];
        }

        $pharmacist = null;
        $approvedOffline = false;
        if ($this->authz->allows($user, 'pharmacy.dispense', $branch)) {
            $pharmacist = $user;
        } elseif ($offline) {
            $by = ! empty($p['pharmacist_offline_by']) ? User::where('tenant_id', $device->tenant_id)->find($p['pharmacist_offline_by']) : null;
            if ($by && $this->authz->allows($by, 'pharmacy.dispense', $branch)) {
                [$pharmacist, $approvedOffline] = [$by, true];
            } elseif ($level === 'approve') {
                $flags[] = ['pharmacy_unapproved', "{$names} sold offline by {$user->name} without a pharmacist's approval"];
            }
        } elseif (! empty($p['pharmacist_approval'])) { // asked for, or given though the branch lets tellers sell
            $pharmacist = $this->approvals->verify($device, $p['pharmacist_approval'], 'pharmacy.dispense', $branch, null, 0, '');
        } elseif ($level === 'approve') {
            throw new DomainException("A pharmacist must approve {$names}.", 'pharmacist_needed');
        }
        if (! $customer) {
            return null; // offline without a patient: nothing to file the prescription under; the review item covers it
        }

        return (new Prescription)->forceFill([
            'id' => (string) Str::uuid7(), 'tenant_id' => $device->tenant_id, 'branch_id' => $branch->id, 'customer_id' => $customer->id,
            'prescriber_name' => $prescriber !== '' ? mb_substr($prescriber, 0, 255) : 'Not recorded',
            'prescriber_reg_no' => self::short($data['prescriber_reg_no'] ?? null, 60), 'facility' => self::short($data['facility'] ?? null, 255),
            'reference' => self::short($data['reference'] ?? null, 60), 'issued_on' => $issued ?? Carbon::parse($p['occurred_at'])->toDateString(),
            'pharmacist_name' => $pharmacist?->name ?? 'Not approved', 'pharmacist_id' => $pharmacist?->id, 'approved_offline' => $approvedOffline,
            'warnings' => $warnings,
        ]);
    }

    private static function short(mixed $v, int $max): ?string
    {
        $v = trim((string) $v);

        return $v === '' ? null : mb_substr($v, 0, $max);
    }
}
