<?php

namespace App\Domain\Payables;

use App\Domain\Pricing\TaxCalculator;
use App\Domain\Purchasing\SupplierInvoiceMaths;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\DirectPurchase;
use App\Models\PurchaseCorrection;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use App\Models\SupplierPayment;
use App\Models\SupplierProduct;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;

/**
 * "Correct" on a posted supplier bill or direct purchase (owner 2026-12-19): the VAT, a discount, a price or what was
 * really paid was entered wrongly. The document itself is never edited. A correction bill holds the difference, so the
 * supplier's account and the VAT come right; the cost of the goods follows (LandedCostService::forBill); and where the
 * payment was recorded wrongly, a second payment entry holds that difference. Quantities are not corrected here: goods
 * go back with a return to the supplier.
 */
final class PurchaseCorrections
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz, private readonly BillService $bills,
        private readonly SupplierLedger $ledger, private readonly SupplierPaymentService $payments) {}

    /**
     * The bill as it stands now: as entered, or as last corrected.
     *
     * @return array{tax_mode: string, discount: ?string, discount_minor: int, charges_minor: int, printed_total_minor: ?int, printed_tax_minor: ?int, net: int, tax: int, total: int, paid: ?int,
     *     lines: array<string, array{price_minor: int, discount: ?string, tax_group_id: ?string, net: int, tax: int, total: int, breakdown: list<array>, listed_net: int}>}
     */
    public function state(SupplierBill $bill): array
    {
        $last = PurchaseCorrection::where('supplier_bill_id', $bill->id)->orderByDesc('created_at')->orderByDesc('id')->first();
        if ($last) {
            return $last->after;
        }
        $purchase = $this->purchase($bill);
        $lines = [];
        foreach ($bill->lines as $l) {
            $price = $l->price_minor ?? $l->unit_cost_minor;
            $listed = TaxCalculator::line(Qty::divRound(self::paidFor($l) * $price, 1000), $l->tax_breakdown ?? [], $bill->tax_mode === 'included');
            $lines[$l->id] = ['price_minor' => $price, 'discount' => $l->discount, 'tax_group_id' => $l->tax_group_id, 'net' => $l->net_minor, 'tax' => $l->tax_minor,
                'total' => $l->total_minor, 'breakdown' => $l->tax_breakdown ?? [], 'listed_net' => $listed['net']];
        }

        return ['tax_mode' => $bill->tax_mode, 'discount' => $bill->discount, 'discount_minor' => $bill->discount_minor, 'charges_minor' => $bill->charges_minor,
            'printed_total_minor' => $bill->printed_total_minor, 'printed_tax_minor' => $bill->printed_tax_minor, 'net' => $bill->net_minor, 'tax' => $bill->tax_minor,
            'total' => $bill->total_minor, 'paid' => $purchase?->supplier_payment_id ? (int) $purchase->supplierPayment->amount_minor : null, 'lines' => $lines];
    }

    /** Whether this person may correct it: an approver, on a posted bill that is not itself a correction. */
    public function may(Actor $actor, SupplierBill $bill): bool
    {
        if ($bill->status !== 'posted' || $bill->corrects_bill_id || ! $actor->user || config('erp.node.role') === 'branch') {
            return false;
        }
        $purchase = $this->purchase($bill);

        return $purchase ? $this->authz->allows($actor->user, 'purchasing.direct.approve', $purchase->warehouse)
            : $this->authz->allows($actor->user, 'payables.approve', $bill->branch);
    }

    /** The corrected figures as they are typed, against the paper. Same answer as SupplierInvoiceMaths::preview. */
    public function preview(SupplierBill $bill, array $d): array
    {
        return SupplierInvoiceMaths::preview($this->calc($bill, $d), (string) ($d['tax_mode'] ?? ''), $d['discount'] ?? null,
            SupplierInvoiceMaths::money($d['charges'] ?? null, $bill->currency_code) ?? 0, $bill->currency_code,
            SupplierInvoiceMaths::money($d['printed_total'] ?? null, $bill->currency_code), SupplierInvoiceMaths::money($d['printed_tax'] ?? null, $bill->currency_code));
    }

    /**
     * @param  array{tax_mode: string, discount?: ?string, charges?: string|null, printed_total: string, printed_tax?: string|null, paid?: string|null, reason: string,
     *     lines: array<string, array{price?: string, discount?: ?string, tax_group_id?: ?string}>}  $d  lines by bill line id; paid: what really left us (a purchase paid on delivery)
     */
    public function correct(Actor $actor, SupplierBill $bill, array $d): PurchaseCorrection
    {
        if (! $this->may($actor, $bill)) {
            throw new AccessDenied('An approver corrects a posted purchase or bill.');
        }
        $reason = mb_substr(trim((string) ($d['reason'] ?? '')), 0, 255);
        if ($reason === '') {
            throw new DomainException('Say what was wrong.');
        }

        return $this->recorder->transaction(function () use ($actor, $bill, $d, $reason) {
            $bill = SupplierBill::with('lines')->lockForUpdate()->findOrFail($bill->id);
            $purchase = $this->purchase($bill);
            $cur = $bill->currency_code;
            $before = $this->state($bill);
            $mode = (string) ($d['tax_mode'] ?? '');
            $printedTotal = SupplierInvoiceMaths::money($d['printed_total'] ?? null, $cur);
            $printedTax = SupplierInvoiceMaths::money($d['printed_tax'] ?? null, $cur);
            $discount = trim((string) ($d['discount'] ?? '')) ?: null;
            $w = SupplierInvoiceMaths::work($this->calc($bill, $d), $mode, $discount, SupplierInvoiceMaths::money($d['charges'] ?? null, $cur) ?? 0, $cur);
            if ($missing = SupplierInvoiceMaths::missing($mode, $printedTotal, $printedTax)) {
                throw new DomainException($missing);
            }
            $differs = SupplierInvoiceMaths::differences($mode, $w['total'], $w['tax'], count($w['lines']), $printedTotal, $printedTax, $cur);
            $own = in_array($actor->id, array_filter([$purchase ? null : $bill->created_by, $purchase?->created_by, $purchase?->submitted_by]), true);
            if ($own && ($differs !== [] || $w['total'] > $before['total'])) {
                throw new DomainException($differs !== [] ? $differs[0].' You entered it, so someone else must accept a difference with the paper.'
                    : 'This raises what is owed on a document you entered: someone else must correct it.', 'own_document');
            }

            $lines = [];
            $after = [];
            foreach ($bill->lines->values() as $i => $l) {
                $new = $w['lines'][$i];
                $old = $before['lines'][$l->id];
                $in = $d['lines'][$l->id] ?? [];
                $after[$l->id] = ['price_minor' => $this->price($l, $in, $old, $cur), 'discount' => $this->lineDiscount($in, $old), 'tax_group_id' => $this->group($in, $old),
                    'net' => $new['net'], 'tax' => $new['tax'], 'total' => $new['total'], 'breakdown' => $new['breakdown'], 'listed_net' => $new['listed_net']];
                $net = $new['net'] - $old['net'];
                $breakdown = self::change($old['breakdown'], $new['breakdown']);
                if ($net === 0 && $breakdown === []) {
                    continue;
                }
                // A direct purchase's goods came in at the invoice's cost, so all of it moves the stock's cost; a bill's
                // price difference stays in "Purchase price differences", where the bill put it, and only discounts move.
                $listed = $new['listed_net'] - $old['listed_net'];
                $lines[] = ['line_no' => count($lines) + 1, 'goods_receipt_line_id' => $l->goods_receipt_line_id, 'purchase_order_line_id' => $l->purchase_order_line_id, 'account_id' => $l->account_id,
                    'product_id' => $l->product_id, 'department_id' => $l->department_id, 'project_id' => $l->project_id, 'maintenance_order_id' => $l->maintenance_order_id,
                    'description' => $l->description, 'qty' => '0.000', 'unit_cost_minor' => 0, 'received_value_minor' => 0, 'net_minor' => $net, 'tax_minor' => $new['tax'] - $old['tax'],
                    'total_minor' => $new['total'] - $old['total'], 'tax_breakdown' => $breakdown,
                    'cost_change_minor' => $l->goods_receipt_line_id ? ($purchase ? $net : $net - $listed) : 0];
            }
            $fix = $lines === [] ? null : $this->bills->correction($actor, $bill, $lines, $mode, $reason);

            $paid = $before['paid'];
            $payment = null;
            if ($paid !== null) {
                $really = SupplierInvoiceMaths::money($d['paid'] ?? null, $cur) ?? $paid;
                if ($really < 0) {
                    throw new DomainException('What was paid cannot be negative.');
                }
                $payment = $really === $paid ? null : $this->payments->correction($actor, SupplierPayment::findOrFail($purchase->supplier_payment_id), $really - $paid, $fix ?? $bill, $reason);
                $paid = $really;
            }
            $now = ['tax_mode' => $mode, 'discount' => $discount, 'discount_minor' => $w['discount'], 'charges_minor' => $w['charges'], 'printed_total_minor' => $printedTotal,
                'printed_tax_minor' => $printedTax, 'net' => $w['net'], 'tax' => $w['tax'], 'total' => $w['total'], 'paid' => $paid, 'lines' => $after];
            if (! $fix && ! $payment && $now == $before) {
                throw new DomainException('Nothing is different: change what was wrong first.');
            }
            $c = new PurchaseCorrection;
            $c->forceFill(['tenant_id' => $bill->tenant_id, 'branch_id' => $bill->branch_id, 'supplier_bill_id' => $bill->id, 'direct_purchase_id' => $purchase?->id,
                'correction_bill_id' => $fix?->id, 'correction_payment_id' => $payment?->id, 'net_change_minor' => $w['net'] - $before['net'], 'tax_change_minor' => $w['tax'] - $before['tax'],
                'total_change_minor' => $w['total'] - $before['total'], 'paid_change_minor' => (int) $payment?->amount_minor, 'before' => $before, 'after' => $now, 'reason' => $reason,
                'mismatch_reason' => $differs !== [] ? $reason : null, 'created_by' => $actor->id, 'created_by_name' => $actor->name]);
            $this->recorder->save($actor, $c, 'purchase.corrected', ($purchase?->number ?? $bill->number).": {$reason}", $bill->branch_id);
            if ($purchase) {
                $this->lastCosts($bill, $now);
            }
            $supplier = Supplier::findOrFail($bill->supplier_id);
            if ($supplier->invoice_tax_mode !== $mode) {
                $this->recorder->save($actor, $supplier->forceFill(['invoice_tax_mode' => $mode]), 'supplier.invoice_vat_remembered');
            }

            return $c;
        });
    }

    private function purchase(SupplierBill $bill): ?DirectPurchase
    {
        return DirectPurchase::with('warehouse', 'supplierPayment')->where('supplier_bill_id', $bill->id)->first();
    }

    /** The bill's lines for SupplierInvoiceMaths, with what was typed over what stands now. */
    private function calc(SupplierBill $bill, array $d): array
    {
        $state = $this->state($bill);
        $out = [];
        foreach ($bill->lines as $l) {
            $now = $state['lines'][$l->id];
            $in = $d['lines'][$l->id] ?? [];
            $group = $this->group($in, $now);
            $out[] = ['name' => $l->description, 'qty' => self::paidFor($l), 'price' => $this->price($l, $in, $now, $bill->currency_code), 'discount' => $this->lineDiscount($in, $now),
                // Its own tax; else the tax it was billed with; else (no VAT was charged then) the product's.
                'rates' => $group ? SupplierInvoiceMaths::rates($group) : ($l->tax_breakdown ?: SupplierInvoiceMaths::productRates($l->product_id))];
        }

        return $out;
    }

    private function price(SupplierBillLine $l, array $in, array $now, string $currency): int
    {
        $price = isset($in['price']) && trim((string) $in['price']) !== '' ? Money::toMinor((string) $in['price'], $currency) : $now['price_minor'];
        if ($price < 0) {
            throw new DomainException("{$l->description}: the price cannot be negative.");
        }

        return $price;
    }

    private function lineDiscount(array $in, array $now): ?string
    {
        return array_key_exists('discount', $in) ? (trim((string) $in['discount']) ?: null) : $now['discount'];
    }

    private function group(array $in, array $now): ?string
    {
        return array_key_exists('tax_group_id', $in) ? ($in['tax_group_id'] ?: null) : $now['tax_group_id'];
    }

    /** Thousandths paid for: the free goods left out. */
    private static function paidFor(SupplierBillLine $l): int
    {
        return Qty::toMilli((string) $l->qty) - Qty::toMilli((string) $l->free_qty);
    }

    /** @return list<array> the tax that changes, by code (a negative amount gives back what was claimed) */
    private static function change(array $old, array $new): array
    {
        $out = [];
        foreach ([[$new, 1], [$old, -1]] as [$rows, $sign]) {
            foreach ($rows as $b) {
                $out[$b['code']] ??= ['code' => $b['code'], 'name' => $b['name'], 'rate_bp' => (int) $b['rate_bp'], 'amount_minor' => 0];
                $out[$b['code']]['amount_minor'] += $sign * (int) $b['amount_minor'];
            }
        }

        return array_values(array_filter($out, fn ($b) => $b['amount_minor'] !== 0));
    }

    /** What the supplier's products last cost follows, unless a newer delivery has set it since. */
    private function lastCosts(SupplierBill $bill, array $now): void
    {
        foreach ($bill->lines as $l) {
            $grn = $l->goods_receipt_line_id ? DB::table('goods_receipt_lines')->where('id', $l->goods_receipt_line_id)->first() : null;
            $qty = Qty::toMilli((string) $l->qty);
            if ($grn && $qty > 0) {
                SupplierProduct::where('supplier_id', $bill->supplier_id)->where('product_uom_id', $grn->product_uom_id)->where('last_cost_minor', $grn->unit_cost_minor)
                    ->update(['last_cost_minor' => Qty::divRound($now['lines'][$l->id]['net'] * 1000, $qty)]);
            }
        }
    }
}
