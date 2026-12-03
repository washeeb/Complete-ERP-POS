<?php

use Illuminate\Support\Facades\DB;

it('notes slow pages with their database reads and lists them under Setup → Health', function () {
    [, $owner] = installCompany();
    setUpBranches($owner);
    $this->actingAs(withMfa($owner), 'web');
    config(['erp.slow_request_ms' => 100000]); // nothing is that slow
    $this->getJson('/office-api/products')->assertOk();
    expect(DB::table('slow_requests')->count())->toBe(0);
    config(['erp.slow_request_ms' => 0]); // everything counts as slow
    $this->getJson('/office-api/products?q=private-term')->assertOk();
    app()->terminate();
    $row = DB::table('slow_requests')->latest('id')->first();
    expect($row)->not->toBeNull()
        ->and($row->path)->toBe('/office-api/products')->not->toContain('private-term') // never the query string
        ->and($row->queries)->toBeGreaterThan(0)
        ->and($row->tenant_id)->toBe($owner->tenant_id);
    config(['erp.slow_request_ms' => 100000]);
    expect(json_encode($this->getJson('/office-api/system/health')->assertOk()->json('slow'), JSON_UNESCAPED_SLASHES))->toContain('/office-api/products');
});
