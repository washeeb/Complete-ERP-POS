<?php

use App\Domain\Purchasing\SupplierService;
use App\Models\Supplier;

// The box cleared on the form used to reach the database as nothing, and the page failed with a server error.

it('treats empty payment terms as 0 days, on a new supplier and an existing one', function (mixed $empty) {
    [, $owner] = installCompany();
    setUpBranches($owner);
    $this->actingAs(withMfa($owner), 'web');
    $values = fn (array $v) => $v + $this->getJson('/office-api/suppliers/form')->assertOk()->json('values');
    $this->postJson('/office-api/suppliers', ['values' => $values(['name' => 'East Pharmacy', 'payment_terms_days' => $empty])])->assertOk();
    expect(Supplier::first()->payment_terms_days)->toBe(0);
    $this->postJson('/office-api/suppliers', ['values' => $values(['name' => 'West Pharmacy', 'payment_terms_days' => 30])])->assertOk();
    $west = Supplier::where('payment_terms_days', 30)->first();
    $edit = $this->getJson("/office-api/suppliers/{$west->id}/form")->assertOk()->json('values');
    $this->postJson("/office-api/suppliers/{$west->id}", ['values' => ['payment_terms_days' => $empty] + $edit])->assertOk();
    expect($west->fresh()->payment_terms_days)->toBe(0);
})->with([null, '']);

it('always gives a new supplier the next code on the form; an import can still bring its own', function () {
    [, $owner] = installCompany();
    setUpBranches($owner);
    $this->actingAs(withMfa($owner), 'web');
    $values = $this->getJson('/office-api/suppliers/form')->assertOk()->json('values');
    $this->postJson('/office-api/suppliers', ['values' => ['name' => 'East Pharmacy', 'code' => 'mine'] + $values])->assertOk();
    app(SupplierService::class)->save(actorFor($owner), new Supplier, ['name' => 'West Pharmacy', 'code' => 'west-1']);
    expect(Supplier::orderBy('name')->pluck('code')->all())->sequence(fn ($code) => $code->toStartWith('SUP-'), fn ($code) => $code->toBe('WEST-1'));
});
