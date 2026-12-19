<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Office\TodoData;
use App\Domain\Payments\MomoCollections;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Sales\DeliveryService;
use App\Http\Middleware\OutsidePage;
use App\Mail\PlainMessage;
use App\Models\Barcode;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerPayment;
use App\Models\Industry;
use App\Models\Message;
use App\Models\ReviewItem;
use App\Security\ScopeType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Modules\RetailWholesale\Domain\TradeService;
use Modules\RetailWholesale\Models\TradePortalContact;
use Modules\RetailWholesale\Models\TradeTier;

// Retail & Wholesale part 4 (2026-12-19): the trade portal, a paid add-on. People added by staff sign in with a code;
// they order at their own prices, follow orders and deliveries, see their statement and pay by mobile money.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 10:00'));
    [$this->tenant, $this->owner] = installCompany();
    activateTestLicense(['features' => ['finance', 'hr', 'trade_portal']]);
    $this->b = setUpBranches($this->owner);
    $this->hq = $this->b['HQ'];
    enableModule($this->owner, $this->hq, 'retail_wholesale');
    withMfa($this->owner);
    $this->me = actorFor($this->owner);
    $this->wh = $this->hq->warehouses()->first();
    $milk = makeProduct($this->owner, 'MILK', 'Milk', '10.00', [12, '100.00'], '9.00');
    $this->ctn = $milk->units()->whereHas('uom', fn ($q) => $q->where('code', 'CTN'))->first();
    app(InventoryService::class)->adjust($this->me, $this->wh, $milk, $this->ctn, '50', 'opening', '', null, '80.00');
    $this->rep = staff($this->owner, 'kojo', 3, 'cashier', ScopeType::Branch, $this->hq->id);
    $this->shop = app(CustomerService::class)->save($this->me, new Customer, ['name' => 'Adom Stores', 'type' => 'business', 'payment_terms_days' => 7])->fresh();
    $tier = app(TradeService::class)->saveTier($this->me, new TradeTier, ['name' => 'Gold', 'discount_bp' => 500, 'min_order_minor' => 30000]);
    $this->account = app(TradeService::class)->saveAccount($this->me, $this->shop, ['tier_id' => $tier->id, 'rep_id' => $this->rep->id]);
    $this->slug = $this->tenant->fresh()->slug;
    Mail::fake();
});

/** Staff add a person; the person asks for a code by e-mail and signs in with it. */
function portalSignIn($t, string $email = 'ama@adom.test', string $phone = '0241234567'): void
{
    $t->actingAs($t->owner)->postJson("/office-api/wholesale/accounts/{$t->account->id}/people", ['name' => 'Ama Adom', 'phone' => $phone, 'email' => $email])->assertOk();
    auth()->logout();
    $t->post("/trade/{$t->slug}/sign-in", ['login' => strtoupper($email)])->assertRedirect("/trade/{$t->slug}");
    $code = null;
    Mail::assertSent(PlainMessage::class, function ($m) use (&$code) {
        return preg_match('/code is (\d{6})/', $m->text, $x) && ($code = $x[1]);
    });
    $t->post("/trade/{$t->slug}/code", ['code' => $code])->assertRedirect("/trade/{$t->slug}/order");
}

it('is there only with the paid add-on, and lets in only people staff added, by a code that is never kept', function () {
    activateTestLicense(['features' => ['finance', 'hr']]);
    $this->get("/trade/{$this->slug}")->assertNotFound();
    $this->actingAs($this->owner)->getJson("/office-api/wholesale/accounts/{$this->account->id}/portal")->assertForbidden();
    $this->getJson('/office-api/wholesale/accounts')->assertJsonPath('portal', false);

    activateTestLicense(['features' => ['finance', 'hr', 'trade_portal']]);
    $this->actingAs($this->owner)->postJson("/office-api/wholesale/accounts/{$this->account->id}/people", ['name' => 'Ama Adom', 'phone' => '0241234567', 'invite' => true])
        ->assertOk()->assertJsonPath('message', 'Saved, and the portal\'s address sent to them.');
    expect(Message::where('template_key', 'trade_portal_invite')->value('body'))->toContain("/trade/{$this->slug}");
    $this->getJson('/office-api/wholesale/accounts')->assertJsonPath('portal', true)->assertJsonPath('rows.0.portal_people', 1);
    $this->getJson("/office-api/wholesale/accounts/{$this->account->id}/portal")->assertOk()->assertJsonPath('people.0.name', 'Ama Adom')
        ->assertJsonPath('supplied_from', $this->wh->name);
    // A number opens one customer's portal only.
    $other = app(CustomerService::class)->save($this->me, new Customer, ['name' => 'Nkwa Mart', 'type' => 'business'])->fresh();
    $acct2 = app(TradeService::class)->saveAccount($this->me, $other, []);
    $this->postJson("/office-api/wholesale/accounts/{$acct2->id}/people", ['name' => 'Ama', 'phone' => '+233 24 123 4567'])->assertStatus(422)
        ->assertJsonPath('detail', "That number or address already signs in for ADOM STORES. Each one opens one customer's portal.");

    // Signing in: the code goes by SMS; the message log never keeps it.
    auth()->logout();
    $this->get("/trade/{$this->slug}")->assertOk()->assertSee('Send me a code');
    $this->post("/trade/{$this->slug}/sign-in", ['login' => '024 123 4567'])->assertRedirect();
    $sms = Message::where('template_key', 'trade_portal_code')->sole();
    expect($sms->body)->toContain('······')->not->toMatch('/\d{6}/');
    $this->get("/trade/{$this->slug}")->assertSee('We sent a six-digit code to your phone ending 567');
    $this->post("/trade/{$this->slug}/code", ['code' => '000000'])->assertRedirect()->assertSessionHas('trade_error', 'That code is not right. Check it and try again.');
    $this->get("/trade/{$this->slug}/order")->assertRedirect("/trade/{$this->slug}");

    // A number nobody added gets the very same answers.
    $this->post("/trade/{$this->slug}/code", ['again' => 1]);
    $this->post("/trade/{$this->slug}/sign-in", ['login' => '0209999999'])->assertRedirect();
    expect(Message::where('template_key', 'trade_portal_code')->count())->toBe(1);
    $this->get("/trade/{$this->slug}")->assertSee('six-digit code');
    $this->post("/trade/{$this->slug}/code", ['code' => '123456'])->assertSessionHas('trade_error', 'That code is not right. Check it and try again.');

    // Taken off by staff: they cannot sign in any more.
    portalSignIn($this, 'buyer@adom.test', '0551112222');
    $this->get("/trade/{$this->slug}/order")->assertOk()->assertSee('Hello Ama Adom');
    $person = TradePortalContact::where('email', 'buyer@adom.test')->sole();
    $this->actingAs($this->owner)->postJson("/office-api/wholesale/accounts/{$this->account->id}/people/{$person->id}/remove")->assertOk();
    auth()->logout();
    $this->get("/trade/{$this->slug}/order")->assertRedirect("/trade/{$this->slug}");
    expect(DB::table('audit_events')->where('action', 'trade_portal.signed_in')->value('actor_name'))->toBe('Ama Adom for ADOM STORES (trade portal)');
});

it('orders at their own prices: confirmed within their terms, else on hold for their rep', function () {
    portalSignIn($this);
    $this->get("/trade/{$this->slug}/order")->assertOk()->assertSee('MILK')->assertSee('GH₵ 95.00')->assertSee('Gold: 5% off')->assertSee('50 in stock');

    // Two cartons: GHS 190, below the Gold minimum of GHS 300 — it may still be sent, and waits.
    $this->post("/trade/{$this->slug}/basket", ['unit_id' => $this->ctn->id, 'qty' => '2'])->assertRedirect();
    $this->get("/trade/{$this->slug}/basket")->assertOk()->assertSee('GH₵ 190.00')->assertSee('we confirm it once someone has looked at this');
    $this->post("/trade/{$this->slug}/place", ['reference' => 'PO-77'])->assertRedirect();
    $held = CustomerOrder::where('customer_ref', 'PO-77')->sole();
    expect($held->status)->toBe('on_hold')->and($held->source)->toBe('portal')->and($held->total_minor)->toBe(19000)
        ->and($held->hold_reason)->toContain('orders at least GH₵ 300.00 at a time')
        ->and($held->created_by_name)->toBe('Ama Adom for ADOM STORES (trade portal)')
        ->and(ReviewItem::where('subject_id', $held->id)->value('type'))->toBe('credit_hold');
    // The rep is told and has it on To-do; the person gets a message.
    expect(DB::table('notifications')->where('notifiable_id', $this->rep->id)->value('data'))->toContain("Portal order {$held->number} is waiting for you");
    $this->actingAs($this->rep);
    $todo = collect((new TodoData($this->rep))->build()['groups'])->firstWhere('key', 'trade_portal');
    expect($todo['count'])->toBe(1)->and($todo['items'][0]['title'])->toBe($held->number);
    Mail::assertSent(PlainMessage::class, fn ($m) => str_contains($m->text, "We have your order {$held->number}") && str_contains($m->text, 'We will confirm it shortly.'));
    auth()->logout();

    // Four cartons: within the minimum and no credit limit: confirmed at once; then the same again from the order.
    $this->post("/trade/{$this->slug}/basket", ['unit_id' => $this->ctn->id, 'qty' => '4']);
    $this->post("/trade/{$this->slug}/place")->assertRedirect()->assertSessionHas('trade_done');
    $ok = CustomerOrder::where('source', 'portal')->where('status', 'confirmed')->sole();
    expect($ok->total_minor)->toBe(38000);
    $this->post("/trade/{$this->slug}/orders/{$ok->id}/again")->assertRedirect("/trade/{$this->slug}/basket");
    $this->get("/trade/{$this->slug}/basket")->assertSee('GH₵ 380.00');

    // Delivered: the delivery note and invoice open from the order; another customer's order does not.
    app(DeliveryService::class)->deliver($this->me, $ok);
    $page = $this->get("/trade/{$this->slug}/orders/{$ok->id}")->assertOk()->assertSee('Deliveries');
    $invoice = DB::table('invoices')->where('customer_order_id', $ok->id)->first();
    $delivery = DB::table('deliveries')->where('customer_order_id', $ok->id)->first();
    $page->assertSee($invoice->number)->assertSee($delivery->number);
    $this->get("/trade/{$this->slug}/invoices/{$invoice->id}")->assertOk()->assertSee($invoice->number);
    $this->get("/trade/{$this->slug}/deliveries/{$delivery->id}")->assertOk()->assertSee('Delivery note');
    $other = app(CustomerService::class)->save($this->me, new Customer, ['name' => 'Nkwa Mart', 'type' => 'business'])->fresh();
    $svc = app(CustomerOrderService::class);
    $theirs = $svc->confirm($this->me, $svc->saveQuotation($this->me, new CustomerOrder, ['customer_id' => $other->id, 'warehouse_id' => $this->wh->id,
        'lines' => [['product_uom_id' => $this->ctn->id, 'qty' => '1']]]));
    $this->get("/trade/{$this->slug}/orders/{$theirs->id}")->assertNotFound();
    $this->get("/trade/{$this->slug}/orders")->assertOk()->assertSee($ok->number)->assertDontSee($theirs->number);
});

it('takes a mobile money payment that records itself against the invoices chosen', function () {
    portalSignIn($this);
    $this->post("/trade/{$this->slug}/basket", ['unit_id' => $this->ctn->id, 'qty' => '4']);
    $this->post("/trade/{$this->slug}/place");
    $order = CustomerOrder::where('source', 'portal')->sole();
    $invoice = app(DeliveryService::class)->deliver($this->me, $order)['invoice'];
    $this->get("/trade/{$this->slug}/account")->assertOk()->assertSee('GH₵ 380.00')->assertSee('Pay as you usually do');

    app(MomoCollections::class)->saveGateway($this->me, ['provider' => 'paystack', 'credentials' => ['secret_key' => 'sk_test_abc123'], 'is_active' => true]);
    Http::fake([
        'api.paystack.co/charge' => Http::response(['status' => true, 'data' => ['status' => 'pay_offline', 'id' => 777]]),
        'api.paystack.co/transaction/verify/*' => Http::sequence()->push(['status' => true, 'data' => ['status' => 'ongoing', 'id' => 777]])
            ->push(['status' => true, 'data' => ['status' => 'success', 'id' => 777, 'amount' => 38000]]),
    ]);
    $this->get("/trade/{$this->slug}/account")->assertSee('Pay by mobile money');
    $r = $this->post("/trade/{$this->slug}/pay", ['amount' => '380', 'network' => 'mtn', 'phone' => '0241234567', 'invoices' => [$invoice->id]]);
    $charge = DB::table('momo_charges')->sole();
    $r->assertRedirect("/trade/{$this->slug}/pay/{$charge->id}");
    expect($charge->customer_id)->toBe($this->shop->id)->and($charge->device_id)->toBeNull();
    $this->get("/trade/{$this->slug}/pay/{$charge->id}")->assertSee('Approve the request on your phone');
    $this->travel(6)->seconds();
    $this->get("/trade/{$this->slug}/pay/{$charge->id}")->assertSee('Approve the request on your phone'); // the provider: still waiting
    $this->travel(6)->seconds();
    $this->get("/trade/{$this->slug}/pay/{$charge->id}")->assertSee('Paid. Thank you.');

    $payment = CustomerPayment::sole();
    expect($payment->method)->toBe('momo')->and($payment->amount_minor)->toBe(38000)->and($payment->received_by_name)->toBe('Mobile money (Ama Adom, trade portal)')
        ->and(DB::table('momo_charges')->value('customer_payment_id'))->toBe($payment->id)
        ->and((int) DB::table('customer_balances')->where('customer_id', $this->shop->id)->value('balance_minor'))->toBe(0);
    // A second check does not record it twice; staff see where it went.
    $this->get("/trade/{$this->slug}/pay/{$charge->id}")->assertSee($payment->number);
    expect(CustomerPayment::count())->toBe(1);
    $this->actingAs($this->owner)->getJson('/office-api/system/momo?unused=1')->assertOk()->assertJsonCount(0, 'rows');
    $this->getJson('/office-api/system/momo')->assertJsonPath('rows.0.till', 'Trade portal')->assertJsonPath('rows.0.sale', $payment->number);
});

// Walk-through in the browser, 2026-12-19.

it('says the same to somebody nobody added, also how many codes they may ask for, so it tells nobody who buys here', function () {
    $this->actingAs($this->owner)->postJson("/office-api/wholesale/accounts/{$this->account->id}/people", ['name' => 'Ama Adom', 'phone' => '0241234567', 'email' => 'ama@adom.test'])->assertOk();
    auth()->logout();
    $said = fn (string $login) => collect(range(1, 4))->map(function () use ($login) {
        $this->post("/trade/{$this->slug}/code", ['again' => 1]);
        $r = $this->from("/trade/{$this->slug}")->post("/trade/{$this->slug}/sign-in", ['login' => $login]);
        $error = session('trade_error');

        return $error ?? preg_replace('/\s+/', ' ', strip_tags($this->get($r->headers->get('Location'))->getContent()));
    })->map(fn ($text) => preg_replace('/(ending )\d{3}/', '$1nnn', $text))->all();
    $known = $said('0241234567');
    expect($known[0])->toContain('your phone ending nnn')->and($known[3])->toContain('Too many codes')->and($said('0209999999'))->toBe($known);
    $this->post("/trade/{$this->slug}/code", ['again' => 1]);
    $this->post("/trade/{$this->slug}/sign-in", ['login' => 'Nobody@Else.test']);
    $this->get("/trade/{$this->slug}")->assertSee('n…@else.test');
});

it('keeps where the code went after a wrong one, and opens the portal even when the back office was asked for first', function () {
    $this->actingAs($this->owner)->postJson("/office-api/wholesale/accounts/{$this->account->id}/people", ['name' => 'Ama Adom', 'phone' => '0241234567', 'email' => 'ama@adom.test'])->assertOk();
    auth()->logout();
    $this->withSession(['url.intended' => url('/office/')]); // the back office was opened in this browser
    $this->get("/trade/{$this->slug}/account")->assertRedirect("/trade/{$this->slug}"); // where they wanted to go
    $this->post("/trade/{$this->slug}/sign-in", ['login' => 'ama@adom.test'])->assertRedirect();
    $this->get("/trade/{$this->slug}")->assertSee('a…@adom.test');
    $this->post("/trade/{$this->slug}/code", ['code' => 'nope'])->assertRedirect();
    $this->get("/trade/{$this->slug}")->assertSee('That code is not right')->assertSee('a…@adom.test');
    $code = null;
    Mail::assertSent(PlainMessage::class, function ($m) use (&$code) {
        return preg_match('/code is (\d{6})/', $m->text, $x) && ($code = $x[1]);
    });
    $this->post("/trade/{$this->slug}/code", ['code' => $code])->assertRedirect("/trade/{$this->slug}/account");
});

it('finds by name, code or barcode, and offers only what this kind of business sells, in groups with something in them', function () {
    $trade = Industry::findOrFail($this->hq->fresh()->industry_id);
    $factory = Industry::where('module_key', 'grocery')->firstOrFail();
    $milk = $this->ctn->product;
    $groups = collect(['Dairy' => $trade, 'Bakery' => $factory, 'Empty' => $trade])->map(fn ($i, $name) => Category::forceCreate(['tenant_id' => $this->tenant->id, 'industry_id' => $i->id, 'name' => $name, 'is_active' => true]));
    $milk->forceFill(['industry_id' => $trade->id, 'category_id' => $groups['Dairy']->id])->save();
    $bread = makeProduct($this->owner, 'BREAD', 'Bread', '10.00', null, '9.00');
    $bread->forceFill(['industry_id' => $factory->id, 'category_id' => $groups['Bakery']->id])->save();
    $shared = makeProduct($this->owner, 'BAGS', 'Carrier bags', '10.00', null, '9.00');
    $shared->forceFill(['industry_id' => null])->save();

    portalSignIn($this);
    $this->get("/trade/{$this->slug}/order")->assertOk()->assertSee('MILK')->assertSee('CARRIER BAGS')->assertDontSee('BREAD')
        ->assertSee($groups['Dairy']->id)->assertDontSee($groups['Bakery']->id)->assertDontSee($groups['Empty']->id);
    $barcode = Barcode::where('product_id', $milk->id)->value('code');
    foreach (['mil', 'MILK', $barcode] as $q) {
        $this->get("/trade/{$this->slug}/order?q={$q}")->assertOk()->assertSee('95.00')->assertDontSee('CARRIER BAGS');
    }
    $this->get("/trade/{$this->slug}/order?q=nothing-like-it")->assertOk()->assertSee('Nothing found');
    $this->post("/trade/{$this->slug}/basket", ['unit_id' => $bread->units->first()->id, 'qty' => '2'])->assertSessionHas('trade_error', 'That item is not on sale now.');
    // Back to the same item, where it says so.
    $this->from("/trade/{$this->slug}/order?q=mil")->post("/trade/{$this->slug}/basket", ['unit_id' => $this->ctn->id, 'qty' => '2'])
        ->assertRedirect("/trade/{$this->slug}/order?q=mil#u-{$this->ctn->id}");
    $this->get("/trade/{$this->slug}/order")->assertSee('id="u-'.$this->ctn->id.'"', false)->assertSee('In your order');
});

it('shows the customer the same when somebody of another business is signed in to the back office in that browser', function () {
    $dairy = Category::forceCreate(['tenant_id' => $this->tenant->id, 'industry_id' => $this->hq->fresh()->industry_id, 'name' => 'Dairy', 'is_active' => true]);
    $this->ctn->product->forceFill(['category_id' => $dairy->id])->save();
    $grocer = withMfa(staff($this->owner, 'adwoa', 4, 'branch_manager', ScopeType::Branch, $this->b['BA']->id));
    $this->actingAs($grocer, 'web');
    expect(Category::whereKey($dairy->id)->exists())->toBeFalse(); // in the back office they do not see it
    portalSignIn($this);
    $this->actingAs($grocer, 'web');

    $this->get("/trade/{$this->slug}/order")->assertOk()->assertSee('MILK')->assertSee($dairy->id);
    $this->post("/trade/{$this->slug}/basket", ['unit_id' => $this->ctn->id, 'qty' => '4']);
    $this->get("/trade/{$this->slug}/basket")->assertOk()->assertSee('380.00');
    $this->post("/trade/{$this->slug}/place")->assertRedirect();
    expect(CustomerOrder::withoutGlobalScopes()->where('source', 'portal')->value('customer_id'))->toBe($this->shop->id);
});

it('marks every page for customers and suppliers as one', function () {
    $pages = collect(app('router')->getRoutes()->getRoutes())->filter(fn ($r) => preg_match('#^(shop|trade|track|statement-pdf|po|w|u|help|r|q|s)/#', $r->uri()));
    expect($pages->count())->toBeGreaterThan(30)
        ->and($pages->reject(fn ($r) => in_array(OutsidePage::class, $r->gatherMiddleware(), true))->map->uri()->values()->all())->toBe([]);
});
