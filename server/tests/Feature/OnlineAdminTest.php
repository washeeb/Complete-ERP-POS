<?php

use App\Domain\Channels\ChannelAdmin;
use App\Domain\Channels\OnlineOrderService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Support\DomainException;
use App\Models\PriceList;
use App\Models\SalesChannel;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    enableModule($this->owner, $this->branches['BA'], 'storefront');
    $this->wh = Warehouse::where('branch_id', $this->branches['BA']->id)->first();
    $this->retail = PriceList::where('code', 'RETAIL')->first();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '58.00');
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->wh, $this->milo, $this->milo->units->first(), '10', 'opening', '');
    $this->actingAs(withMfa($this->owner));
});

it('keeps a WooCommerce channel\'s secrets encrypted and shows its webhook address', function () {
    $id = $this->postJson('/office-api/online/channels', ['type' => 'woocommerce', 'name' => 'Woo shop', 'branch_id' => $this->branches['BA']->id, 'warehouse_id' => $this->wh->id,
        'price_list_id' => $this->retail->id, 'safety_stock' => '2', 'base_url' => 'https://shop.example.test',
        'secrets' => ['consumer_key' => 'ck_test', 'consumer_secret' => 'cs_test', 'webhook_secret' => 'whsec_test']])->assertOk()->json('id');

    $c = SalesChannel::findOrFail($id);
    expect($c->credentials)->toBe(['consumer_key' => 'ck_test', 'consumer_secret' => 'cs_test'])->and($c->webhook_secret)->toBe('whsec_test')
        ->and(DB::table('sales_channels')->value('credentials'))->not->toContain('ck_test');

    $list = $this->getJson('/office-api/online/channels')->assertOk();
    expect(json_encode($list->json(), JSON_UNESCAPED_SLASHES))->toContain("/api/v1/channels/{$c->id}/webhooks")->not->toContain('ck_test')->not->toContain('whsec_test');
});

it('refuses a shop address another shop already uses', function () {
    $data = ['type' => 'storefront', 'branch_id' => $this->branches['BA']->id, 'warehouse_id' => $this->wh->id, 'price_list_id' => $this->retail->id];
    app(ChannelAdmin::class)->save(actorFor($this->owner), new SalesChannel, $data + ['name' => 'Osu Shop']);
    app(ChannelAdmin::class)->save(actorFor($this->owner), new SalesChannel, $data + ['name' => 'Osu  shop']);
})->throws(DomainException::class, 'already taken');

it('shows online orders only for the branches a person may see', function () {
    $shop = app(ChannelAdmin::class)->activate(actorFor($this->owner), app(ChannelAdmin::class)->save(actorFor($this->owner), new SalesChannel, [
        'type' => 'storefront', 'name' => 'Osu Shop', 'branch_id' => $this->branches['BA']->id, 'warehouse_id' => $this->wh->id, 'price_list_id' => $this->retail->id]));
    app(OnlineOrderService::class)->ingest($shop, ['external_id' => 'x2', 'number' => 'WEB-X2', 'customer' => ['name' => 'Kofi'],
        'payment_status' => 'pay_at_pickup', 'lines' => [['sku' => 'MILO', 'qty' => '1', 'unit_price_minor' => 5800]]]);
    expect($this->getJson('/office-api/online/orders')->assertOk()->getContent())->toContain('WEB-X2');
    $otherBranchCs = staff($this->owner, 'cs1', 2, 'customer_service', ScopeType::Branch, $this->branches['HQ']->id);

    $this->actingAs(withMfa($otherBranchCs), 'web');
    expect($this->getJson('/office-api/online/orders')->assertOk()->getContent())->not->toContain('WEB-X2');
    $this->getJson('/office-api/online/channels')->assertForbidden();
});
