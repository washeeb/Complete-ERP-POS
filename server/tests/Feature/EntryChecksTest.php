<?php

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiReply;
use App\Domain\Ai\CopilotTools;
use App\Domain\Ai\EntryCheckAdvisor;
use App\Domain\Ai\Masker;
use App\Domain\Analytics\EntryChecks;
use App\Domain\Devices\DeviceService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Pos\SaleService;
use App\Domain\Pos\ShiftService;
use App\Domain\Pricing\PriceResolver;
use App\Domain\Pricing\PromotionEngine;
use App\Domain\Support\DomainException;
use App\Models\EntryFinding;
use App\Models\PriceList;
use App\Models\Sale;
use App\Models\Till;
use App\Models\Warehouse;
use App\Security\ScopeType;
use App\Support\Qty;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\FakeAiProvider;

// Entry checks (owner 2026-12-04): till shortfalls, refunds, discounts, stock and odd entries found by fixed rules,
// marked checked or fine, explained by the AI with staff names masked, seen by whom the owner allows.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = $this->branches['HQ'];
    $this->o = actorFor($this->owner);
    $this->wh = Warehouse::where('branch_id', $this->hq->id)->first();
    $this->sugar = makeProduct($this->owner, 'SUGAR', 'Sugar 1kg', retail: '20.00');
    app(InventoryService::class)->adjust($this->o, $this->wh, $this->sugar, $this->sugar->units->first(), '500', 'opening', '', null, '19.50');
    $this->retail = PriceList::where('code', 'RETAIL')->first();
    $this->till = Till::where('branch_id', $this->hq->id)->first();
    [$this->device] = app(DeviceService::class)->register($this->o, ['branch_id' => $this->hq->id, 'till_id' => $this->till->id, 'name' => 'T1', 'kind' => 'pos']);
    $this->device->forceFill(['status' => 'active'])->save();
    $this->cashier = staff($this->owner, 'efua', 2, 'teller', ScopeType::Till, $this->till->id);
    $this->shift = app(ShiftService::class)->open($this->device, $this->cashier, 0);
    $this->seq = 0;
    $this->n = 0;
    AiGateway::fake(null);
});

afterEach(fn () => AiGateway::fake(null));

function ecSale($t): Sale
{
    $p = $t->sugar;
    $unit = $p->units->first();
    $price = app(PriceResolver::class)->resolve($t->retail, $p->id, $unit->id, Qty::toMilli('1'), now())->amount_minor;
    $calc = PromotionEngine::compute(['lines' => [['key' => '0', 'product_id' => $p->id, 'category_id' => $p->category_id, 'qty_milli' => 1000, 'unit_price_minor' => $price,
        'tax' => $p->taxGroup->rates->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate_bp' => $r->rate_bp])->values()->all(), 'manual' => null]],
        'inclusive' => true, 'coupon' => null, 'sale_discount_bp' => 0, 'promotions' => []]);

    return app(SaleService::class)->post($t->device, $t->cashier, ['id' => (string) Str::uuid7(), 'device_seq' => ++$t->seq, 'occurred_at' => now()->toIso8601String(),
        'price_list_id' => $t->retail->id, 'shift_id' => $t->shift->id,
        'lines' => [['product_id' => $p->id, 'product_uom_id' => $unit->id, 'qty' => '1', 'unit_price_minor' => $price, 'line_total_minor' => $calc['lines'][0]['total']]],
        'totals' => ['net_minor' => $calc['net'], 'tax_minor' => $calc['tax'], 'total_minor' => $calc['total']],
        'payments' => [['method' => 'cash', 'amount_minor' => $calc['total'], 'tendered_minor' => $calc['total']]]])['sale'];
}

/** A copy of a sale's header at another time, with other values (history for the checks, no stock moved). */
function ecClone($t, Sale $s, CarbonImmutable $at, array $over = [], int $sign = 1): string
{
    $id = (string) Str::uuid7();
    $n = ++$t->n;
    $row = (array) DB::table('sales')->where('id', $s->id)->first();
    $m = fn ($v) => $v === null ? null : $sign * (int) $v;
    DB::table('sales')->insert(array_merge($row, ['id' => $id, 'device_seq' => 200000 + $n, 'receipt_no' => $row['receipt_no']."-E{$n}", 'occurred_at' => $at->utc(),
        'received_at' => $at->utc(), 'payload_hash' => hash('sha256', $id), 'net_minor' => $m($row['net_minor']), 'tax_minor' => $m($row['tax_minor']),
        'total_minor' => $m($row['total_minor']), 'paid_minor' => $m($row['paid_minor'])], $over));

    return $id;
}

/** One of each kind of entry worth a second look. */
function ecEntries($t): Sale
{
    $sale = ecSale($t);
    $at = CarbonImmutable::now('UTC')->subHours(2);
    $original = ecClone($t, $sale, $at); // a sale two hours ago
    DB::table('shifts')->where('id', $t->shift->id)->update(['status' => 'closed', 'closed_at' => now()->utc(), 'closed_by' => $t->cashier->id, 'closed_by_name' => 'Efua',
        'expected_cash_minor' => 10000, 'counted_cash_minor' => 7000, 'over_short_minor' => -3000]);
    ecClone($t, $sale, $at->addMinutes(5), ['kind' => 'return', 'original_sale_id' => null], -1); // refund without a receipt
    ecClone($t, $sale, $at->addMinutes(10), ['kind' => 'return', 'original_sale_id' => $original], -1); // refunded at once by the same cashier
    ecClone($t, $sale, $at->subHour(), ['discount_minor' => 2000]); // 50 % off, nobody approved it
    ecClone($t, $sale, CarbonImmutable::now('UTC')->startOfDay()->subDay()->setTime(23, 30)); // out of hours
    DB::table('till_drawer_events')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $t->tenant->id, 'branch_id' => $t->hq->id, 'till_id' => $t->till->id,
        'device_id' => $t->device->id, 'shift_id' => $t->shift->id, 'kind' => 'payout', 'amount_minor' => 5000, 'payee' => 'Plumber', 'user_id' => $t->cashier->id,
        'user_name' => 'Efua', 'offline' => false, 'occurred_at' => now()->utc(), 'origin_node' => 'hq', 'created_at' => now()]);
    DB::table('stock_adjustments')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $t->tenant->id, 'number' => 'ADJ-9001', 'branch_id' => $t->hq->id,
        'warehouse_id' => $t->wh->id, 'reason_code' => 'damaged', 'status' => 'posted', 'value_minor' => -60000, 'created_by_name' => 'Kojo', 'submitted_by_name' => 'Kojo',
        'posted_by_name' => 'Kojo', 'submitted_at' => now(), 'posted_at' => now(), 'origin_node' => 'hq', 'version' => 1, 'created_at' => now(), 'updated_at' => now()]);

    return $sale;
}

it('finds each kind of entry worth a look, once, and keeps the figures of open ones fresh', function () {
    ecEntries($this);
    $r = app(EntryChecks::class)->run($this->tenant->id);
    $checks = EntryFinding::pluck('check')->all();

    foreach (['short_shift', 'no_receipt_refund', 'quick_refund', 'big_discount', 'out_of_hours', 'payout_unapproved', 'big_adjustment', 'self_approved'] as $c) {
        expect($checks)->toContain($c);
    }
    $short = EntryFinding::where('check', 'short_shift')->sole();
    expect($short->amount_minor)->toBe(3000)->and($short->user_name)->toBe('Efua')->and($short->area)->toBe('cash')
        ->and(EntryFinding::where('check', 'big_discount')->sole()->severity)->toBe('warning') // not approved
        ->and($r['new'])->toBe(count($checks))
        ->and(app(EntryChecks::class)->run($this->tenant->id)['new'])->toBe(0); // the same entries again: nothing new

    DB::table('shifts')->where('id', $this->shift->id)->update(['over_short_minor' => -4000]);
    app(EntryChecks::class)->run($this->tenant->id);
    expect($short->fresh()->amount_minor)->toBe(4000);
});

it('is marked checked (with what was done) or fine, once, never by the person it is about', function () {
    ecEntries($this);
    app(EntryChecks::class)->run($this->tenant->id);
    $svc = app(EntryChecks::class);
    $f = EntryFinding::where('check', 'short_shift')->sole();

    expect(fn () => $svc->review($this->o, $f, 'checked', ''))->toThrow(DomainException::class, 'Say what was found');
    $manager = staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->hq->id);
    expect(fn () => $svc->review(actorFor($this->cashier), $f, 'fine'))->toThrow(DomainException::class, 'your own entry');

    $svc->review(actorFor($manager), $f, 'checked', 'Counted again: GH₵ 30 paid to a supplier, receipt filed.');
    expect($f->fresh()->status)->toBe('checked')->and($f->fresh()->reviewed_by_name)->toBe('Kofi')
        ->and(DB::table('audit_events')->where('action', 'entry_finding.checked')->where('subject_id', $f->id)->exists())->toBeTrue()
        ->and(fn () => $svc->review($this->o, $f->fresh(), 'fine'))->toThrow(DomainException::class, 'already looked');

    DB::table('shifts')->where('id', $this->shift->id)->update(['over_short_minor' => -9000]);
    app(EntryChecks::class)->run($this->tenant->id);
    expect($f->fresh()->amount_minor)->toBe(3000); // a reviewed finding keeps what was reviewed
});

it('shows each person their branches, lets the owner switch someone off, and never the owner', function () {
    ecEntries($this);
    app(EntryChecks::class)->run($this->tenant->id);
    withMfa($this->owner);
    $manager = withMfa(staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->branches['BA']->id));
    $svc = app(EntryChecks::class);

    $this->actingAs($this->owner, 'web');
    $list = $this->getJson('/office-api/entry-checks')->assertOk()->json();
    expect($list['total'])->toBe(EntryFinding::count())->and($list['can_choose_people'])->toBeTrue()
        ->and(collect($list['summary'])->firstWhere('id', 'cash')['open'])->toBeGreaterThan(0);
    expect(collect($this->getJson('/office-api/entry-checks/people')->json('people'))->pluck('name')->all())->toContain('Kofi');

    $this->actingAs($manager, 'web');
    expect($this->getJson('/office-api/entry-checks')->assertOk()->json('total'))->toBe(0); // another branch's findings
    $this->getJson('/office-api/entry-checks/people')->assertForbidden();
    expect(fn () => $svc->setAccess(actorFor($manager), $this->cashier, false))->toThrow(DomainException::class, 'Only the owner');

    $this->actingAs($this->owner, 'web');
    $this->postJson("/office-api/entry-checks/people/{$manager->id}", ['on' => false])->assertOk();
    expect($svc->canSee($manager->fresh()))->toBeFalse()
        ->and(DB::table('audit_events')->where('action', 'entry_checks.access_off')->exists())->toBeTrue();
    $this->actingAs($manager->fresh(), 'web');
    $this->getJson('/office-api/entry-checks')->assertForbidden();

    expect(fn () => $svc->setAccess($this->o, $this->owner, false))->toThrow(DomainException::class, 'always see')
        ->and($svc->canSee($this->owner))->toBeTrue()
        ->and($svc->canSee($this->cashier))->toBeFalse(); // a teller's role does not include it
});

it('answers in Ask your business with staff names masked, and sends the morning summary to the bell', function () {
    ecEntries($this);
    $started = CarbonImmutable::now()->subSecond();
    app(EntryChecks::class)->run($this->tenant->id);
    $tools = app(CopilotTools::class);
    $manager = staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->hq->id);

    expect(array_column($tools->definitions($this->owner), 'name'))->toContain('entry_checks')
        ->and(array_column($tools->definitions($this->cashier), 'name'))->not->toContain('entry_checks');
    $t = $tools->run($this->owner, new Masker(true), 'entry_checks', []);
    expect(json_encode($t))->toContain('[Staff 1]')->not->toContain('Efua')->and(count($t['rows']))->toBe(EntryFinding::count());

    $manager->forceFill(['entry_checks_off' => true])->save();
    expect(array_column($tools->definitions($manager->fresh()), 'name'))->not->toContain('entry_checks');

    expect(app(EntryChecks::class)->digest($this->tenant->id, $started))->toBe(1); // the owner (Kofi is switched off)
    $bell = DB::table('notifications')->where('notifiable_id', $this->owner->id)->latest('created_at')->first();
    expect(json_decode($bell->data, true)['title'])->toContain('to check');
});

it('lets the AI say what to look at first, from the findings only, with staff names hidden from a cloud model', function () {
    ecEntries($this);
    app(EntryChecks::class)->run($this->tenant->id);
    $fake = new FakeAiProvider([new AiReply('Look first at: 1. the short shift by [Staff 1].', [], 100, 20)], cloud: true);
    AiGateway::fake($fake);

    $text = app(EntryCheckAdvisor::class)->explain($this->o, EntryFinding::where('status', 'open')->get(), 'GHS');
    expect($text)->toContain('by Efua')->and($fake->sent())->not->toContain('Efua')->toContain('[Staff 1]')
        ->and(DB::table('ai_requests')->where('feature', 'entry_checks')->exists())->toBeTrue();

    withMfa($this->owner);
    $this->actingAs($this->owner, 'web');
    AiGateway::fake(new FakeAiProvider([], cloud: true)); // no answer left: the page gets a plain notice
    $r = $this->postJson('/office-api/entry-checks/explain')->assertOk()->json();
    expect($r['text'])->toBe('')->and($r['notice'])->toContain('still there to check');
});
