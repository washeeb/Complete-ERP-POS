<?php

use App\Domain\Channels\ChannelAdmin;
use App\Domain\Channels\OnlineOrderService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Support\DomainException;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\SalesChannel;
use App\Models\SalesOrder;
use App\Models\StockReservation;
use App\Models\Warehouse;
use App\Security\ScopeType;
use App\Support\Settings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Pharmacy\Domain\PharmacyReports;
use Modules\Pharmacy\Models\OnlinePrescription;
use Modules\Pharmacy\Models\Prescription;

// Prescription-only medicines ordered online (owner decision 2026-12-18): the prescription comes with the order, and a
// pharmacist checks it before the order is accepted.

beforeEach(function () {
    $this->withoutVite();
    Storage::fake('local');
    [$this->tenant, $this->owner] = installCompany();
    $this->branch = setUpBranches($this->owner, [
        ['code' => 'HQ', 'name' => 'Head Office', 'is_hq' => true, 'tills' => 1, 'modules' => ['retail_wholesale']],
        ['code' => 'BA', 'name' => 'Branch A', 'is_hq' => false, 'tills' => 1, 'modules' => ['pharmacy']],
    ])['BA'];
    $this->o = actorFor($this->owner);
    enableModule($this->owner, $this->branch, 'storefront');
    $this->wh = Warehouse::where('branch_id', $this->branch->id)->first();
    $this->amox = makeProduct($this->owner, 'AMOX', 'Amoxicillin 500mg', retail: '35.00');
    $this->amox->forceFill(['drug_schedule' => 'pom'])->save();
    $this->vitc = makeProduct($this->owner, 'VITC', 'Vitamin C', retail: '10.00');
    foreach ([$this->amox, $this->vitc] as $p) {
        app(InventoryService::class)->adjust($this->o, $this->wh, $p, $p->units->first(), '20', 'opening', '', 'x', '4.00');
    }
    $this->shop = app(ChannelAdmin::class)->activate($this->o, app(ChannelAdmin::class)->save($this->o, new SalesChannel, ['type' => 'storefront', 'name' => 'Osu Shop', 'branch_id' => $this->branch->id,
        'warehouse_id' => $this->wh->id, 'price_list_id' => PriceList::where('code', 'RETAIL')->value('id'), 'safety_stock' => '0']));
    $this->pharmacist = withMfa(staff($this->owner, 'abena', 4, 'pharmacist', ScopeType::Branch, $this->branch->id));
    $this->details = fn (array $files = []) => ['name' => 'Ama Owusu', 'phone' => '0241112222', 'token' => (string) Str::uuid7(), 'website' => ''] + ($files ? ['files' => $files] : []);
    $this->basket = fn ($product, int $qty = 1) => $this->post('/shop/osu-shop/cart', ['product_id' => $product->id, 'qty' => $qty]);
    $this->photo = fn () => UploadedFile::fake()->image('rx.jpg', 600, 800);
});

it('asks for the prescription at checkout, only when a medicine needs one', function () {
    $this->get('/shop/osu-shop')->assertOk()->assertSee('Prescription needed');
    ($this->basket)($this->vitc);
    $this->get('/shop/osu-shop/cart')->assertOk()->assertDontSee('Your prescription');
    $this->post('/shop/osu-shop/checkout', ($this->details)())->assertSessionHasNoErrors();
    expect(SalesOrder::sole()->status)->toBe('confirmed')->and(OnlinePrescription::count())->toBe(0);

    ($this->basket)($this->amox);
    $this->get('/shop/osu-shop/cart')->assertOk()->assertSee('Your prescription')->assertSee('AMOXICILLIN 500MG');
    $this->post('/shop/osu-shop/checkout', ($this->details)())->assertSessionHasErrors('files');
    $script = tempnam(sys_get_temp_dir(), 'rx'); // a real file: a fake one claims the type its name suggests
    file_put_contents($script, '<?php echo 1;');
    $this->post('/shop/osu-shop/checkout', ($this->details)([new UploadedFile($script, 'rx.jpg', 'image/jpeg', null, true)]))->assertSessionHasErrors('files.0'); // its content, not its name
    unlink($script);
    expect(SalesOrder::count())->toBe(1);
});

it('holds the order until a pharmacist accepts it, then files the prescription when the medicine is handed over', function () {
    ($this->basket)($this->amox, 2);
    $this->get($this->post('/shop/osu-shop/checkout', ($this->details)([($this->photo)()]))->headers->get('Location'))->assertOk()->assertSee('Waiting for your prescription to be checked');
    $order = SalesOrder::sole();
    expect($order->status)->toBe('pending')->and(StockReservation::where('source_id', $order->id)->where('status', 'active')->exists())->toBeTrue()
        ->and($this->pharmacist->notifications()->count())->toBe(1);

    $svc = app(OnlineOrderService::class);
    expect(fn () => $svc->markReady($this->o, $order))->toThrow(DomainException::class)
        ->and(fn () => $svc->fulfil($this->o, $order, 'cash'))->toThrow(DomainException::class, 'not been accepted yet');

    // Someone who runs the online orders but is no pharmacist sees that it waits, not the prescription itself.
    $clerk = withMfa(staff($this->owner, 'yaa', 4, 'ecommerce_manager', ScopeType::Branch, $this->branch->id));
    $this->actingAs($clerk, 'web');
    $check = $this->getJson("/office-api/online/orders/{$order->id}")->assertOk()->json('checks.0');
    expect($check['waiting'])->toBeTrue()->and($check['can'])->toBeFalse()->and($check['files'])->toBe([]);
    $this->get("/online-order-file/{$order->id}/0")->assertNotFound();
    $this->postJson("/office-api/online/orders/{$order->id}/action", ['action' => 'accept', 'data' => ['prescriber_name' => 'Dr. A', 'issued_on' => '2026-01-01']])->assertForbidden();

    $this->actingAs($this->pharmacist, 'web');
    $check = $this->getJson("/office-api/online/orders/{$order->id}")->assertOk()->json('checks.0');
    expect($check['can'])->toBeTrue()->and($check['files'][0]['image'])->toBeTrue()->and(collect($check['fields'])->pluck('id')->all())->toContain('prescriber_name', 'issued_on');
    $this->get($check['files'][0]['url'])->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $accept = fn (array $data) => $this->postJson("/office-api/online/orders/{$order->id}/action", ['action' => 'accept', 'data' => $data]);
    $accept(['prescriber_name' => '', 'issued_on' => now()->toDateString()])->assertStatus(422);
    $accept(['prescriber_name' => 'Dr. Akwasi Sarkodie', 'issued_on' => now()->addDay()->toDateString()])->assertStatus(422);
    $accept(['patient_name' => 'Ama Owusu', 'prescriber_name' => 'Dr. Akwasi Sarkodie', 'prescriber_reg_no' => 'MDC/1', 'issued_on' => now()->subDay()->toDateString()])->assertOk();
    expect($order->fresh()->status)->toBe('confirmed')->and(Prescription::count())->toBe(0); // nothing dispensed yet

    $svc->fulfil($this->o, $order->fresh(), 'cash');
    $rx = Prescription::sole();
    expect($rx->only(['prescriber_name', 'pharmacist_id', 'sales_order_id']))->toBe(['prescriber_name' => 'Dr. Akwasi Sarkodie', 'pharmacist_id' => $this->pharmacist->id, 'sales_order_id' => $order->id])
        ->and($rx->customer->name)->toBe('AMA OWUSU')->and(Customer::where('phone', 'like', '%241112222')->count())->toBe(1);
    expect($this->getJson("/office-api/prescriptions/{$rx->id}")->assertOk()->json('medicines.0'))->toContain('AMOXICILLIN 500MG');
});

it('deletes what the customer sent when the order is refused, and tells them why', function () {
    ($this->basket)($this->amox);
    $page = $this->post('/shop/osu-shop/checkout', ($this->details)([($this->photo)()]))->headers->get('Location');
    $order = SalesOrder::sole();
    $path = OnlinePrescription::sole()->files[0]['path'];
    Storage::disk('local')->assertExists($path);

    $this->actingAs($this->pharmacist, 'web'); // who has no right to manage online orders otherwise
    $this->postJson("/office-api/online/orders/{$order->id}/action", ['action' => 'cancel', 'reason' => 'The prescription is more than a year old'])->assertOk();
    Storage::disk('local')->assertMissing($path);
    expect(OnlinePrescription::sole()->only(['status', 'files']))->toBe(['status' => 'refused', 'files' => []])
        ->and(StockReservation::where('source_id', $order->id)->where('status', 'active')->exists())->toBeFalse();
    $this->get($page)->assertOk()->assertSee('more than a year old');
});

it('puts an online sale of a controlled medicine in the register, and waits for orders from other web shops too', function () {
    $this->amox->forceFill(['drug_schedule' => 'controlled'])->save();
    $order = app(OnlineOrderService::class)->ingest(tap($this->shop)->forceFill(['type' => 'woocommerce']), ['external_id' => '77', 'number' => 'WC-77', 'customer' => ['name' => 'Kofi', 'phone' => '0209998888'],
        'payment_status' => 'paid', 'lines' => [['sku' => 'AMOX', 'qty' => '1', 'unit_price_minor' => 3500]]])['order'];
    expect($order->status)->toBe('pending');
    $this->actingAs($this->pharmacist, 'web');
    expect($this->getJson("/office-api/online/orders/{$order->id}")->json('checks.0.note'))->toContain('No prescription came');
    app(OnlineOrderService::class)->accept(actorFor($this->pharmacist), $order, ['prescriber_name' => 'Dr. B', 'issued_on' => now()->toDateString()]);
    app(OnlineOrderService::class)->fulfil($this->o, $order->fresh());

    $rows = PharmacyReports::controlledRegister($this->wh->id, now()->toDateString(), now()->toDateString())[0]['rows'];
    expect(collect($rows)->firstWhere('receipt_no', 'WC-77'))->toMatchObject(['prescriber_name' => 'Dr. B', 'patient' => 'KOFI']);
});

it('asks for nothing where the branch lets tellers sell the medicine without a prescription', function () {
    app(Settings::class)->set($this->o, 'pharmacy.pom_rule', 'free');
    ($this->basket)($this->amox);
    $this->get('/shop/osu-shop/cart')->assertOk()->assertDontSee('Your prescription');
    $this->post('/shop/osu-shop/checkout', ($this->details)())->assertSessionHasNoErrors();
    expect(SalesOrder::sole()->status)->toBe('confirmed');
});
