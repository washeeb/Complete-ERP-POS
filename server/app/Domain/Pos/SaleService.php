<?php

namespace App\Domain\Pos;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Customers\CustomerService;
use App\Domain\Customers\Loyalty;
use App\Domain\Customers\StoredValues;
use App\Domain\Devices\OfflineGrant;
use App\Domain\Hr\CommissionService;
use App\Domain\Inventory\SerialRegistry;
use App\Domain\Inventory\StockLedger;
use App\Domain\Messaging\PaymentAlerts;
use App\Domain\Modules\ModuleService;
use App\Domain\Payments\MomoCollections;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Pricing\PromotionEngine;
use App\Domain\Pricing\PromotionService;
use App\Domain\Pricing\TaxCalculator;
use App\Domain\Purchasing\ConsignmentService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Domain\Sync\ReviewQueue;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Markdown;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\Sale;
use App\Models\SaleLine;
use App\Models\SalePayment;
use App\Models\Shift;
use App\Models\Till;
use App\Models\User;
use App\Models\Warehouse;
use App\Modules\ModuleParts;
use App\Security\Authorizer;
use App\Support\Caps;
use App\Support\Money;
use App\Support\Qty;
use App\Support\Settings;
use App\Support\Words;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Posts a till sale. The till proposes; the server decides.
 *
 * ONLINE (the till is talking to us now): every price, tax and total is recomputed and must match
 * what the customer was shown; a changed price is refused so the cashier can re-ring it.
 *
 * OFFLINE (queued on the till, arriving later under a signed offline grant): money and goods have
 * already changed hands, so the sale is never refused for an old price, an expired grant, a wrong
 * clock or missing stock — it is posted as it happened and each anomaly becomes a review item.
 * Arithmetic must still be internally consistent, and the grant must be genuinely ours.
 *
 * Both are idempotent on the sale id the till generated.
 */
final class SaleService
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly PriceResolver $prices,
        private readonly StockLedger $ledger,
        private readonly ShiftService $shifts,
        private readonly OfflineGrant $grants,
        private readonly ReviewQueue $reviews,
        private readonly CustomerService $customers,
        private readonly CustomerLedger $receivables,
        private readonly SupervisorApproval $approvals,
        private readonly Loyalty $loyalty,
        private readonly StoredValues $storedValues,
        private readonly Settings $settings,
        private readonly ModuleService $modules,
        private readonly DocumentNumbers $numbers,
        private readonly ConsignmentService $consignment,
        private readonly CommissionService $commissions,
    ) {}

    /** @return array{sale: Sale, replayed: bool} */
    public function post(Device $device, ?User $user, array $p, ?array $grant = null): array
    {
        $offline = $grant !== null;
        $hash = hash('sha256', json_encode($this->canonical($p)));
        if ($existing = Sale::withoutGlobalScopes()->find($p['id'])) {
            if ($existing->tenant_id !== $device->tenant_id || $existing->payload_hash !== $hash) {
                throw new DomainException('A different sale with this id was already recorded.', 'conflict');
            }

            return ['sale' => $existing->load('lines', 'payments'), 'replayed' => true];
        }

        $till = $device->till_id ? Till::find($device->till_id) : null;
        if (! $till || ! $device->receipt_series) {
            throw new DomainException('This device is not assigned to a till.', 'no_till');
        }
        $occurredAt = Carbon::parse($p['occurred_at']);
        $flags = [];

        if ($offline) {
            $grant = $this->grants->verify($grant);
            if ($grant['device_id'] !== $device->id) {
                throw new DomainException('That offline sign-in belongs to another device.', 'invalid_grant');
            }
            $user = User::where('tenant_id', $device->tenant_id)->find($grant['user_id'])
                ?? throw new DomainException('The person on the offline sign-in no longer exists.', 'invalid_grant');
            if ($occurredAt->gt($this->grants->expiresAt($grant))) {
                $flags[] = ['grant_expired', "Sold {$occurredAt->diffForHumans($this->grants->expiresAt($grant), true)} after {$user->name}'s offline sign-in expired"];
            }
            if (! $user->is_active || ! $this->authz->allows($user, 'pos.access', $till)) {
                $flags[] = ['grant_revoked', "{$user->name} no longer has till access here"];
            }
            if ($occurredAt->isAfter(now()->addMinutes(10))) {
                $flags[] = ['clock_skew', 'Till clock was ahead of the server by '.now()->diffForHumans($occurredAt, true)];
            }
            $shift = ShiftService::resolve($device, $p['shift_id'] ?? null); // or the shift it is a second open of
            if (! $shift || ($shift->closed_at && $shift->closed_at->lt($occurredAt))) {
                throw new DomainException('The shift for this offline sale was not received.', 'no_shift');
            }
            if ($shift->status === 'closed') {
                $flags[] = ['after_count', "Reached the server after {$shift->opened_by_name}'s shift was counted and closed: check that shift's count"];
            }
            if ($shift->opened_by !== $user->id && (bool) $this->settings->get('pos.shift_per_person', $device->tenant_id)) {
                $flags[] = ['shift_other_person', "{$user->name} sold offline in {$shift->opened_by_name}'s shift"];
            }
        } else {
            if (! $user || ! $this->authz->allows($user, 'pos.access', $till)) {
                throw new AccessDenied('You are not set up to sell on this till.');
            }
            $shift = $this->shifts->current($device);
            if (! $shift || $shift->id !== ($p['shift_id'] ?? null)) {
                throw new DomainException('Open a shift on this till before selling.', 'no_shift');
            }
            // One shift per person: someone else's sales and cash never end up in the shift (and the count) of the person who opened it.
            if ($shift->opened_by !== $user->id && (bool) $this->settings->get('pos.shift_per_person', $device->tenant_id)) {
                throw new DomainException("{$shift->opened_by_name}'s shift is open on this till. Sign out and in again: close it (count the drawer) and open your own before you sell.", 'shift_other_person');
            }
            if ($occurredAt->isAfter(now()->addMinutes(10))) {
                throw new DomainException('The till clock is ahead of the server. Fix the device time and try again.', 'clock_skew');
            }
        }

        $branch = Branch::findOrFail($till->branch_id);
        $warehouse = Warehouse::findOrFail($till->warehouse_id);
        $customer = null;
        if (! empty($p['customer_id'])) {
            $customer = Customer::find($p['customer_id']) ?? throw new DomainException('That customer is not known here. Refresh the till.', 'unknown_customer');
        }
        $list = PriceList::find($p['price_list_id'] ?? null);
        $listUsable = $list && (! $list->branch_id || $list->branch_id === $branch->id)
            && ($list->pos_selectable || $list->is_default || ($customer && $customer->price_list_id === $list->id)); // a customer's own list
        if (! $list || (! $offline && (! $list->is_active || ! $listUsable))) {
            throw new DomainException('That price list cannot be used on this till.');
        }
        if (! is_int($p['device_seq'] ?? null) || $p['device_seq'] < 1) {
            throw new DomainException('Missing receipt sequence from the till.');
        }

        // --- lines: list price (from the price list), then promotions, discounts and tax ---------------------------------
        $lines = [];
        $engineLines = [];
        $priceDiffs = [];
        $service = ModuleParts::get()->serviceCharge($device->tenant_id, $branch); // e.g. Restaurant's: [product id, basis points] or null
        $lineParts = array_map(fn (string $part) => app($part), ModuleParts::get()->saleLines());
        foreach (array_values($p['lines'] ?? []) as $i => $l) {
            $product = Product::with('taxGroup.rates')->when(! $offline, fn ($q) => $q->where('is_active', true))->find($l['product_id'] ?? null)
                ?? throw new DomainException('A product in the cart is no longer for sale.', 'product_unavailable');
            $unit = ProductUom::with('uom')->where('product_id', $product->id)->when(! $offline, fn ($q) => $q->where('is_sellable', true))
                ->find($l['product_uom_id'] ?? null) ?? throw new DomainException("{$product->name}: that unit is not sold.", 'product_unavailable');
            $qty = Qty::toMilli((string) $l['qty']);
            // Distribution: empties (returnable containers) handed back come in as a line with a minus quantity.
            if ($qty === 0 || ($qty < 0 && ! $product->is_container)) {
                throw new DomainException("{$product->name}: quantity must be above zero.");
            }
            if ($qty % (10 ** (3 - $unit->uom->decimals)) !== 0) {
                throw new DomainException("{$product->name}: {$unit->uom->name} allows ".Words::count($unit->uom->decimals, 'decimal place').'.');
            }
            $unitPrice = (int) $l['unit_price_minor'];
            $note = isset($l['note']) ? mb_substr(trim((string) $l['note']), 0, 255) ?: null : null;
            $dosage = isset($l['dosage']) ? Caps::upper(mb_substr(trim((string) $l['dosage']), 0, 255)) ?: null : null; // the directions given to the patient
            $diningItem = isset($l['dining_item_id']) ? (string) $l['dining_item_id'] : null;
            if (! empty($l['service_charge'])) {
                // Restaurant service charge: one line of the service product, priced from the rest of the bill below.
                if (! $service || $product->id !== $service[0] || $qty !== 1000 || ! empty($l['manual'])) {
                    throw new DomainException('Service charge is not set up for this branch. Refresh the till.', 'service_charge_invalid');
                }
                $rates = $product->taxGroup->rates->where('is_active', true)->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate_bp' => $r->rate_bp])->values()->all();
                $lines[] = compact('product', 'unit', 'qty', 'unitPrice', 'rates', 'note') + ['manual' => null, 'key' => (string) $i, 'markdown' => null, 'no' => $i + 1,
                    'given' => (int) ($l['line_total_minor'] ?? -1), 'service' => true, 'dining_item' => null];

                continue;
            }
            // A near-expiry markdown sticker (Grocery): its own price and batch, outside promotions.
            $markdown = ! empty($l['markdown_id']) ? Markdown::where('branch_id', $branch->id)->where('product_uom_id', $unit->id)->find($l['markdown_id']) : null;
            if (! empty($l['markdown_id']) && ! $offline && (! $markdown || $markdown->status !== 'active' || $markdown->valid_until->lt($occurredAt->copy()->startOfDay()))) {
                throw new DomainException("{$product->name}: that markdown sticker is no longer valid.", 'markdown_invalid');
            }
            // What the installed modules say about the line (Module::saleLines()): Fashion's alteration charge, a session
            // paid from a Services pass (no charge), who did a service… The first part that gives a price prices the line.
            [$own, $ownKey, $columns] = [null, null, []];
            foreach ($lineParts as $part) {
                $said = $part->line($l, $customer, $product, $qty, $branch, $occurredAt, $offline, $flags);
                if (isset($said['price']) && $own === null) {
                    [$own, $ownKey] = [(int) $said['price'], $said['key'] ?? null];
                }
                $columns += $said['columns'] ?? [];
                if (array_key_exists('note', $said)) { // e.g. a test result that never prints, only "done"
                    $note = $said['note'];
                }
            }
            $current = match (true) {
                (bool) $markdown => (object) ['amount_minor' => $markdown->price_minor],
                $own !== null => (object) ['amount_minor' => $own],
                default => $this->prices->resolve($list, $product->id, $unit->id, abs($qty), $occurredAt),
            };
            if ($current?->amount_minor !== $unitPrice) {
                if (! $offline) {
                    throw new DomainException(
                        $current ? "The price of {$product->name} changed. Refresh the till and try again." : "{$product->name} has no {$list->name} price.",
                        'price_changed');
                }
                $priceDiffs[] = ['product_id' => $product->id, 'product' => $product->name, 'sku' => $product->sku, 'unit' => $unit->uom->code,
                    'qty' => Words::qty($qty, null, true), 'charged_minor' => $unitPrice, 'current_minor' => $current?->amount_minor, 'line' => $i + 1];
            }
            // Tax set-up as it is now. (Rates rarely change; a change during an outage shows as a totals mismatch → review.)
            $rates = $product->taxGroup->rates->where('is_active', true)
                ->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate_bp' => $r->rate_bp])->values()->all();
            $manual = self::manualDiscount($l['manual'] ?? null, $unitPrice, $product->name);
            $key = (string) $i;
            $engineLines[] = ['key' => $key, 'product_id' => match (true) {
                (bool) $markdown => 'markdown:'.$markdown->id, $own !== null => $ownKey ?? $product->id,
                $product->is_container => 'container:'.$product->id, default => $product->id,
            }, 'category_id' => $markdown || $own !== null || $product->is_container ? null : $product->category_id, 'qty_milli' => $qty,
                'unit_price_minor' => $unitPrice, 'tax' => $rates, 'manual' => $manual];
            $serials = $product->track_serials ? SerialRegistry::normalise($l['serials'] ?? []) : [];
            $lines[] = compact('product', 'unit', 'qty', 'unitPrice', 'manual', 'rates', 'key', 'markdown', 'note', 'dosage', 'serials') + ['no' => $i + 1, 'given' => (int) ($l['line_total_minor'] ?? -1),
                'service' => false, 'dining_item' => $diningItem, 'repair_job' => isset($l['repair_job_id']) ? (string) $l['repair_job_id'] : null, 'columns' => $columns];
        }
        if ($lines === [] || $engineLines === []) {
            throw new DomainException('The cart is empty.');
        }
        if (count(array_filter($lines, fn ($l) => $l['service'])) > 1) {
            throw new DomainException('Only one service charge per bill.', 'service_charge_invalid');
        }
        $saleBp = (int) ($p['sale_discount_bp'] ?? 0);
        if ($saleBp < 0 || $saleBp > 10000) {
            throw new DomainException('A sale discount is between 0 and 100 %.');
        }
        $coupon = isset($p['coupon_code']) && trim((string) $p['coupon_code']) !== '' ? strtoupper(trim((string) $p['coupon_code'])) : null;

        // --- promotions and discounts: the same engine as the till (PromotionEngine ⇄ pos/src/promotions.ts) ---------------
        $calc = PromotionEngine::compute(['lines' => $engineLines, 'inclusive' => $list->prices_include_tax, 'coupon' => $coupon, 'sale_discount_bp' => $saleBp,
            'promotions' => PromotionService::active($branch->id, $list->id, $occurredAt)]);
        $results = array_column($calc['lines'], null, 'key');
        foreach ($lines as $l) {
            if (! $l['service']) {
                continue;
            }
            // Service charge = its rate × the bill after discounts (gross on tax-inclusive lists, net otherwise).
            $amount = Qty::divRound(($list->prices_include_tax ? $calc['total'] : $calc['net']) * $service[1], 10000);
            if ($amount !== $l['unitPrice'] && ! $offline) {
                throw new DomainException('The service charge on the till differs from the server’s. Refresh the till and try again.', 'totals_mismatch');
            }
            $t = TaxCalculator::line($l['unitPrice'], $l['rates'], $list->prices_include_tax);
            $results[$l['key']] = ['key' => $l['key'], 'list_total' => $l['unitPrice'], 'item_discount' => 0, 'manual_discount' => 0, 'basket_discount' => 0, 'discount' => 0,
                'total' => $t['gross'], 'net' => $t['net'], 'tax' => $t['tax'], 'breakdown' => $t['breakdown'], 'promotions' => []];
            $calc['total'] += $t['gross'];
            $calc['net'] += $t['net'];
            $calc['tax'] += $t['tax'];
        }
        $tot = $p['totals'] ?? [];
        $agrees = collect($lines)->every(fn ($l) => $results[$l['key']]['total'] === $l['given'])
            && (int) ($tot['total_minor'] ?? -1) === $calc['total'] && (int) ($tot['tax_minor'] ?? -1) === $calc['tax'] && (int) ($tot['net_minor'] ?? -1) === $calc['net'];
        if (! $offline && $coupon && $calc['coupon_error']) {
            throw new DomainException("Coupon {$coupon}: {$calc['coupon_error']}", 'coupon_invalid');
        }
        if (! $agrees && ! $offline) {
            throw new DomainException('Till and server totals differ (prices or promotions changed). Refresh the till and try again.', 'totals_mismatch');
        }
        if (! $agrees) {
            // Offline: money has changed hands at the till's figures — keep them (if plausible), work out tax on them, and flag.
            foreach ($lines as $l) {
                $list0 = Qty::divRound($l['qty'] * $l['unitPrice'], 1000);
                if ($l['given'] < 0 || $l['given'] > $list0) {
                    throw new DomainException('Till sent an impossible line total.', 'totals_mismatch');
                }
                $t = TaxCalculator::line($l['given'], $l['rates'], $list->prices_include_tax);
                $results[$l['key']] = ['key' => $l['key'], 'list_total' => $list0, 'discount' => $list0 - $l['given'], 'manual_discount' => 0,
                    'total' => $t['gross'], 'net' => $t['net'], 'tax' => $t['tax'], 'breakdown' => $t['breakdown'], 'promotions' => []];
            }
            $cur = $list->currency_code;
            $charged = (int) ($tot['total_minor'] ?? 0); // not $till: that is the till itself, used for the receipt number
            $flags[] = ['offline_price', 'the till charged '.Money::display($charged, $cur).'; with the promotions and discounts the server has, it comes to '
                .Money::display($calc['total'], $cur).' ('.Money::display(abs($charged - $calc['total']), $cur).($charged < $calc['total'] ? ' less' : ' more').' charged)',
                ['till_minor' => $charged, 'server_minor' => $calc['total'], 'currency' => $cur]];
        }
        $lineBreakdowns = array_map(fn ($l) => $results[$l['key']]['breakdown'], $lines);
        $net = array_sum(array_map(fn ($l) => $results[$l['key']]['net'], $lines));
        $tax = array_sum(array_map(fn ($l) => $results[$l['key']]['tax'], $lines));
        $total = array_sum(array_map(fn ($l) => $results[$l['key']]['total'], $lines));
        if ((int) ($tot['total_minor'] ?? -1) !== $total || (int) ($tot['tax_minor'] ?? -1) !== $tax || (int) ($tot['net_minor'] ?? -1) !== $net) {
            throw new DomainException('Till and server totals differ. Refresh the till and try again.', 'totals_mismatch');
        }
        $discount = array_sum(array_map(fn ($l) => $results[$l['key']]['discount'], $lines));
        if ($priceDiffs) {
            $flags[] = ['offline_price', self::priceDiffSummary($priceDiffs, $list->currency_code), ['lines' => $priceDiffs, 'currency' => $list->currency_code]];
        }

        // Manual discounts within the cashier's own limit (owner: cashier 0 %, supervisor 10 %, manager 25 %), else a supervisor PIN.
        $needBp = $saleBp;
        foreach ($lines as $l) {
            $r = $results[$l['key']];
            if ($l['manual'] && $r['list_total'] > 0) {
                $needBp = max($needBp, (int) ceil(($r['manual_discount'] ?? 0) * 10000 / $r['list_total']), (int) ($l['manual']['bp'] ?? 0));
            }
        }
        $discountApprovedBy = null;
        if ($needBp > 0 && ! $this->authz->allowsAmount($user, 'pos.discount', $till, 'discount_bp', $needBp)) {
            // Offline the till checked a supervisor's PIN against their offline sign-in; their permission and limit are checked here.
            $offlineApprover = $offline && ! empty($p['discount_approved_offline_by']) ? User::where('tenant_id', $device->tenant_id)->find($p['discount_approved_offline_by']) : null;
            if ($offlineApprover && $offlineApprover->id !== $user->id && $this->authz->allowsAmount($offlineApprover, 'pos.discount', $till, 'discount_bp', $needBp)) {
                $discountApprovedBy = $offlineApprover->name;
            } elseif ($offline) {
                $flags[] = ['discount_over_limit', sprintf('%s gave a %.2f %% discount while offline, above their limit', $user->name, $needBp / 100)];
            } elseif (empty($p['discount_approval'])) {
                throw new DomainException(sprintf('A supervisor must approve a %.2f %% discount.', $needBp / 100), 'discount_needs_approval', ['limit_amount' => $needBp]);
            } else {
                $discountApprovedBy = $this->approvals->verify($device, $p['discount_approval'], 'pos.discount', $till, 'discount_bp', $needBp, $user->id)->name;
            }
        }

        // The installed modules' parts in the sale (Module::saleSteps()), for example Electronics' trade-ins handed in as
        // part-payment, or the Restaurant bill being paid. Each step's findings go back to it after the sale is recorded.
        $steps = [];
        $covered = [];
        $saleColumns = [];
        $tipTo = null;
        foreach (ModuleParts::get()->saleSteps() as $class) {
            $step = app($class);
            $found = $step->check($device, $user, $p, $lines, $branch, $offline, $flags);
            $steps[] = [$step, $found];
            foreach ($step->tenders($found) as $method => $amount) {
                $covered[$method] = ($covered[$method] ?? 0) + $amount;
            }
            $saleColumns += $found['sale'] ?? []; // e.g. the bill it pays
            $tipTo ??= $found['tip_to'] ?? null; // e.g. the bill's waiter
        }

        // A tip on top of the total, for the waiter of the bill paid (else whoever took the payment).
        $tip = (int) ($p['tip_minor'] ?? 0);
        if ($tip < 0 || ($tip > 0 && $tip > $total && ! $offline)) {
            throw new DomainException('Check the tip: it cannot be negative or more than the bill.', 'tip_invalid');
        }
        $tipUserId = $tip > 0 ? ($tipTo ?? $user->id) : null;

        [$payments, $paid, $change] = $this->payments($p['payments'] ?? [], $total + $tip, $device->tenant_id, $offline);
        // The trade-in tender must equal the value of the items handed in (none at all when no module takes trade-ins).
        $tradeTender = array_sum(array_map(fn ($x) => $x['method'] === 'trade_in' ? $x['amount_minor'] : 0, $payments));
        if ($tradeTender !== ($covered['trade_in'] ?? 0)) {
            throw new DomainException('The trade-in payment must equal the value of the items handed in.', 'trade_in_invalid');
        }

        // The modules' own tenders, checked before anything is saved (Module::tenderChecks()), for example NHIS paying for
        // medicines (Pharmacy): the scheme's part, claimed from the NHIA later.
        $methods = array_column($payments, 'method');
        $checks = ModuleParts::get()->tenderChecks();
        foreach ($checks as $method => $class) {
            if (in_array($method, $methods, true)) {
                app($class)->check($branch, $customer, $lines, $results, $payments, $occurredAt, $offline, $flags);
            }
        }
        if (in_array('nhis', $methods, true) && ! isset($checks['nhis'])) {
            $offline ? $flags[] = ['nhis_problem', 'NHIS taken offline, but NHIS is not taken here']
                : throw new DomainException('NHIS is not taken here.', 'nhis_refused');
        }

        // On account (credit sale): within the customer's credit, or approved by a supervisor's PIN (owner decision: hold for approval).
        $onAccount = array_sum(array_map(fn ($x) => $x['method'] === 'account' ? $x['amount_minor'] : 0, $payments));
        $creditApprovedBy = null;
        if ($onAccount > 0) {
            if (! $customer) {
                throw new DomainException('Choose the customer to put this sale on their account.', 'no_customer');
            }
            $problems = $this->customers->creditProblems($customer, $onAccount);
            if ($problems && ! $offline) {
                if (empty($p['credit_approval'])) {
                    throw new DomainException('A supervisor must approve this credit sale: '.implode('; ', $problems).'.', 'credit_needs_approval');
                }
                $creditApprovedBy = $this->approvals->verify($device, $p['credit_approval'], 'customers.credit.override', $branch, 'credit_override_minor',
                    $this->customers->overrideAmount($customer, $onAccount), $user->id)->name;
            } elseif ($problems) {
                $flags[] = ['credit_over_limit', "Credit sale to {$customer->name} while offline: ".implode('; ', $problems)];
            }
        }

        // The modules' rules for the sale, after its payments and credit (Module::saleRules()), for example Pharmacy's
        // prescription-only medicines. Each rule's findings go back to it after the sale is recorded.
        $rules = [];
        foreach (ModuleParts::get()->saleRules() as $class) {
            $rule = app($class);
            $rules[] = [$rule, $rule->check($device, $user, $p, $lines, $customer, $branch, $offline, $flags)];
        }
        $details = SaleDetails::from($p, $customer, $branch, $offline, $flags); // comment, walk-in name and phone, industry details

        $receiptNo = sprintf('%s-%s%s-%06d', $branch->code, $till->code, $device->receipt_series, $p['device_seq']);
        $actor = Actor::user($user, 'pos', $device->id);

        try {
            $sale = $this->recorder->transaction(function () use ($p, $device, $till, $branch, $warehouse, $shift, $user, $list, $occurredAt, $hash, $receiptNo, $lines, $lineBreakdowns, $net, $tax, $total, $paid, $change, $payments, $actor, $offline, $grant, &$flags, $customer, $onAccount, $creditApprovedBy, $results, $discount, $coupon, $saleBp, $discountApprovedBy, $calc, $rules, $saleColumns, $tip, $tipUserId, $steps, $details) {
                $sale = new Sale;
                $sale->forceFill([
                    'id' => $p['id'], 'tenant_id' => $device->tenant_id, 'branch_id' => $branch->id, 'warehouse_id' => $warehouse->id,
                    'till_id' => $till->id, 'device_id' => $device->id, 'shift_id' => $shift->id, 'device_seq' => $p['device_seq'],
                    'receipt_no' => $receiptNo, 'cashier_id' => $user->id, 'cashier_name' => $user->name, 'price_list_id' => $list->id,
                    'prices_include_tax' => $list->prices_include_tax, 'currency_code' => $list->currency_code,
                    'net_minor' => $net, 'tax_minor' => $tax, 'total_minor' => $total, 'paid_minor' => $paid, 'change_minor' => $change,
                    'tax_breakdown' => TaxCalculator::sum($lineBreakdowns), 'status' => 'posted', 'payload_hash' => $hash,
                    'offline' => $offline, 'grant_expires_at' => $offline ? $this->grants->expiresAt($grant) : null,
                    'catalog_version' => isset($p['catalog_version']) ? mb_substr((string) $p['catalog_version'], 0, 64) : null,
                    'occurred_at' => $occurredAt, 'received_at' => now(), 'customer_id' => $customer?->id,
                    'discount_minor' => $discount, 'coupon_code' => $calc['coupon_applied'] ? $coupon : null, 'sale_discount_bp' => $saleBp,
                    'discount_approved_by_name' => $discountApprovedBy,
                    'tip_minor' => $tip, 'tip_user_id' => $tipUserId,
                ] + $details + $saleColumns)->save();

                $ruleColumns = []; // the modules' rules' columns for some lines, e.g. the prescription a medicine was sold on
                foreach ($rules as [$rule, $found]) {
                    foreach ($rule->lines($actor, $sale, $found, $lines, $flags) as $no => $columns) {
                        $ruleColumns[$no] = $columns + ($ruleColumns[$no] ?? []);
                    }
                }
                foreach ($lines as $l) {
                    SaleLine::create([
                        'sale_id' => $sale->id, 'line_no' => $l['no'], 'product_id' => $l['product']->id, 'sku' => $l['product']->sku,
                        'name' => $l['product']->name, 'product_uom_id' => $l['unit']->id, 'uom_code' => $l['unit']->uom->code,
                        'factor' => $l['unit']->factor, 'qty' => Qty::format($l['qty']), 'unit_price_minor' => $l['unitPrice'],
                        'line_total_minor' => $results[$l['key']]['total'], 'net_minor' => $results[$l['key']]['net'], 'tax_minor' => $results[$l['key']]['tax'],
                        'tax_breakdown' => $results[$l['key']]['breakdown'], 'list_total_minor' => $results[$l['key']]['list_total'],
                        'discount_minor' => $results[$l['key']]['discount'], 'promotions' => $results[$l['key']]['promotions'], 'manual_discount' => $l['manual'],
                        'markdown_id' => $l['markdown']?->id,
                        'dining_item_id' => $l['dining_item'], 'note' => $l['note'], 'dosage' => $l['dosage'] ?? null, 'is_service_charge' => $l['service'], 'serials' => ($l['serials'] ?? []) ?: null,
                        'repair_job_id' => $l['repair_job'] ?? null,
                    ] + ($ruleColumns[$l['no']] ?? []) + ($l['columns'] ?? [])); // the modules' columns (prescription, alteration, who did it, pass, appointment…)
                }
                foreach ($rules as [$rule, $found]) { // e.g. the health readings taken
                    $rule->settle($actor, $sale, $found, $p, $lines, $offline, $flags);
                }
                foreach ($payments as $pay) {
                    if (($pay['momo_charge_id'] ?? null) && ! app(MomoCollections::class)->attach($pay['momo_charge_id'], $sale->id)) {
                        throw new DomainException('That mobile money payment was already used for another sale.', 'momo_used');
                    }
                    SalePayment::create(['id' => (string) Str::uuid7(), 'sale_id' => $sale->id, 'approved_by_name' => $pay['method'] === 'account' ? $creditApprovedBy : null] + $pay);
                }
                $this->tenders($actor, $sale, $payments, $customer, $offline, $flags, $receiptNo, $occurredAt);
                if ($onAccount > 0) {
                    $this->receivables->post($actor, $customer, 'pos_sale', $onAccount, $list->currency_code, 'sale', $sale->id, $receiptNo,
                        $occurredAt->copy()->startOfDay()->addDays((int) $customer->payment_terms_days), $branch->id, $occurredAt);
                    $this->receivables->applyCredits($actor, $customer);
                }

                $stockEntries = SaleStock::entries($lines, $customer?->id, $sale->id); // dishes with a recipe use up their ingredients
                $this->ledger->post($actor, $warehouse, 'sale', $stockEntries, "Sale {$receiptNo}", 'sale', $sale->id, $occurredAt, alreadyHappened: $offline);
                foreach ($this->ledger->serialAnomalies() as $problem) {
                    $flags[] = ['serial_problem', "Sold offline: {$problem}"]; // serial register to be put right
                }
                if ($offline) {
                    $expired = DB::table('stock_movements as m')->join('stock_batches as b', 'b.id', '=', 'm.batch_id')->join('products as p', 'p.id', '=', 'm.product_id')
                        ->where('m.source_type', 'sale')->where('m.source_id', $sale->id)->where('b.expires_on', '<', $occurredAt->toDateString())
                        ->get(['p.id as product_id', 'p.name', 'b.batch_no', 'b.expires_on'])->unique(fn ($r) => $r->product_id.$r->batch_no);
                    if ($expired->isNotEmpty()) {
                        $flags[] = ['expired_sold', Words::count($expired->count(), 'expired batch', 'expired batches').' sold while offline: '
                            .Words::list($expired->map(fn ($r) => "{$r->name} (batch {$r->batch_no}, expired ".Carbon::parse($r->expires_on)->format('j M Y').')')),
                            ['lines' => $expired->map(fn ($r) => ['product_id' => $r->product_id, 'product' => $r->name, 'batch' => $r->batch_no, 'expired' => $r->expires_on])->values()->all()]];
                    }
                }

                $this->recorder->audit->record($actor, $offline ? 'sale.posted_offline' : 'sale.posted', $sale, [
                    'receipt_no' => [null, $receiptNo], 'total_minor' => [null, $total], 'lines' => [null, count($lines)],
                ], null, $branch->id);
                foreach ($steps as [$step, $found]) {
                    $step->settle($actor, $sale, $warehouse, $found, $p, $lines, $offline, $flags);
                }
                $this->consignment->record($actor, $sale); // consignment stock: the consignor's share of each line
                $this->commissions->record($actor, $sale); // whoever did each line (Services staff, a van's rep) earns their commission
                $this->recorder->outbox->publish($actor, $sale, 'sale.posted', ['receipt_no' => $receiptNo, 'offline' => $offline]);
                DB::afterCommit(fn () => app(PaymentAlerts::class)->forSale($sale->id)); // MoMo / card alerts, once the sale is safely saved

                if ($offline) {
                    foreach ($flags as $flag) {
                        $this->reviews->add($actor, $flag[0], 'sale', $sale->id, "{$receiptNo}: {$flag[1]}", ($flag[2] ?? []) + ['sale_id' => $sale->id, 'receipt_no' => $receiptNo], $branch->id);
                    }
                    $negative = DB::table('stock_levels')->where('warehouse_id', $warehouse->id)
                        ->whereIn('product_id', array_map(fn ($e) => $e['product']->id, $stockEntries))->where('on_hand', '<', 0)
                        ->pluck('on_hand', 'product_id');
                    foreach ($negative as $productId => $onHand) {
                        $product = collect($stockEntries)->first(fn ($e) => $e['product']->id === $productId)['product'];
                        $this->reviews->negativeStock($actor, $product, $warehouse, (string) $onHand, "offline sale {$receiptNo}",
                            ['sale_id' => $sale->id, 'receipt_no' => $receiptNo], $branch->id);
                    }
                }

                return $sale;
            });
        } catch (UniqueConstraintViolationException) {
            $again = Sale::find($p['id']);
            if ($again && $again->payload_hash === $hash) {
                return ['sale' => $again->load('lines', 'payments'), 'replayed' => true];
            }
            throw new DomainException("Receipt number {$receiptNo} is already used on this device.", 'conflict');
        }

        return ['sale' => $sale->load('lines', 'payments'), 'replayed' => false];
    }

    /** A manual line discount the till sent: a percentage (basis points) or a lower unit price. */
    private static function manualDiscount(mixed $m, int $unitPrice, string $name): ?array
    {
        if (! is_array($m) || $m === []) {
            return null;
        }
        if (isset($m['price_minor'])) {
            $price = (int) $m['price_minor'];
            if ($price < 0 || $price >= $unitPrice) {
                throw new DomainException("{$name}: a changed price must be below the list price.");
            }

            return ['price_minor' => $price];
        }
        $bp = (int) ($m['bp'] ?? 0);
        if ($bp <= 0 || $bp > 10000) {
            throw new DomainException("{$name}: a discount is between 0.01 and 100 %.");
        }

        return ['bp' => $bp];
    }

    /**
     * Points, gift cards and store credit used to pay, and the points the customer earns. Online, a short balance is refused
     * (the whole sale rolls back); offline it is kept and flagged (the goods have gone).
     */
    private function tenders(Actor $actor, Sale $sale, array $payments, ?Customer $customer, bool $offline, array &$flags, string $receiptNo, $occurredAt): void
    {
        $uses = ModuleParts::get()->tenderUses(); // e.g. a Restaurant booking deposit spent on the bill
        foreach ($payments as $pay) {
            if (isset($uses[$pay['method']])) {
                app($uses[$pay['method']])->spend($actor, $sale, $pay, $offline, $flags);
            } elseif ($pay['method'] === 'deposit') {
                $offline ? $flags[] = ['deposit_overdrawn', "Deposit used offline but booking {$pay['reference']} is not known here"]
                    : throw new DomainException('Booking deposits are not taken here.', 'deposit_refused');
            }
            if (in_array($pay['method'], ['gift_card', 'store_credit'], true)) {
                $sv = $this->storedValues->find((string) $pay['reference']);
                if (! $sv) {
                    $offline ? $flags[] = ['stored_value_overdrawn', "Card {$pay['reference']} is not known here"] : throw new DomainException("Card {$pay['reference']} is not known.", 'stored_value_refused');

                    continue;
                }
                if ($problem = $this->storedValues->redeem($actor, $sv, $pay['amount_minor'], 'sale', $sale->id, $receiptNo, $offline, $occurredAt)) {
                    $flags[] = ['stored_value_overdrawn', "Paid with {$sv->code} offline but {$problem}"];
                }
            }
            if ($pay['method'] === 'points') {
                if (! $customer) {
                    throw new DomainException('Choose the customer whose points pay for this.', 'no_customer');
                }
                $balance = $this->loyalty->balance($customer->id);
                $min = (int) $this->settings->get('loyalty.min_redeem_points', $customer->tenant_id);
                $problem = $pay['amount_minor'] > $balance ? "{$customer->name} has only {$balance} points" : ($balance < $min ? "points can be used from {$min}" : null);
                if ($problem && ! $offline) {
                    throw new DomainException(ucfirst($problem).'.', 'points_refused');
                }
                if ($problem) {
                    $flags[] = ['points_overdrawn', "Points used offline: {$problem}"];
                }
                $this->loyalty->post($actor, $customer, 'redeem', -$pay['amount_minor'], 'sale', $sale->id, $receiptNo, $occurredAt); // 1 point = 1 pesewa
            }
        }
        if ($customer && $this->loyalty->enabled($customer->tenant_id)) {
            $paid = array_sum(array_map(fn ($x) => in_array($x['method'], ['cash', 'momo', 'card', 'account'], true) ? $x['amount_minor'] : 0, $payments));
            if (($points = $this->loyalty->pointsFor($paid)) > 0) {
                $this->loyalty->post($actor, $customer, 'earn', $points, 'sale', $sale->id, $receiptNo, $occurredAt);
                $sale->forceFill(['points_earned' => $points])->save();
            }
        }
    }

    /** @return array{0: list<array>, 1: int, 2: int} payments, paid, change */
    private function payments(array $input, int $total, ?string $tenantId = null, bool $offline = false): array
    {
        $paid = $change = 0;
        $payments = [];
        foreach ($input as $pay) {
            $method = $pay['method'] ?? '';
            if (! array_key_exists($method, SalePayment::METHODS)) {
                throw new DomainException('Unknown payment method.');
            }
            $amount = (int) ($pay['amount_minor'] ?? 0);
            $tendered = (int) ($pay['tendered_minor'] ?? $amount);
            if ($total < 0 && $method === 'cash' && $amount === $total && count($input) === 1) {
                // Distribution: only empties came back — their deposit is paid out in cash.
                $payments[] = ['method' => 'cash', 'provider' => null, 'amount_minor' => $amount, 'tendered_minor' => $amount, 'reference' => null, 'payer_phone' => null, 'status' => 'paid_out'];

                return [$payments, $amount, 0];
            }
            if ($amount <= 0) {
                throw new DomainException('Each payment must be above zero.');
            }
            if ($method === 'cash') {
                if ($tendered < $amount) {
                    throw new DomainException('Cash handed over is less than the amount applied.');
                }
                $change += $tendered - $amount;
            } else {
                $tendered = $amount;
            }
            // Restaurant: a booking deposit (its reservation number), or a delivery order the platform pays us for later.
            if ($method === 'trade_in') { // Electronics: the value of used items handed in (checked against the trade-ins above)
                $paid += $amount;
                $payments[] = ['method' => 'trade_in', 'provider' => null, 'amount_minor' => $amount, 'tendered_minor' => $amount, 'reference' => null, 'payer_phone' => null,
                    'status' => 'received_goods'];

                continue;
            }
            if ($method === 'nhis') { // checked against the patient's card and the medicines' NHIS prices (nhis())
                $paid += $amount;
                $payments[] = ['method' => 'nhis', 'provider' => null, 'amount_minor' => $amount, 'tendered_minor' => $amount, 'reference' => null, 'payer_phone' => null,
                    'status' => 'due_from_nhis'];

                continue;
            }
            if ($method === 'deposit' || $method === 'aggregator') {
                $reference = strtoupper(trim((string) ($pay['reference'] ?? '')));
                if ($method === 'aggregator' && ! array_key_exists((string) ($pay['provider'] ?? ''), SalePayment::PLATFORMS)) {
                    throw new DomainException('Choose the delivery app.');
                }
                if (strlen($reference) < 2) {
                    throw new DomainException($method === 'deposit' ? 'Enter the booking number.' : 'Enter the delivery app’s order number.');
                }
                $paid += $amount;
                $payments[] = ['method' => $method, 'provider' => $method === 'aggregator' ? $pay['provider'] : null, 'amount_minor' => $amount, 'tendered_minor' => $amount,
                    'reference' => mb_substr($reference, 0, 80), 'payer_phone' => null, 'status' => $method === 'deposit' ? 'redeemed' : 'due_from_platform'];

                continue;
            }
            if (in_array($method, ['account', 'points', 'gift_card', 'store_credit'], true)) {
                $code = $method === 'gift_card' || $method === 'store_credit' ? strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) ($pay['reference'] ?? ''))) : null;
                if (($method === 'gift_card' || $method === 'store_credit') && strlen((string) $code) < 6) {
                    throw new DomainException('Enter the card code.');
                }
                $paid += $amount;
                $payments[] = ['method' => $method, 'provider' => null, 'amount_minor' => $amount, 'tendered_minor' => $amount,
                    'reference' => $code, 'payer_phone' => null, 'status' => $method === 'account' ? 'on_account' : 'redeemed'];

                continue;
            }
            $reference = trim((string) ($pay['reference'] ?? ''));
            if ($method === 'momo' && $tenantId && ! empty($pay['momo_charge_id'])) {
                // Paid through a payment request: the provider confirmed it, so it is "verified" with its transaction id.
                $paid += $amount;
                $payments[] = ['method' => 'momo', 'amount_minor' => $amount, 'tendered_minor' => $amount] + app(MomoCollections::class)->forSale($tenantId, (string) $pay['momo_charge_id'], $amount);

                continue;
            }
            if ($method === 'momo' && $tenantId && ! $offline && app(MomoCollections::class)->mode($tenantId) === 'prompt_only') {
                throw new DomainException('Mobile money is taken with a payment request to the customer’s phone here (Setup → Settings → Mobile money).', 'momo_request_required');
            }
            if ($method === 'momo') {
                if (! array_key_exists($pay['provider'] ?? '', SalePayment::MOMO_PROVIDERS)) {
                    throw new DomainException('Choose the mobile money network.');
                }
                if (strlen($reference) < 4) {
                    throw new DomainException('Enter the mobile money transaction ID from the confirmation message.');
                }
            }
            $paid += $amount;
            $payments[] = [
                'method' => $method,
                'provider' => $method === 'cash' ? null : ($pay['provider'] ?? null),
                'amount_minor' => $amount,
                'tendered_minor' => $tendered,
                'reference' => $reference ?: null,
                'payer_phone' => isset($pay['payer_phone']) ? preg_replace('/[^0-9+]/', '', (string) $pay['payer_phone']) : null,
                'status' => $method === 'cash' ? 'received' : 'confirmed_by_cashier',
            ];
        }
        if ($paid !== $total) {
            throw new DomainException('Payments must add up exactly to the sale total.', 'payment_mismatch');
        }

        return [$payments, $paid, $change];
    }

    private function canonical(array $p): array
    {
        $keep = fn (array $a, array $keys) => array_intersect_key($a, array_flip($keys));
        $out = $keep($p, ['id', 'device_seq', 'occurred_at', 'price_list_id', 'shift_id', 'customer_id', 'coupon_code', 'sale_discount_bp', 'dining_order_id', 'tip_minor', 'trade_ins']);
        $out['lines'] = array_map(fn ($l) => $keep($l, ['product_id', 'product_uom_id', 'qty', 'unit_price_minor', 'line_total_minor', 'manual', 'dining_item_id', 'service_charge', 'serials',
            'staff_id', 'service_pass_id', 'pass_item', 'appointment_id']), $p['lines'] ?? []);
        $out['payments'] = array_map(fn ($x) => array_map('strval', $keep($x, ['method', 'provider', 'amount_minor', 'tendered_minor', 'reference'])), $p['payments'] ?? []);
        array_walk_recursive($out, fn (&$v) => $v = (string) $v);
        ksort($out);

        return $out;
    }

    /**
     * What an offline sale charged against today's price, naming each line: "TM INJECTION (line 2): 2 BOX at GH₵ 12.00
     * each; the price now is GH₵ 15.00". Several lines are listed by name; the rest are counted.
     *
     * @param  list<array<string, mixed>>  $diffs
     */
    public static function priceDiffSummary(array $diffs, string $currency): string
    {
        $one = fn (array $d) => "{$d['product']}".(isset($d['line']) ? " (line {$d['line']})" : '').': '
            .(isset($d['qty']) ? Words::qty($d['qty'], $d['unit'] ?? null).' at ' : '').Money::display((int) $d['charged_minor'], $currency)
            .(isset($d['qty']) ? ' each' : '').'; '.($d['current_minor'] === null ? 'it has no price now' : 'the price now is '.Money::display((int) $d['current_minor'], $currency));
        if (count($diffs) === 1) {
            return Words::fit('sold at an old price: '.$one($diffs[0]), 230);
        }

        return Words::fit(Words::count(count($diffs), 'line').' sold at old prices: '.Words::list(array_map($one, $diffs), 2), 230);
    }
}
