<?php

namespace Modules\Pharmacy\Domain;

use App\Domain\Access\AccessService;
use App\Domain\Catalog\CatalogService;
use App\Domain\Customers\CustomerService;
use App\Domain\Devices\DeviceService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Pos\CashControl;
use App\Domain\Pos\SaleService;
use App\Domain\Pos\ShiftService;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Pricing\PromotionEngine;
use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Industry;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Role;
use App\Models\Sale;
use App\Models\TaxGroup;
use App\Models\Tenant;
use App\Models\Till;
use App\Models\Uom;
use App\Models\User;
use App\Models\Vault;
use App\Models\VaultSession;
use App\Models\Warehouse;
use App\Modules\Hooks\DemoPart;
use App\Security\ScopeType;
use App\Support\Qty;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Pharmacy\Models\DrugInteraction;
use Modules\Pharmacy\Models\HealthReading;
use Modules\Pharmacy\Models\NhisClaim;
use Modules\Pharmacy\Models\Prescription;

/** Pharmacy's sample records for erp:demo-records: drug interactions, health checks, prescriptions, NHIS, a refill reminder. */
final class PharmacyDemo implements DemoPart
{
    /** The health-check services and their fees (sample prices). */
    private const HEALTH = [['HB test', 'hb', '20.00'], ['HIV test', 'hiv', '30.00'], ['Typhoid test', 'typhoid', '40.00'], ['Wound dressing', 'wound', '25.00']];

    private Actor $actor;

    private int $seq = 0;

    public function steps(Actor $actor): array
    {
        $this->actor = $actor;

        return [
            'Drug interactions' => fn () => DrugInteraction::exists() ? 'already there' : app(PharmacyService::class)->addStarter($this->actor).' added',
            'Health-check services and readings' => fn () => $this->health(),
            'Pharmacy sales: prescriptions, controlled medicine, NHIS, refill reminder' => fn () => $this->sales(),
        ];
    }

    private function pharmacyBranch(): Branch
    {
        $id = DB::table('branch_modules')->where('module_key', 'pharmacy')->value('branch_id') ?? throw new \RuntimeException('No branch has pharmacy on.');

        return Branch::findOrFail($id);
    }

    private function patient(): Customer
    {
        $c = Customer::where('name', 'DEMO PATIENT')->first()
            ?? app(CustomerService::class)->save($this->actor, new Customer, ['name' => 'Demo Patient', 'phone' => '0200000001']);
        app(PharmacyService::class)->savePatient($this->actor, $c, ['nhis_no' => 'DEMO-NHIS-001', 'nhis_expires_on' => now()->addYear()->toDateString()]);

        return $c->fresh();
    }

    private function health(): string
    {
        $catalog = app(CatalogService::class);
        $list = PriceList::where('is_default', true)->firstOrFail();
        $uom = Uom::where('code', 'SVC')->first() ?? Uom::where('code', 'PC')->firstOrFail();
        $tax = TaxGroup::where('code', 'EXEMPT')->value('id') ?? TaxGroup::orderBy('name')->value('id');
        $industry = Industry::where('module_key', 'pharmacy')->value('id');
        $added = [];
        foreach (self::HEALTH as [$name, $kind, $fee]) {
            if (! Product::where('reading_kind', $kind)->exists()) {
                $catalog->saveProduct($this->actor, new Product, ['name' => $name, 'industry_id' => $industry, 'base_uom_id' => $uom->id, 'tax_group_id' => $tax, 'track_stock' => false,
                    'is_active' => true, 'reading_kind' => $kind, 'prices' => [['price_list_id' => $list->id, 'uom_id' => $uom->id, 'min_qty' => '1', 'amount' => $fee]]], 'Sample data');
                $added[] = $name;
            }
        }
        if (! HealthReading::exists()) {
            $branch = $this->pharmacyBranch()->id;
            $who = $this->patient()->id;
            $svc = app(HealthReadings::class);
            foreach ([['kind' => 'bp', 'systolic' => 132, 'diastolic' => 84, 'pulse' => 76], ['kind' => 'hb', 'value' => 11.4], ['kind' => 'typhoid', 'result' => 'negative'],
                ['kind' => 'hiv', 'result' => 'non_reactive'], ['kind' => 'wound', 'note' => 'Right hand: cleaned and dressed (sample)']] as $r) {
                $svc->record($this->actor, $r + ['branch_id' => $branch, 'customer_id' => $who]);
            }
            $added[] = 'a reading of each';
        }

        return $added ? implode(', ', $added).' added' : 'already there';
    }

    /** A pharmacy medicine with stock in the pharmacy branch's store. */
    private function medicine(Warehouse $wh, string $sku, string $name, string $price, array $fields): Product
    {
        $p = Product::with('units')->where('sku', $sku)->first();
        if (! $p) {
            $list = PriceList::where('is_default', true)->firstOrFail();
            $pc = Uom::where('code', 'PC')->firstOrFail();
            $p = app(CatalogService::class)->saveProduct($this->actor, new Product, $fields + ['sku' => $sku, 'name' => $name, 'industry_id' => Industry::where('module_key', 'pharmacy')->value('id'),
                'base_uom_id' => $pc->id, 'tax_group_id' => TaxGroup::where('code', 'EXEMPT')->value('id') ?? TaxGroup::orderBy('name')->value('id'), 'track_stock' => true,
                'track_batches' => true, 'is_active' => true, 'prices' => [['price_list_id' => $list->id, 'uom_id' => $pc->id, 'min_qty' => '1', 'amount' => $price]]], 'Sample data');
            $p = $p->fresh('units');
        }
        if ((float) DB::table('stock_levels')->where('warehouse_id', $wh->id)->where('product_id', $p->id)->value('on_hand') < 100) {
            app(InventoryService::class)->adjust($this->actor, $wh, $p, $p->units->firstWhere('is_base', true), '200', 'opening', '', null, '1.00', "{$sku}-DEMO",
                now()->addYear()->toDateString());
        }

        return $p->fresh(['units', 'taxGroup.rates']);
    }

    private function sales(): string
    {
        if (Prescription::exists() && NhisClaim::exists()) {
            return 'already there';
        }
        $branch = $this->pharmacyBranch();
        $till = Till::where('branch_id', $branch->id)->where('is_active', true)->orderBy('code')->firstOrFail();
        $wh = Warehouse::findOrFail($till->warehouse_id);
        $settings = app(Settings::class);
        $settings->set($this->actor, 'refill.reminders', true);
        $settings->set($this->actor, 'pharmacy.nhis_at_till', true);

        // The till: an enrolled device, and a pharmacist who sells there (the owner issues the float: nobody issues their own).
        $device = Device::where('till_id', $till->id)->where('kind', 'pos')->where('status', 'active')->first();
        if (! $device) {
            [, $code] = app(DeviceService::class)->register($this->actor, ['branch_id' => $branch->id, 'till_id' => $till->id, 'name' => 'Pharmacy till (sample)', 'kind' => 'pos']);
            $device = Device::findOrFail(app(DeviceService::class)->enroll($code, Str::random(64))['device_id']);
        }
        $pharmacist = User::where('username', 'demo.pharmacist')->first();
        if (! $pharmacist) {
            // A sample person who never signs in: the password is random and kept nowhere.
            $access = app(AccessService::class);
            $pharmacist = $access->createUser($this->actor, ['name' => 'Akosua Pharmacist (sample)', 'username' => 'demo.pharmacist', 'email' => 'demo.pharmacist@example.invalid',
                'password' => Str::random(48), 'security_level' => 4]);
            $access->grant($this->actor, $pharmacist, Role::where('key', 'pharmacist')->firstOrFail(), ScopeType::Branch, $branch->id);
            $pharmacist = $pharmacist->fresh();
        }
        $shifts = app(ShiftService::class);
        $shift = $shifts->current($device);
        if (! $shift) {
            $session = null;
            if (app(CashControl::class)->enabled($this->actor->tenantId)) {
                $vault = Vault::where('till_id', $till->id)->whereNotNull('shift_template_id')->where('is_active', true)->orderBy('name')->firstOrFail();
                $session = VaultSession::where('vault_id', $vault->id)->where('teller_id', $pharmacist->id)->where('status', 'issued')->first()
                    ?? app(CashControl::class)->issueFloat($this->actor, $vault, $pharmacist, 20000, 'Sample float');
            }
            $shift = $shifts->open($device, $pharmacist, 0, vaultSessionId: $session?->id);
        }

        $amox = $this->medicine($wh, 'DEMO-AMX', 'Amoxicillin 500mg caps (sample)', '2.00', ['drug_schedule' => 'pom', 'generic_name' => 'amoxicillin',
            'active_ingredients' => 'amoxicillin', 'daily_use' => '3']);
        $tram = $this->medicine($wh, 'DEMO-TRM', 'Tramadol 50mg caps (sample)', '3.00', ['drug_schedule' => 'controlled', 'generic_name' => 'tramadol', 'active_ingredients' => 'tramadol']);
        $para = $this->medicine($wh, 'DEMO-PCM', 'Paracetamol 500mg tabs (sample)', '0.50', ['drug_schedule' => 'otc', 'generic_name' => 'paracetamol',
            'active_ingredients' => 'paracetamol', 'nhis_price_minor' => 40]);
        $patient = $this->patient();
        $rx = ['prescriber_name' => 'Dr. Sample Prescriber', 'prescriber_reg_no' => 'MDC/0000', 'facility' => 'Sample Clinic', 'issued_on' => now()->toDateString()];
        $this->seq = (int) DB::table('sales')->where('device_id', $device->id)->max('device_seq');
        $this->sell($device, $pharmacist, $shift->id, [[$amox, '21']], ['customer_id' => $patient->id, 'prescription' => $rx]);
        $this->sell($device, $pharmacist, $shift->id, [[$tram, '10']], ['customer_id' => $patient->id, 'prescription' => $rx]);
        $this->sell($device, $pharmacist, $shift->id, [[$para, '20']], ['customer_id' => $patient->id], nhis: 800);
        app(RefillReminders::class)->collect(Tenant::findOrFail($this->actor->tenantId));
        if (! NhisClaim::exists()) {
            app(NhisClaims::class)->prepare($this->actor, $branch, now()->toDateString());
        }

        return 'added (3 sales at '.$branch->code.', a prescription, a controlled medicine, an NHIS claim, a refill reminder)';
    }

    /** One till sale, built as the till builds it, through SaleService. */
    private function sell(Device $device, User $seller, string $shiftId, array $items, array $extra, int $nhis = 0): void
    {
        $list = PriceList::where('is_default', true)->firstOrFail();
        $lines = $engine = [];
        foreach ($items as $i => [$p, $qty]) {
            $unit = $p->units->firstWhere('is_base', true);
            $price = app(PriceResolver::class)->resolve($list, $p->id, $unit->id, Qty::toMilli($qty), now())->amount_minor;
            $engine[] = ['key' => (string) $i, 'product_id' => $p->id, 'category_id' => $p->category_id, 'qty_milli' => Qty::toMilli($qty), 'unit_price_minor' => $price,
                'tax' => $p->taxGroup->rates->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate_bp' => $r->rate_bp])->values()->all(), 'manual' => null];
            $lines[] = ['product_id' => $p->id, 'product_uom_id' => $unit->id, 'qty' => $qty, 'unit_price_minor' => $price];
        }
        $calc = PromotionEngine::compute(['lines' => $engine, 'inclusive' => (bool) $list->prices_include_tax, 'coupon' => null, 'sale_discount_bp' => 0, 'promotions' => []]);
        foreach ($calc['lines'] as $i => $r) {
            $lines[$i]['line_total_minor'] = $r['total'];
        }
        $total = $calc['total'];
        $payments = array_values(array_filter([$nhis ? ['method' => 'nhis', 'amount_minor' => $nhis, 'tendered_minor' => $nhis] : null,
            $total > $nhis ? ['method' => 'cash', 'amount_minor' => $total - $nhis, 'tendered_minor' => $total - $nhis] : null]));
        app(SaleService::class)->post($device, $seller, ['id' => (string) Str::uuid7(), 'device_seq' => ++$this->seq, 'occurred_at' => now()->toIso8601String(),
            'price_list_id' => $list->id, 'shift_id' => $shiftId, 'lines' => $lines, 'payments' => $payments,
            'totals' => ['net_minor' => $calc['net'], 'tax_minor' => $calc['tax'], 'total_minor' => $total]] + $extra);
    }
}
