<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Sales\DeliveryService;
use App\Domain\Sales\ReceivablesService;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\Invoice;
use App\Models\PriceList;
use App\Models\Warehouse;
use App\Security\ScopeType;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = Warehouse::where('branch_id', $this->branches['HQ']->id)->first();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00', carton: ['24', '330.00'], wholesale: '13.00');
    $this->ctn = $this->milo->units->firstWhere('is_base', false);
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->hq, $this->milo, $this->ctn, '40', 'opening', '');
    $this->wholesale = PriceList::where('code', 'WHOLESALE')->first();
    $this->actingAs(withMfa($this->owner));
});

it('prints the quotation, invoice, payment receipt and statement of a quote → order → delivery → payment', function () {
    $c = app(CustomerService::class)->save(actorFor($this->owner), new Customer, ['type' => 'business', 'name' => 'KOFI PROVISIONS', 'price_list_id' => $this->wholesale->id,
        'credit_limit_minor' => 1_000_000, 'payment_terms_days' => 30]);
    $orders = app(CustomerOrderService::class);

    $o = $orders->saveQuotation(actorFor($this->owner), new CustomerOrder, ['customer_id' => $c->id, 'warehouse_id' => $this->hq->id, 'customer_ref' => 'KP-88',
        'lines' => [['product_uom_id' => $this->ctn->id, 'qty' => '10']]]);
    $this->get(route('print.order', $o))->assertOk()->assertSee('QUOTATION')->assertSee($o->quote_number)->assertSee('3,300.00');

    $o = $orders->confirm(actorFor($this->owner), $o);
    app(DeliveryService::class)->deliver(actorFor($this->owner), $o);
    $inv = Invoice::sole();
    expect($o->fresh()->status)->toBe('delivered');
    $this->get(route('print.invoice', $inv))->assertOk()->assertSee('TAX INVOICE')->assertSee('KP-88')->assertSee('MILO 400G');

    $pay = app(ReceivablesService::class)->recordPayment(actorFor($this->owner), $c, $this->branches['HQ'], 'cash', 100000);
    $this->get(route('print.payment', $pay))->assertOk()->assertSee('PAYMENT RECEIPT')->assertSee($inv->number);
    $this->get(route('print.statement', ['customer' => $c->id, 'from' => now()->startOfMonth()->toDateString(), 'to' => now()->toDateString()]))
        ->assertOk()->assertSee('STATEMENT')->assertSee($inv->number)->assertSee('2,300.00');
});

it('hides sales and receivables from people without access', function () {
    $keeper = withMfa(staff($this->owner, 'yaw', 2, 'storekeeper', ScopeType::Branch, $this->branches['HQ']->id));
    $this->actingAs($keeper);
    $this->getJson('/office-api/customers')->assertForbidden();
    $this->getJson('/office-api/aged-receivables')->assertForbidden();
});

it('gives a newly installed owner unlimited approval limits', function () {
    expect($this->owner->roleAssignments()->first()->limits)->toMatchArray(['po_approve_minor' => 999_999_999_999, 'credit_override_minor' => 999_999_999_999]);
});
