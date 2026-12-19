<?php

namespace App\Domain\Payables;

use App\Domain\Pricing\TaxCalculator;
use App\Domain\Projects\Projects;
use App\Domain\Purchasing\LandedCostService;
use App\Domain\Purchasing\SupplierInvoiceMaths;
use App\Domain\Service\Maintenance;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Account;
use App\Models\Branch;
use App\Models\GoodsReceipt;
use App\Models\Project;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierBillLine;
use App\Models\Tenant;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\Qty;
use App\Support\Settings;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Supplier bills with a 3-way match (owner decision 2026-10-12): each stock line is matched to goods received
 * (never more than was received and not yet billed) and priced against the purchase order. When the bill differs
 * from the order prices by more than the tolerance it waits for someone with payables.approve (never its creator).
 * Lines without goods (rent, electricity) are charged to an expense account.
 */
final class BillService
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly DocumentNumbers $numbers,
        private readonly SupplierLedger $ledger,
        private readonly Settings $settings,
    ) {}

    /**
     * What can still be billed on a goods received note.
     *
     * @return list<array{goods_receipt_line_id: string, name: string, sku: string, uom: string, open_qty: string, grn_cost_minor: int, order_cost_minor: int, rates: list<array>}>
     */
    public function billable(GoodsReceipt $grn): array
    {
        if ($grn->status !== 'posted') {
            return [];
        }
        $out = [];
        foreach (DB::table('goods_receipt_lines')->where('goods_receipt_id', $grn->id)->orderBy('line_no')->get() as $l) {
            $open = Qty::toMilli((string) $l->qty) - $this->billedMilli($l->id);
            if ($open <= 0) {
                continue;
            }
            $po = $l->purchase_order_line_id ? DB::table('purchase_order_lines')->where('id', $l->purchase_order_line_id)->first() : null;
            $rates = $po ? array_map(fn ($b) => ['code' => $b['code'], 'name' => $b['name'], 'rate_bp' => (int) $b['rate_bp']], json_decode($po->tax_breakdown, true) ?? [])
                : SupplierInvoiceMaths::productRates($l->product_id);
            $out[] = ['goods_receipt_line_id' => $l->id, 'name' => $l->name, 'sku' => $l->sku, 'uom' => $l->uom_code, 'open_qty' => Qty::format($open),
                'grn_cost_minor' => (int) $l->unit_cost_minor, 'order_cost_minor' => (int) ($po->unit_cost_minor ?? $l->unit_cost_minor), 'rates' => $rates];
        }

        return $out;
    }

    /**
     * Enter a supplier's bill. VAT and discounts as the paper shows them (SupplierInvoiceMaths); a bill that differs from
     * the printed total waits for approval, like one that differs from the order.
     *
     * @param  array{supplier_invoice_no: string, bill_date: string, due_on?: ?string, note?: ?string, lines: list<array>, tax_mode?: string,
     *     discount?: ?string, charges_minor?: int, printed_total_minor?: ?int, printed_tax_minor?: ?int}  $data
     *                                                                                                                             stock line: {goods_receipt_line_id, qty, unit_cost_minor (or price_minor: as printed), free_qty?, discount?}; expense line: {account_id, description, amount_minor, tax_group_id?}
     */
    public function create(Actor $actor, Supplier $supplier, Branch $branch, array $data, bool $authorised = false): SupplierBill
    {
        if (! $authorised && (! $actor->user || ! $this->authz->allows($actor->user, 'payables.manage', $branch))) {
            throw new AccessDenied;
        }
        $invoiceNo = trim((string) ($data['supplier_invoice_no'] ?? ''));
        if ($invoiceNo === '') {
            throw new DomainException('Enter the supplier’s invoice number.');
        }
        $day = Carbon::parse($data['bill_date'] ?? now()->toDateString());
        if ($day->isAfter(now()->endOfDay())) {
            throw new DomainException('A bill cannot be dated in the future.');
        }
        $due = ! empty($data['due_on']) ? Carbon::parse($data['due_on']) : $day->copy()->addDays((int) $supplier->payment_terms_days);
        if ($due->lt($day)) {
            throw new DomainException('The due date is before the bill date.');
        }
        if (empty($data['lines'])) {
            throw new DomainException('Add at least one line.');
        }

        $mode = (string) ($data['tax_mode'] ?? 'added');
        $printedTotal = $data['printed_total_minor'] ?? null;
        $printedTax = $data['printed_tax_minor'] ?? null;
        if ($printedTotal !== null && ! $authorised && ($missing = SupplierInvoiceMaths::missing($mode, $printedTotal, $printedTax))) {
            throw new DomainException($missing);
        }

        return $this->recorder->transaction(function () use ($actor, $supplier, $branch, $data, $invoiceNo, $day, $due, $authorised, $mode, $printedTotal, $printedTax) {
            if (SupplierBill::where('supplier_id', $supplier->id)->where('supplier_invoice_no', $invoiceNo)->exists()) {
                throw new DomainException("Invoice {$invoiceNo} from {$supplier->name} is already entered.");
            }
            $currency = Tenant::find($supplier->tenant_id)->currency_code;
            $lines = [];
            $calc = [];
            $ordered = []; // what each matched line cost on the order; null: a charge with no order
            foreach (array_values($data['lines']) as $i => $in) {
                $discount = trim((string) ($in['discount'] ?? '')) ?: null;
                $group = ($in['tax_group_id'] ?? null) ?: null;
                if (! empty($in['goods_receipt_line_id'])) {
                    $l = DB::table('goods_receipt_lines')->where('id', $in['goods_receipt_line_id'])->lockForUpdate()->first()
                        ?? throw new DomainException('That goods received line does not exist.');
                    $grn = GoodsReceipt::findOrFail($l->goods_receipt_id);
                    if ($grn->supplier_id !== $supplier->id || $grn->status !== 'posted') {
                        throw new DomainException("{$grn->number} is not a posted delivery from {$supplier->name}.");
                    }
                    $qty = Qty::toMilli((string) $in['qty']);
                    $open = Qty::toMilli((string) $l->qty) - $this->billedMilli($l->id);
                    if ($qty <= 0 || $qty > $open) {
                        throw new DomainException("{$l->name}: only ".Qty::format(max(0, $open))." {$l->uom_code} on {$grn->number} can still be billed.");
                    }
                    $price = (int) ($in['price_minor'] ?? $in['unit_cost_minor']);
                    if ($price < 0) {
                        throw new DomainException("{$l->name}: the price cannot be negative.");
                    }
                    $free = Qty::toMilli((string) (($in['free_qty'] ?? null) ?: '0')); // of what came, the part the supplier does not charge for
                    if ($free < 0 || $free >= $qty) {
                        throw new DomainException("{$l->name}: the free quantity must be less than the quantity billed.");
                    }
                    $line = collect($this->billable($grn))->firstWhere('goods_receipt_line_id', $l->id);
                    // A direct purchase brings the invoice's own tax; an order to a supplier who charged none has no rates.
                    $calc[] = ['name' => $l->name, 'qty' => $qty - $free, 'price' => $price, 'discount' => $discount,
                        'rates' => $in['rates'] ?? ($group ? SupplierInvoiceMaths::rates($group) : ($line['rates'] ?: SupplierInvoiceMaths::productRates($l->product_id)))];
                    $ordered[] = Qty::divRound(($qty - $free) * $line['order_cost_minor'], 1000);
                    $lines[] = ['line_no' => $i + 1, 'goods_receipt_line_id' => $l->id, 'product_id' => $l->product_id, 'description' => "{$grn->number} {$l->name}",
                        'qty' => Qty::format($qty), 'free_qty' => Qty::format($free), 'price_minor' => $price, 'discount' => $discount, 'tax_group_id' => $group,
                        'order_cost_minor' => $line['order_cost_minor'], 'received_value_minor' => Qty::divRound($qty * (int) $l->unit_cost_minor, 1000),
                        'cost_change_minor' => -Qty::divRound($free * (int) $l->unit_cost_minor, 1000)];
                } elseif (! empty($in['purchase_order_line_id'])) {
                    // A service or non-stock item on an order: never more than was confirmed delivered and not yet billed,
                    // priced against the order like stock (2-way match), charged to the order line's account and department.
                    $pl = DB::table('purchase_order_lines')->where('id', $in['purchase_order_line_id'])->lockForUpdate()->first()
                        ?? throw new DomainException('That order line does not exist.');
                    $po = PurchaseOrder::findOrFail($pl->purchase_order_id);
                    if ($po->supplier_id !== $supplier->id || $pl->product_id !== null || ! in_array($po->status, ['approved', 'partially_received', 'received', 'closed'], true)) {
                        throw new DomainException("{$pl->name} on {$po->number} cannot be billed to {$supplier->name}.");
                    }
                    $qty = Qty::toMilli((string) ($in['qty'] ?? '0'));
                    $open = Qty::toMilli((string) $pl->received_qty) - $this->billedOnOrderMilli($pl->id);
                    if ($qty <= 0 || $qty > $open) {
                        throw new DomainException("{$pl->name}: only ".Qty::format(max(0, $open))." {$pl->uom_code} on {$po->number} is confirmed delivered and not yet billed.");
                    }
                    $price = (int) ($in['price_minor'] ?? $in['unit_cost_minor'] ?? $pl->unit_cost_minor);
                    if ($price < 0) {
                        throw new DomainException("{$pl->name}: the price cannot be negative.");
                    }
                    $calc[] = ['name' => $pl->name, 'qty' => $qty, 'price' => $price, 'discount' => $discount, 'rates' => $group ? SupplierInvoiceMaths::rates($group)
                        : (array_map(fn ($b) => ['code' => $b['code'], 'name' => $b['name'], 'rate_bp' => (int) $b['rate_bp']], json_decode($pl->tax_breakdown, true) ?? []) ?: SupplierInvoiceMaths::productRates($pl->product_id))];
                    $ordered[] = Qty::divRound($qty * (int) $pl->unit_cost_minor, 1000);
                    $lines[] = ['line_no' => $i + 1, 'purchase_order_line_id' => $pl->id, 'account_id' => $pl->account_id, 'department_id' => $pl->department_id, 'project_id' => $pl->project_id,
                        'description' => mb_substr("{$po->number} {$pl->name}", 0, 255), 'qty' => Qty::format($qty), 'price_minor' => $price, 'discount' => $discount, 'tax_group_id' => $group,
                        'order_cost_minor' => (int) $pl->unit_cost_minor];
                } else {
                    $account = Account::find($in['account_id'] ?? null) ?? throw new DomainException('Choose the account for each expense line.');
                    if ($account->is_header || $account->control || ! $account->is_active || ! in_array($account->type, ['expense', 'asset'], true)) {
                        throw new DomainException("{$account->label()} cannot take a bill line: choose an expense (or asset) account.");
                    }
                    $amount = (int) ($in['amount_minor'] ?? 0);
                    if ($amount <= 0) {
                        throw new DomainException('Enter the amount for each expense line.');
                    }
                    $what = mb_substr(trim((string) ($in['description'] ?? '')) ?: $account->name, 0, 255);
                    $calc[] = ['name' => $what, 'qty' => 1000, 'price' => $amount, 'discount' => $discount, 'rates' => SupplierInvoiceMaths::rates($group)];
                    $ordered[] = null;
                    $lines[] = ['line_no' => $i + 1, 'account_id' => $account->id, 'description' => $what,
                        'qty' => '1.000', 'price_minor' => $amount, 'discount' => $discount, 'tax_group_id' => $group, 'department_id' => ($in['department_id'] ?? null) ?: null, 'project_id' => self::openProject($in['project_id'] ?? null), 'maintenance_order_id' => ($in['maintenance_order_id'] ?? null) ?: null];
                }
            }

            $sum = SupplierInvoiceMaths::work($calc, $mode, $data['discount'] ?? null, (int) ($data['charges_minor'] ?? 0), $currency);
            $variance = 0;
            $orderValue = 0;
            foreach ($sum['lines'] as $i => $w) {
                // Matched on the price charged. A discount and free goods lower what the goods cost instead; goods received
                // by a direct purchase came in at the final cost already.
                $variance += $ordered[$i] === null ? 0 : $w['listed_net'] - $ordered[$i];
                $orderValue += (int) $ordered[$i];
                $change = $authorised || ! isset($lines[$i]['goods_receipt_line_id']) ? 0 : $lines[$i]['cost_change_minor'] + $w['net'] - $w['listed_net'];
                $lines[$i] = ['unit_cost_minor' => Qty::divRound($w['listed_net'] * 1000, $calc[$i]['qty']), 'discount_minor' => $w['discount'], 'net_minor' => $w['net'],
                    'tax_minor' => $w['tax'], 'total_minor' => $w['total'], 'tax_breakdown' => $w['breakdown'], 'cost_change_minor' => $change] + $lines[$i];
            }

            $pct = (int) $this->settings->get('payables.match_tolerance_pct', $supplier->tenant_id);
            $fixed = (int) $this->settings->get('payables.match_tolerance_minor', $supplier->tenant_id);
            $allowed = min(Qty::divRound($orderValue * $pct, 100), $fixed);
            $differs = SupplierInvoiceMaths::differences($mode, $sum['total'], $sum['tax'], count($lines), $printedTotal, $printedTax, $currency) !== [];
            $needsApproval = ! $authorised && (abs($variance) > $allowed || $differs); // a direct purchase was approved already

            $bill = new SupplierBill;
            $bill->forceFill(['tenant_id' => $supplier->tenant_id, 'number' => $this->numbers->next($supplier->tenant_id, 'supplier_bill'), 'supplier_id' => $supplier->id,
                'branch_id' => $branch->id, 'supplier_invoice_no' => mb_substr($invoiceNo, 0, 60), 'bill_date' => $day->toDateString(), 'due_on' => $due->toDateString(),
                'currency_code' => $currency, 'tax_mode' => $mode, 'discount' => trim((string) ($data['discount'] ?? '')) ?: null, 'discount_minor' => $sum['discount'],
                'charges_minor' => $sum['charges'], 'printed_total_minor' => $printedTotal, 'printed_tax_minor' => $printedTax,
                'net_minor' => $sum['net'], 'tax_minor' => $sum['tax'], 'total_minor' => $sum['total'],
                'tax_breakdown' => TaxCalculator::sum(array_column($lines, 'tax_breakdown')), 'variance_minor' => $variance,
                'status' => $needsApproval ? 'pending_approval' : 'posted', 'created_by_name' => $actor->name, 'created_by' => $actor->id,
                'note' => $data['note'] ?? null]);
            $this->recorder->save($actor, $bill, $needsApproval ? 'supplier_bill.held' : 'supplier_bill.entered', branchId: $branch->id);
            foreach ($lines as $l) {
                SupplierBillLine::create($l + ['supplier_bill_id' => $bill->id]);
            }
            if (! $needsApproval) {
                $this->post($actor, $bill);
            }

            return $bill->fresh('lines');
        });
    }

    /**
     * Service and non-stock lines on this supplier's orders, confirmed delivered and not yet billed.
     *
     * @return list<array{purchase_order_line_id: string, order: string, name: string, uom: string, open_qty: string, order_cost_minor: int}>
     */
    public function billableOrderLines(Supplier $supplier): array
    {
        $out = [];
        $rows = DB::table('purchase_order_lines as l')->join('purchase_orders as o', 'o.id', '=', 'l.purchase_order_id')->where('o.supplier_id', $supplier->id)
            ->whereNull('l.product_id')->whereIn('o.status', ['approved', 'partially_received', 'received', 'closed'])->orderBy('o.number')->orderBy('l.line_no')
            ->get(['l.id', 'l.name', 'l.uom_code', 'l.received_qty', 'l.unit_cost_minor', 'o.number']);
        foreach ($rows as $l) {
            $open = Qty::toMilli((string) $l->received_qty) - $this->billedOnOrderMilli($l->id);
            if ($open > 0) {
                $out[] = ['purchase_order_line_id' => $l->id, 'order' => $l->number, 'name' => $l->name, 'uom' => $l->uom_code, 'open_qty' => Qty::format($open),
                    'order_cost_minor' => (int) $l->unit_cost_minor];
            }
        }

        return $out;
    }

    private function billedOnOrderMilli(string $orderLineId): int
    {
        return (int) DB::table('supplier_bill_lines as l')->join('supplier_bills as b', 'b.id', '=', 'l.supplier_bill_id')
            ->where('l.purchase_order_line_id', $orderLineId)->where('b.status', '!=', 'rejected')->get(['l.qty'])->sum(fn ($r) => Qty::toMilli((string) $r->qty));
    }

    /** A bill as it is typed (the form's values), worked out all three ways. Lines not finished yet are left out. */
    public function preview(array $v, string $currency): array
    {
        $milli = fn ($x) => is_numeric($x) ? Qty::toMilli((string) $x) : 0;
        $orderRates = function (?string $id) {
            $json = $id ? DB::table('purchase_order_lines')->where('id', $id)->value('tax_breakdown') : null;

            return array_map(fn ($b) => ['code' => $b['code'], 'name' => $b['name'], 'rate_bp' => (int) $b['rate_bp']], json_decode($json ?? '[]', true) ?? []);
        };
        $calc = [];
        $add = function (string $name, int $qty, mixed $price, array $l, callable $rates) use (&$calc, $currency) {
            if ($qty > 0 && is_numeric($price)) {
                $calc[] = ['name' => $name, 'qty' => $qty, 'price' => Money::toMinor((string) $price, $currency), 'discount' => $l['discount'] ?? null, 'rates' => $rates()];
            }
        };
        foreach ($v['stock_lines'] ?? [] as $l) {
            if ($row = DB::table('goods_receipt_lines')->where('id', ($l['goods_receipt_line_id'] ?? null) ?: null)->first()) {
                $add($row->name, $milli($l['qty'] ?? null) - $milli($l['free_qty'] ?? null), $l['unit_cost'] ?? null, $l,
                    fn () => $orderRates($row->purchase_order_line_id) ?: SupplierInvoiceMaths::productRates($row->product_id));
            }
        }
        foreach ($v['order_lines'] ?? [] as $l) {
            if ($row = DB::table('purchase_order_lines')->where('id', ($l['purchase_order_line_id'] ?? null) ?: null)->first()) {
                $add($row->name, $milli($l['qty'] ?? null), $l['unit_cost'] ?? null, $l, fn () => $orderRates($row->id) ?: SupplierInvoiceMaths::productRates($row->product_id));
            }
        }
        foreach ($v['expense_lines'] ?? [] as $l) {
            $add(($l['description'] ?? null) ?: 'The charge', 1000, $l['amount'] ?? null, $l, fn () => SupplierInvoiceMaths::rates(($l['tax_group_id'] ?? null) ?: null));
        }
        if ($calc === []) {
            return ['worked' => null, 'problems' => [], 'missing' => null, 'suggestion' => null];
        }
        $money = fn (string $k) => SupplierInvoiceMaths::money($v[$k] ?? null, $currency);

        return SupplierInvoiceMaths::preview($calc, (string) ($v['tax_mode'] ?? ''), $v['discount'] ?? null, $money('charges') ?? 0, $currency, $money('printed_total'), $money('printed_tax'));
    }

    /** @return list<string> where a bill differs from the totals printed on it */
    public function differences(SupplierBill $bill): array
    {
        return SupplierInvoiceMaths::differences($bill->tax_mode, $bill->total_minor, $bill->tax_minor, $bill->lines()->count(), $bill->printed_total_minor, $bill->printed_tax_minor, $bill->currency_code);
    }

    /** Accept a bill whose prices differ from the order by more than the tolerance, or whose total differs from the paper (then say why). */
    public function approve(Actor $actor, SupplierBill $bill, ?string $reason = null): SupplierBill
    {
        $this->requireApprover($actor, $bill);

        return $this->recorder->transaction(function () use ($actor, $bill, $reason) {
            $bill = SupplierBill::lockForUpdate()->findOrFail($bill->id);
            if ($bill->status !== 'pending_approval') {
                throw new DomainException('This bill is not waiting for approval.');
            }
            if (trim((string) $reason) === '' && $this->differences($bill) !== []) {
                throw new DomainException('Say why it is accepted although it differs from the invoice.', 'reason_needed');
            }
            $bill->forceFill(['approved_by_name' => $actor->name, 'variance_reason' => $reason ? mb_substr(trim($reason), 0, 255) : null]);
            $this->post($actor, $bill);

            return $bill;
        });
    }

    /** Send a bill back (the supplier must correct it); its quantities can be billed again. */
    public function reject(Actor $actor, SupplierBill $bill, string $reason): SupplierBill
    {
        $this->requireApprover($actor, $bill);
        if (trim($reason) === '') {
            throw new DomainException('Give a reason.');
        }

        return $this->recorder->transaction(function () use ($actor, $bill, $reason) {
            $bill = SupplierBill::lockForUpdate()->findOrFail($bill->id);
            if ($bill->status !== 'pending_approval') {
                throw new DomainException('This bill is not waiting for approval.');
            }
            $bill->forceFill(['status' => 'rejected', 'approved_by_name' => $actor->name, 'variance_reason' => mb_substr(trim($reason), 0, 255)]);

            return $this->recorder->save($actor, $bill, 'supplier_bill.rejected', $reason, $bill->branch_id);
        });
    }

    /**
     * A bill holding only the difference that puts a posted one right (PurchaseCorrections checked it): less than nothing
     * when too much was billed, and then it comes off what is still owed on the original.
     *
     * @param  list<array<string, mixed>>  $lines  supplier_bill_lines, quantity 0
     */
    public function correction(Actor $actor, SupplierBill $original, array $lines, string $mode, string $reason): SupplierBill
    {
        $n = SupplierBill::where('corrects_bill_id', $original->id)->count() + 1;
        $bill = new SupplierBill;
        $bill->forceFill(['tenant_id' => $original->tenant_id, 'number' => $this->numbers->next($original->tenant_id, 'supplier_bill'), 'supplier_id' => $original->supplier_id,
            'branch_id' => $original->branch_id, 'supplier_invoice_no' => mb_substr($original->supplier_invoice_no, 0, 44)." (correction {$n})", 'bill_date' => now()->toDateString(),
            'due_on' => max($original->due_on->toDateString(), now()->toDateString()), 'currency_code' => $original->currency_code, 'tax_mode' => $mode,
            'net_minor' => array_sum(array_column($lines, 'net_minor')), 'tax_minor' => array_sum(array_column($lines, 'tax_minor')), 'total_minor' => array_sum(array_column($lines, 'total_minor')),
            'tax_breakdown' => TaxCalculator::sum(array_column($lines, 'tax_breakdown')), 'variance_minor' => 0, 'status' => 'posted', 'corrects_bill_id' => $original->id,
            'created_by_name' => $actor->name, 'created_by' => $actor->id, 'note' => "Corrects {$original->number}: {$reason}"]);
        $bill->save();
        foreach ($lines as $l) {
            SupplierBillLine::create($l + ['supplier_bill_id' => $bill->id]);
        }
        $owed = $bill->total_minor < 0 ? $this->ledger->plan($original->supplier_id, -$bill->total_minor, [$original->id]) : [];
        $this->post($actor, $bill, $owed);

        return $bill;
    }

    /** @param  list<array{to_type: string, to_id: string, amount_minor: int}>  $allocations  what a correction in our favour comes off */
    private function post(Actor $actor, SupplierBill $bill, array $allocations = []): void
    {
        $bill->forceFill(['status' => 'posted', 'posted_at' => now()]);
        $this->recorder->save($actor, $bill, 'supplier_bill.posted', branchId: $bill->branch_id);
        $this->ledger->post($actor, Supplier::findOrFail($bill->supplier_id), 'bill', $bill->total_minor, $bill->currency_code, 'supplier_bill', $bill->id,
            $bill->number, $bill->due_on, $bill->branch_id, $bill->bill_date->copy()->setTimeFrom(now()), $allocations);
        app(LandedCostService::class)->forBill($actor, $bill); // discounts and free goods lower the cost of what was received
        app(Projects::class)->collectBill($bill); // lines charged to projects become their costs
        app(Maintenance::class)->collectBill($bill); // outside technicians on work orders
    }

    /** A project a line is charged to: open ones only. */
    public static function openProject(?string $id): ?string
    {
        if (! $id) {
            return null;
        }
        $p = Project::find($id);
        if (! $p || ! $p->isOpen()) {
            throw new DomainException('Charge lines to a project that is still open.');
        }

        return $p->id;
    }

    private function requireApprover(Actor $actor, SupplierBill $bill): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'payables.approve', Branch::findOrFail($bill->branch_id))) {
            throw new AccessDenied;
        }
        if ($bill->created_by === $actor->id) {
            throw new DomainException('Someone else must approve a bill you entered.', 'own_document');
        }
    }

    private function billedMilli(string $grnLineId): int
    {
        return Qty::toMilli((string) DB::table('supplier_bill_lines')->join('supplier_bills', 'supplier_bills.id', '=', 'supplier_bill_lines.supplier_bill_id')
            ->where('goods_receipt_line_id', $grnLineId)->where('supplier_bills.status', '<>', 'rejected')->sum('supplier_bill_lines.qty'));
    }
}
