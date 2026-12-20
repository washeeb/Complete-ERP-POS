<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Devices\DeviceService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Office\ReportDetail;
use App\Domain\Pos\SaleService;
use App\Domain\Pos\ShiftService;
use App\Domain\Purchasing\SupplierService;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Supplier;
use App\Models\Till;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// What is behind a figure on a report (2026-12-20): a month, supplier, category… opens its documents in a side panel, with
// the same figures as the line clicked, only what the person may see, and the same Export and Print as any list.

beforeEach(function () {
    // Before the 10:00 each test moves to: run after 10:00 UTC, moving back in time put the company and its people in the future.
    $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00'));
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->wh = Warehouse::where('branch_id', $this->b['HQ']->id)->first();
    $this->accountant = withMfa(staff($this->owner, 'esi', 4, 'accountant'));
});

/** A posted bill for one amount (before VAT), of a product or of an expense, put straight in the books for the reports. */
function reportBill(object $t, Supplier $s, string $date, int $net, ?Product $product = null, int $above = 0, ?string $note = null, string $branch = 'HQ'): string
{
    static $n = 0;
    $id = (string) Str::uuid7();
    DB::table('supplier_bills')->insert(['id' => $id, 'tenant_id' => $t->tenant->id, 'number' => 'SB-T-'.str_pad((string) ++$n, 4, '0', STR_PAD_LEFT), 'supplier_id' => $s->id, 'branch_id' => $t->b[$branch]->id,
        'supplier_invoice_no' => "INV-{$n}", 'bill_date' => $date, 'due_on' => $date, 'currency_code' => 'GHS', 'net_minor' => $net, 'tax_minor' => 0, 'total_minor' => $net, 'tax_breakdown' => '[]',
        'variance_minor' => $above, 'status' => 'posted', 'created_by_name' => 'Test', 'created_at' => now(), 'updated_at' => now(), 'posted_at' => now()]);
    DB::table('supplier_bill_lines')->insert(['id' => (string) Str::uuid7(), 'supplier_bill_id' => $id, 'line_no' => 1, 'product_id' => $product?->id, 'description' => $note ?? $product?->name ?? 'Rent',
        'account_id' => $product ? null : DB::table('accounts')->where('tenant_id', $t->tenant->id)->where('is_header', false)->where('type', 'expense')->value('id'),
        'qty' => 1, 'unit_cost_minor' => $net, 'order_cost_minor' => $above ? $net - $above : null, 'received_value_minor' => 0, 'net_minor' => $net, 'tax_minor' => 0, 'total_minor' => $net, 'tax_breakdown' => '[]']);

    return $id;
}

function reportSupplier(object $t, string $name): Supplier
{
    return app(SupplierService::class)->save(actorFor($t->owner), new Supplier, ['name' => $name]);
}

/** The table of a panel by its title, as rows of plain text. */
function panelTable(array $d, string $title): array
{
    $t = collect($d['tables'])->firstWhere('title', $title);
    expect($t)->not->toBeNull("no table “{$title}” in ".implode(', ', array_column($d['tables'], 'title')));

    return array_map(fn ($r) => array_map(fn ($c) => is_array($c) ? $c['t'] : $c, $r['cells']), $t['rows']);
}

it('opens a month of spend: its own bills, suppliers and categories, against the month before', function () {
    $milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00');
    $a = reportSupplier($this, 'WHOLESALE A');
    $b = reportSupplier($this, 'WHOLESALE B');
    $aug = reportBill($this, $a, '2026-08-10', 60000, $milo);
    reportBill($this, $b, '2026-08-31', 40000, null, 0, 'Shop rent');
    reportBill($this, $a, '2026-07-15', 50000, $milo);
    reportBill($this, $a, '2026-09-01', 99000, $milo);
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
    $this->actingAs($this->accountant, 'web');

    $page = $this->getJson('/office-api/spend-analytics?from=2026-01-01&to=2026-12-20')->assertOk()->json();
    $row = collect($page['months'])->firstWhere('key', '2026-08');
    expect($row)->toMatchArray(['month' => 'Aug 2026', 'spend' => 100000])->and($page['suppliers'][0]['id'])->toBe($a->id);

    $d = $this->getJson('/office-api/spend-analytics/detail?from=2026-01-01&to=2026-12-20&detail=month:2026-08')->assertOk()->json();
    expect($d['title'])->toBe('August 2026')->and($d['prev']['detail'])->toBe('month:2026-07')->and($d['next']['detail'])->toBe('month:2026-09')
        ->and($d['cards'][0]['value'])->toContain('1,000.00') // the same figure as the row clicked
        ->and($d['cards'][1])->toMatchArray(['label' => 'Against July 2026', 'value' => '+100.0 %']);
    expect(array_column(panelTable($d, 'By supplier'), 0))->toBe(['WHOLESALE A', 'WHOLESALE B'])
        ->and(panelTable($d, 'By supplier')[0][3])->toBe('60 %')
        ->and(array_column(panelTable($d, 'What was bought'), 0))->toBe(['MILO 400G', 'Shop rent']);
    $bills = collect($d['tables'])->firstWhere('title', 'Bills');
    expect($bills['rows'])->toHaveCount(2)->and($bills['rows'][1]['cells'][1]['to'])->toBe("/office/supplier-bills/{$aug}")->and($bills['foot'][4])->toContain('1,000.00');

    // The current month compares with the same days only, and has no month after it.
    $now = $this->getJson('/office-api/spend-analytics/detail?detail=month:2026-12')->assertOk()->json();
    expect($now['next'])->toBeNull()->and($now['cards'][1]['label'])->toBe('Against November 2026 to the same day');

    // Nothing for a detail that does not exist; a branch keeps to its own bills.
    foreach (['month:2026-13', 'month:', 'supplier:x', 'supplier:'.Str::uuid(), 'bought:other', 'nonsense', ''] as $bad) {
        $this->getJson('/office-api/spend-analytics/detail?detail='.urlencode($bad))->assertNotFound();
    }
    expect($this->getJson("/office-api/spend-analytics/detail?detail=month:2026-08&branch={$this->b['BA']->id}")->json('cards.0.value'))->toContain('0.00');
});

it('opens a supplier, a category, how it was bought, and the bills above their order prices', function () {
    $milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00');
    $a = reportSupplier($this, 'WHOLESALE A');
    $b = reportSupplier($this, 'WHOLESALE B');
    reportBill($this, $a, '2026-08-10', 60000, $milo);
    reportBill($this, $b, '2026-08-12', 40000, $milo, 5000);
    reportBill($this, $b, '2026-08-14', 25000, null, 0, 'Shop rent');
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
    $this->actingAs($this->accountant, 'web');
    $q = '/office-api/spend-analytics/detail?from=2026-08-01&to=2026-08-31&detail=';
    $page = $this->getJson('/office-api/spend-analytics?from=2026-08-01&to=2026-08-31')->json();

    $d = $this->getJson("{$q}supplier:{$b->id}")->assertOk()->json();
    expect($d['title'])->toBe('WHOLESALE B')->and($d['cards'][0]['value'])->toContain('650.00')->and($d['cards'][1]['value'])->toBe('New')->and($d['cards'][2]['value'])->toBe('52 %')
        ->and($d['links'][0]['to'])->toBe("/office/suppliers/{$b->id}")->and($d['prev'])->toBeNull();
    foreach ($page['categories'] as $c) { // every category line opens, with its own figure
        $x = $this->getJson($q.urlencode("category:{$c['name']}"))->assertOk()->json();
        expect($x['title'])->toBe($c['name'])->and($x['cards'][0]['value'])->toContain(number_format($c['spend'] / 100, 2));
    }
    foreach ($page['departments'] as $c) {
        expect($this->getJson($q.urlencode("department:{$c['name']}"))->assertOk()->json('cards.0.value'))->toContain(number_format($c['spend'] / 100, 2));
    }
    expect($this->getJson("{$q}bought:off_order")->assertOk()->json('cards.0.value'))->toContain('1,250.00')
        ->and($this->getJson("{$q}bought:on_order")->assertOk()->json('cards.0.value'))->toContain('0.00');
    $above = $this->getJson("{$q}above:all")->assertOk()->json();
    expect($above['cards'][1]['value'])->toContain('50.00')->and(panelTable($above, 'Bills'))->toHaveCount(1)
        ->and(panelTable($above, 'Items billed above the price ordered')[0][5])->toContain('50.00');
    $this->getJson("{$q}quotes:all")->assertOk()->assertJsonPath('title', 'Saved by asking for quotes');
});

it('exports and prints the panel, and keeps bills from those who may not see them', function () {
    reportBill($this, reportSupplier($this, 'WHOLESALE A'), '2026-08-10', 60000);
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
    $this->actingAs($this->accountant, 'web');
    $csv = $this->get('/office-api/spend-analytics/detail/export?detail=month:2026-08&format=csv')->assertOk();
    expect($csv->streamedContent())->toContain('Against July 2026')->toContain('WHOLESALE A')->toContain('SB-T-');

    // Print shows the PDF in the browser, on a report's own export too; Export saves it.
    foreach (['/office-api/spend-analytics/detail/export?detail=month:2026-08&', '/office-api/spend-analytics/export?'] as $url) {
        expect($this->get("{$url}format=pdf&print=1")->assertOk()->headers->get('Content-Disposition'))->toStartWith('inline')
            ->and($this->get("{$url}format=pdf")->assertOk()->headers->get('Content-Disposition'))->toStartWith('attachment');
    }

    $manager = withMfa(staff($this->owner, 'kojo', 4, 'warehouse_manager'));
    $this->actingAs($manager, 'web');
    if ($this->getJson('/office-api/spend-analytics')->status() === 200) { // approves purchases, does not see supplier bills
        $d = $this->getJson('/office-api/spend-analytics/detail?detail=month:2026-08')->assertOk()->json();
        expect(array_column($d['tables'], 'title'))->not->toContain('Bills')->and($d['note'])->toContain('supplier bills');
    }
    $teller = staff($this->owner, 'efua', 2, 'teller', ScopeType::Branch, $this->b['HQ']->id);
    $this->actingAs($teller, 'web');
    foreach (['spend-analytics', 'shrink', 'insights'] as $report) {
        $this->getJson("/office-api/{$report}/detail?detail=month:2026-08")->assertForbidden();
        $this->get("/office-api/{$report}/detail/export?detail=month:2026-08&format=csv")->assertForbidden();
    }
});

it('shows a branch manager the spend of their own branches only, on the page and in its details', function () {
    $a = reportSupplier($this, 'Wholesale A');
    $b = reportSupplier($this, 'Wholesale B');
    reportBill($this, $a, '2026-08-10', 60000);
    reportBill($this, $b, '2026-08-12', 7000, branch: 'BA');
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
    $this->actingAs(withMfa(staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->b['BA']->id)), 'web');
    $q = '/office-api/spend-analytics?from=2026-01-01&to=2026-12-20';
    $page = $this->getJson($q)->assertOk()->json();
    expect($page['totals'])->toBe(['spend' => 7000, 'bills' => 1, 'suppliers' => 1])->and(array_column($page['suppliers'], 'id'))->toBe([$b->id])
        ->and(array_column($page['branches'], 'id'))->toBe([$this->b['BA']->id])->and(collect($page['months'])->firstWhere('key', '2026-08')['spend'])->toBe(7000)
        ->and($this->getJson("{$q}&branch={$this->b['HQ']->id}")->json('totals.spend'))->toBe(7000);
    $d = $this->getJson('/office-api/spend-analytics/detail?detail=month:2026-08')->assertOk()->json();
    expect(array_column(panelTable($d, 'By supplier'), 0))->toBe(['WHOLESALE B']);
    expect(json_encode($this->getJson("/office-api/spend-analytics/detail?detail=supplier:{$a->id}")->json()))->not->toContain('600.00');
});

it('opens every line of Shrink with the figure that was clicked, each loss linking to its document', function () {
    $milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '58.00');
    $soap = makeProduct($this->owner, 'SOAP', 'Key soap', retail: '9.00');
    $inv = app(InventoryService::class);
    foreach ([$milo, $soap] as $p) {
        $inv->adjust(actorFor($this->owner), $this->wh, $p, $p->units->first(), '50', 'opening', '', null, '10.00');
    }
    $inv->adjust(actorFor($this->owner), $this->wh, $milo, $milo->units->first(), '-2', 'adjustment', 'damaged', 'Dropped');
    $inv->adjust(actorFor($this->owner), $this->wh, $milo, $milo->units->first(), '-1', 'adjustment', 'theft', 'Shelf');
    $inv->adjust(actorFor($this->owner), $this->wh, $soap, $soap->units->first(), '-4', 'adjustment', 'damaged', 'Wet');
    $this->actingAs(withMfa(staff($this->owner, 'abena', 4, 'warehouse_manager')), 'web');

    $opened = 0;
    foreach ($this->getJson('/office-api/shrink')->assertOk()->json('tables') as $t) {
        foreach ($t['rows'] as $row) {
            $d = $this->getJson('/office-api/shrink/detail?detail='.urlencode($row['drill']['detail']))->assertOk()->json();
            expect($d['cards'][0]['value'])->toBe(end($row['cells']), "{$t['title']}: {$row['drill']['detail']}");
            $opened++;
        }
    }
    expect($opened)->toBeGreaterThanOrEqual(7);
    $d = $this->getJson("/office-api/shrink/detail?detail=product:{$milo->id}")->json();
    expect(panelTable($d, 'Every entry'))->toHaveCount(2)->and($d['links'][0]['to'])->toBe("/office/products/{$milo->id}")->and($d['cards'][0]['value'])->toContain('30.00');
    $this->getJson('/office-api/shrink/detail?detail=product:x')->assertNotFound();
    expect($this->getJson('/office-api/shrink/detail?detail=month:'.now()->format('Y-m')."&warehouse={$this->wh->id}")->json('cards.0.value'))->toContain('70.00');
});

/** A real till sale of one 120.00 item, whose copies at other times are the history the reports add up. */
function reportSale(object $t): Sale
{
    $p = makeProduct($t->owner, 'TEA', 'Tea 100g', retail: '120.00', tax: 'EXEMPT');
    app(InventoryService::class)->adjust(actorFor($t->owner), $t->wh, $p, $p->units->first(), '50', 'opening', '', null, '80.00');
    $till = Till::where('branch_id', $t->b['HQ']->id)->first();
    [$device] = app(DeviceService::class)->register(actorFor($t->owner), ['branch_id' => $t->b['HQ']->id, 'till_id' => $till->id, 'name' => 'T1', 'kind' => 'pos']);
    $device->forceFill(['status' => 'active'])->save();
    $t->cashier = staff($t->owner, 'adwoa', 2, 'teller', ScopeType::Till, $till->id);
    $shift = app(ShiftService::class)->open($device, $t->cashier, 0);

    return app(SaleService::class)->post($device, $t->cashier, ['id' => (string) Str::uuid7(), 'device_seq' => 1, 'occurred_at' => now()->toIso8601String(),
        'price_list_id' => PriceList::where('code', 'RETAIL')->value('id'), 'shift_id' => $shift->id,
        'lines' => [['product_id' => $p->id, 'product_uom_id' => $p->units->first()->id, 'qty' => '1', 'unit_price_minor' => 12000, 'line_total_minor' => 12000]],
        'totals' => ['net_minor' => 12000, 'tax_minor' => 0, 'total_minor' => 12000], 'payments' => [['method' => 'cash', 'amount_minor' => 12000, 'tendered_minor' => 12000]]])['sale'];
}

function reportCopy(Sale $s, string $at, array $over = []): string
{
    static $n = 0;
    $id = (string) Str::uuid7();
    DB::table('sales')->insert($over + ['id' => $id, 'device_seq' => 5000 + ++$n, 'receipt_no' => "R-T-{$n}", 'occurred_at' => $at, 'received_at' => $at, 'payload_hash' => hash('sha256', $id)]
        + (array) DB::table('sales')->where('id', $s->id)->first());

    return $id;
}

it('opens a month of the Home trend with the sales the chart added up', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00'));
    $sale = reportSale($this);
    reportCopy($sale, '2026-08-05 09:00:00');
    reportCopy($sale, '2026-08-05 12:00:00', ['total_minor' => 8000]);
    reportCopy($sale, '2026-08-20 12:00:00', ['total_minor' => 5000]);
    reportCopy($sale, '2026-07-20 12:00:00', ['total_minor' => 50000]);
    $this->actingAs(withMfa($this->owner), 'web');
    $trend = $this->getJson('/office-api/home')->assertOk()->json('trend');
    $i = array_search('2026-08', $trend['keys'], true);
    expect($trend['series'][0]['values'][$i])->toBe(25000);

    $d = $this->getJson('/office-api/home/detail?detail=month:2026-08')->assertOk()->json();
    expect($d['cards'][0]['value'])->toContain('250.00')->and($d['cards'][0]['hint'])->toContain('3 receipts')->and($d['cards'][1])->toMatchArray(['label' => 'Sales against July 2026', 'value' => '-50.0 %']);
    $days = collect($d['tables'])->firstWhere('title', 'Day by day')['rows'];
    expect($days)->toHaveCount(2)->and($days[0]['cells'][0])->toMatchArray(['t' => 'Wed 5 Aug', 'to' => '/office/sales?from=2026-08-05&to=2026-08-05'])->and($days[0]['cells'][3])->toContain('200.00');
    expect($this->get('/office-api/home/detail/export?detail=month:2026-08&format=csv')->assertOk()->streamedContent())->toContain('Day by day');
    $this->getJson('/office-api/home/detail?detail=month:2026-00')->assertNotFound();
});

it('opens the customers of a segment, a week of the cash forecast and a cashier', function () {
    $c = app(CustomerService::class)->save(actorFor($this->owner), new Customer, ['name' => 'Ama Serwaa', 'phone' => '0241112222']);
    $sale = reportSale($this);
    reportCopy($sale, now()->subDays(3)->toDateTimeString(), ['customer_id' => $c->id]);
    reportCopy($sale, now()->subDays(2)->toDateTimeString(), ['kind' => 'return', 'total_minor' => -3000, 'net_minor' => -3000]);
    DB::table('customer_ledger')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'customer_id' => $c->id, 'amount_minor' => 7000, 'due_on' => now()->subDays(9)->toDateString(),
        'occurred_at' => now()->subDays(20),
        'received_at' => now(), 'type' => 'invoice', 'currency_code' => 'GHS', 'doc_type' => 'invoice', 'doc_id' => (string) Str::uuid7(), 'doc_number' => 'I-1', 'actor_name' => 'Test', 'origin_node' => 'hq']);
    $fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->actingAs($fm, 'web');

    $segment = collect($this->getJson('/office-api/insights?tab=customers')->json('tables.0.rows'))->first(fn ($r) => isset($r['drill']));
    $d = $this->getJson('/office-api/insights/detail?detail='.$segment['drill']['detail'])->assertOk()->json();
    expect($d['title'])->toBe($segment['cells'][0])->and(panelTable($d, 'Customers')[0][0])->toBe('AMA SERWAA')->and($d['cards'][1]['value'])->toBe($segment['cells'][2]);

    $weeks = $this->getJson('/office-api/insights?tab=cash')->json('tables.0.rows');
    $w = $this->getJson('/office-api/insights/detail?detail='.$weeks[0]['drill']['detail'])->assertOk()->json();
    expect($w['prev'])->toBeNull()->and($w['next']['detail'])->toBe($weeks[1]['drill']['detail'])->and($w['cards'][3]['value'])->toBe($weeks[0]['cells'][7]['t'])
        ->and(panelTable($w, 'From customers')[0])->toMatchArray([0 => 'AMA SERWAA'])->and(panelTable($w, 'From customers')[0][1])->toContain('overdue');

    $row = $this->getJson('/office-api/insights?tab=loss')->json('tables.0.rows.0');
    $x = $this->getJson('/office-api/insights/detail?detail='.$row['drill']['detail'])->assertOk()->json();
    expect($x['title'])->toBe($this->cashier->name)->and($x['cards'][2]['value'])->toBe($row['cells'][4])->and(panelTable($x, 'Refunds')[0][2])->toBe('No receipt');

    // A branch manager has no customer or cash figures, so cannot open them either.
    $this->actingAs(withMfa(staff($this->owner, 'abena', 4, 'branch_manager', ScopeType::Branch, $this->b['HQ']->id)), 'web');
    $this->getJson('/office-api/insights/detail?detail='.$segment['drill']['detail'])->assertForbidden();
    $this->getJson('/office-api/insights/detail?detail='.$weeks[0]['drill']['detail'])->assertForbidden();
});

it('cuts a long table in the panel, saying so, and keeps every row for the file', function () {
    $rows = array_fill(0, 250, ['cells' => ['x', '1']]);
    $d = ReportDetail::make('T', 'P', [], [['title' => 'Long', 'columns' => [['label' => 'A', 'end' => false], ['label' => 'B', 'end' => true]], 'rows' => $rows, 'foot' => [], 'hint' => null, 'empty' => null]]);
    $shown = ReportDetail::shown($d)['tables'][0];
    expect($shown['rows'])->toHaveCount(200)->and($shown['hint'])->toContain('200 of 250 lines')->and(ReportDetail::sheets('R', $d)['sheets'][1]['rows'])->toHaveCount(250);
});
