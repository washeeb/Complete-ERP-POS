<?php

use App\Domain\Ai\InvoiceScanner;
use App\Domain\Finance\AutoPoster;
use App\Domain\Finance\GlCheck;
use App\Domain\Payables\BillService;
use App\Domain\Payables\PurchaseCorrections;
use App\Domain\Payables\SupplierLedger;
use App\Domain\Payables\SupplierPaymentService;
use App\Domain\Purchasing\DirectPurchases;
use App\Domain\Purchasing\GoodsReceiptService;
use App\Domain\Purchasing\SupplierInvoiceMaths;
use App\Domain\Purchasing\SupplierService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\Account;
use App\Models\DirectPurchase;
use App\Models\PurchaseCorrection;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupplierProduct;
use App\Models\TaxGroup;
use App\Models\Warehouse;
use App\Security\ScopeType;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

// Supplier invoices as they are printed (owner 2026-12-19): no VAT, VAT on top or inside; discounts, free goods and
// delivery in the cost of the goods; the printed total must agree; and a posted one is corrected, never edited.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->a = actorFor($this->owner);
    $this->hq = Warehouse::where('branch_id', $this->b['HQ']->id)->first();
    app(Settings::class)->set($this->a, 'purchasing.direct_approval_minor', 100000000);
    $this->svc = app(DirectPurchases::class);
    $this->fix = app(PurchaseCorrections::class);
    $this->supplier = app(SupplierService::class)->save($this->a, new Supplier, ['code' => 'SUP1', 'name' => 'Sample Wholesale']);
    $vat = TaxGroup::with('rates')->get()->first(fn ($g) => $g->rates->sum('rate_bp') > 0);
    $this->bp = (int) $vat->rates->sum('rate_bp');
    [$this->x, $this->y] = collect(['X1', 'Y1'])->map(function ($sku) use ($vat) {
        $p = makeProduct($this->owner, $sku, "Product {$sku}", retail: '100.00');
        $p->forceFill(['tax_group_id' => $vat->id])->saveQuietly();

        return $p->fresh(['units']);
    })->all();
    $this->bank = Account::where('system_key', 'bank')->first();
    // 10 × 60.00 + 4 × 100.00 = 1,000.00
    $this->data = fn (array $over = []) => $over + ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->hq->id, 'invoice_no' => 'INV-1', 'invoice_date' => now()->toDateString(),
        'settlement' => 'paid', 'account_id' => $this->bank->id, 'method' => 'cash', 'tax_mode' => 'none', 'printed_total' => '1000.00', 'lines' => [
            ['product_uom_id' => $this->x->units->firstWhere('is_base', true)->id, 'qty' => '10', 'unit_price' => '60.00'],
            ['product_uom_id' => $this->y->units->firstWhere('is_base', true)->id, 'qty' => '4', 'unit_price' => '100.00']]];
    $this->save = fn (array $over = []) => $this->svc->save($this->a, new DirectPurchase, ($this->data)($over));
    $this->avg = fn ($p) => (float) DB::table('stock_levels')->where('warehouse_id', $this->hq->id)->where('product_id', $p->id)->value('avg_cost_minor');
    $this->gl = fn (string $key) => (int) DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.system_key', $key)->sum('l.amount_minor');
    $this->inputTax = fn () => (int) DB::table('journal_lines as l')->join('accounts as a', 'a.id', '=', 'l.account_id')->where('a.system_key', 'like', 'input_tax%')->sum('l.amount_minor');
    $this->owed = fn () => (int) DB::table('supplier_balances')->where('supplier_id', $this->supplier->id)->value('balance_minor');
    $this->books = function () {
        app(AutoPoster::class)->run($this->tenant->id);
        $check = app(GlCheck::class)->run($this->tenant->id);
        expect(collect($check['ties'])->pluck('difference', 'control')->only(['inventory', 'payables'])->all())->each->toBe(0)->and($check['problems'])->toBe([]);
    };
});

it('takes a discount off the cost of the goods and claims no VAT when the invoice charges none', function () {
    // The owner's case: prices "excl. VAT", 5 % off, and a total that already comes out with no VAT added.
    $doc = ($this->save)(['discount' => '5%', 'printed_total' => '950.00']);
    expect($doc->total_minor)->toBe(95000)->and($doc->tax_minor)->toBe(0)->and($doc->discount_minor)->toBe(5000)->and($this->svc->whyNotPost($this->a, $doc))->toBeNull();
    $doc = $this->svc->post($this->a, $doc);
    expect(($this->avg)($this->x))->toBe(5700.0)->and(($this->avg)($this->y))->toBe(9500.0)
        ->and(SupplierPayment::find($doc->supplier_payment_id)->amount_minor)->toBe(95000)->and(($this->owed)())->toBe(0)
        ->and($this->supplier->fresh()->invoice_tax_mode)->toBe('none'); // remembered for their next invoice
    ($this->books)();
    expect(($this->inputTax)())->toBe(0)->and(($this->gl)('inventory'))->toBe(95000);
});

it('shares a discount to the pesewa, and bills and pays exactly the printed total', function () {
    $doc = ($this->save)(['discount' => '65.44', 'printed_total' => '934.56']);
    $doc = $this->svc->post($this->a, $doc);
    expect((int) $doc->lines->sum('net_minor'))->toBe(93456)->and(SupplierBill::find($doc->supplier_bill_id)->total_minor)->toBe(93456)
        ->and(SupplierPayment::find($doc->supplier_payment_id)->amount_minor)->toBe(93456);
    ($this->books)();
});

it('works out VAT on top and inside the prices, after the discount, and needs the VAT figure to claim it from inside', function () {
    $tax = (int) round(95000 * $this->bp / 10000);
    $on = ($this->save)(['tax_mode' => 'added', 'discount' => '50', 'printed_total' => (string) ((95000 + $tax) / 100)]);
    expect($on->net_minor)->toBe(95000)->and(abs($on->tax_minor - $tax))->toBeLessThan(4)->and($this->svc->whyNotPost($this->a, $on))->toBeNull();

    $in = ($this->save)(['invoice_no' => 'INV-2', 'tax_mode' => 'included', 'discount' => '50', 'printed_total' => '950.00']);
    expect($in->total_minor)->toBe(95000)->and($this->svc->whyNotPost($this->a, $in))->toContain('No VAT charged')
        ->and(fn () => $this->svc->post($this->a, $in, 'never mind'))->toThrow(DomainException::class, 'No VAT charged');
    $in = $this->svc->save($this->a, $in, ($this->data)(['invoice_no' => 'INV-2', 'tax_mode' => 'included', 'discount' => '50', 'printed_total' => '950.00', 'printed_tax' => (string) ($in->tax_minor / 100)]));
    expect($this->svc->whyNotPost($this->a, $in))->toBeNull();
});

it('puts discounts per product, free goods and delivery into each product’s cost', function () {
    $lines = ($this->data)()['lines'];
    $lines[0] = ['free_qty' => '2', 'discount' => '10%'] + $lines[0]; // 600 − 60 = 540 for 12 pieces
    $doc = $this->svc->post($this->a, ($this->save)(['lines' => $lines, 'charges' => '94.00', 'printed_total' => '1034.00'])); // 94 over 540 and 400: 54 and 40
    expect((float) DB::table('stock_levels')->where('warehouse_id', $this->hq->id)->where('product_id', $this->x->id)->value('on_hand'))->toBe(12.0)
        ->and(($this->avg)($this->x))->toBe(4950.0)->and(($this->avg)($this->y))->toBe(11000.0)->and($doc->total_minor)->toBe(103400)
        ->and(app(BillService::class)->billable($doc->goodsReceipt))->toBe([]); // the free ones are not left waiting for a bill
    ($this->books)();
});

it('suggests the way of showing VAT that fits the paper', function () {
    $try = fn (array $d) => $this->svc->preview(($this->data)($d), 'GHS');
    $with = number_format(95000 * (10000 + $this->bp) / 1000000, 2, '.', '');
    expect($try(['tax_mode' => 'included', 'discount' => '50', 'printed_total' => '950.00'])['suggestion']['mode'])->toBe('none')
        ->and($try(['tax_mode' => '', 'discount' => '50', 'printed_total' => '950.00', 'printed_tax' => '150'])['suggestion']['mode'])->toBe('included')
        ->and($try(['tax_mode' => 'none', 'discount' => '50', 'printed_total' => $with])['suggestion']['mode'])->toBe('added')
        ->and($try(['tax_mode' => 'none', 'discount' => '50', 'printed_total' => '950.00'])['suggestion'])->toBeNull()
        ->and($try(['printed_total' => '777.00'])['suggestion'])->toBeNull()
        ->and($try(['printed_total' => '950.00'])['problems'][0])->toContain('50.00 too much');
});

it('reads discounts as amounts or percentages and refuses the rest', function () {
    $d = fn (?string $t) => SupplierInvoiceMaths::discount($t, 130887, 'GHS', 'The invoice');
    expect($d('5%'))->toBe(6544)->and($d('65.44'))->toBe(6544)->and($d('2.5 %'))->toBe(3272)->and($d(''))->toBe(0)->and($d(null))->toBe(0)
        ->and(fn () => $d('-5'))->toThrow(DomainException::class)->and(fn () => $d('five'))->toThrow(DomainException::class)
        ->and(fn () => $d('101%'))->toThrow(DomainException::class, 'more than')->and(fn () => $d('2000'))->toThrow(DomainException::class, 'more than');
});

it('stops a purchase that does not agree with the paper until another person accepts it and says why', function () {
    $store = staff($this->owner, 'storeman', 2, 'storekeeper', ScopeType::Tenant, $this->tenant->id);
    $gm = withMfa(staff($this->owner, 'gm', 5, 'branch_manager', ScopeType::Tenant, $this->tenant->id));
    $doc = $this->svc->save(actorFor($store), new DirectPurchase, ($this->data)(['printed_total' => '950.00']));
    expect(fn () => $this->svc->post(actorFor($store), $doc, 'it is fine'))->toThrow(DomainException::class, 'does not agree');
    $doc = $this->svc->submit(actorFor($store), $doc);
    expect(fn () => $this->svc->post(actorFor($store), $doc, 'it is fine'))->toThrow(DomainException::class)
        ->and(fn () => $this->svc->post(actorFor($gm), $doc))->toThrow(DomainException::class, 'Say why')
        ->and($this->svc->post(actorFor($gm), $doc, 'The supplier added it up wrongly; they confirmed 1,000.00')->mismatch_reason)->toContain('confirmed');

    $none = ($this->save)(['invoice_no' => 'INV-3', 'printed_total' => '']);
    expect(fn () => $this->svc->post($this->a, $none))->toThrow(DomainException::class, 'total printed');
    expect(fn () => ($this->save)(['invoice_no' => 'INV-4', 'tax_mode' => '']))->toThrow(DomainException::class, 'how the invoice shows VAT');
});

it('corrects a posted purchase: VAT never charged, a discount missed and too much recorded as paid', function () {
    // As it happened: VAT taken out of prices that had none, the discount left out, and the wrong amount paid.
    $doc = ($this->save)(['tax_mode' => 'included']);
    DB::table('direct_purchases')->where('id', $doc->id)->update(['printed_total_minor' => 100000, 'printed_tax_minor' => $doc->tax_minor]);
    $doc = $this->svc->post($this->a, $doc->fresh());
    $claimed = $doc->tax_minor;
    ($this->books)();
    expect($claimed)->toBeGreaterThan(0)->and(($this->inputTax)())->toBe($claimed);
    $bill = SupplierBill::find($doc->supplier_bill_id);
    $original = $bill->getAttributes();

    $c = $this->fix->correct($this->a, $bill, ['tax_mode' => 'none', 'discount' => '5%', 'printed_total' => '950.00', 'paid' => '950.00', 'reason' => 'The supplier charged no VAT and gave 5% off']);
    expect($c->total_change_minor)->toBe(-5000)->and($c->tax_change_minor)->toBe(-$claimed)->and($c->paid_change_minor)->toBe(-5000)
        ->and($bill->fresh()->getAttributes())->toBe($original) // never edited
        ->and($doc->fresh()->total_minor)->toBe(100000);
    ($this->books)();
    expect(($this->inputTax)())->toBe(0)->and(($this->avg)($this->x))->toEqualWithDelta(5700, 1)->and(($this->avg)($this->y))->toEqualWithDelta(9500, 1) // unit costs round to the pesewa
        ->and(($this->owed)())->toBe(0)->and(app(SupplierLedger::class)->unallocated($this->supplier->id))->toBe(0)->and(app(SupplierLedger::class)->check($this->tenant->id))->toBe([])
        ->and(($this->gl)('inventory'))->toEqualWithDelta(95000, 2)->and(($this->gl)('bank'))->toBe(-95000)->and(($this->gl)('price_variance'))->toEqualWithDelta(0, 2)
        ->and(SupplierProduct::where('supplier_id', $this->supplier->id)->where('product_id', $this->x->id)->value('last_cost_minor'))->toBe(5700);

    // A second correction starts from the first; the same figures again are refused.
    $same = ['tax_mode' => 'none', 'discount' => '5%', 'printed_total' => '950.00', 'paid' => '950.00', 'reason' => 'Again'];
    expect(fn () => $this->fix->correct($this->a, $bill, $same))->toThrow(DomainException::class, 'Nothing is different');
    $this->fix->correct($this->a, $bill, ['discount' => '10%', 'printed_total' => '900.00', 'paid' => '900.00', 'reason' => 'It was 10%'] + $same);
    ($this->books)();
    expect(PurchaseCorrection::count())->toBe(2)->and(($this->avg)($this->y))->toEqualWithDelta(9000, 1)->and(($this->gl)('bank'))->toBe(-90000)
        ->and(fn () => $this->fix->correct($this->a, SupplierBill::find($c->correction_bill_id), $same))->toThrow(AccessDenied::class);
});

it('puts a correction into the cost of sales for what was sold already, and comes off what is owed', function () {
    $doc = $this->svc->post($this->a, ($this->save)(['settlement' => 'credit', 'account_id' => null, 'method' => null]));
    DB::table('stock_levels')->where('warehouse_id', $this->hq->id)->where('product_id', $this->x->id)->update(['on_hand' => 5]); // half sold
    $this->fix->correct($this->a, SupplierBill::find($doc->supplier_bill_id), ['tax_mode' => 'none', 'discount' => '10%', 'printed_total' => '900.00', 'reason' => 'Discount missed']);
    $cost = DB::table('landed_costs')->where('purpose', 'bill')->first();
    expect((int) $cost->to_stock_minor)->toBe(-7000)->and((int) $cost->to_cogs_minor)->toBe(-3000)->and(($this->avg)($this->x))->toBe(5400.0)
        ->and(($this->owed)())->toBe(90000);
    $open = app(SupplierLedger::class)->openItems($this->supplier->id);
    expect($open)->toHaveCount(1)->and((int) $open[0]->open_minor)->toBe(90000);
});

it('lets only approvers correct, and nobody raises what is owed on their own purchase', function () {
    $doc = $this->svc->post($this->a, ($this->save)());
    $bill = SupplierBill::find($doc->supplier_bill_id);
    $store = staff($this->owner, 'storeman', 2, 'storekeeper', ScopeType::Tenant, $this->tenant->id);
    $gm = withMfa(staff($this->owner, 'gm', 5, 'branch_manager', ScopeType::Tenant, $this->tenant->id));
    $more = fn () => ['tax_mode' => 'none', 'printed_total' => '1100.00', 'paid' => '1100.00', 'reason' => 'The second price was 125.00', 'lines' => [$bill->lines[1]->id => ['price' => '125.00']]];
    expect(fn () => $this->fix->correct(actorFor($store), $bill, $more()))->toThrow(AccessDenied::class)
        ->and(fn () => $this->fix->correct($this->a, $bill, $more()))->toThrow(DomainException::class, 'someone else')
        ->and($this->fix->correct(actorFor($gm), $bill, $more())->total_change_minor)->toBe(10000);
    ($this->books)();
    expect(($this->avg)($this->y))->toBe(12500.0)->and(($this->owed)())->toBe(0)->and(app(SupplierLedger::class)->openItems($this->supplier->id))->toBe([])
        ->and(app(SupplierLedger::class)->unallocated($this->supplier->id))->toBe(0);
});

it('lowers the cost of goods already received when their bill gives a discount or free goods', function () {
    $grn = app(GoodsReceiptService::class)->receive($this->a, null, ['warehouse_id' => $this->hq->id, 'supplier_id' => $this->supplier->id, 'lines' => [
        ['product_uom_id' => $this->x->units->firstWhere('is_base', true)->id, 'qty' => '11', 'unit_cost' => '60.00']]]);
    $line = DB::table('goods_receipt_lines')->where('goods_receipt_id', $grn->id)->value('id');
    $bill = app(BillService::class)->create($this->a, $this->supplier, $this->b['HQ'], ['supplier_invoice_no' => 'B-1', 'bill_date' => now()->toDateString(), 'tax_mode' => 'none', 'discount' => '5%',
        'printed_total_minor' => 57000, 'lines' => [['goods_receipt_line_id' => $line, 'qty' => '11', 'free_qty' => '1', 'price_minor' => 6000]]]);
    expect($bill->status)->toBe('posted')->and($bill->total_minor)->toBe(57000)->and($bill->variance_minor)->toBe(0)
        ->and(round(($this->avg)($this->x) * 11))->toBe(57000.0);
    ($this->books)();
    expect(($this->gl)('price_variance'))->toBe(0)->and(($this->gl)('grni'))->toBe(0);
});

it('holds a bill that differs from its printed total, and the approver says why', function () {
    $rent = Account::where('code', '6200')->first();
    $data = fn (string $no, int $printed) => ['supplier_invoice_no' => $no, 'bill_date' => now()->toDateString(), 'tax_mode' => 'none', 'printed_total_minor' => $printed,
        'lines' => [['account_id' => $rent->id, 'amount_minor' => 50000]]];
    $bills = app(BillService::class);
    expect($bills->create($this->a, $this->supplier, $this->b['HQ'], $data('R-1', 50000))->status)->toBe('posted');
    $held = $bills->create($this->a, $this->supplier, $this->b['HQ'], $data('R-2', 45000));
    $fm = withMfa(staff($this->owner, 'fm', 5, 'finance_manager', ScopeType::Tenant, $this->tenant->id));
    expect($held->status)->toBe('pending_approval')->and(fn () => $bills->approve(actorFor($fm), $held))->toThrow(DomainException::class, 'Say why')
        ->and($bills->approve(actorFor($fm), $held, 'Their adding up is wrong')->status)->toBe('posted');
    // And a posted bill of any kind can be corrected.
    $this->fix->correct(actorFor($fm), $held->fresh(), ['tax_mode' => 'none', 'discount' => '50.00', 'printed_total' => '450.00', 'reason' => 'It was a discount after all']);
    ($this->books)();
    expect(($this->owed)())->toBe(95000);
});

it('records a discount for paying early as income, and keeps back no withholding tax on it', function () {
    $doc = $this->svc->post($this->a, ($this->save)(['settlement' => 'credit', 'account_id' => null, 'method' => null]));
    $p = app(SupplierPaymentService::class)->pay($this->a, $this->supplier, $this->b['HQ'], $this->bank, 'cash', 100000, withhold: false, discountMinor: 2000);
    expect($p->cashMinor())->toBe(98000)->and(($this->owed)())->toBe(0)
        ->and(fn () => app(SupplierPaymentService::class)->pay($this->a, $this->supplier, $this->b['HQ'], $this->bank, 'cash', 100, withhold: false, discountMinor: 100))->toThrow(DomainException::class);
    ($this->books)();
    expect(($this->gl)('discount_received'))->toBe(-2000)->and(($this->gl)('bank'))->toBe(-98000)->and($doc->fresh()->total_minor)->toBe(100000);
});

it('suggests the early-payment discount while it is in time', function () {
    $s = app(SupplierService::class)->save($this->a, $this->supplier, ['name' => 'Sample Wholesale', 'early_discount_bp' => 200, 'early_discount_days' => 10]);
    expect(fn () => app(SupplierService::class)->save($this->a, $s, ['name' => 'Sample Wholesale', 'early_discount_days' => null]))->toThrow(DomainException::class, 'both');
    $this->svc->post($this->a, ($this->save)(['settlement' => 'credit', 'account_id' => null, 'method' => null]));
    $this->actingAs(withMfa($this->owner), 'web');
    $ask = fn (string $on) => $this->getJson("/office-api/supplier-payments/preview?supplier={$s->id}&amount=1000&withhold=0&paid_on={$on}&discount=20")->assertOk()->json();
    $in = $ask(now()->addDays(10)->toDateString());
    expect($in['early']['amount'])->toBe('20.00')->and($in['early']['why'])->toContain('INV-1')->and($in['text'])->toContain('980.00')->and($ask(now()->addDays(11)->toDateString())['early'])->toBeNull();
});

it('reads from a scan how VAT is shown, from the figures and not the heading', function () {
    $totals = function (array $page) {
        $m = new ReflectionMethod(InvoiceScanner::class, 'totals');

        return $m->invoke(null, [$page + ['lines' => [['qty' => 10, 'unit_price' => 60], ['qty' => 4, 'unit_price' => 100]]]]);
    };
    expect($totals(['discount' => 50, 'tax_total' => null, 'total' => 950]))->toBe(['tax_mode' => 'none', 'discount' => '50', 'charges' => '', 'printed_tax' => '', 'printed_total' => '950.00'])
        ->and($totals(['discount' => '5%', 'tax_total' => 190, 'total' => 1140]))->toMatchArray(['tax_mode' => 'added', 'discount' => '5%', 'printed_tax' => '190.00'])
        ->and($totals(['tax_total' => 166.67, 'charges' => 20, 'total' => 1020]))->toMatchArray(['tax_mode' => 'included', 'charges' => '20.00'])
        ->and($totals(['total' => 1200])['tax_mode'])->toBe('') // 20% more, and nothing says why: a person chooses
        ->and($totals([])['printed_total'])->toBe('');
});
