<?php

use App\Domain\Ai\AiGateway;
use App\Domain\Ai\AiReply;
use App\Domain\Purchasing\GoodsReceiptService;
use App\Domain\Purchasing\PurchaseOrderService;
use App\Domain\Purchasing\SupplierPortal;
use App\Domain\Purchasing\SupplierService;
use App\Models\Account;
use App\Models\AiDocument;
use App\Models\PurchaseOrder;
use App\Models\Supplier;
use App\Models\SupplierBill;
use App\Models\SupplierInvoice;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Support\FakeAiProvider;

// Supplier bills in the new back office (release 6, part 2): the list, Enter a bill (goods received, other charges),
// approval of a bill above the order price, Scan an invoice, and an invoice the supplier sent, through BillService,
// InvoiceScanner and SupplierPortal.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->owner = withMfa($this->owner);
    $this->hq = Warehouse::where('branch_id', $this->b['HQ']->id)->first();
    $milo = makeProduct($this->owner, 'MILO', 'Milo 400g', retail: '15.00', carton: ['24', '330.00']);
    $ctn = $milo->units->firstWhere('is_base', false);
    $this->supplier = app(SupplierService::class)->save(actorFor($this->owner), new Supplier, ['name' => 'Nestle Ghana']);
    $buyer = staff($this->owner, 'ama', 2, 'purchasing_officer');
    $gm = staff($this->owner, 'kojo', 5, 'general_manager');
    $keeper = staff($this->owner, 'yaw', 2, 'storekeeper', ScopeType::Branch, $this->b['HQ']->id);
    $svc = app(PurchaseOrderService::class);
    $po = $svc->saveDraft(actorFor($buyer), new PurchaseOrder, ['supplier_id' => $this->supplier->id, 'warehouse_id' => $this->hq->id,
        'lines' => [['product_uom_id' => $ctn->id, 'qty' => '10', 'unit_cost' => '40']]]);
    $svc->submit(actorFor($buyer), $po);
    $po = $svc->approve(actorFor($gm), $po->fresh());
    $this->grn = app(GoodsReceiptService::class)->receive(actorFor($keeper), $po, ['supplier_ref' => 'DN-1', 'lines' => [['purchase_order_line_id' => $po->lines()->first()->id, 'qty' => '10']]]);
    $this->accountant = staff($this->owner, 'esi', 4, 'accountant');
    $this->fm = staff($this->owner, 'kwame', 5, 'finance_manager');
    $this->rent = Account::where('code', '6200')->value('id');
    $this->values = fn (array $v = []) => $v + ['supplier_id' => $this->supplier->id, 'supplier_invoice_no' => 'NG-5501', 'branch_id' => $this->b['HQ']->id,
        'bill_date' => now()->toDateString(), 'due_on' => '', 'note' => '', 'tax_mode' => 'none', 'printed_total' => '410', 'stock_lines' => [], 'order_lines' => [], 'expense_lines' => []];
});

it('enters a bill for goods received above the order price; someone else approves it', function () {
    $this->actingAs(withMfa($this->accountant), 'web');
    $billable = $this->getJson("/office-api/supplier-bills/billable?supplier={$this->supplier->id}")->assertOk()->json();
    expect($billable['grns'][0]['id'])->toBe($this->grn->id)->and($billable['stock'][0])->toMatchArray(['qty' => '10', 'cost' => '40.00', 'grn' => $this->grn->id]);
    $line = $billable['stock'][0]['id'];

    $this->postJson('/office-api/supplier-bills', ['values' => ($this->values)(['stock_lines' => [['goods_receipt_line_id' => $line, 'qty' => '11', 'unit_cost' => '40']]])])
        ->assertStatus(422)->assertJsonPath('detail', fn ($m) => str_contains($m, 'only 10'));
    $id = $this->postJson('/office-api/supplier-bills', ['values' => ($this->values)(['stock_lines' => [['goods_receipt_line_id' => $line, 'qty' => '10', 'unit_cost' => '41']]])])
        ->assertOk()->json('id');
    $show = $this->getJson("/office-api/supplier-bills/{$id}")->assertOk()->json();
    expect($show)->toMatchArray(['status' => 'pending_approval', 'variance' => 1000])->and($show['lines'][0]['order_price'])->toBe(4000)
        ->and($show['actions']['approve'])->toBeFalse(); // not one's own (and an accountant enters, does not approve)

    $list = $this->getJson('/office-api/supplier-bills?q=NG-5501')->assertOk()->json();
    expect($list['total'])->toBe(1)->and($list['waiting'])->toBe(1)->and($list['rows'][0]['variance'])->toBe(1000);
    $csv = $this->get('/office-api/export/supplier-bills?format=csv');
    $csv->assertOk();
    expect($csv->streamedContent())->toContain('NG-5501');

    $this->actingAs(withMfa($this->fm), 'web');
    $after = $this->postJson("/office-api/supplier-bills/{$id}/action", ['action' => 'approve', 'reason' => 'Price rise notified by phone'])->assertOk()->json();
    expect($after)->toMatchArray(['status' => 'posted', 'variance_reason' => 'Price rise notified by phone']);
});

it('charges rent straight to an account, and rejects a bill with a reason', function () {
    $this->actingAs(withMfa($this->accountant), 'web');
    expect($this->getJson('/office-api/supplier-bills/form')->json('can_add_supplier'))->toBeFalse();
    $this->postJson('/office-api/supplier-bills/add-supplier', ['name' => 'Osu Properties'])->assertForbidden(); // suppliers are added by those who manage them
    $landlord = $this->actingAs(withMfa($this->owner), 'web')->postJson('/office-api/supplier-bills/add-supplier', ['name' => 'Osu Properties'])->assertOk()->json('id');
    $this->actingAs(withMfa($this->accountant), 'web');
    $rent = $this->postJson('/office-api/supplier-bills', ['values' => ($this->values)(['supplier_id' => $landlord, 'supplier_invoice_no' => 'R-OCT', 'printed_total' => '3000',
        'expense_lines' => [['account_id' => $this->rent, 'description' => 'October rent', 'amount' => '3000', 'tax_group_id' => '', 'department_id' => '', 'project_id' => '', 'maintenance_order_id' => '']]])])
        ->assertOk()->json('id');
    expect(SupplierBill::find($rent))->status->toBe('posted')->total_minor->toBe(300000);

    $held = $this->postJson('/office-api/supplier-bills', ['values' => ($this->values)(['supplier_invoice_no' => 'NG-9',
        'stock_lines' => [['goods_receipt_line_id' => $this->grn->lines[0]->id, 'qty' => '5', 'unit_cost' => '50']]])])->json('id');
    $this->actingAs(withMfa($this->fm), 'web');
    $this->postJson("/office-api/supplier-bills/{$held}/action", ['action' => 'reject'])->assertStatus(422)->assertJsonValidationErrors('reason');
    expect($this->postJson("/office-api/supplier-bills/{$held}/action", ['action' => 'reject', 'reason' => 'Wrong price'])->json('status'))->toBe('rejected');
});

it('fills the form from a scanned invoice and from one the supplier sent, and marks each as used', function () {
    Storage::fake('local');
    AiGateway::fake(new FakeAiProvider([new AiReply(json_encode(['supplier_name' => 'Nestle Ghana', 'invoice_number' => 'NG-77', 'invoice_date' => now()->toDateString(),
        'lines' => [['description' => 'Milo 400g carton', 'qty' => 10, 'unit_price' => 40, 'line_total' => 400]], 'subtotal' => 400, 'total' => 480]))]));
    $this->actingAs(withMfa($this->accountant), 'web');
    $scan = $this->post('/office-api/supplier-bills/scan', ['branch_id' => $this->b['HQ']->id, 'file' => UploadedFile::fake()->image('inv.png')], ['Accept' => 'application/json'])
        ->assertOk()->json('scan');
    AiGateway::fake(null);
    $form = $this->getJson("/office-api/supplier-bills/form?scan={$scan}")->assertOk()->json();
    expect($form['values'])->toMatchArray(['supplier_id' => $this->supplier->id, 'supplier_invoice_no' => 'NG-77'])->and($form['scan'])->toBe($scan)->and($form['notice'])->toContain('scanned');
    // Nothing on the paper says how VAT is shown: the person chooses, and the figures suggest it was added on top.
    expect($form['values']['tax_mode'])->toBe('')->and($form['values']['printed_total'])->toBe('480.00');
    $said = $this->postJson('/office-api/supplier-bills/work-out', ['values' => $form['values']])->assertOk()->json('suggestion.mode');
    expect($said)->toBe('added');
    $id = $this->postJson('/office-api/supplier-bills', ['values' => ['tax_mode' => $said] + $form['values'], 'scan' => $scan])->assertOk()->json('id');
    expect(AiDocument::find($scan))->status->toBe('used')->supplier_bill_id->toBe($id);

    $sent = app(SupplierPortal::class)->submitInvoice($this->supplier, ['invoice_no' => 'NG-88', 'amount' => '100', 'invoice_date' => now()->toDateString()], null, null, 'Mr Mensah');
    $form = $this->getJson("/office-api/supplier-bills/form?invoice={$sent->id}")->assertOk()->json();
    expect($form['values'])->toMatchArray(['supplier_invoice_no' => 'NG-88', 'printed_total' => '100.00', 'tax_mode' => ''])->and($form['invoice'])->toBe($sent->id);
    $this->postJson('/office-api/supplier-bills', ['values' => ['expense_lines' => [['account_id' => $this->rent, 'description' => 'Delivery', 'amount' => '100', 'tax_group_id' => '',
        'department_id' => '', 'project_id' => '', 'maintenance_order_id' => '']], 'tax_mode' => 'none'] + $form['values'], 'invoice' => $sent->id])->assertOk();
    expect(SupplierInvoice::find($sent->id)->status)->toBe('entered');
});

it('lets a teller see nothing', function () {
    $teller = staff($this->owner, 'efua', 2, 'teller', ScopeType::Branch, $this->b['HQ']->id);
    $this->actingAs(withMfa($teller), 'web')->getJson('/office-api/supplier-bills')->assertForbidden();
});

it('takes a discount and free goods on a bill, holds one that differs from the paper, and corrects a posted one', function () {
    $this->actingAs(withMfa($this->accountant), 'web');
    $line = $this->grn->lines[0]->id;
    $bill = fn (array $v, array $l = []) => $this->postJson('/office-api/supplier-bills', ['values' => ($this->values)($v + ['stock_lines' => [$l + ['goods_receipt_line_id' => $line, 'qty' => '5', 'unit_cost' => '40']]])]);
    $bill(['printed_total' => ''])->assertStatus(422)->assertJsonValidationErrors('values.printed_total');
    $held = $bill(['supplier_invoice_no' => 'D-1', 'printed_total' => '150'])->assertOk()->json('id');
    $show = $this->getJson("/office-api/supplier-bills/{$held}")->json();
    expect($show['status'])->toBe('pending_approval')->and($show['variance'])->toBe(0)->and($show['differences'][0])->toContain('50.00 too much');
    $ok = $bill(['supplier_invoice_no' => 'D-2', 'printed_total' => '152', 'discount' => '5%'], ['free_qty' => '1'])->assertOk()->json('id');
    expect($this->getJson("/office-api/supplier-bills/{$ok}")->json())->toMatchArray(['status' => 'posted', 'total' => 15200, 'discount' => 800, 'correct' => null]);

    $this->actingAs(withMfa($this->fm), 'web');
    $this->postJson("/office-api/supplier-bills/{$held}/action", ['action' => 'approve'])->assertStatus(422)->assertJsonPath('error', 'reason_needed');
    $c = $this->getJson("/office-api/supplier-bills/{$ok}")->json('correct');
    expect($c['paid'])->toBeFalse();
    $after = $this->postJson("/office-api/supplier-bills/{$ok}/correct", ['values' => ['discount' => '10%', 'printed_total' => '144', 'reason' => 'The discount was 10%'] + $c['values']])->assertOk()->json();
    $fix = SupplierBill::where('corrects_bill_id', $ok)->first();
    expect($after['corrections'][0]['bill'])->toBe($fix->number)->and($fix->total_minor)->toBe(-800)
        ->and($this->getJson("/office-api/supplier-bills/{$fix->id}")->json('corrects.open'))->toBe("/office/supplier-bills/{$ok}");
});
