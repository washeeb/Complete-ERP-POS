<?php

use App\Domain\Catalog\CatalogService;
use App\Domain\Customers\CustomerService;
use App\Domain\Devices\DeviceService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Org\ArchiveRules;
use App\Domain\Org\ArchiveService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\Category;
use App\Models\Concerns\Archivable;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Role;
use App\Models\Till;
use App\Models\Warehouse;
use Illuminate\Support\Facades\Schema;

/** Owner 2026-11-09: everything that cannot be deleted for record keeping can be archived, so it does not get in the way. */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->a = actorFor($this->owner);
    $this->archive = app(ArchiveService::class);
});

it('gives every kind of record the archive columns and behaviour', function () {
    foreach (array_keys(ArchiveRules::types()) as $class) {
        $table = (new $class)->getTable();
        expect(Schema::hasColumns($table, ['archived_at', 'archived_by', 'archive_reason']))->toBeTrue("{$table} has no archive columns")
            ->and(in_array(Archivable::class, class_uses_recursive($class), true))->toBeTrue("{$class} is not Archivable");
    }
});

it('archives a product only without stock, keeps it off for sale, and restoring leaves the choice to the person', function () {
    $p = makeProduct($this->owner, 'RICE', 'Rice 5kg', '90');
    $store = Warehouse::where('branch_id', $this->branches['HQ']->id)->first();
    app(InventoryService::class)->adjust($this->a, $store, $p, $p->units->firstWhere('is_base', true), '3', 'opening', '', 'Loaded', '50');
    expect($this->archive->blockers($p))->toContain('It still has stock. Sell, transfer or count it to zero first.');

    $other = makeProduct($this->owner, 'OIL', 'Oil 1L', '40');
    $this->archive->archive($this->a, $other, 'Created twice');
    expect($other->fresh()->is_active)->toBeFalse()->and($other->fresh()->archived_at)->not->toBeNull();

    // A form or import that sends "for sale" cannot bring an archived product back on sale.
    app(CatalogService::class)->saveProduct($this->a, $other->fresh(), ['name' => 'Oil 1L', 'is_active' => true]);
    expect($other->fresh()->is_active)->toBeFalse();

    $this->archive->restore($this->a, $other->fresh());
    expect($other->fresh()->archived_at)->toBeNull()->and($other->fresh()->is_active)->toBeFalse(); // switched on by a person
});

it('archives a customer only with a settled account, and restores them as in use', function () {
    $c = app(CustomerService::class)->save($this->a, new Customer, ['name' => 'Ama', 'phone' => '0241234567']);
    $this->archive->archive($this->a, $c, 'Duplicate');
    expect($c->fresh()->is_active)->toBeFalse();
    $this->archive->restore($this->a, $c->fresh());
    expect($c->fresh()->is_active)->toBeTrue()->and($c->fresh()->archived_at)->toBeNull();
});

it('archives a device only once it is revoked', function () {
    $till = Till::where('branch_id', $this->branches['BA']->id)->first();
    $d = Device::forceCreate(['tenant_id' => $this->tenant->id, 'branch_id' => $till->branch_id, 'till_id' => $till->id, 'name' => 'Old till PC',
        'kind' => 'pos', 'status' => 'active', 'created_by' => $this->owner->id]);
    expect($this->archive->blockers($d)[0])->toContain('revoke it');
    app(DeviceService::class)->revoke($this->a, $d, 'Replaced');
    $this->archive->archive($this->a, $d->fresh(), 'Replaced by the new PC');
    expect($d->fresh()->archived_at)->not->toBeNull();

    $this->actingAs(withMfa($this->owner), 'web');
    $ids = fn (string $show = '') => collect($this->getJson('/office-api/devices?show='.$show)->assertOk()->json('rows'))->pluck('id');
    expect($ids())->not->toContain($d->id)->and($ids('archived'))->toContain($d->id);
});

it('never archives yourself or the only owner, and signs an archived person out', function () {
    expect($this->archive->blockers($this->owner))->not->toBeEmpty();
    $kofi = staff($this->owner, 'kofi', 2, 'teller');
    $kofi->createToken('pos', ['pos']);
    $this->archive->archive($this->a, $kofi, 'Left the company');
    expect($kofi->fresh()->is_active)->toBeFalse()->and($kofi->tokens()->count())->toBe(0);
});

it('refuses a category with products in use and a standard role', function () {
    $p = makeProduct($this->owner, 'MILO', 'Milo 400g', '45');
    $cat = Category::create(['tenant_id' => $this->tenant->id, 'name' => 'Drinks', 'is_active' => true]);
    $p->forceFill(['category_id' => $cat->id])->save();
    expect($this->archive->blockers($cat)[0])->toContain('1 product(s) are in it');
    expect($this->archive->blockers(Role::where('key', 'teller')->first()))->toContain('It is one of the standard roles.');
});

it('needs the permission for that kind of record', function () {
    $c = app(CustomerService::class)->save($this->a, new Customer, ['name' => 'Yaw', 'phone' => '0247654321']);
    $cashier = staff($this->owner, 'efua', 2, 'teller');
    expect(fn () => $this->archive->archive(actorFor($cashier), $c, 'Not needed'))->toThrow(AccessDenied::class);
});

it('lists only those in use unless asked, with Archive and Restore on the record', function () {
    $p = makeProduct($this->owner, 'SALT', 'Salt 500g', '5');
    $c = app(CustomerService::class)->save($this->a, new Customer, ['name' => 'Esi', 'phone' => '0201112223']);
    $this->actingAs(withMfa($this->owner), 'web');

    // Products: Archive needs a reason; then the product leaves the list (and is off for sale) until asked for.
    expect($this->getJson("/office-api/products/{$p->id}")->assertOk()->json('actions.archive'))->toBe(['blockers' => []]);
    $this->postJson("/office-api/products/{$p->id}/archive", ['action' => 'archive', 'reason' => ''])->assertStatus(422);
    $done = $this->postJson("/office-api/products/{$p->id}/archive", ['action' => 'archive', 'reason' => 'Typed by mistake'])->assertOk()->json();
    expect($done)->toMatchArray(['archived' => true, 'active' => false])->and($done['archive_note'])->toContain('Typed by mistake')
        ->and($done['actions'])->toMatchArray(['archive' => null, 'restore' => true]);
    $products = fn (string $show = '') => collect($this->getJson('/office-api/products?show='.$show)->assertOk()->json('rows'))->pluck('id');
    expect($products())->not->toContain($p->id)->and($products('archived'))->toContain($p->id)->and($products('all'))->toContain($p->id);
    expect(fn () => $this->archive->archive($this->a, $p->fresh(), 'Again'))->toThrow(DomainException::class, 'already archived');
    $this->postJson("/office-api/products/{$p->id}/archive", ['action' => 'restore'])->assertOk()->assertJsonPath('archived', false);
    expect($products())->toContain($p->id);

    // Customers.
    $this->postJson("/office-api/customers/{$c->id}/action", ['action' => 'archive', 'reason' => 'Moved away'])->assertOk();
    expect(collect($this->getJson('/office-api/customers?show=archived')->json('rows'))->pluck('id'))->toContain($c->id);
    $this->postJson("/office-api/customers/{$c->id}/action", ['action' => 'restore'])->assertOk();
    expect($c->fresh()->archived_at)->toBeNull();
    $this->getJson('/office-api/users')->assertOk();
});
