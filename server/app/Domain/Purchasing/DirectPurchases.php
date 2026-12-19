<?php

namespace App\Domain\Purchasing;

use App\Domain\Payables\BillService;
use App\Domain\Payables\SupplierPaymentService;
use App\Domain\Pricing\PricingRules;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Account;
use App\Models\DirectPurchase;
use App\Models\DirectPurchaseLine;
use App\Models\Price;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupplierProduct;
use App\Models\Tenant;
use App\Models\Warehouse;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\Qty;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Direct purchases (owner request 2026-11-05): goods that arrive with a supplier's invoice and no purchase order. One
 * document with the invoice's details, batches, expiry dates, prices (with or without tax) and new selling prices;
 * posting makes the usual documents behind it, so stock, the supplier's account, VAT and the money all come out right:
 *
 *  - paid: goods received, a supplier bill and a payment from the chosen account;
 *  - credit: goods received and a bill, due on the date given;
 *  - consignment: goods received at no cost (they stay the supplier's); each sale owes the agreed cost per unit, and
 *    that is billed when settled. A product is either own stock or consigned, so stock of our own refuses it.
 *
 * VAT, discounts, free goods and delivery are taken as the paper shows them (SupplierInvoiceMaths), and the result must
 * agree with the printed total. Small invoices that agree post directly; above Settings → Purchasing, or where the
 * figures differ, they go to a manager, who may not approve their own and says why a difference is accepted. After
 * posting, prices, VAT, discounts and what was paid are put right with PurchaseCorrections; quantities go back as a
 * return to the supplier.
 */
final class DirectPurchases
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz, private readonly DocumentNumbers $numbers,
        private readonly GoodsReceiptService $receipts, private readonly BillService $bills, private readonly SupplierPaymentService $payments,
        private readonly Settings $settings, private readonly PricingRules $pricing) {}

    /**
     * @param  array{supplier_id: string, warehouse_id: string, invoice_no: string, invoice_date: string, due_on?: ?string, settlement: string, tax_mode?: string, prices_include_tax?: bool,
     *     discount?: ?string, charges?: string|float|null, printed_tax?: string|float|null, printed_total?: string|float|null, price_list_id?: ?string, account_id?: ?string, method?: ?string, reference?: ?string, note?: ?string, attachments?: list<string>,
     *     lines: list<array{product_uom_id: string, qty: string|float, unit_price: string|float, free_qty?: string|float|null, discount?: ?string, tax_group_id?: ?string, batch_no?: ?string, expires_on?: ?string,
     *     supplier_sku?: ?string, sell_uom_id?: ?string, new_price?: string|float|null}>}  $d
     */
    public function save(Actor $actor, DirectPurchase $doc, array $d): DirectPurchase
    {
        $warehouse = Warehouse::find($d['warehouse_id'] ?? null) ?? throw new DomainException('Choose the store.');
        // Waiting for approval, it can still be corrected (owner 2026-11-10: no typing it all again): by whoever made or
        // sent it, or by an approver for the store. It stays waiting; the correction is audited.
        $correcting = $doc->exists && $doc->status === 'submitted';
        if ($correcting) {
            if (! $this->mayCorrect($actor, $doc, $warehouse)) {
                throw new AccessDenied('Only the person who prepared it, or an approver for the store, can correct it while it waits for approval.');
            }
        } else {
            $this->require($actor, 'purchasing.direct', $warehouse);
            if ($doc->exists && $doc->status !== 'draft') {
                throw new DomainException("{$doc->number} is {$this->statusWord($doc)}: it can no longer be changed.");
            }
        }
        $supplier = Supplier::find($d['supplier_id'] ?? null) ?? throw new DomainException('Choose the supplier.');
        $settlement = (string) ($d['settlement'] ?? '');
        if (! array_key_exists($settlement, DirectPurchase::SETTLEMENTS)) {
            throw new DomainException('Choose how this is paid.');
        }
        $invoice = mb_substr(trim((string) ($d['invoice_no'] ?? '')), 0, 60);
        if ($invoice === '') {
            throw new DomainException('Enter the supplier’s invoice number.');
        }
        $date = Carbon::parse($d['invoice_date'] ?? now());
        if ($date->isAfter(now()->endOfDay())) {
            throw new DomainException('An invoice cannot be dated in the future.');
        }
        $this->refuseDuplicate($supplier, $invoice, $doc);
        $currency = Tenant::find($actor->tenantId)->currency_code;
        $mode = self::taxMode($d);
        $account = null;
        if ($settlement === 'paid') {
            $account = Account::find($d['account_id'] ?? null) ?? throw new DomainException('Choose the account it was paid from.');
            if (! array_key_exists((string) ($d['method'] ?? ''), SupplierPayment::METHODS)) {
                throw new DomainException('Choose how the supplier was paid.');
            }
        }
        $list = ($d['price_list_id'] ?? null) ? PriceList::find($d['price_list_id']) : PriceList::where('is_default', true)->first();
        $lines = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $lines[] = $this->line($l, $i + 1, $currency);
        }
        if ($lines === []) {
            throw new DomainException('Add the products on the invoice.');
        }
        $discount = trim((string) ($d['discount'] ?? '')) ?: null;
        $sum = SupplierInvoiceMaths::work(array_column($lines, 'calc'), $mode, $discount, SupplierInvoiceMaths::money($d['charges'] ?? null, $currency) ?? 0, $currency);
        $lines = array_map(fn ($l, $w) => $this->priced($l, $w), $lines, $sum['lines']);
        $printed = SupplierInvoiceMaths::money($d['printed_total'] ?? null, $currency);
        $printedTax = SupplierInvoiceMaths::money($d['printed_tax'] ?? null, $currency);

        return $this->recorder->transaction(function () use ($actor, $doc, $d, $warehouse, $supplier, $settlement, $invoice, $date, $mode, $discount, $sum, $account, $list, $lines, $printed, $printedTax, $currency, $correcting) {
            $new = ! $doc->exists;
            if ($new) {
                $doc->forceFill(['tenant_id' => $actor->tenantId, 'number' => $this->numbers->next($actor->tenantId, 'direct_purchase'), 'status' => 'draft',
                    'currency_code' => $currency, 'created_by' => $actor->id, 'created_by_name' => $actor->name]);
            }
            $doc->forceFill(['settlement' => $settlement, 'supplier_id' => $supplier->id, 'branch_id' => $warehouse->branch_id, 'warehouse_id' => $warehouse->id,
                'invoice_no' => $invoice, 'invoice_date' => $date->toDateString(), 'due_on' => $settlement === 'credit' && ! empty($d['due_on']) ? Carbon::parse($d['due_on'])->toDateString() : null,
                'tax_mode' => $mode, 'prices_include_tax' => $mode === 'included', 'discount' => $discount, 'discount_minor' => $sum['discount'], 'charges_minor' => $sum['charges'],
                'price_list_id' => $list?->id, 'printed_total_minor' => $printed, 'printed_tax_minor' => $printedTax, 'account_id' => $account?->id,
                'method' => $settlement === 'paid' ? $d['method'] : null, 'reference' => $settlement === 'paid' ? (mb_substr(trim((string) ($d['reference'] ?? '')), 0, 80) ?: null) : null,
                'attachments' => array_values($d['attachments'] ?? []), 'note' => trim((string) ($d['note'] ?? '')) ?: null,
                'net_minor' => $sum['net'], 'tax_minor' => $sum['tax'], 'total_minor' => $sum['total']]);
            $this->recorder->save($actor, $doc, match (true) {
                $new => 'direct_purchase.created',
                $correcting => 'direct_purchase.corrected',
                default => 'direct_purchase.updated',
            }, $correcting ? "Corrected while waiting for approval ({$invoice} from {$supplier->name})" : "{$invoice} from {$supplier->name}", $warehouse->branch_id);
            DirectPurchaseLine::where('direct_purchase_id', $doc->id)->delete();
            foreach ($lines as $l) {
                (new DirectPurchaseLine)->forceFill($l + ['tenant_id' => $doc->tenant_id, 'direct_purchase_id' => $doc->id])->save();
            }

            return $doc->fresh('lines');
        });
    }

    /** How the invoice shows VAT; a caller that knows only "prices include tax" (an older form) means one of the other two. */
    private static function taxMode(array $d): string
    {
        $mode = array_key_exists('tax_mode', $d) ? (string) $d['tax_mode'] : (($d['prices_include_tax'] ?? false) ? 'included' : 'added');
        if (! isset(SupplierInvoiceMaths::MODES[$mode])) {
            throw new DomainException('Choose how the invoice shows VAT: not charged, added on top, or already in the prices.', 'tax_mode');
        }

        return $mode;
    }

    /**
     * The invoice as it is typed, worked out all three ways (see SupplierInvoiceMaths::preview). Lines without a product,
     * quantity or price yet are left out.
     *
     * @return array{worked: ?array, problems: list<string>, missing: ?string, suggestion: ?array, line_costs: array<int, int>}
     */
    public function preview(array $d, string $currency): array
    {
        $calc = [];
        foreach (array_values($d['lines'] ?? []) as $i => $l) {
            $product = ($l['product_uom_id'] ?? null) ? ProductUom::with('product')->find($l['product_uom_id'])?->product : null;
            $qty = is_numeric($l['qty'] ?? null) ? Qty::toMilli((string) $l['qty']) : 0;
            if ($product && $qty > 0 && is_numeric($l['unit_price'] ?? null)) {
                $free = is_numeric($l['free_qty'] ?? null) ? max(0, Qty::toMilli((string) $l['free_qty'])) : 0;
                $calc[$i] = ['name' => $product->name, 'qty' => $qty, 'free' => $free, 'price' => Money::toMinor((string) $l['unit_price'], $currency), 'discount' => $l['discount'] ?? null,
                    'rates' => SupplierInvoiceMaths::rates(($l['tax_group_id'] ?? null) ?: $product->tax_group_id)];
            }
        }
        if ($calc === []) {
            return ['worked' => null, 'problems' => [], 'missing' => null, 'suggestion' => null, 'line_costs' => []];
        }
        $p = SupplierInvoiceMaths::preview(array_values($calc), (string) ($d['tax_mode'] ?? ''), $d['discount'] ?? null, SupplierInvoiceMaths::money($d['charges'] ?? null, $currency) ?? 0, $currency,
            SupplierInvoiceMaths::money($d['printed_total'] ?? null, $currency), SupplierInvoiceMaths::money($d['printed_tax'] ?? null, $currency));
        $costs = [];
        foreach (array_keys($calc) as $n => $i) {
            if ($p['worked']) {
                $costs[$i] = Qty::divRound($p['worked']['lines'][$n]['net'] * 1000, $calc[$i]['qty'] + $calc[$i]['free']);
            }
        }

        return $p + ['line_costs' => $costs];
    }

    /** @return array<string, mixed> a line checked, with what SupplierInvoiceMaths needs under "calc" */
    private function line(array $l, int $no, string $currency): array
    {
        $unit = ProductUom::with('uom')->find($l['product_uom_id'] ?? null) ?? throw new DomainException("Line {$no}: choose the product and unit.");
        $product = Product::findOrFail($unit->product_id);
        if ($product->track_serials) {
            throw new DomainException("{$product->name} has serial numbers: receive it on Goods received, where each number is entered.");
        }
        $qty = Qty::toMilli((string) ($l['qty'] ?? '0'));
        if ($qty <= 0) {
            throw new DomainException("{$product->name}: enter the quantity.");
        }
        $price = Money::toMinor((string) ($l['unit_price'] ?? ''), $currency);
        if ($price < 0) {
            throw new DomainException("{$product->name}: the price cannot be negative.");
        }
        $free = Qty::toMilli((string) (($l['free_qty'] ?? null) ?: '0'));
        if ($free < 0) {
            throw new DomainException("{$product->name}: the free quantity cannot be negative.");
        }
        $groupId = ($l['tax_group_id'] ?? null) ?: $product->tax_group_id;
        $discount = trim((string) ($l['discount'] ?? '')) ?: null;
        $batch = trim((string) ($l['batch_no'] ?? ''));
        $expires = ($l['expires_on'] ?? null) ? Carbon::parse($l['expires_on'])->toDateString() : null;
        if ($product->track_batches && ($batch === '' || ! $expires)) {
            throw new DomainException("{$product->name}: enter the batch number and expiry date from the pack.", 'batch_required');
        }
        if ($expires && $expires < now()->toDateString()) {
            throw new DomainException("{$product->name}: batch {$batch} has already expired; do not receive it.", 'expired_stock');
        }
        $newPrice = isset($l['new_price']) && $l['new_price'] !== '' ? Money::toMinor((string) $l['new_price'], $currency) : null;
        if ($newPrice !== null && $newPrice <= 0) {
            throw new DomainException("{$product->name}: enter a selling price above zero, or leave it empty.");
        }
        $sell = ($l['sell_uom_id'] ?? null) ? ProductUom::where('product_id', $product->id)->find($l['sell_uom_id']) : null;

        return ['calc' => ['name' => $product->name, 'qty' => $qty, 'price' => $price, 'discount' => $discount, 'rates' => SupplierInvoiceMaths::rates($groupId)],
            'line_no' => $no, 'product_id' => $product->id, 'product_uom_id' => $unit->id, 'qty' => Qty::format($qty), 'free_qty' => Qty::format($free), 'unit_price_minor' => $price,
            'discount' => $discount, 'tax_group_id' => $groupId,
            'batch_no' => $batch !== '' ? mb_substr($batch, 0, 60) : null, 'expires_on' => $expires, 'supplier_sku' => mb_substr(trim((string) ($l['supplier_sku'] ?? '')), 0, 60) ?: null,
            'sell_uom_id' => $newPrice !== null ? ($sell?->id ?? $unit->id) : null, 'new_price_minor' => $newPrice];
    }

    /** The line with its share of the invoice: the cost per unit is what was paid, spread over the free goods too. */
    private function priced(array $l, array $w): array
    {
        unset($l['calc']);

        return $l + ['unit_cost_minor' => Qty::divRound($w['net'] * 1000, Qty::toMilli($l['qty']) + Qty::toMilli($l['free_qty'])), 'discount_minor' => $w['discount'],
            'net_minor' => $w['net'], 'tax_minor' => $w['tax'], 'total_minor' => $w['total'], 'tax_breakdown' => $w['breakdown']];
    }

    /** The same invoice number from the same supplier twice would pay it twice. */
    private function refuseDuplicate(Supplier $supplier, string $invoice, DirectPurchase $doc): void
    {
        $again = DirectPurchase::where('supplier_id', $supplier->id)->whereRaw('lower(invoice_no) = lower(?)', [$invoice])->where('status', '<>', 'cancelled')
            ->when($doc->exists, fn ($q) => $q->whereKeyNot($doc->id))->value('number')
            ?? SupplierBill::where('supplier_id', $supplier->id)->whereRaw('lower(supplier_invoice_no) = lower(?)', [$invoice])->value('number');
        if ($again) {
            throw new DomainException("Invoice {$invoice} from {$supplier->name} is already entered ({$again}).", 'duplicate_invoice');
        }
    }

    public function submit(Actor $actor, DirectPurchase $doc): DirectPurchase
    {
        $this->require($actor, 'purchasing.direct', $doc->warehouse);
        if ($doc->status !== 'draft') {
            throw new DomainException('Only a draft can be sent for approval.');
        }
        $doc->forceFill(['status' => 'submitted', 'submitted_by' => $actor->id, 'submitted_by_name' => $actor->name, 'submitted_at' => now()]);

        return $this->recorder->save($actor, $doc, 'direct_purchase.submitted', $doc->invoice_no, $doc->branch_id);
    }

    public function cancel(Actor $actor, DirectPurchase $doc, string $reason): DirectPurchase
    {
        $this->require($actor, 'purchasing.direct', $doc->warehouse);
        if (! $doc->isOpen() || trim($reason) === '') {
            throw new DomainException(trim($reason) === '' ? 'Give the reason.' : 'Only a draft or one waiting for approval can be cancelled.');
        }
        $doc->forceFill(['status' => 'cancelled', 'reason' => mb_substr(trim($reason), 0, 255)]);

        return $this->recorder->save($actor, $doc, 'direct_purchase.cancelled', $reason, $doc->branch_id);
    }

    /** @return list<string> where the purchase differs from the paper */
    public function differences(DirectPurchase $doc): array
    {
        return SupplierInvoiceMaths::differences($doc->tax_mode, $doc->total_minor, $doc->tax_minor, $doc->lines()->count(), $doc->printed_total_minor, $doc->printed_tax_minor, $doc->currency_code);
    }

    /** Something to copy from the paper first (nobody can let that through), or null. */
    public function missing(DirectPurchase $doc): ?string
    {
        return SupplierInvoiceMaths::missing($doc->tax_mode, $doc->printed_total_minor, $doc->printed_tax_minor);
    }

    /** Above the limit, or figures that differ from the paper: someone who may approve and did not prepare it. A reason why not, or null. */
    public function whyNotPost(Actor $actor, DirectPurchase $doc): ?string
    {
        if ($missing = $this->missing($doc)) {
            return $missing;
        }
        $limit = (int) $this->settings->get('purchasing.direct_approval_minor', $doc->tenant_id);
        $differs = $this->differences($doc) !== [];
        if ($doc->total_minor <= $limit && ! $differs) {
            return null;
        }
        if ($doc->status === 'draft') {
            return $differs ? 'It does not agree with the invoice: correct it, or send it for approval if the paper itself is wrong.' : 'Above the limit: send it for approval.';
        }
        if (! $actor->user || ! $this->authz->allows($actor->user, 'purchasing.direct.approve', $doc->warehouse)) {
            return 'A manager must approve this.';
        }
        if (in_array($actor->id, array_filter([$doc->created_by, $doc->submitted_by]), true)) {
            return 'Someone else must approve it: nobody approves their own.';
        }

        return null;
    }

    /** What is worth a second look before posting: list of warnings. */
    public function warnings(DirectPurchase $doc): array
    {
        $out = $this->differences($doc);
        $months = (int) $this->settings->get('purchasing.short_dated_months', $doc->tenant_id);
        $minMargin = (int) $this->settings->get('purchasing.direct_min_margin_pct', $doc->tenant_id);
        $soon = now()->addMonths($months)->toDateString();
        foreach ($doc->lines()->with('product', 'unit', 'sellUnit')->get() as $l) {
            if ($months > 0 && $l->expires_on && $l->expires_on->toDateString() < $soon) {
                $out[] = "{$l->product->name}: batch {$l->batch_no} expires ".$l->expires_on->format('j M Y').", within {$months} months.";
            }
            if ($l->batch_no && ! $l->product->track_batches) {
                $out[] = "{$l->product->name} does not track batches: batch {$l->batch_no} stays on this document only.";
            }
            $margin = self::margin($l);
            if ($margin !== null && $margin < $minMargin) {
                $out[] = "{$l->product->name}: margin {$margin}% at the new price, below {$minMargin}%.";
            }
        }

        return $out;
    }

    /** Profit as a percentage of the new selling price, before tax on the cost side; null without a new price. */
    public static function margin(DirectPurchaseLine $l): ?int
    {
        if ($l->new_price_minor === null || ! $l->sellUnit || ! $l->unit) {
            return null;
        }
        $cost = $l->unit_cost_minor * (float) $l->sellUnit->factor / (float) $l->unit->factor;

        return (int) round(($l->new_price_minor - $cost) * 100 / $l->new_price_minor);
    }

    /** @param  ?string  $reason  why figures that differ from the paper are accepted (an approver only) */
    public function post(Actor $actor, DirectPurchase $doc, ?string $reason = null): DirectPurchase
    {
        $this->require($actor, 'purchasing.direct', $doc->warehouse);
        if (! $doc->isOpen()) {
            throw new DomainException("{$doc->number} is finished.");
        }
        if ($why = $this->whyNotPost($actor, $doc)) {
            throw new DomainException($why, 'approval_needed');
        }
        $reason = trim((string) $reason) ?: null;

        return $this->recorder->transaction(function () use ($actor, $doc, $reason) {
            $doc = DirectPurchase::with('supplier', 'branch', 'lines.product')->lockForUpdate()->findOrFail($doc->id);
            if (! $doc->isOpen()) {
                throw new DomainException("{$doc->number} is finished.");
            }
            $differs = $this->differences($doc) !== [];
            if ($differs && $reason === null) {
                throw new DomainException('Say why it is accepted although it differs from the invoice.', 'reason_needed');
            }
            $this->refuseDuplicate($doc->supplier, $doc->invoice_no, $doc);
            $consignment = $doc->settlement === 'consignment';
            if ($consignment) {
                foreach ($doc->lines as $l) {
                    $this->makeConsigned($actor, $doc, $l);
                }
            }
            $grn = $this->receipts->receive($actor, null, ['warehouse_id' => $doc->warehouse_id, 'supplier_id' => $doc->supplier_id, 'supplier_ref' => $doc->invoice_no,
                'note' => "{$doc->number}", 'lines' => $doc->lines->map(fn (DirectPurchaseLine $l) => ['product_uom_id' => $l->product_uom_id, 'qty' => self::arrived($l),
                    'unit_cost_minor' => $consignment ? 0 : $l->unit_cost_minor, 'batch_no' => $l->batch_no, 'expires_on' => $l->expires_on?->toDateString()])->all()], authorised: true);
            $links = ['goods_receipt_id' => $grn->id];
            if (! $consignment) {
                $received = DB::table('goods_receipt_lines')->where('goods_receipt_id', $grn->id)->orderBy('line_no')->pluck('id');
                $bill = $this->bills->create($actor, $doc->supplier, $doc->branch, ['supplier_invoice_no' => $doc->invoice_no, 'bill_date' => $doc->invoice_date->toDateString(),
                    'due_on' => $doc->settlement === 'paid' ? $doc->invoice_date->toDateString() : $doc->due_on?->toDateString(), 'note' => $doc->number,
                    'tax_mode' => $doc->tax_mode, 'discount' => $doc->discount, 'charges_minor' => $doc->charges_minor, 'printed_total_minor' => $doc->printed_total_minor, 'printed_tax_minor' => $doc->printed_tax_minor,
                    'lines' => $doc->lines->values()->map(fn (DirectPurchaseLine $l, $i) => ['goods_receipt_line_id' => $received[$i], 'qty' => self::arrived($l), 'free_qty' => (string) $l->free_qty,
                        'price_minor' => $l->unit_price_minor, 'discount' => $l->discount, 'tax_group_id' => $l->tax_group_id, 'rates' => $this->rates($l)])->all()], authorised: true);
                $links['supplier_bill_id'] = $bill->id;
                if ($doc->settlement === 'paid') {
                    $links['supplier_payment_id'] = $this->payments->pay($actor, $doc->supplier, $doc->branch, Account::findOrFail($doc->account_id), $doc->method, $bill->total_minor,
                        $doc->reference, $doc->invoice_date->toDateString(), [$bill->id], $doc->number, withhold: false, authorised: true)->id;
                }
            }
            foreach ($doc->lines as $l) {
                $this->remember($doc, $l);
                $this->newPrice($actor, $doc, $l);
            }
            $this->rememberTaxMode($actor, $doc->supplier, $doc->tax_mode);
            $doc->forceFill($links + ['mismatch_reason' => $differs ? mb_substr($reason, 0, 255) : null, 'status' => 'posted', 'posted_by' => $actor->id, 'posted_by_name' => $actor->name, 'posted_at' => now()]);

            return $this->recorder->save($actor, $doc, 'direct_purchase.posted', "{$doc->invoice_no}: {$doc->total_minor}", $doc->branch_id);
        });
    }

    /** The rates the line was worked out with (kept from saving, should a rate change before it is posted). */
    private function rates(DirectPurchaseLine $l): array
    {
        return array_map(fn ($b) => ['code' => $b['code'], 'name' => $b['name'], 'rate_bp' => (int) $b['rate_bp']], $l->tax_breakdown ?? []);
    }

    /** What came in: the quantity paid for and the free goods. */
    private static function arrived(DirectPurchaseLine $l): string
    {
        return Qty::format(Qty::toMilli((string) $l->qty) + Qty::toMilli((string) $l->free_qty));
    }

    /** Their next invoice starts with the same choice (suppliers change only at head office). */
    private function rememberTaxMode(Actor $actor, Supplier $supplier, string $mode): void
    {
        if ($supplier->invoice_tax_mode !== $mode && config('erp.node.role') !== 'branch') {
            $this->recorder->save($actor, $supplier->forceFill(['invoice_tax_mode' => $mode]), 'supplier.invoice_vat_remembered');
        }
    }

    /**
     * Consigned stock has no cost of ours, so it cannot share a product with stock that has: the average would be wrong
     * for both. The product is the supplier's from here on, at the agreed cost per base unit.
     */
    private function makeConsigned(Actor $actor, DirectPurchase $doc, DirectPurchaseLine $l): void
    {
        $product = Product::lockForUpdate()->findOrFail($l->product_id);
        if ($product->consignor_id && $product->consignor_id !== $doc->supplier_id) {
            throw new DomainException("{$product->name} is already on consignment from another supplier.");
        }
        $own = DB::table('stock_levels')->where('product_id', $product->id)->where('on_hand', '>', 0)->exists();
        if (! $product->consignor_id && $own) {
            throw new DomainException("{$product->name}: there is stock of your own, and a product is either your own or consigned. Sell it first, or enter this as a purchase.", 'own_stock');
        }
        $unit = ProductUom::findOrFail($l->product_uom_id);
        $product->forceFill(['consignor_id' => $doc->supplier_id, 'consignment_bp' => null, 'consignment_cost_minor' => (int) round($l->unit_cost_minor / (float) $unit->factor)]);
        $this->recorder->save($actor, $product, 'product.consignment_set', "{$doc->number} from {$doc->supplier->name}");
    }

    /** The supplier's code for the item and what it last cost, for the next order or scan. */
    private function remember(DirectPurchase $doc, DirectPurchaseLine $l): void
    {
        $row = SupplierProduct::firstOrNew(['supplier_id' => $doc->supplier_id, 'product_uom_id' => $l->product_uom_id], ['product_id' => $l->product_id]);
        $row->last_cost_minor = $l->unit_cost_minor;
        $row->supplier_sku = $l->supplier_sku ?? $row->supplier_sku;
        $row->save();
    }

    private function newPrice(Actor $actor, DirectPurchase $doc, DirectPurchaseLine $l): void
    {
        if ($l->new_price_minor === null || ! $doc->price_list_id) {
            return;
        }
        $list = PriceList::findOrFail($doc->price_list_id);
        $unit = ProductUom::findOrFail($l->sell_uom_id);
        $price = Price::where('price_list_id', $list->id)->where('product_uom_id', $unit->id)->where('min_qty', 1)->whereNull('starts_at')->whereNull('ends_at')->first();
        if ($price?->amount_minor !== $l->new_price_minor) {
            $this->pricing->setPrice($actor, $l->product, $unit, $list, $price, $l->new_price_minor, "From {$doc->number} ({$doc->invoice_no})", 'price.set_on_purchase', byHand: true);
        } else {
            $price->markSetByHand(); // the same price, chosen again: the rules leave it
            $price->saveQuietly();
        }
    }

    /** Waiting for approval: who may still correct it. */
    public function mayCorrect(Actor $actor, DirectPurchase $doc, ?Warehouse $warehouse = null): bool
    {
        $warehouse ??= $doc->warehouse;
        if (! $actor->user || $doc->status !== 'submitted' || ! $warehouse) {
            return false;
        }
        $own = in_array($actor->id, array_filter([$doc->created_by, $doc->submitted_by]), true) && $this->authz->allows($actor->user, 'purchasing.direct', $warehouse);

        return $own || $this->authz->allows($actor->user, 'purchasing.direct.approve', $warehouse);
    }

    private function statusWord(DirectPurchase $doc): string
    {
        return mb_strtolower(DirectPurchase::STATUSES[$doc->status] ?? $doc->status);
    }

    private function require(Actor $actor, string $permission, Warehouse $warehouse): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission, $warehouse)) {
            throw new AccessDenied;
        }
    }
}
