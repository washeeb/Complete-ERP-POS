<?php

use App\Models\Account;
use App\Models\ExpenseClaim;
use App\Security\ScopeType;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->fm = withMfa(staff($this->owner, 'kwame', 5, 'finance_manager'));
    $this->actingAs($this->fm);
    Storage::fake('local');
});

it('keeps someone else\'s claim and its receipt photo from a colleague without approval rights', function () {
    $sup = withMfa(staff($this->owner, 'kojo', 3, 'supervisor', ScopeType::Branch, $this->branches['HQ']->id));
    $this->flushSession();
    $this->actingAs($sup);
    $id = $this->post('/office-api/expense-claims', ['branch_id' => $this->branches['HQ']->id, 'spent_on' => now()->toDateString(), 'account_id' => Account::where('code', '6500')->value('id'),
        'amount' => '45.50', 'description' => 'Taxi with stock from the market', 'receipt' => UploadedFile::fake()->image('receipt.jpg')], ['Accept' => 'application/json'])->assertOk()->json('id');
    $claim = ExpenseClaim::findOrFail($id);
    expect($claim->amount_minor)->toBe(4550)->and($claim->receipt_path)->not->toBeNull();
    $this->get(route('expense.receipt', $claim))->assertOk();

    $this->flushSession();
    $this->actingAs(withMfa(staff($this->owner, 'yaw', 2, 'storekeeper', ScopeType::Branch, $this->branches['HQ']->id)));
    $this->get(route('expense.receipt', $claim))->assertForbidden();
    $this->getJson("/office-api/expense-claims/{$claim->id}")->assertNotFound(); // not in their view at all
});

it('keeps banking, assets, budgets and claims from IT, which has no business rights', function () {
    $this->flushSession();
    $this->actingAs(withMfa(staff($this->owner, 'it', 4, 'it_admin')));
    foreach (['/office-api/bank-accounts', '/office-api/money-moved', '/office-api/fixed-assets', '/office-api/budgets', '/office-api/expense-claims', '/office-api/financial-reports'] as $url) {
        $this->getJson($url)->assertForbidden();
    }
});
