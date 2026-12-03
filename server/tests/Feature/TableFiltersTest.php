<?php

use App\Domain\Customers\CustomerService;
use App\Models\Customer;

it('filters the customer list to those who owe money', function () {
    [, $owner] = installCompany();
    setUpBranches($owner);
    $svc = app(CustomerService::class);
    $owes = $svc->save(actorFor($owner), new Customer, ['name' => 'Owes Ltd', 'phone' => '0244000001']);
    $svc->openingBalance(actorFor($owner), $owes, 5000, now()->toDateString());
    $clear = $svc->save(actorFor($owner), new Customer, ['name' => 'Clear Ltd', 'phone' => '0244000002']);

    $this->actingAs(withMfa($owner), 'web');
    expect(collect($this->getJson('/office-api/customers?owing=1')->assertOk()->json('rows'))->pluck('id')->all())->toBe([$owes->id]);
});
