<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Customers\StatementSender;
use App\Domain\Inventory\InventoryService;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Sales\DeliveryService;
use App\Domain\Support\AccessDenied;
use App\Mail\PlainMessage;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\Message;
use App\Security\ScopeType;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Mail;
use Modules\RetailWholesale\Domain\RebateService;
use Modules\RetailWholesale\Domain\TradeService;
use Modules\RetailWholesale\Domain\TradeStatements;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeRebateScheme;

// Retail & Wholesale part 3b (2026-12-19): statements to trade customers — each month by themselves (a setting) and on
// request, by WhatsApp or SMS and e-mail, with a signed link to the PDF, what is overdue and rebate progress.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00'));
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->hq = $this->b['HQ'];
    enableModule($this->owner, $this->hq, 'retail_wholesale');
    withMfa($this->owner);
    $this->me = actorFor($this->owner);
    $this->wh = $this->hq->warehouses()->first();
    $milk = makeProduct($this->owner, 'MILK', 'Milk', '10.00', [12, '100.00'], '9.00');
    $ctn = $milk->units()->whereHas('uom', fn ($q) => $q->where('code', 'CTN'))->first();
    app(InventoryService::class)->adjust($this->me, $this->wh, $milk, $ctn, '200', 'opening', '', null, '80.00');
    $customers = app(CustomerService::class);
    $this->shop = $customers->save($this->me, new Customer, ['name' => 'Adom Stores', 'type' => 'business', 'email' => 'accounts@adom.test', 'phone' => '0241234567',
        'payment_terms_days' => 7])->fresh();
    $this->quiet = $customers->save($this->me, new Customer, ['name' => 'Nkwa Mart', 'type' => 'business'])->fresh(); // no balance, no contact
    $this->paid = $customers->save($this->me, new Customer, ['name' => 'Ebo Ventures', 'type' => 'business', 'payment_terms_days' => 7])->fresh(); // owes, no contact
    foreach ([$this->shop, $this->quiet, $this->paid] as $c) {
        app(TradeService::class)->saveAccount($this->me, $c, []);
    }
    $orders = app(CustomerOrderService::class);
    $this->buy = function (Customer $c, int $cartons) use ($orders, $ctn) {
        $o = $orders->confirm($this->me, $orders->saveQuotation($this->me, new CustomerOrder, ['customer_id' => $c->id, 'warehouse_id' => $this->wh->id,
            'lines' => [['product_uom_id' => $ctn->id, 'qty' => (string) $cartons]]]));

        return app(DeliveryService::class)->deliver($this->me, $o)['invoice'];
    };
    $this->travelTo(CarbonImmutable::parse('2026-12-05 10:00'));
    ($this->buy)($this->shop, 15); // GHS 1,500 in December, due 12 Dec
    ($this->buy)($this->paid, 2);
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00'));
    app(RebateService::class)->saveScheme($this->me, new TradeRebateScheme, ['name' => 'Quarterly volume', 'period' => 'quarter', 'vat' => 'lower',
        'steps' => [['from' => 200_000, 'bp' => 200]]]);
    ($this->buy)($this->shop, 5); // GHS 500 so far this quarter (416.67 before tax): GHS 1,583.33 short of 2%
    Mail::fake();
});

it('sends a statement with the balance, what is overdue, rebate progress and a link to the PDF', function () {
    $acct = TradeAccount::where('customer_id', $this->shop->id)->sole();
    expect(app(TradeStatements::class)->sendOne($this->me, $acct, 'this'))->toBe(2); // SMS (no WhatsApp provider) and e-mail

    $sms = Message::where('channel', 'sms')->sole();
    expect($sms->to)->toEndWith('241234567')
        ->and($sms->body)->toContain('1 Jan to 20 Jan 2027')->toContain('2,000.00')->toContain('Overdue: GH')->toContain('/statement-pdf/');
    Mail::assertSent(PlainMessage::class, fn ($m) => str_contains($m->text, 'Quarterly volume: buy GH') && str_contains($m->text, '1,583.33 more by 31 Mar 2027 to get 2% back.'));
    expect($acct->fresh()->statement_sent_for->toDateString())->toBe('2027-01-01');

    // The signed link opens the PDF without signing in; changed, it does not.
    preg_match('~https?://\S+/statement-pdf/\S+~', $sms->body, $m);
    $path = parse_url($m[0], PHP_URL_PATH).'?'.parse_url($m[0], PHP_URL_QUERY);
    auth()->logout();
    $this->get($path)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get(str_replace('from=2027-01-01', 'from=2026-01-01', $path))->assertForbidden();

    // The printed statement shows the rebate line too.
    $this->actingAs($this->owner)->get("/print/statement/{$this->shop->id}?from=2027-01-01&to=2027-01-20")->assertOk()->assertSee('Quarterly volume: buy');
});

it('sends last month to everyone with a balance once, by itself on the first days of the month, unless switched off', function () {
    $statements = app(TradeStatements::class);
    expect($statements->monthly($this->tenant->id, CarbonImmutable::parse('2027-01-20')))->toBe(0); // after the 10th: not by itself

    $this->travelTo(CarbonImmutable::parse('2027-01-02 07:10'));
    expect($statements->monthly($this->tenant->id))->toBe(1) // Adom; Ebo owes but has no phone or e-mail; Nkwa owes nothing
        ->and(Message::where('channel', 'sms')->count())->toBe(1)
        ->and(Message::where('channel', 'sms')->value('body'))->toContain('1 Dec to 31 Dec 2026')->toContain('1,500.00');
    expect($statements->monthly($this->tenant->id))->toBe(0); // once a month

    app(Settings::class)->set($this->me, 'wholesale.monthly_statements', false);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 07:10'));
    expect($statements->monthly($this->tenant->id))->toBe(0);

    // The button sends anyway, and names who could not be reached.
    $this->actingAs($this->owner)->postJson('/office-api/wholesale/statements', ['period' => 'last'])->assertOk()
        ->assertJsonPath('message', '1 statement sent. Not sent (no phone or e-mail): EBO VENTURES.');
    $this->getJson('/office-api/wholesale/accounts')->assertOk()->assertJsonPath('can_send', true)->assertJsonPath('monthly', false);
    expect($this->getJson('/office-api/settings')->assertOk()->getContent())->toContain('wholesale.monthly_statements') // its own group, where the module is on
        ->and($this->getJson('/office-api/message-templates')->assertOk()->getContent())->toContain('Customer statement');
});

it('lets only managers and debt collectors send statements', function () {
    $teller = staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->hq->id);
    $acct = TradeAccount::where('customer_id', $this->shop->id)->sole();
    expect(fn () => app(TradeStatements::class)->sendOne(actorFor($teller), $acct, 'this'))->toThrow(AccessDenied::class);
    $this->actingAs($teller)->postJson('/office-api/wholesale/statements', ['period' => 'this', 'account_id' => $acct->id])->assertForbidden();
    expect(Message::count())->toBe(0)
        ->and(app(StatementSender::class)->notes($this->quiet, CarbonImmutable::parse('2027-01-20')))->toBe(['Quarterly volume: buy GH₵ 2,000.00 more by 31 Mar 2027 to get 2% back.']);
});
