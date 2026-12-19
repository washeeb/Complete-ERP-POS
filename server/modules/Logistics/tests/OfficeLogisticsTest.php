<?php

use App\Domain\Channels\ChannelAdmin;
use App\Domain\Channels\OnlineOrderService;
use App\Domain\Inventory\InventoryService;
use App\Models\PriceList;
use App\Models\SalesChannel;
use App\Models\StockLevel;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryZone;

// Logistics in the back office (2026-12-18): the dispatch board, deliveries, runs, the riders' cash and zones.

beforeEach(function () {
    Storage::fake('local');
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->hq = $this->b['HQ'];
    enableModule($this->owner, $this->hq, 'storefront');
    enableModule($this->owner, $this->hq, 'logistics');
    withMfa($this->owner);
    $this->wh = Warehouse::where('branch_id', $this->hq->id)->first();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00');
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->wh, $this->milo, $this->milo->units->first(), '100', 'opening', '', null, '10.00');
    $this->shop = app(ChannelAdmin::class)->save(actorFor($this->owner), new SalesChannel, ['name' => 'Shop', 'type' => 'storefront', 'branch_id' => $this->hq->id, 'warehouse_id' => $this->wh->id,
        'price_list_id' => PriceList::where('code', 'RETAIL')->first()->id, 'safety_stock' => '0']);
    app(ChannelAdmin::class)->activate(actorFor($this->owner), $this->shop);
    $this->order = app(OnlineOrderService::class)->ingest($this->shop->fresh(), ['external_id' => '1', 'number' => 'WEB-1', 'customer' => ['name' => 'Akosua', 'phone' => '0241234567'],
        'fulfilment' => 'delivery', 'address' => ['address' => '12 Boundary Road, East Legon'], 'payment_status' => 'unpaid',
        'lines' => [['product_uom_id' => $this->milo->units->first()->id, 'qty' => '2', 'unit_price_minor' => 1500]]])['order'];
    $this->rider = staff($this->owner, 'kwesi', 2, 'delivery_rider', ScopeType::Branch, $this->hq->id);
    $this->actingAs($this->owner, 'web');
    $this->sent = function () {
        $job = $this->postJson('/office-api/logistics/jobs', ['source_type' => 'sales_order', 'source_id' => $this->order->id])->assertOk()->json('id');
        $run = $this->postJson('/office-api/logistics/runs', ['branch_id' => $this->hq->id, 'rider_id' => $this->rider->id, 'job_ids' => [$job]])->assertOk()->json('id');
        $this->postJson("/office-api/logistics/runs/{$run}/action", ['action' => 'start'])->assertOk();

        return [$job, $run];
    };
    $this->code = fn (string $job) => $this->postJson("/office-api/logistics/jobs/{$job}/action", ['action' => 'code'])->assertOk()->json('code');
});

it('takes an online order from the board to delivered and the cash counted in', function () {
    $this->postJson('/office-api/logistics/zones', ['branch_id' => $this->hq->id, 'name' => 'Legon', 'areas' => ['East Legon'], 'minutes' => 45])->assertOk();
    $board = $this->getJson('/office-api/logistics/board?branch='.$this->hq->id)->assertOk()->json();
    expect($board['orders'])->toHaveCount(1)->and($board['orders'][0])->toMatchArray(['number' => 'WEB-1', 'address' => '12 Boundary Road, East Legon', 'paid' => false, 'total' => 3000])
        ->and(array_column($board['riders'], 'id'))->toContain($this->rider->id)->and($board['can'])->toBe(['dispatch' => true, 'cash' => true]);

    [$job, $run] = ($this->sent)();
    $board = $this->getJson('/office-api/logistics/board?branch='.$this->hq->id)->json();
    expect($board['orders'])->toBe([])->and($board['runs'][0])->toMatchArray(['rider' => 'Kwesi', 'status' => 'out', 'can_settle' => false])->and($board['runs'][0]['jobs'][0]['zone'])->toBe('Legon');

    $body = ['action' => 'deliver', 'received_by' => 'Akosua', 'code' => ($this->code)($job), 'paid_method' => 'cash'];
    $this->postJson("/office-api/logistics/jobs/{$job}/action", $body)->assertOk();
    $one = $this->getJson("/office-api/logistics/jobs/{$job}")->assertOk()->json();
    expect($one)->toMatchArray(['status' => 'delivered', 'received_by' => 'Akosua', 'code_ok' => true, 'collected' => 3000, 'paid_label' => 'Cash', 'photo' => null])->and($one)->not->toHaveKey('code');

    // Whoever counts is not told the amount, before or when the count is wrong.
    $runs = $this->getJson('/office-api/logistics/runs')->assertOk()->json('rows');
    expect($runs[0])->toMatchArray(['status' => 'back', 'cash_expected' => null, 'can_settle' => true]);
    $wrong = $this->postJson("/office-api/logistics/runs/{$run}/action", ['action' => 'settle', 'counted_minor' => 2900])->assertStatus(422)->json('detail');
    expect($wrong)->toContain('does not match')->not->toContain('30');
    $this->postJson("/office-api/logistics/runs/{$run}/action", ['action' => 'settle', 'counted_minor' => 3000])->assertOk();
    expect($this->getJson('/office-api/logistics/runs?status=closed')->json('rows.0'))->toMatchArray(['cash_expected' => 3000, 'cash_counted' => 3000, 'delivered' => 1, 'stops' => 1]);
});

it('counts wrong codes although nothing is delivered, and records who looked at the code', function () {
    [$job] = ($this->sent)();
    $right = ($this->code)($job);
    expect(DB::table('audit_events')->where('action', 'delivery_job.code_shown')->count())->toBe(1);
    $wrong = ['action' => 'deliver', 'received_by' => 'X', 'code' => $right === '1111' ? '2222' : '1111', 'paid_method' => 'cash'];
    foreach (range(1, 5) as $i) {
        $this->postJson("/office-api/logistics/jobs/{$job}/action", $wrong)->assertStatus(422);
    }
    expect(DeliveryJob::find($job)->code_tries)->toBe(5);
    expect($this->postJson("/office-api/logistics/jobs/{$job}/action", ['code' => $right] + $wrong)->assertStatus(422)->json('error'))->toBe('code_locked');
});

it('does not charge or issue an order twice when the office completed it while the rider was out', function () {
    [$job, $run] = ($this->sent)();
    app(OnlineOrderService::class)->fulfil(actorFor($this->owner), $this->order->fresh(), 'cash');
    $this->postJson("/office-api/logistics/jobs/{$job}/action", ['action' => 'deliver', 'received_by' => 'Akosua', 'code' => ($this->code)($job)])->assertOk();
    expect((string) StockLevel::where('warehouse_id', $this->wh->id)->where('product_id', $this->milo->id)->value('on_hand'))->toBe('98.000')
        ->and(DeliveryJob::find($job)->collected_minor)->toBe(0)->and(DeliveryRun::find($run)->status)->toBe('closed');
});

it('keeps proof pictures, other branches and zones to the people allowed', function () {
    [$job] = ($this->sent)();
    Storage::disk('local')->put('delivery-proof/a.jpg', 'picture');
    DeliveryJob::whereKey($job)->update(['photo_path' => 'delivery-proof/a.jpg']);
    $this->get("/office-api/logistics/jobs/{$job}/proof/photo")->assertOk();
    $this->get("/office-api/logistics/jobs/{$job}/proof/signature")->assertNotFound();

    enableModule($this->owner, $this->b['BA'], 'logistics'); // in use at both, so only the branch keeps them apart
    $elsewhere = staff($this->owner, 'abena', 4, 'branch_manager', ScopeType::Branch, $this->b['BA']->id); // another branch's manager
    $this->actingAs(withMfa($elsewhere), 'web');
    $this->getJson("/office-api/logistics/jobs/{$job}")->assertNotFound();
    $this->get("/office-api/logistics/jobs/{$job}/proof/photo")->assertNotFound();

    $cashier = staff($this->owner, 'efua', 3, 'cashier', ScopeType::Branch, $this->hq->id); // counts cash, sends nothing
    $this->actingAs(withMfa($cashier), 'web');
    expect($this->getJson('/office-api/logistics/board')->assertOk()->json('can'))->toBe(['dispatch' => false, 'cash' => true]);
    $this->postJson('/office-api/logistics/jobs', ['source_type' => 'errand', 'branch_id' => $this->hq->id, 'contact_name' => 'A', 'address' => 'B'])->assertStatus(403);
    $this->postJson("/office-api/logistics/jobs/{$job}/action", ['action' => 'code'])->assertStatus(403);
    $this->getJson('/office-api/logistics/zones')->assertStatus(403);
});

it('archives and restores a zone, and new addresses no longer get it meanwhile', function () {
    $id = $this->postJson('/office-api/logistics/zones', ['branch_id' => $this->hq->id, 'name' => 'Osu', 'areas' => []])->assertOk()->json('id');
    $this->postJson('/office-api/logistics/zones', ['branch_id' => $this->hq->id, 'name' => 'OSU'])->assertStatus(422); // once per branch
    $errand = fn () => DeliveryJob::find($this->postJson('/office-api/logistics/jobs', ['source_type' => 'errand', 'branch_id' => $this->hq->id, 'contact_name' => 'Bank', 'address' => 'High Street, Osu'])->json('id'));
    expect($errand()->zone_id)->toBe($id);
    $this->postJson("/office-api/logistics/zones/{$id}/archive", ['reason' => 'Too far'])->assertOk();
    expect($errand()->zone_id)->toBeNull()->and($this->getJson('/office-api/logistics/zones')->json('rows'))->toBe([]);
    expect($this->getJson('/office-api/logistics/zones?show=archived')->json('rows.0.can_restore'))->toBeTrue();
    $this->postJson("/office-api/logistics/zones/{$id}/archive", ['restore' => true])->assertOk();
    expect(DeliveryZone::find($id)->archived_at)->toBeNull();
});

it('opens the board on the branch with something to send', function () {
    enableModule($this->owner, $this->b['BA'], 'logistics');
    $this->getJson('/office-api/logistics/board')->assertOk()->assertJsonPath('branch', $this->hq->id); // an online order waits there
    $this->order->forceFill(['status' => 'cancelled'])->save();
    $this->postJson('/office-api/logistics/jobs', ['source_type' => 'errand', 'branch_id' => $this->b['BA']->id, 'contact_name' => 'Ama', 'address' => 'Osu'])->assertOk();
    $this->getJson('/office-api/logistics/board')->assertJsonPath('branch', $this->b['BA']->id);
    $this->getJson('/office-api/logistics/board?branch='.$this->hq->id)->assertJsonPath('branch', $this->hq->id); // the one chosen stays
});
