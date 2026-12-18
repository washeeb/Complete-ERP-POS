<?php

namespace Modules\Pharmacy\Domain;

use App\Domain\Customers\CustomerService;
use App\Domain\Messaging\Notifier;
use App\Domain\Modules\ModuleService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use App\Modules\Hooks\OnlineOrderCheck;
use App\Security\Authorizer;
use App\Support\Qty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Pharmacy\Models\OnlinePrescription;
use Modules\Pharmacy\Models\Prescription;

/**
 * Prescription-only and controlled medicines ordered online (owner decision 2026-12-18): the customer sends a photo or PDF
 * of the prescription with the order, and a pharmacist checks it before the order is accepted. How strict follows the
 * branch's pharmacy rules: where tellers may sell the medicine without prescription details, nothing is asked for.
 */
final class OnlinePrescriptions implements OnlineOrderCheck
{
    private const TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];

    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly PharmacyRules $rules,
        private readonly ModuleService $modules,
        private readonly DocumentNumbers $numbers,
        private readonly CustomerService $customers,
    ) {}

    public function asks(Branch $branch, array $items): ?array
    {
        $medicines = array_values(array_filter($items, fn ($i) => $i['product']->needsPrescription()));
        if ($medicines === [] || ! $this->modules->isEnabled($branch, 'pharmacy')) {
            return null;
        }
        $level = PharmacyRules::saleLevel($this->rules->forBranch($branch),
            array_map(fn ($i) => ['schedule' => $i['product']->drug_schedule, 'qty_base' => $i['qty_base']], $medicines), false);
        if (! in_array($level, ['approve', 'details'], true)) {
            return null;
        }

        return ['tag' => 'Prescription needed', 'label' => 'Your prescription',
            'hint' => implode(', ', array_unique(array_map(fn ($i) => $i['product']->name, $medicines))).': send a clear photo or PDF of the prescription. A pharmacist checks it before your order is accepted.'];
    }

    public function hold(Actor $actor, SalesOrder $order, array $files): void
    {
        $kept = [];
        $folder = "online-prescriptions/{$order->tenant_id}/{$order->id}";
        DB::afterRollBack(fn () => Storage::disk('local')->deleteDirectory($folder)); // an order that fails leaves nothing behind
        foreach (array_values($files) as $i => $f) {
            $ext = self::TYPES[$f['mime']] ?? null;
            if ($ext === null) {
                continue; // a voice note on WhatsApp is no prescription; the online shop takes only these kinds
            }
            $path = "{$folder}/{$i}.{$ext}";
            Storage::disk('local')->put($path, $f['bytes']); // private: staff see it through the back office
            $kept[] = ['path' => $path, 'mime' => $f['mime'], 'name' => mb_substr((string) ($f['name'] ?? '') ?: 'Prescription '.($i + 1), 0, 120)];
        }
        $rx = (new OnlinePrescription)->forceFill(['tenant_id' => $order->tenant_id, 'branch_id' => $order->branch_id, 'sales_order_id' => $order->id, 'status' => 'waiting', 'files' => $kept]);
        $rx->save();
        $this->recorder->audit->record($actor, 'online_prescription.received', $rx, ['files' => [null, count($kept)]], null, $order->branch_id);
        DB::afterCommit(fn () => app(Notifier::class)->toPermission($order->tenant_id, 'pharmacy.dispense', $order->branch_id, 'A prescription to check',
            "Online order {$order->number} waits for a pharmacist", url("/office/online/orders/{$order->id}"), topic: 'pharmacy'));
    }

    public function panel(User $user, SalesOrder $order): ?array
    {
        $rx = OnlinePrescription::where('sales_order_id', $order->id)->first();
        if (! $rx) {
            return null;
        }
        $can = $this->authz->allows($user, 'pharmacy.dispense', $order->branch);
        $waiting = $rx->status === 'waiting' && $order->status === 'pending';
        $facts = [];
        if ($can && $rx->checked_at && $rx->status !== 'refused') {
            foreach (['Patient' => $rx->customer?->name, 'Prescriber' => $rx->prescriber_name, 'Registration number' => $rx->prescriber_reg_no, 'Hospital or clinic' => $rx->facility,
                'Prescription number' => $rx->reference, 'Written on' => $rx->issued_on?->format('j M Y')] as $label => $value) {
                $facts[] = ['label' => $label, 'value' => (string) ($value ?? '—')];
            }
        }
        if ($rx->checked_at) {
            $facts[] = ['label' => $rx->status === 'refused' ? 'Refused by' : 'Accepted by', 'value' => $rx->pharmacist_name.', '.$rx->checked_at->format('j M Y H:i')];
        }
        $warnings = ! $can ? [] : ($waiting ? PharmacyService::warningsFor($order->lines->pluck('product_id')->all(), $this->patient($order)?->id) : ($rx->warnings ?? []));

        return ['title' => 'Prescription', 'waiting' => $waiting, 'can' => $can && $waiting,
            'note' => match (true) {
                ! $waiting => null,
                ! $can => 'Waiting for a pharmacist to check the prescription. The stock is held meanwhile.',
                ($rx->files ?? []) === [] => 'No prescription came with this order. Ask the customer for it before you accept.',
                default => 'Copy the details from the prescription and accept the order; they go in the register when the medicine is handed over. If it will not do, cancel the order and say why: the customer sees the reason.',
            },
            'files' => $can ? collect($rx->files ?? [])->map(fn ($f, $i) => ['url' => route('online-order.file', ['order' => $order->id, 'index' => $i]), 'name' => $f['name'],
                'image' => str_starts_with($f['mime'], 'image/')])->values()->all() : [],
            'warnings' => array_map(fn ($w) => (string) ($w['message'] ?? ''), $warnings), 'facts' => $facts,
            'fields' => $can && $waiting ? [
                ['id' => 'patient_name', 'label' => 'Patient', 'type' => 'text', 'required' => true, 'value' => $this->patient($order)?->name ?? (string) $order->customer_name],
                ['id' => 'prescriber_name', 'label' => 'Prescriber', 'type' => 'text', 'required' => true, 'value' => ''],
                ['id' => 'prescriber_reg_no', 'label' => 'Registration number', 'type' => 'text', 'required' => false, 'value' => ''],
                ['id' => 'facility', 'label' => 'Hospital or clinic', 'type' => 'text', 'required' => false, 'value' => ''],
                ['id' => 'reference', 'label' => 'Prescription number', 'type' => 'text', 'required' => false, 'value' => ''],
                ['id' => 'issued_on', 'label' => 'Written on', 'type' => 'date', 'required' => true, 'value' => ''],
            ] : []];
    }

    public function accept(Actor $actor, SalesOrder $order, array $data): void
    {
        $rx = OnlinePrescription::where('sales_order_id', $order->id)->where('status', 'waiting')->lockForUpdate()->first();
        if (! $rx) {
            return;
        }
        if (! $actor->user || ! $this->authz->allows($actor->user, 'pharmacy.dispense', $order->branch)) {
            throw new AccessDenied('Only a pharmacist can accept a prescription.');
        }
        $text = fn (string $key, int $max) => ($v = trim((string) ($data[$key] ?? ''))) === '' ? null : mb_substr($v, 0, $max);
        $prescriber = $text('prescriber_name', 255) ?? throw new DomainException('Enter who wrote the prescription.', 'prescription_required');
        $issued = strtotime((string) ($data['issued_on'] ?? '')) ? Carbon::parse($data['issued_on'])->toDateString() : throw new DomainException('Enter the date the prescription was written.', 'prescription_required');
        if ($issued > now()->toDateString()) {
            throw new DomainException('The prescription date cannot be in the future.', 'prescription_required');
        }
        $patient = $this->patient($order) ?? $this->customers->save($actor, new Customer, ['type' => 'individual', 'name' => $text('patient_name', 255) ?? $order->customer_name,
            'phone' => $order->customer_phone, 'email' => $order->customer_email, 'home_branch_id' => $order->branch_id], 'online order');
        $rx->forceFill(['status' => 'accepted', 'customer_id' => $patient->id, 'prescriber_name' => $prescriber, 'prescriber_reg_no' => $text('prescriber_reg_no', 60),
            'facility' => $text('facility', 255), 'reference' => $text('reference', 60), 'issued_on' => $issued, 'pharmacist_id' => $actor->id, 'pharmacist_name' => $actor->name,
            'checked_at' => now(), 'warnings' => PharmacyService::warningsFor($order->lines->pluck('product_id')->all(), $patient->id)])->save();
        $this->recorder->audit->record($actor, 'online_prescription.accepted', $rx, ['prescriber_name' => [null, $prescriber], 'issued_on' => [null, $issued]], null, $order->branch_id);
    }

    public function file(User $user, SalesOrder $order, int $index): ?string
    {
        $rx = OnlinePrescription::where('sales_order_id', $order->id)->first();

        return $rx && $this->authz->allows($user, 'pharmacy.dispense', $order->branch) ? ($rx->files[$index]['path'] ?? null) : null;
    }

    /** Dispensed: numbered and filed in the register, as one sold at the till is. */
    public function handedOver(Actor $actor, SalesOrder $order): void
    {
        $online = OnlinePrescription::where('sales_order_id', $order->id)->where('status', 'accepted')->first();
        if (! $online) {
            return;
        }
        $rx = (new Prescription)->forceFill(['tenant_id' => $order->tenant_id, 'branch_id' => $order->branch_id, 'customer_id' => $online->customer_id, 'sales_order_id' => $order->id,
            'number' => $this->numbers->next($order->tenant_id, 'prescription'), 'prescriber_name' => $online->prescriber_name, 'prescriber_reg_no' => $online->prescriber_reg_no,
            'facility' => $online->facility, 'reference' => $online->reference, 'issued_on' => $online->issued_on, 'pharmacist_name' => $online->pharmacist_name,
            'pharmacist_id' => $online->pharmacist_id, 'approved_offline' => false, 'warnings' => $online->warnings]);
        $rx->save();
        $online->forceFill(['status' => 'dispensed'])->save();
        $this->recorder->audit->record($actor, 'prescription.dispensed', $rx, ['number' => [null, $rx->number], 'pharmacist_name' => [null, $rx->pharmacist_name]], null, $order->branch_id);
        $this->recorder->outbox->publish($actor, $rx, 'prescription.dispensed');
    }

    /** Nothing was dispensed, so the customer's papers are not kept. */
    public function cancelled(Actor $actor, SalesOrder $order): void
    {
        $rx = OnlinePrescription::where('sales_order_id', $order->id)->whereIn('status', ['waiting', 'accepted'])->first();
        if (! $rx) {
            return;
        }
        Storage::disk('local')->deleteDirectory("online-prescriptions/{$order->tenant_id}/{$order->id}");
        $rx->forceFill(['status' => 'refused', 'files' => [], 'pharmacist_name' => $actor->name, 'checked_at' => now()])->save();
        $this->recorder->audit->record($actor, 'online_prescription.refused', $rx, ['status' => [null, 'refused']], $order->cancel_reason, $order->branch_id);
    }

    /** The medicines of an online order, for its prescription's page. @return list<string> */
    public static function medicines(string $orderId): array
    {
        return SalesOrder::with('lines.product')->find($orderId)?->lines->filter(fn ($l) => $l->product?->needsPrescription())
            ->map(fn ($l) => rtrim(rtrim(Qty::format(Qty::toMilli((string) $l->qty)), '0'), '.').' '.$l->uom_code.' × '.$l->name)->values()->all() ?? [];
    }

    /** The customer of this business with the order's phone number. */
    private function patient(SalesOrder $order): ?Customer
    {
        $digits = preg_replace('/\D/', '', (string) $order->customer_phone);

        return strlen($digits) < 9 ? null : Customer::withoutIndustryScope()->where('industry_id', $order->branch?->industry_id)->whereNotNull('phone')
            ->whereRaw("regexp_replace(phone, '\\D', '', 'g') LIKE ?", ['%'.substr($digits, -9)])->first();
    }
}
