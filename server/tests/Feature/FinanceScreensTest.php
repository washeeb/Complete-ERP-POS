<?php

use App\Domain\Finance\AutoPoster;
use App\Domain\Inventory\InventoryService;
use App\Domain\Purchasing\GoodsReceiptService;
use App\Domain\Purchasing\PurchaseOrderService;
use App\Domain\Purchasing\SupplierService;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\Warehouse;
use App\Office\Rules\FinancialReportsRules;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->wh = Warehouse::where('branch_id', $this->branches['HQ']->id)->first();
    $this->milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '58.00');
    app(InventoryService::class)->adjust(actorFor($this->owner), $this->wh, $this->milo, $this->milo->units->first(), '20', 'opening', '', null, '40.00');
    $this->fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->actingAs($this->fm);
});

it('shows the chart, journals, months and reports to finance, and posts a journal from the screen', function () {
    app(AutoPoster::class)->run($this->tenant->id);
    $accounts = collect($this->getJson('/office-api/accounts')->assertOk()->json('rows'));
    expect($accounts->pluck('name'))->toContain('Cash on hand – tills')->and($accounts->firstWhere('system_key', 'inventory')['balance'])->toBe(80000); // 20 × 40.00 opening stock
    $this->getJson('/office-api/month-end')->assertOk();
    foreach (array_keys(FinancialReportsRules::REPORTS) as $r) {
        $this->getJson("/office-api/financial-reports?report={$r}")->assertOk();
    }
    expect(json_encode($this->getJson('/office-api/financial-reports?report=check')->json()))->toContain('ties to its sub-ledgers');
    $this->postJson('/office-api/journals', ['date' => now()->toDateString(), 'memo' => 'Owner put cash in the safe', 'lines' => [
        ['account_id' => Account::where('system_key', 'cash_office')->value('id'), 'debit' => '500', 'credit' => null, 'branch_id' => $this->branches['HQ']->id],
        ['account_id' => Account::where('code', '3100')->value('id'), 'debit' => null, 'credit' => '500', 'branch_id' => $this->branches['HQ']->id],
    ]])->assertOk();
    $je = JournalEntry::where('kind', 'manual')->sole();
    expect($je->total_minor)->toBe(50000);
    expect(json_encode($this->getJson("/office-api/journals/{$je->id}")->assertOk()->json()))->toContain('Owner put cash in the safe')->toContain('"debits":50000');
    $this->postJson('/office-api/accounts', ['code' => '1135', 'name' => 'Bank – savings', 'type' => 'asset', 'parent_id' => Account::where('code', '1100')->value('id')])->assertOk();
    expect(Account::where('code', '1135')->exists())->toBeTrue();
});

it('enters a bill from goods received, pays it, and shows what is owed', function () {
    $supplier = app(SupplierService::class)->save(actorFor($this->owner), new Supplier, ['code' => 'NESTLE', 'name' => 'NESTLÉ GHANA', 'payment_terms_days' => 30]);
    $po = app(PurchaseOrderService::class)->saveDraft(actorFor($this->owner), new PurchaseOrder,
        ['supplier_id' => $supplier->id, 'warehouse_id' => $this->wh->id, 'lines' => [['product_uom_id' => $this->milo->units->first()->id, 'qty' => '5', 'unit_cost' => '40.00']]]);
    app(PurchaseOrderService::class)->submit(actorFor($this->owner), $po);
    app(PurchaseOrderService::class)->approve(actorFor(staff($this->owner, 'gm', 5, 'general_manager')), $po->fresh());
    $grn = app(GoodsReceiptService::class)->receive(actorFor($this->owner), $po->fresh('lines'), ['lines' => [['purchase_order_line_id' => $po->lines()->first()->id, 'qty' => '5']]]);
    $id = $this->postJson('/office-api/supplier-bills', ['values' => ['supplier_id' => $supplier->id, 'supplier_invoice_no' => 'NG-77', 'branch_id' => $this->branches['HQ']->id,
        'bill_date' => now()->toDateString(), 'stock_lines' => [['goods_receipt_line_id' => $grn->lines()->sole()->id, 'qty' => '5', 'unit_cost' => '40.00']],
        'tax_mode' => 'added', 'printed_total' => '240.00']])->assertOk()->json('id');
    $bill = SupplierBill::sole();
    expect($bill->id)->toBe($id)->and($bill->status)->toBe('posted')->and($bill->total_minor)->toBe(24000);
    expect(json_encode($this->getJson("/office-api/supplier-bills/{$id}")->assertOk()->json()))->toContain('NG-77');
    $this->postJson('/office-api/supplier-payments', ['supplier_id' => $supplier->id, 'account_id' => Account::where('system_key', 'bank')->value('id'),
        'method' => 'bank', 'amount' => '100', 'reference' => 'TRF-1', 'paid_on' => now()->toDateString(), 'branch_id' => $this->branches['HQ']->id])->assertOk();
    expect((int) DB::table('supplier_balances')->where('supplier_id', $supplier->id)->value('balance_minor'))->toBe(14000);
    expect(json_encode($this->getJson('/office-api/aged-payables')->assertOk()->json(), JSON_UNESCAPED_UNICODE))->toContain('NESTLÉ GHANA')->toContain('"total":14000');
});

it('keeps finance away from people without access, including IT admin', function () {
    $teller = staff($this->owner, 'esi', 2, 'teller'); // before IT Admin: after that the owner no longer adds users
    foreach ([staff($this->owner, 'it', 4, 'it_admin'), $teller] as $u) {
        $this->flushSession();
        app('auth')->forgetGuards();
        $this->actingAs(withMfa($u), 'web');
        $this->getJson('/office-api/accounts')->assertForbidden();
        $this->getJson('/office-api/financial-reports')->assertForbidden();
        $this->getJson('/office-api/supplier-bills/form')->assertForbidden();
    }
});
