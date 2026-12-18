<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Org\MergeService;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Sales\DeliveryService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\PriceList;
use App\Security\ScopeType;
use Modules\RetailWholesale\Domain\TradeService;
use Modules\RetailWholesale\Models\TradeAccount;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradeTier;

// Retail & Wholesale part 1 (2026-12-18): trade accounts and tiers, mixed-carton deals, the minimum order.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->hq = $this->b['HQ'];
    enableModule($this->owner, $this->hq, 'retail_wholesale'); // and off at Branch A
    withMfa($this->owner);
    $this->me = actorFor($this->owner);
    $this->trade = app(TradeService::class);
    $this->orders = app(CustomerOrderService::class);
    $this->milk = makeProduct($this->owner, 'MILK', 'Milk', '10.00', [12, '100.00'], '9.00');
    $this->rice = makeProduct($this->owner, 'RICE', 'Rice', '20.00', [12, '200.00'], '18.00');
    $this->shop = app(CustomerService::class)->save($this->me, new Customer, ['name' => 'Adom Stores', 'type' => 'business', 'phone' => '0241112233'])->fresh();
    $this->unit = fn ($p, string $code) => $p->units()->whereHas('uom', fn ($q) => $q->where('code', $code))->value('id');
    $this->quote = fn (array $lines, $branch = null, $customer = null) => $this->orders->saveQuotation($this->me, new CustomerOrder, ['customer_id' => ($customer ?? $this->shop)->id,
        'warehouse_id' => ($branch ?? $this->hq)->warehouses()->value('id'), 'lines' => array_map(fn ($l) => ['product_uom_id' => ($this->unit)($l[0], $l[1]), 'qty' => (string) $l[2]], $lines)]);
    $this->gold = fn (array $d = []) => $this->trade->saveTier($this->me, new TradeTier, $d + ['name' => 'Gold', 'price_list_id' => PriceList::where('code', 'WHOLESALE')->value('id'), 'discount_bp' => 200]);
});

it('sells to a tier from its price list with its discount, only where Wholesale is on', function () {
    $tier = ($this->gold)();
    $this->trade->saveAccount($this->me, $this->shop, ['tier_id' => $tier->id]);

    $line = ($this->quote)([[$this->milk, 'PC', 10]])->lines[0];
    expect($line->unit_price_minor)->toBe(882)->and($line->list_price_minor)->toBe(900)->and($line->terms_note)->toBe('Gold: 2% off')->and($line->total_minor)->toBe(8820);

    $elsewhere = ($this->quote)([[$this->milk, 'PC', 10]], $this->b['BA'])->lines[0];
    expect($elsewhere->unit_price_minor)->toBe(1000)->and($elsewhere->list_price_minor)->toBeNull();

    // Their own price list comes first; the tier's discount is off whichever list they buy from.
    app(CustomerService::class)->save($this->me, $this->shop, ['price_list_id' => PriceList::where('code', 'RETAIL')->value('id')]);
    expect(($this->quote)([[$this->milk, 'PC', 10]])->lines[0]->unit_price_minor)->toBe(980);
});

it('counts a mixed deal over every carton it covers, and gives the better of deal and tier, never both', function () {
    $tier = ($this->gold)();
    $this->trade->saveAccount($this->me, $this->shop, ['tier_id' => $tier->id]);
    $this->trade->saveDeal($this->me, new TradeDeal, ['name' => 'Mix 10', 'steps' => [['from' => 20, 'bp' => 800], ['from' => 10, 'bp' => 500]], 'product_ids' => [$this->milk->id, $this->rice->id]]);

    $of = fn (array $lines) => ($this->quote)($lines)->lines->pluck('unit_price_minor')->all();
    expect($of([[$this->milk, 'CTN', 6], [$this->rice, 'CTN', 3]]))->toBe([9800, 19600]) // 9 cartons: the tier's 2%
        ->and($of([[$this->milk, 'CTN', 6], [$this->rice, 'CTN', 4]]))->toBe([9500, 19000]) // 10 mixed: 5%, not 7%
        ->and($of([[$this->milk, 'CTN', 12], [$this->rice, 'CTN', 8]]))->toBe([9200, 18400])
        ->and($of([[$this->milk, 'CTN', 6], [$this->rice, 'CTN', 3], [$this->rice, 'PC', 50]]))->toBe([9800, 19600, 1764]); // loose pieces are not cartons
});

it('keeps a deal to its tiers and its days, and can count pieces instead', function () {
    $tier = ($this->gold)(['discount_bp' => 0]);
    $this->trade->saveAccount($this->me, $this->shop, []);
    $deal = $this->trade->saveDeal($this->me, new TradeDeal, ['name' => 'Pieces', 'count_in' => 'base', 'steps' => [['from' => 100, 'bp' => 1000]], 'tier_ids' => [$tier->id]]);
    $price = fn () => ($this->quote)([[$this->milk, 'CTN', 8], [$this->milk, 'PC', 4]])->lines[0]->unit_price_minor; // 8 × 12 + 4 = 100 pieces
    expect($price())->toBe(10000); // not on the tier
    $this->trade->saveAccount($this->me, $this->shop, ['tier_id' => $tier->id]);
    expect($price())->toBe(9000);
    $this->trade->saveDeal($this->me, $deal, ['starts_on' => now()->addDay()->toDateString()]);
    expect($price())->toBe(10000);
});

it('refuses steps that ask for more and give less', function () {
    $save = fn (array $steps) => $this->trade->saveDeal($this->me, new TradeDeal, ['name' => 'X', 'steps' => $steps]);
    expect(fn () => $save([]))->toThrow(DomainException::class, 'at least one step')
        ->and(fn () => $save([['from' => 10, 'bp' => 500], ['from' => 20, 'bp' => 400]]))->toThrow(DomainException::class, 'give more');
});

it('holds an order to the customer’s minimum unless someone who may accepts it and says why', function () {
    $this->trade->saveAccount($this->me, $this->shop, ['tier_id' => ($this->gold)(['min_order_minor' => 50000])->id]);
    $q = ($this->quote)([[$this->milk, 'PC', 10]]);
    expect(fn () => $this->orders->confirm($this->me, $q))->toThrow(DomainException::class, 'orders at least')->and($q->fresh()->status)->toBe('quotation');

    $rep = staff($this->owner, 'kofi', 2, 'sales_rep', ScopeType::Branch, $this->hq->id);
    expect(fn () => $this->orders->confirm(actorFor($rep), $q, 'Please'))->toThrow(AccessDenied::class);

    $this->orders->confirm($this->me, $q->fresh(), 'Opening order');
    expect($q->fresh()->status)->toBe('confirmed')->and(AuditEvent::where('action', 'customer_order.confirmed')->sole()->reason)->toContain('Accepted: Opening order');

    // Their own minimum wins over the tier's, and 0 means none.
    $this->trade->saveAccount($this->me, $this->shop, ['min_order_minor' => 0]);
    expect($this->orders->confirm($this->me, ($this->quote)([[$this->milk, 'PC', 1]]))->status)->toBe('confirmed');
});

it('invoices what was agreed', function () {
    $this->trade->saveAccount($this->me, $this->shop, ['tier_id' => ($this->gold)()->id, 'order_note' => 'Back gate, before 10']);
    app(InventoryService::class)->adjust($this->me, $this->hq->warehouses()->first(), $this->milk, $this->milk->units->first(), '20', 'opening', '', null, '5.00');
    $o = $this->orders->confirm($this->me, ($this->quote)([[$this->milk, 'PC', 10]]));
    expect($o->note)->toBe('Back gate, before 10')->and(app(DeliveryService::class)->deliver($this->me, $o, [$o->lines[0]->id => '4'])['invoice']->total_minor)->toBe(3528);
});

it('shows the accounts, saves them, and archives a tier only when nobody is on it', function () {
    $this->actingAs($this->owner, 'web');
    $tier = $this->postJson('/office-api/wholesale/tiers', ['name' => 'Silver', 'discount' => '2.5', 'minimum' => '300'])->assertOk()->json('id');
    $this->postJson('/office-api/wholesale/tiers', ['name' => 'silver'])->assertStatus(422)->assertJsonPath('detail', 'There is already a tier named silver.');
    $this->assertCount(1, $this->getJson('/office-api/wholesale/customers?q=adom')->assertOk()->json('results'));
    $this->postJson('/office-api/wholesale/accounts', ['customer_id' => $this->shop->id, 'tier_id' => $tier, 'rep_id' => $this->owner->id])->assertOk();
    expect($this->getJson('/office-api/wholesale/customers?q=adom')->json('results'))->toBe([]);

    $o = ($this->quote)([[$this->milk, 'CTN', 10]]);
    $this->getJson("/office-api/customer-orders/{$o->id}")->assertJsonPath('actions.below_terms', null)->assertJsonPath('lines.0.terms', 'Silver: 2.5% off')->assertJsonPath('lines.0.list_price', 10000);
    $this->postJson("/office-api/customer-orders/{$o->id}/action", ['action' => 'confirm'])->assertOk();
    foreach (['name', 'ordered', 'last', 'balance'] as $sort) {
        $row = $this->getJson("/office-api/wholesale/accounts?rep={$this->owner->id}&tier={$tier}&sort={$sort}&dir=desc")->assertOk()->assertJsonPath('total', 1)->json('rows.0');
    }
    expect($row)->toMatchArray(['name' => 'ADOM STORES', 'tier' => 'Silver', 'discount' => '2.5%', 'minimum' => 30000, 'ordered' => 97500, 'last' => now()->toDateString()]);

    $small = ($this->quote)([[$this->milk, 'PC', 1]]);
    $this->getJson("/office-api/customer-orders/{$small->id}")->assertJsonPath('actions.below_terms.can_accept', true);
    $this->postJson("/office-api/customer-orders/{$small->id}/action", ['action' => 'confirm'])->assertStatus(422);
    $this->postJson("/office-api/customer-orders/{$small->id}/action", ['action' => 'confirm', 'reason' => 'Sample'])->assertOk();

    $this->postJson('/office-api/wholesale/deals', ['name' => 'Any 10', 'count_in' => 'pack', 'steps' => [['from' => 10, 'percent' => '5']], 'product_ids' => [$this->milk->id], 'tier_ids' => [$tier]])->assertOk();
    $this->getJson('/office-api/wholesale/terms')->assertOk()->assertJsonPath('deals.0.state', 'running')->assertJsonPath('deals.0.for', 'Silver')->assertJsonPath('deals.0.covers', 'MILK · MILK')
        ->assertJsonPath('tiers.0.accounts', 1)->assertJsonPath('tiers.0.values.discount', '2.5');

    $this->postJson("/office-api/wholesale/tiers/{$tier}/archive", ['reason' => 'No longer used'])->assertStatus(422);
    $this->postJson('/office-api/wholesale/accounts/'.$row['id'].'/archive', ['reason' => 'Stopped buying'])->assertOk();
    $this->postJson("/office-api/wholesale/tiers/{$tier}/archive", ['reason' => 'No longer used'])->assertOk();
    $this->getJson('/office-api/wholesale/accounts')->assertJsonPath('total', 0);
    $this->getJson('/office-api/wholesale/accounts?show=archived')->assertJsonPath('total', 1);

    $teller = withMfa(staff($this->owner, 'yaa', 2, 'teller', ScopeType::Branch, $this->hq->id));
    $this->actingAs($teller, 'web')->getJson('/office-api/wholesale/accounts')->assertForbidden();
});

it('offers a wholesale manager only the products of their own business', function () {
    $this->milk->forceFill(['industry_id' => $this->hq->fresh()->industry_id])->save();
    $this->rice->forceFill(['industry_id' => $this->b['BA']->fresh()->industry_id])->save(); // the grocery's
    $manager = withMfa(staff($this->owner, 'esi', 4, 'branch_manager', ScopeType::Branch, $this->hq->id));
    $find = fn (string $q) => $this->getJson("/office-api/wholesale/products?q={$q}")->assertOk()->json('results');
    $this->actingAs($manager, 'web');
    expect($find('milk'))->toHaveCount(1)->and($find('rice'))->toBe([]);
});

it('moves the trade account when duplicates are merged, unless the kept customer has one', function () {
    $copy = app(CustomerService::class)->save($this->me, new Customer, ['name' => 'Adom Store', 'type' => 'business', 'phone' => '0242223344'])->fresh();
    $this->trade->saveAccount($this->me, $copy, []);
    app(MergeService::class)->merge($this->me, 'customer', $copy, $this->shop, 'Same shop');
    expect(TradeAccount::sole()->customer_id)->toBe($this->shop->id);
});
