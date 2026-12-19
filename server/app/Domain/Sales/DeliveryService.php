<?php

namespace App\Domain\Sales;

use App\Domain\Inventory\StockLedger;
use App\Domain\Pricing\TaxCalculator;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderLine;
use App\Models\Delivery;
use App\Models\DeliveryLine;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\ProductUom;
use App\Modules\ModuleParts;
use App\Security\Authorizer;
use App\Support\Qty;

/**
 * Delivery notes. Posting one takes the goods out of stock and — owner decision — raises the invoice for exactly what
 * was delivered, due after the customer's payment terms, and puts it on the customer's account. Partial deliveries
 * are fine; each raises its own invoice. Nothing is delivered on an order that is on credit hold.
 */
final class DeliveryService
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly DocumentNumbers $numbers,
        private readonly StockLedger $stock,
        private readonly InvoiceService $invoices,
    ) {}

    /**
     * @param  array<string, string>|null  $quantities  order line id => qty to deliver now (in the line unit); null = everything outstanding
     * @param  array{delivered_to?: ?string, vehicle?: ?string, note?: ?string, bins?: array<string, array<string, int>>}  $info  bins: order line id => [bin id => thousandths of the line unit]
     * @return array{delivery: Delivery, invoice: Invoice}
     */
    public function deliver(Actor $actor, CustomerOrder $order, ?array $quantities = null, array $info = []): array
    {
        $warehouse = $order->warehouseModel();
        if (! $actor->user || ! $this->authz->allows($actor->user, 'sales.deliver', $warehouse)) {
            throw new AccessDenied;
        }
        if ($order->status === 'on_hold') {
            throw new DomainException("Order {$order->number} is on credit hold. A manager must release it before anything is delivered.", 'credit_hold');
        }
        if (! $order->isDeliverable()) {
            throw new DomainException("Order {$order->number} cannot be delivered (".(CustomerOrder::STATUSES[$order->status] ?? $order->status).').', 'wrong_status');
        }

        return $this->recorder->transaction(function () use ($actor, $order, $quantities, $info, $warehouse) {
            $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
            $customer = Customer::findOrFail($order->customer_id);
            $now = now();
            $picked = [];
            foreach ($order->lines()->get() as $l) {
                $open = $l->openMilli();
                $want = $quantities === null ? $open : Qty::toMilli((string) ($quantities[$l->id] ?? '0'));
                if ($want < 0) {
                    throw new DomainException('Quantities cannot be negative.');
                }
                if ($want > $open) {
                    throw new DomainException("{$l->name}: only ".Qty::format($open)." {$l->uom_code} left to deliver on this order.");
                }
                if ($want > 0) {
                    $picked[] = [$l, $want];
                }
            }
            if ($picked === []) {
                throw new DomainException('Enter what is being delivered.');
            }

            $delivery = new Delivery;
            $delivery->forceFill(['tenant_id' => $order->tenant_id, 'number' => $this->numbers->next($order->tenant_id, 'delivery'),
                'customer_order_id' => $order->id, 'customer_id' => $customer->id, 'branch_id' => $order->branch_id, 'warehouse_id' => $order->warehouse_id,
                'status' => 'posted', 'delivered_to' => $info['delivered_to'] ?? null, 'vehicle' => $info['vehicle'] ?? null, 'note' => $info['note'] ?? null,
                'delivered_by_name' => $actor->name, 'delivered_at' => $now])->save();

            $entries = [];
            $invoiceLines = [];
            foreach ($picked as $i => [$l, $qty]) {
                DeliveryLine::create(['delivery_id' => $delivery->id, 'line_no' => $i + 1, 'customer_order_line_id' => $l->id, 'product_id' => $l->product_id,
                    'product_uom_id' => $l->product_uom_id, 'sku' => $l->sku, 'name' => $l->name, 'uom_code' => $l->uom_code, 'factor' => $l->factor, 'qty' => Qty::format($qty)]);
                $product = Product::findOrFail($l->product_id);
                $unit = ProductUom::findOrFail($l->product_uom_id);
                // Bins the goods were picked from (bin id => thousandths of the line unit); otherwise the store's pick order.
                $fromBins = $info['bins'][$l->id] ?? [];
                if ($fromBins !== [] && array_sum($fromBins) !== $qty) {
                    throw new DomainException("{$l->name}: the bins picked from do not add up to what is delivered.");
                }
                foreach ($fromBins ?: [null => $qty] as $binId => $binQty) {
                    $entries[] = ['product' => $product, 'unit' => $unit, 'qty_milli' => -$binQty] + ($binId ? ['bin_id' => (string) $binId] : []);
                }
                $l->delivered_qty = Qty::format(Qty::toMilli((string) $l->delivered_qty) + $qty);
                $l->save();
                $invoiceLines[] = $this->invoiceLine($l, $qty, $order->prices_include_tax);
            }
            $this->stock->post($actor, $warehouse, 'delivery', $entries, "Delivery {$delivery->number} to {$customer->name}", 'delivery', $delivery->id);

            $invoice = $this->invoice($actor, $order, $customer, $delivery, $invoiceLines);

            $order->status = $order->lines()->get()->every(fn (CustomerOrderLine $x) => $x->openMilli() === 0) ? 'delivered' : 'partially_delivered';
            $this->recorder->save($actor, $order->load('lines'), 'customer_order.delivered', branchId: $order->branch_id);
            // A customer who takes no back-orders is not kept waiting for the rest: it is let go.
            if ($order->status === 'partially_delivered' && ($terms = ModuleParts::get()->orderTerms()) && ! $terms->backorders($customer, $warehouse)) {
                $order = app(CustomerOrderService::class)->letGo($actor, $order, 'The customer takes no back-orders');
            }
            $this->recorder->audit->record($actor, 'delivery.posted', $delivery, ['invoice' => [null, $invoice->number], 'lines' => [null, count($picked)]], null, $order->branch_id);
            $this->recorder->outbox->publish($actor, $delivery->load('lines'), 'delivery.posted');

            return ['delivery' => $delivery, 'invoice' => $invoice];
        });
    }

    private function invoiceLine(CustomerOrderLine $l, int $qty, bool $inclusive): array
    {
        $lineTotal = Qty::divRound($qty * $l->unit_price_minor, 1000);
        $rates = array_map(fn ($b) => ['code' => $b['code'], 'name' => $b['name'], 'rate_bp' => $b['rate_bp']], $l->tax_breakdown ?? []);
        $t = TaxCalculator::line($lineTotal, $rates, $inclusive); // the order's tax rates (as agreed), on the quantity delivered

        return ['product_id' => $l->product_id, 'product_uom_id' => $l->product_uom_id, 'sku' => $l->sku, 'name' => $l->name, 'uom_code' => $l->uom_code,
            'factor' => $l->factor, 'qty' => Qty::format($qty), 'unit_price_minor' => $l->unit_price_minor,
            'net_minor' => $t['net'], 'tax_minor' => $t['tax'], 'total_minor' => $t['gross'], 'tax_breakdown' => $t['breakdown']];
    }

    private function invoice(Actor $actor, CustomerOrder $order, Customer $customer, Delivery $delivery, array $lines): Invoice
    {
        return $this->invoices->raise($actor, $customer, $lines, ['branch_id' => $order->branch_id, 'currency_code' => $order->currency_code,
            'prices_include_tax' => $order->prices_include_tax, 'customer_order_id' => $order->id, 'delivery_id' => $delivery->id, 'customer_ref' => $order->customer_ref]);
    }
}
