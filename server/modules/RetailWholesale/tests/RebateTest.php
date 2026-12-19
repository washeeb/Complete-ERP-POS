<?php

use App\Domain\Customers\CustomerLedger;
use App\Domain\Customers\CustomerService;
use App\Domain\Finance\AutoPoster;
use App\Domain\Inventory\InventoryService;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Sales\DeliveryService;
use App\Domain\Sales\ReceivablesService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\CreditNote;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerRefund;
use App\Models\Invoice;
use App\Security\ScopeType;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\RetailWholesale\Domain\RebateService;
use Modules\RetailWholesale\Domain\TradeService;
use Modules\RetailWholesale\Models\TradeRebate;
use Modules\RetailWholesale\Models\TradeRebateScheme;

// Retail & Wholesale part 3a (2026-12-19): volume rebates — worked out when a period ends, issued by a manager as credit,
// money paid out, or credit for goods on the next orders; lowering VAT (part-credits on the invoices) or outside VAT.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-11 10:00'));
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->hq = $this->b['HQ'];
    enableModule($this->owner, $this->hq, 'retail_wholesale');
    withMfa($this->owner);
    $this->me = actorFor($this->owner);
    $this->wh = $this->hq->warehouses()->first();
    $this->rebates = app(RebateService::class);
    $this->milk = makeProduct($this->owner, 'MILK', 'Milk', '10.00', [12, '100.00'], '9.00');
    $this->ctn = $this->milk->units()->whereHas('uom', fn ($q) => $q->where('code', 'CTN'))->first();
    app(InventoryService::class)->adjust($this->me, $this->wh, $this->milk, $this->ctn, '200', 'opening', '', null, '80.00');

    $this->shop = app(CustomerService::class)->save($this->me, new Customer, ['name' => 'Adom Stores', 'type' => 'business'])->fresh();
    app(TradeService::class)->saveAccount($this->me, $this->shop, []);
    $orders = app(CustomerOrderService::class);
    $this->buy = function (int $cartons) use ($orders): Invoice {
        $o = $orders->confirm($this->me, $orders->saveQuotation($this->me, new CustomerOrder, ['customer_id' => $this->shop->id, 'warehouse_id' => $this->wh->id,
            'lines' => [['product_uom_id' => $this->ctn->id, 'qty' => (string) $cartons]]]));

        return app(DeliveryService::class)->deliver($this->me, $o)['invoice'];
    };
    $this->scheme = fn (string $vat = 'lower') => $this->rebates->saveScheme($this->me, new TradeRebateScheme, ['name' => "Quarterly {$vat}", 'period' => 'quarter',
        'vat' => $vat, 'steps' => [['from' => 100_000, 'bp' => 100], ['from' => 200_000, 'bp' => 200]]]); // GHS 1,000 → 1%; GHS 2,000 → 2%
    $this->open = fn (Invoice $i) => (int) (collect(app(CustomerLedger::class)->openItems($this->shop->id))->firstWhere('doc_id', $i->id)?->open_minor);
    $this->balance = fn () => (int) DB::table('customer_balances')->where('customer_id', $this->shop->id)->value('balance_minor');
});

it('works out a quarter when it ends and issues it as part-credits that lower VAT', function () {
    $scheme = ($this->scheme)();
    $a = ($this->buy)(20);
    $b = ($this->buy)(10);
    $base = (int) $a->net_minor + (int) $b->net_minor;
    expect($base)->toBeGreaterThan(200_000);

    expect(fn () => $this->rebates->workOut($this->me, $scheme, CarbonImmutable::parse('2027-01-01')))->toThrow(DomainException::class, 'has not ended yet');
    $this->travelTo(CarbonImmutable::parse('2027-04-01 02:00'));
    expect($this->rebates->workOutDue($this->tenant->id))->toBe(1);
    $r = TradeRebate::sole();
    expect($r->status)->toBe('proposed')->and($r->base_minor)->toBe($base)->and($r->rate_bp)->toBe(200)
        ->and($r->amount_minor)->toBe((int) round($base * 0.02))->and($r->number)->toBeNull();
    expect($this->rebates->workOutDue($this->tenant->id))->toBe(1)->and(TradeRebate::count())->toBe(1); // again: brought up to date, not doubled

    $before = ($this->balance)();
    $r = $this->rebates->issue($this->me, $r, 'credit');
    $notes = CreditNote::whereIn('id', $r->credit_note_ids)->orderBy('net_minor', 'desc')->get();
    expect($r->number)->toStartWith('RB-')->and($r->status)->toBe('issued')->and($notes)->toHaveCount(2)
        ->and($notes->pluck('invoice_id')->all())->toBe([$a->id, $b->id])->and($notes->pluck('kind')->unique()->all())->toBe(['rebate'])
        ->and($notes->sum('net_minor'))->toBe($r->amount_minor)->and($notes->every(fn ($n) => $n->tax_minor > 0))->toBeTrue()
        ->and($notes[0]->reason)->toContain($r->number)->toContain('2%');
    expect(($this->balance)())->toBe($before - $r->total_minor)
        ->and(($this->open)($a))->toBe((int) $a->total_minor - (int) $notes[0]->total_minor)
        ->and($a->fresh()->status)->toBe('posted');
    expect(fn () => $this->rebates->issue($this->me, $r, 'credit'))->toThrow(DomainException::class, 'already issued');

    // A full credit note afterwards credits only what the rebate left.
    $full = app(ReceivablesService::class)->creditNote($this->me, $a->fresh(), 'Wrong customer');
    expect($full->total_minor)->toBe((int) $a->total_minor - (int) $notes[0]->total_minor)
        ->and($full->tax_minor + $notes[0]->tax_minor)->toBe((int) $a->tax_minor);

    // The books: rebates come off sales on their own account, tax comes back in the invoice's proportion.
    app(AutoPoster::class)->run($this->tenant->id);
    $rebateAccount = DB::table('accounts')->where('tenant_id', $this->tenant->id)->where('system_key', 'sales_rebates')->value('id');
    expect((int) DB::table('journal_lines')->where('account_id', $rebateAccount)->sum('amount_minor'))->toBe($r->amount_minor);
    expect(app(CustomerLedger::class)->check($this->tenant->id))->toBe([]);
});

it('keeps a rebate for goods off older debts and uses it on the next invoice; outside VAT it is one credit with no tax', function () {
    $scheme = ($this->scheme)('outside');
    $old = ($this->buy)(15);
    $this->travelTo(CarbonImmutable::parse('2027-04-02 09:00'));
    $this->rebates->workOutDue($this->tenant->id);
    $r = $this->rebates->issue($this->me, TradeRebate::sole(), 'goods');
    $note = CreditNote::findOrFail($r->credit_note_ids[0]);
    expect($r->rate_bp)->toBe(100)->and($note->invoice_id)->toBeNull()->and($note->tax_minor)->toBe(0)->and($note->held)->toBeTrue()
        ->and($r->total_minor)->toBe($r->amount_minor);
    expect(($this->open)($old))->toBe((int) $old->total_minor); // the old invoice is still owed in full

    $next = ($this->buy)(5);
    expect(($this->open)($next))->toBe((int) $next->total_minor - $r->total_minor)
        ->and(($this->open)($old))->toBe((int) $old->total_minor);
    expect(DB::table('fiscal_submissions')->where('doc_id', $note->id)->exists())->toBeFalse(); // nothing to GRA for credit outside VAT
});

it('pays a rebate out, all in one go or not at all', function () {
    ($this->scheme)();
    ($this->buy)(12);
    $this->travelTo(CarbonImmutable::parse('2027-04-05 09:00'));
    $this->rebates->workOutDue($this->tenant->id);
    $r = TradeRebate::sole();

    expect(fn () => $this->rebates->issue($this->me, $r, 'payout', ['method' => 'momo', 'provider' => 'mtn']))->toThrow(DomainException::class, 'transaction or cheque reference');
    expect($r->fresh()->status)->toBe('proposed')->and(CreditNote::count())->toBe(0); // nothing was issued

    $before = ($this->balance)();
    $r = $this->rebates->issue($this->me, $r, 'payout', ['method' => 'momo', 'provider' => 'mtn', 'reference' => 'MP2504051234']);
    $refund = CustomerRefund::findOrFail($r->refund_id);
    expect($refund->number)->toStartWith('RFD-')->and($refund->amount_minor)->toBe($r->total_minor)->and($refund->method)->toBe('momo')
        ->and(($this->balance)())->toBe($before); // credit given and paid back: the debts are untouched
    $credit = collect(app(CustomerLedger::class)->unallocatedCredits($this->shop->id, withHeld: true))->firstWhere('doc_id', $r->credit_note_ids[0]);
    expect((int) $credit->free_minor)->toBe(0);

    app(AutoPoster::class)->run($this->tenant->id);
    $momo = DB::table('accounts')->where('tenant_id', $this->tenant->id)->where('system_key', 'momo')->value('id');
    expect((int) DB::table('journal_lines')->where('account_id', $momo)->where('amount_minor', '<', 0)->sum('amount_minor'))->toBe(-$r->total_minor);
});

it('shows progress to the next step, leaves out credited invoices, and lets only managers issue', function () {
    $scheme = ($this->scheme)();
    $a = ($this->buy)(5);
    $p = $this->rebates->progress($this->shop)[0];
    expect($p['scheme'])->toBe('Quarterly lower')->and($p['base'])->toBe((int) $a->net_minor)->and($p['bp'])->toBe(0)
        ->and($p['next']['short'])->toBe(100_000 - (int) $a->net_minor)->and($p['period_end'])->toBe('2027-03-31');

    $b = ($this->buy)(20);
    app(ReceivablesService::class)->creditNote($this->me, $b, 'Returned');
    $this->travelTo(CarbonImmutable::parse('2027-04-03 09:00'));
    expect($this->rebates->workOutDue($this->tenant->id))->toBe(0); // the big invoice was credited: GHS 500 does not reach a step

    ($this->buy)(30); // the next quarter
    $this->travelTo(CarbonImmutable::parse('2027-07-02 09:00'));
    $this->rebates->workOutDue($this->tenant->id);
    $r = TradeRebate::sole();
    expect($r->period_start->toDateString())->toBe('2027-04-01');

    $teller = staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->hq->id);
    expect(fn () => $this->rebates->issue(actorFor($teller), $r, 'credit'))->toThrow(AccessDenied::class)
        ->and(fn () => $this->rebates->cancel($this->me, $r, ''))->toThrow(DomainException::class, 'Give the reason');
    $this->rebates->cancel($this->me, $r, 'Paid late all quarter');
    expect($r->fresh()->status)->toBe('cancelled');
    $this->rebates->workOutDue($this->tenant->id);
    expect($r->fresh()->status)->toBe('cancelled'); // working out again leaves a decision alone
});

it('runs from the rebates page: save a scheme, work a quarter out, issue and cancel', function () {
    $this->actingAs($this->owner, 'web');
    $id = $this->postJson('/office-api/wholesale/rebate-schemes', ['name' => 'Quarterly volume', 'period' => 'quarter', 'vat' => 'lower',
        'steps' => [['from' => '2000', 'percent' => '2'], ['from' => '1000', 'percent' => '1']]])->assertOk()->json('id');
    expect(TradeRebateScheme::findOrFail($id)->steps)->toBe([['from' => 100_000, 'bp' => 100], ['from' => 200_000, 'bp' => 200]]);
    $this->postJson('/office-api/wholesale/rebate-schemes', ['name' => 'Bad', 'period' => 'quarter', 'vat' => 'lower', 'steps' => [['from' => '1000', 'percent' => '2'], ['from' => '2000', 'percent' => '1']]])
        ->assertStatus(422)->assertJsonPath('detail', 'Each step must ask for more and give more than the one before it.');
    ($this->buy)(15);

    $this->travelTo(CarbonImmutable::parse('2027-04-06 09:00'));
    $schemes = $this->getJson('/office-api/wholesale/rebate-schemes')->assertOk()->json();
    expect($schemes['schemes'][0]['ended'][0])->toBe(['id' => '2027-01-01', 'label' => 'Q1 2027'])->and($schemes['schemes'][0]['steps'])->toContain('2%');
    $this->postJson("/office-api/wholesale/rebate-schemes/{$id}/work-out", ['period' => '2027-01-01'])->assertOk()->assertJsonPath('message', 'One customer earned a rebate. It is waiting under To check.');

    $page = $this->getJson('/office-api/wholesale/rebates')->assertOk()->json();
    expect($page['rows'])->toHaveCount(1)->and($page['rows'][0]['period'])->toBe('Q1 2027')->and($page['rows'][0]['status'])->toBe('proposed')
        ->and($page['counts'])->toBe(['proposed' => 1])->and($page['can_pay'])->toBeTrue();
    $rid = $page['rows'][0]['id'];
    $this->postJson("/office-api/wholesale/rebates/{$rid}", ['action' => 'issue'])->assertStatus(422);
    $this->postJson("/office-api/wholesale/rebates/{$rid}", ['action' => 'issue', 'payout' => 'credit'])->assertOk()->assertJsonPath('message', fn ($m) => str_contains($m, 'It is on their account.'));
    $row = $this->getJson('/office-api/wholesale/rebates?status=issued')->assertOk()->json('rows.0');
    expect($row['number'])->toStartWith('RB-')->and($row['credit_notes'])->toHaveCount(1)->and($row['credit_notes'][0]['invoice'])->toStartWith('INV-');
    $this->postJson("/office-api/wholesale/rebates/{$rid}", ['action' => 'cancel', 'reason' => 'Mistake'])->assertStatus(422)
        ->assertJsonPath('detail', 'Only a rebate that is still to check can be cancelled. An issued one stays on the customer\'s account.');

    $teller = staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->hq->id);
    $this->actingAs($teller, 'web');
    $this->getJson('/office-api/wholesale/rebates')->assertForbidden();
});
