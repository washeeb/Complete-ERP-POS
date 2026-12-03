<?php

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner);
    $this->actingAs(withMfa($this->owner), 'web');
});

// Each list takes its filters and sorts without a database error (the till sales list is tested with sales in PosSaleTest).
it('filters and sorts the sales and payment lists by person, amount and dates', function (string $url, array $filters, array $sorts) {
    $person = (string) $this->owner->id;
    foreach ($filters as $name => $value) {
        $this->getJson($url.'?'.http_build_query([$name => $value === '@me' ? $person : $value]))->assertOk();
    }
    foreach ($sorts as $column) {
        $this->getJson($url.'?'.http_build_query(['sort' => $column, 'dir' => 'asc']))->assertOk();
    }
})->with([
    'till shifts' => ['/office-api/shifts', ['person' => '@me', 'period' => '2026-11', 'os_min' => '-5', 'os_max' => '5'], ['over_short']],
    'mobile money' => ['/office-api/system/momo', ['status' => 'paid', 'q' => 'ama', 'period' => '2026-11'], ['amount', 'requested_by']],
    'customer payments' => ['/office-api/customer-payments', ['method' => 'momo', 'person' => '@me', 'min' => '1', 'period' => '2026-11'], ['amount', 'received_by']],
    'invoices' => ['/office-api/invoices', ['max' => '1000', 'period' => '2026-11', 'overdue' => '1'], ['total']],
    'online orders' => ['/office-api/online/orders', ['min' => '20', 'period' => '2026-11'], ['total']],
    'quotes and orders' => ['/office-api/customer-orders', ['min' => '20', 'person' => '@me'], ['total']],
    'drawer openings' => ['/office-api/drawer', ['person' => '@me', 'kind' => 'no_sale'], []],
]);
