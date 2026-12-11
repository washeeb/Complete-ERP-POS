<?php

use App\Domain\Customers\CustomerService;
use App\Domain\Customers\Loyalty;
use App\Domain\Customers\StoredValues;
use App\Domain\Inventory\InventoryService;
use App\Domain\Org\MergeService;
use App\Domain\Purchasing\SupplierService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\Barcode;
use App\Models\Brand;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\StoredValue;
use App\Models\Supplier;
use App\Models\Till;
use App\Models\Warehouse;
use App\Security\ScopeType;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Duplicates (owner 2026-11-28): found while typing and across the company, and merged: what is current moves to the
 * kept record, the copy is archived pointing at it, posted history stays where it was.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->o = actorFor($this->owner);
    $this->merges = app(MergeService::class);
    $this->customers = app(CustomerService::class);
});

it('finds likely duplicates while typing: the same phone written differently, the same company name, the same barcode', function () {
    $ama = $this->customers->save($this->o, new Customer, ['name' => 'Ama Owusu', 'phone' => '024 111 2222']);
    $suppliers = app(SupplierService::class);
    $kas = $suppliers->save($this->o, new Supplier, ['name' => 'Kasapreko Company Limited', 'tax_no' => 'C000-1234567']);
    makeProduct($this->owner, 'MILO', 'Milo 400g', '58.00', baseBarcode: '6001234500017');

    expect($this->merges->similar('customer', ['name' => 'Akosua Owusu', 'phone' => '+233241112222']))->toMatchArray([['id' => $ama->id, 'name' => $ama->name, 'detail' => "{$ama->code} · {$ama->phone}", 'why' => 'same phone']]);
    expect(collect($this->merges->similar('supplier', ['name' => 'KASAPREKO LTD']))->pluck('why')->all())->toBe(['same name']);
    expect(collect($this->merges->similar('supplier', ['name' => 'Other', 'tax_no' => 'c0001234567']))->pluck('id')->all())->toBe([$kas->id]);
    expect(collect($this->merges->similar('supplier', ['name' => 'Kasapreko Company Limited'], $kas->id)))->toBeEmpty(); // itself, while editing
    expect(collect($this->merges->similar('product', ['name' => 'Something else', 'barcode' => '6001234500017']))->pluck('why')->all())->toBe(['same barcode']);

    // Possible duplicates: the two Amas (same phone, entered before the till refused a phone twice) form one group.
    $this->customers->save($this->o, new Customer, ['name' => 'Ama  owusu.'])->forceFill(['phone' => '0241112222'])->saveQuietly();
    $groups = $this->merges->groups('customer');
    expect($groups)->toHaveCount(1)->and($groups[0]['records'])->toHaveCount(2)->and($groups[0]['why'])->toContain('same phone')->toContain('same name');
});

it('merges a customer: points, gift cards move; the copy is archived and points at the kept one; money owed stops it', function () {
    $keep = $this->customers->save($this->o, new Customer, ['name' => 'Ama Owusu', 'phone' => '0241112222']);
    $copy = $this->customers->save($this->o, new Customer, ['name' => 'Ama Owusu']);
    $copy->forceFill(['phone' => '024 111 2222'])->saveQuietly(); // from before a phone could be entered only once
    DB::transaction(fn () => app(Loyalty::class)->post($this->o, $copy, 'earn', 120, 'test', (string) Str::uuid7(), 'T-1'));
    DB::transaction(fn () => app(StoredValues::class)->issue($this->o, 'store_credit', 5000, 'test', (string) Str::uuid7(), 'T-2', $copy));

    $preview = $this->merges->preview('customer', $copy, $keep);
    expect($preview['blockers'])->toBe([])->and(implode(' ', $preview['moves']))->toContain('120 loyalty points')->toContain('1 gift card or store credit moves');

    // A teller may not merge.
    $teller = staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, Till::where('branch_id', $this->branches['HQ']->id)->first()->id);
    expect(fn () => $this->merges->merge(actorFor($teller), 'customer', $copy, $keep, 'created twice'))->toThrow(AccessDenied::class);

    $this->merges->merge($this->o, 'customer', $copy, $keep, 'created twice');
    $copy->refresh();
    expect($copy->merged_into_id)->toBe($keep->id)->and($copy->archived_at)->not->toBeNull()->and($copy->is_active)->toBeFalse()
        ->and(app(Loyalty::class)->balance($keep->id))->toBe(120)->and(app(Loyalty::class)->balance($copy->id))->toBe(0)
        ->and(StoredValue::where('customer_id', $keep->id)->count())->toBe(1)
        ->and($this->merges->mergedFrom('customer', $keep))->toHaveCount(1)
        ->and(DB::table('audit_events')->where('action', 'customer.merged_from')->where('subject_id', $keep->id)->exists())->toBeTrue();
    // Merged away: never offered again, nor merged twice.
    expect($this->merges->similar('customer', ['phone' => '0241112222']))->toHaveCount(1);
    expect($this->merges->preview('customer', $copy, $keep)['blockers'])->not->toBeEmpty();

    // Money owed must be settled first.
    $owes = $this->customers->save($this->o, new Customer, ['name' => 'Kofi Mensah']);
    $this->customers->openingBalance($this->o, $owes, 25000, now()->toDateString());
    expect(fn () => $this->merges->merge($this->o, 'customer', $owes, $keep, 'created twice'))->toThrow(DomainException::class, 'owes GH');
});

it('merges a product: its barcodes then sell the kept one; stock on hand stops it', function () {
    $keep = makeProduct($this->owner, 'MILO-400', 'Milo 400g', '58.00', baseBarcode: '6001234500017');
    $copy = makeProduct($this->owner, 'MILO400', 'MILO 400 G', '58.00', baseBarcode: '6001234500024');
    $till = Till::where('branch_id', $this->branches['HQ']->id)->first();
    app(InventoryService::class)->adjust($this->o, Warehouse::find($till->warehouse_id), $copy, $copy->units->first(), '3', 'opening', '');

    expect($this->merges->preview('product', $copy, $keep)['blockers'][0])->toContain('still has 3');
    app(InventoryService::class)->adjust($this->o, Warehouse::find($till->warehouse_id), $copy, $copy->units->first(), '-3', 'adjustment', 'correction', 'moved to MILO-400');

    $this->merges->merge($this->o, 'product', $copy, $keep, 'created twice');
    expect(Barcode::where('code', '6001234500024')->value('product_id'))->toBe($keep->id)
        ->and(Product::find($copy->id)->merged_into_id)->toBe($keep->id)
        ->and(DB::table('stock_movements')->where('product_id', $copy->id)->count())->toBe(2); // its history stays where it was
});

it('merges categories and brands: their products move; a brand is removed, a category archived', function () {
    $drinks = Category::create(['tenant_id' => $this->tenant->id, 'name' => 'Drinks', 'is_active' => true]);
    $drinks2 = Category::create(['tenant_id' => $this->tenant->id, 'name' => 'DRINKS ', 'is_active' => true]);
    $acme = Brand::create(['name' => 'Acme']);
    $acme2 = Brand::create(['name' => 'Acme Ltd']);
    $p = makeProduct($this->owner, 'COKE', 'Coke 50cl', '8.00');
    $p->forceFill(['category_id' => $drinks2->id, 'brand_id' => $acme2->id])->save();

    expect(collect($this->merges->groups('category'))->first()['records'])->toHaveCount(2);
    $this->merges->merge($this->o, 'category', $drinks2, $drinks, 'typed twice');
    $this->merges->merge($this->o, 'brand', $acme2, $acme, 'typed twice');
    $p->refresh();
    expect($p->category_id)->toBe($drinks->id)->and($p->brand_id)->toBe($acme->id)
        ->and(Category::find($drinks2->id)->merged_into_id)->toBe($drinks->id)->and(Brand::find($acme2->id))->toBeNull();
});

it('serves the back office: likely duplicates while typing, the groups, the preview, the merge, and the pages\' notes', function () {
    $keep = app(SupplierService::class)->save($this->o, new Supplier, ['name' => 'Kasapreko Company Limited', 'phone' => '0302111222']);
    $copy = app(SupplierService::class)->save($this->o, new Supplier, ['name' => 'KASAPREKO LTD']);
    $this->actingAs(withMfa($this->owner), 'web');

    expect($this->getJson('/office-api/merge/supplier/similar?name=Kasapreko+Ltd')->assertOk()->json('matches.*.id'))->toEqualCanonicalizing([$keep->id, $copy->id]);
    expect($this->getJson('/office-api/merge/supplier/groups')->assertOk()->json('groups.0.records'))->toHaveCount(2);
    expect($this->getJson("/office-api/merge/supplier/candidates?except={$copy->id}")->assertOk()->json('options.0'))->toMatchArray(['value' => $keep->id, 'detail' => 'same name']);
    expect($this->getJson("/office-api/merge/supplier/preview?copy={$copy->id}&keep={$copy->id}")->assertOk()->json('blockers'))->not->toBeEmpty();
    $this->postJson('/office-api/merge/supplier', ['copy' => $copy->id, 'keep' => $keep->id, 'reason' => 'typed twice'])->assertOk()->assertJsonPath('keep.id', $keep->id);
    expect($this->getJson("/office-api/suppliers/{$keep->id}")->assertOk()->json('merge.from.0.id'))->toBe($copy->id)
        ->and($this->getJson("/office-api/suppliers/{$copy->id}")->assertOk()->json('merge.into.id'))->toBe($keep->id);
    $this->getJson('/office-api/merge/vehicle/groups')->assertNotFound();

    // Without the right to manage suppliers: refused.
    $this->actingAs(withMfa(staff($this->owner, 'esi', 2, 'teller', ScopeType::Till, Till::where('branch_id', $this->branches['HQ']->id)->first()->id)), 'web');
    $this->getJson('/office-api/merge/supplier/groups')->assertForbidden();
});
