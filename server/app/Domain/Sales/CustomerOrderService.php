<?php

namespace App\Domain\Sales;

use App\Domain\Crm\Crm;
use App\Domain\Customers\CustomerService;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Pricing\TaxCalculator;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Domain\Sync\ReviewQueue;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderLine;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\Warehouse;
use App\Modules\ModuleParts;
use App\Security\Authorizer;
use App\Support\Money;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Quotation → order. Prices come from the customer's price list (quantity tiers included) at the time the document
 * is saved. Confirming checks credit: within the limit it is confirmed; otherwise it goes on credit hold until someone
 * with the override right (within their limit, not the person who entered it) releases it.
 */
final class CustomerOrderService
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly DocumentNumbers $numbers,
        private readonly PriceResolver $prices,
        private readonly CustomerService $customers,
        private readonly ReviewQueue $reviews,
    ) {}

    /**
     * Create or change a quotation (status quotation) — lines replace the previous ones.
     *
     * @param array{customer_id?: string, warehouse_id?: string, valid_until?: ?string, customer_ref?: ?string, note?: ?string,
     *   lines?: list<array{product_uom_id: string, qty: string}>} $data
     */
    public function saveQuotation(Actor $actor, CustomerOrder $order, array $data): CustomerOrder
    {
        $warehouse = Warehouse::findOrFail($data['warehouse_id'] ?? $order->warehouse_id);
        $this->require($actor, 'sales.orders.manage', $warehouse);

        return $this->writeQuotation($actor, $order, $warehouse, $data);
    }

    /**
     * An order the customer places themselves (the trade portal): priced like any other, confirmed at once when it is
     * within their minimum and credit, otherwise on hold for a manager with the reason. The caller has checked who the
     * person is and that they buy for this customer, and holds the transaction.
     *
     * @param  list<array{product_uom_id: string, qty: string}>  $lines
     */
    public function placeForCustomer(Actor $actor, Customer $customer, Warehouse $warehouse, array $lines, ?string $reference, ?string $note): CustomerOrder
    {
        if (DB::transactionLevel() === 0) {
            throw new LogicException('placeForCustomer must run inside the caller\'s transaction.');
        }
        $order = $this->writeQuotation($actor, (new CustomerOrder)->forceFill(['source' => 'portal']), $warehouse,
            ['customer_id' => $customer->id, 'lines' => $lines, 'customer_ref' => $reference, 'note' => $note]);
        $why = ModuleParts::get()->orderTerms()?->problem($customer, $order);

        return $this->confirmChecked($actor, $order, $customer, null, $why);
    }

    /**
     * What an order would come to, saving nothing: its lines priced as they would be, the totals, and why it would wait
     * for a manager (below the minimum, credit). For the trade portal's basket.
     *
     * @param  list<array{product_uom_id: string, qty: string}>  $lines
     * @return array{lines: list<array<string, mixed>>, net_minor: int, tax_minor: int, total_minor: int, currency: string, problems: list<string>}
     */
    public function priceFor(Customer $customer, Warehouse $warehouse, array $lines): array
    {
        $listId = $customer->price_list_id ?? ModuleParts::get()->orderTerms()?->priceListId($customer, $warehouse);
        $list = $listId ? PriceList::findOrFail($listId) : PriceList::where('is_default', true)->firstOrFail();
        $priced = $this->priceLines($list, $lines, $customer, $warehouse);
        $total = array_sum(array_column($priced, 'total_minor'));
        $draft = (new CustomerOrder)->forceFill(['tenant_id' => $customer->tenant_id, 'warehouse_id' => $warehouse->id, 'currency_code' => $list->currency_code, 'total_minor' => $total]);
        $problems = $customer->credit_limit_minor === null && ! $customer->credit_hold ? [] : $this->customers->creditProblems($customer, $total, null);
        if ($why = ModuleParts::get()->orderTerms()?->problem($customer, $draft)) {
            $problems[] = rtrim($why, '.');
        }

        return ['lines' => $priced, 'net_minor' => array_sum(array_column($priced, 'net_minor')), 'tax_minor' => array_sum(array_column($priced, 'tax_minor')),
            'total_minor' => $total, 'currency' => $list->currency_code, 'problems' => $problems];
    }

    private function writeQuotation(Actor $actor, CustomerOrder $order, Warehouse $warehouse, array $data): CustomerOrder
    {
        if ($order->exists && $order->status !== 'quotation') {
            throw new DomainException('Only a quotation can be changed. Cancel the order and quote again.');
        }
        $customer = Customer::findOrFail($data['customer_id'] ?? $order->customer_id);
        if (! $customer->is_active) {
            throw new DomainException("{$customer->name} is inactive.");
        }
        $listId = $customer->price_list_id ?? ModuleParts::get()->orderTerms()?->priceListId($customer, $warehouse);
        $list = $listId ? PriceList::findOrFail($listId) : PriceList::where('is_default', true)->firstOrFail();
        $lines = array_key_exists('lines', $data) ? $this->priceLines($list, $data['lines'] ?? [], $customer, $warehouse) : null;

        return $this->recorder->transaction(function () use ($actor, $order, $data, $warehouse, $customer, $list, $lines) {
            $isNew = ! $order->exists;
            $order->fill(array_intersect_key($data, array_flip(['valid_until', 'customer_ref', 'note'])));
            $order->forceFill(['customer_id' => $customer->id, 'warehouse_id' => $warehouse->id, 'branch_id' => $warehouse->branch_id, 'price_list_id' => $list->id,
                'currency_code' => $list->currency_code, 'prices_include_tax' => $list->prices_include_tax]);
            if ($isNew) {
                $order->note = filled($order->note) ? $order->note : ModuleParts::get()->orderTerms()?->note($customer, $warehouse);
                $order->forceFill(['tenant_id' => $actor->tenantId, 'quote_number' => $this->numbers->next($actor->tenantId, 'quotation'), 'status' => 'quotation',
                    'created_by' => $actor->id, 'created_by_name' => $actor->name, 'valid_until' => $data['valid_until'] ?? now()->addDays(14)->toDateString()]);
            }
            if ($lines !== null) {
                $order->forceFill(['net_minor' => array_sum(array_column($lines, 'net_minor')), 'tax_minor' => array_sum(array_column($lines, 'tax_minor')),
                    'total_minor' => array_sum(array_column($lines, 'total_minor'))]);
            }
            $this->recorder->save($actor, $order, $isNew ? 'quotation.created' : 'quotation.updated', branchId: $order->branch_id);
            if ($lines !== null) {
                CustomerOrderLine::where('customer_order_id', $order->id)->delete();
                foreach ($lines as $l) {
                    CustomerOrderLine::create(['customer_order_id' => $order->id] + $l);
                }
                $this->recorder->audit->record($actor, 'quotation.lines_changed', $order, ['lines' => [null, count($lines)], 'total_minor' => [null, $order->total_minor]], null, $order->branch_id);
                $this->recorder->outbox->publish($actor, $order->fresh(), 'quotation.lines_changed');
            }

            return $order->fresh('lines');
        });
    }

    /**
     * Quotation → order. Credit customers are checked; cash customers (no credit account) are confirmed as pay-on-delivery.
     * An order below the customer's agreed minimum is refused (error code below_terms) unless someone with that right
     * accepts it and says why ($waive).
     */
    public function confirm(Actor $actor, CustomerOrder $order, ?string $waive = null): CustomerOrder
    {
        $this->require($actor, 'sales.orders.manage', $order->warehouseModel());
        if ($order->status !== 'quotation') {
            throw new DomainException("{$this->label($order)} is already ".(CustomerOrder::STATUSES[$order->status] ?? $order->status).'.');
        }
        if ($order->lines()->count() === 0) {
            throw new DomainException('Add at least one line.');
        }
        $customer = Customer::findOrFail($order->customer_id);
        $waived = null;
        if (($terms = ModuleParts::get()->orderTerms()) && ($why = $terms->problem($customer, $order))) {
            if (trim((string) $waive) === '') {
                throw new DomainException($why, 'below_terms');
            }
            $this->require($actor, $terms->waivePermission(), $order->warehouseModel());
            $waived = mb_substr("{$why} Accepted: ".trim((string) $waive), 0, 255);
        }

        return $this->confirmChecked($actor, $order, $customer, $waived);
    }

    /** Confirm, or hold for a manager when credit (or, from the portal, the minimum: $belowTerms) is not met. */
    private function confirmChecked(Actor $actor, CustomerOrder $order, Customer $customer, ?string $waived, ?string $belowTerms = null): CustomerOrder
    {
        $problems = $customer->credit_limit_minor === null && ! $customer->credit_hold ? [] : $this->customers->creditProblems($customer, $order->total_minor, $order->id);
        if ($belowTerms !== null) {
            $problems[] = rtrim($belowTerms, '.');
        }

        return $this->recorder->transaction(function () use ($actor, $order, $customer, $problems, $waived) {
            $order->forceFill(['number' => $this->numbers->next($actor->tenantId, 'customer_order'), 'confirmed_at' => now(),
                'status' => $problems ? 'on_hold' : 'confirmed', 'hold_reason' => $problems ? mb_substr(ucfirst(implode('; ', $problems)), 0, 255) : null]);
            $this->recorder->save($actor, $order, $problems ? 'customer_order.held' : 'customer_order.confirmed', $waived, $order->branch_id);
            if ($problems) {
                $this->reviews->add($actor, 'credit_hold', 'customer_order', $order->id,
                    "Order {$order->number} for {$customer->name} (".Money::display($order->total_minor, $order->currency_code).') is on credit hold: '.implode('; ', $problems),
                    [], $order->branch_id);
            } else {
                app(Crm::class)->orderConfirmed($actor, $order); // the deal it came from is won
            }

            return $order;
        });
    }

    /** Release a credit hold: needs the override right, a limit covering the order, and not the person who entered it. */
    public function release(Actor $actor, CustomerOrder $order, string $reason): CustomerOrder
    {
        $this->require($actor, 'customers.credit.override', $order->warehouseModel());
        if ($order->status !== 'on_hold') {
            throw new DomainException("{$this->label($order)} is not on credit hold.");
        }
        if ($order->created_by && $order->created_by === $actor->id) {
            throw new DomainException('You entered this order, so someone else must release it.', 'own_document');
        }
        $excess = $this->customers->overrideAmount(Customer::findOrFail($order->customer_id), $order->total_minor, $order->id);
        if (! $this->authz->allowsAmount($actor->user, 'customers.credit.override', $order->warehouseModel(), 'credit_override_minor', $excess)) {
            throw new DomainException('This order is above your credit-override limit. Someone with a higher limit must release it.', 'over_limit');
        }
        if (trim($reason) === '') {
            throw new DomainException('Give a reason (e.g. “payment promised Friday”).');
        }

        return $this->recorder->transaction(function () use ($actor, $order, $reason) {
            $order->forceFill(['status' => 'confirmed', 'released_by_name' => $actor->name, 'released_at' => now()]);
            $this->recorder->save($actor, $order, 'customer_order.released', $reason, $order->branch_id);
            $this->reviews->closeBySystem('customer_order', $order->id, "Released by {$actor->name}: {$reason}");
            app(Crm::class)->orderConfirmed($actor, $order);

            return $order;
        });
    }

    /**
     * Let go what is still undelivered on a partly delivered order (a back-order nobody will wait for): the order is then
     * complete with what was delivered, and nothing more is owed either way. Lines keep what was ordered; closed_qty
     * records what was let go.
     */
    public function closeRest(Actor $actor, CustomerOrder $order, string $reason): CustomerOrder
    {
        $this->require($actor, 'sales.orders.manage', $order->warehouseModel());

        return $this->recorder->transaction(fn () => $this->letGo($actor, $order, $reason));
    }

    /** closeRest's work, inside the caller's transaction (also used by deliveries to a customer who takes no back-orders). */
    public function letGo(Actor $actor, CustomerOrder $order, string $reason): CustomerOrder
    {
        $order = CustomerOrder::lockForUpdate()->findOrFail($order->id);
        if ($order->status !== 'partially_delivered') {
            throw new DomainException("Only the rest of a partly delivered order can be let go; {$this->label($order)} is ".mb_strtolower(CustomerOrder::STATUSES[$order->status] ?? $order->status).'.');
        }
        if (trim($reason) === '') {
            throw new DomainException('Give a reason.');
        }
        $let = 0;
        foreach ($order->lines()->get() as $l) {
            if (($open = $l->openMilli()) > 0) {
                $l->closed_qty = Qty::format(Qty::toMilli((string) $l->closed_qty) + $open);
                $l->save();
                $let++;
            }
        }
        $order->forceFill(['status' => 'delivered', 'close_reason' => mb_substr(trim($reason), 0, 255)]);
        $this->reviews->closeBySystem('customer_order', $order->id, 'Rest of the order let go');

        return $this->recorder->save($actor, $order->load('lines'), 'customer_order.rest_closed', $reason." ({$let} line".($let === 1 ? '' : 's').')', $order->branch_id);
    }

    public function cancel(Actor $actor, CustomerOrder $order, string $reason): CustomerOrder
    {
        $this->require($actor, 'sales.orders.manage', $order->warehouseModel());
        if (! in_array($order->status, ['quotation', 'on_hold', 'confirmed', 'partially_delivered'], true)) {
            throw new DomainException("{$this->label($order)} cannot be cancelled now.");
        }
        if (trim($reason) === '') {
            throw new DomainException('Give a reason.');
        }
        $status = $order->status === 'quotation' ? 'lost' : 'cancelled'; // a partly delivered order closes; what was delivered stays invoiced
        $order->forceFill(['status' => $status, 'closed_at' => now(), 'close_reason' => mb_substr(trim($reason), 0, 255)]);
        $this->reviews->closeBySystem('customer_order', $order->id, 'Order cancelled');

        return $this->recorder->save($actor, $order, $status === 'lost' ? 'quotation.lost' : 'customer_order.cancelled', $reason, $order->branch_id);
    }

    /** @return list<array<string, mixed>> */
    private function priceLines(PriceList $list, array $rows, Customer $customer, Warehouse $warehouse): array
    {
        $items = [];
        foreach (array_values($rows) as $i => $r) {
            $unit = ProductUom::with('uom')->find($r['product_uom_id'] ?? null) ?? throw new DomainException('Choose a product and unit on every line.');
            $product = Product::with('taxGroup.rates')->where('is_active', true)->findOrFail($unit->product_id);
            $qty = Qty::toMilli((string) ($r['qty'] ?? '0'));
            if ($qty <= 0) {
                throw new DomainException("{$product->name}: enter a quantity above zero.");
            }
            $price = $this->prices->resolve($list, $product->id, $unit->id, $qty, now())?->amount_minor
                ?? throw new DomainException("{$product->name} ({$unit->uom->code}) has no {$list->name} price.");
            $items[$i] = ['product' => $product, 'unit' => $unit, 'qty_milli' => $qty, 'price_minor' => $price];
        }
        $discounts = $items ? (ModuleParts::get()->orderTerms()?->discounts($customer, $warehouse, $items) ?? []) : [];
        $out = [];
        foreach ($items as $i => ['product' => $product, 'unit' => $unit, 'qty_milli' => $qty, 'price_minor' => $listPrice]) {
            $off = $discounts[$i] ?? null;
            $price = $off ? $listPrice - Qty::divRound($listPrice * $off['bp'], 10000) : $listPrice;
            $lineTotal = Qty::divRound($qty * $price, 1000);
            $rates = $product->taxGroup?->rates->where('is_active', true)->map(fn ($x) => ['code' => $x->code, 'name' => $x->name, 'rate_bp' => $x->rate_bp])->values()->all() ?? [];
            $t = TaxCalculator::line($lineTotal, $rates, $list->prices_include_tax);
            $out[] = ['line_no' => $i + 1, 'product_id' => $product->id, 'product_uom_id' => $unit->id, 'sku' => $product->sku, 'name' => $product->name,
                'uom_code' => $unit->uom->code, 'factor' => $unit->factor, 'qty' => Qty::format($qty), 'delivered_qty' => '0.000', 'unit_price_minor' => $price,
                'list_price_minor' => $off ? $listPrice : null, 'terms_note' => $off ? mb_substr($off['note'], 0, 120) : null,
                'net_minor' => $t['net'], 'tax_minor' => $t['tax'], 'total_minor' => $t['gross'], 'tax_breakdown' => $t['breakdown']];
        }
        if ($out === []) {
            throw new DomainException('Add at least one line.');
        }

        return $out;
    }

    private function label(CustomerOrder $o): string
    {
        return $o->number ?? $o->quote_number;
    }

    private function require(Actor $actor, string $permission, Warehouse $warehouse): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission, $warehouse)) {
            throw new AccessDenied;
        }
    }
}
