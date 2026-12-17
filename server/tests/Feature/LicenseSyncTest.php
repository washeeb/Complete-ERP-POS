<?php

use App\Domain\Licensing\LicenseKey;
use App\Domain\Licensing\LicenseService;
use App\Domain\Licensing\Signer;
use App\Domain\Licensing\Vendor\CheckinServer;
use App\Domain\Licensing\Vendor\LicenseIssuer;
use App\Domain\Licensing\Vendor\MessageCredit;
use App\Domain\Licensing\Vendor\SyncDevices;
use App\Domain\Licensing\Vendor\VendorBilling;
use App\Domain\Licensing\Vendor\VendorLicensing;
use App\Domain\Support\DomainException;
use App\Http\Middleware\VerifySyncSignature;
use App\Models\Vendor\VendorCustomer;
use App\Models\Vendor\VendorInvoice;
use App\Models\Vendor\VendorLicense;
use App\Models\Vendor\VendorPayment;
use App\Models\Vendor\VendorPlan;
use App\Models\Vendor\VendorSyncDevice;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    config(['license.server.enabled' => true, 'license.server.url' => 'https://licence.example']);
    $this->pair = sodium_crypto_sign_keypair();
    $r = app(SyncDevices::class)->create(actorFor($this->owner), 'Test PC');
    $this->code = $r['code'];
    $this->device = app(SyncDevices::class)->register($r['code'], 'Test PC', base64_encode(sodium_crypto_sign_publickey($this->pair)), '127.0.0.1');
});

/** A request signed the way the desktop app signs it. */
function syncCall($t, string $path, array $body, array $headers = [], ?int $time = null, ?string $nonce = null)
{
    $json = json_encode($body);
    $time ??= time();
    $nonce ??= (string) Str::uuid7();
    $sig = sodium_crypto_sign_detached(VerifySyncSignature::message('POST', "api/license/sync/{$path}", (string) $time, $nonce, $json), sodium_crypto_sign_secretkey($t->pair));

    return $t->call('POST', "/api/license/sync/{$path}", [], [], [], array_merge(['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_SYNC_DEVICE' => $t->device->id, 'HTTP_X_SYNC_TIME' => (string) $time, 'HTTP_X_SYNC_NONCE' => $nonce, 'HTTP_X_SYNC_SIGNATURE' => Signer::b64($sig)], $headers), $json);
}

function syncPush($t, array $changes, ?string $key = null)
{
    return syncCall($t, 'push', ['changes' => $changes], ['HTTP_IDEMPOTENCY_KEY' => $key ?? (string) Str::uuid7()]);
}

function syncCustomer(array $over = []): array
{
    return $over + ['code' => 'ACME', 'name' => 'Acme Stores', 'legal_name' => null, 'contact_name' => null, 'email' => 'owner@acme.test', 'phone' => null, 'whatsapp' => null,
        'address' => null, 'tin' => null, 'industry' => null, 'notes' => null, 'is_active' => true] + $over;
}

function syncKey(array $over = []): array
{
    return LicenseIssuer::issue(['customer' => 'Acme Stores', 'installation' => ['installation_id' => 'inst-1', 'fingerprint' => 'fp'], 'expires_at' => '2027-11-03', 'branches' => 1, 'devices' => 2, 'users' => 5] + $over,
        TestCase::$licenseKeys, 'Test', false);
}

/** What the check-in server answers for this licence (with the test key: the signing key file is not on every machine). */
function syncCheckin(string $id): array
{
    return CheckinServer::answer(['license_id' => $id, 'installation_id' => 'inst-1', 'fingerprint' => 'fp', 'nonce' => 'n'], '127.0.0.1', TestCase::$licenseKeys)['answer'];
}

it('registers a device with a one-time code', function () {
    $pair = sodium_crypto_sign_keypair();
    $r = app(SyncDevices::class)->create(actorFor($this->owner), "Owner's PC");
    expect(VendorSyncDevice::find($r['device']->id)->enrol_hash)->toBe(hash('sha256', $r['code']));
    $body = ['code' => $r['code'], 'name' => 'Office PC', 'public_key' => base64_encode(sodium_crypto_sign_publickey($pair))];
    $this->postJson('/api/license/sync/register', $body)->assertCreated()->assertJsonPath('name', 'Office PC');
    expect($r['device']->fresh()->status)->toBe('active')->and($r['device']->fresh()->enrol_hash)->toBeNull();
    $this->postJson('/api/license/sync/register', $body)->assertStatus(422); // the code works once
    expect(DB::table('audit_events')->where('action', 'vendor.sync.device_registered')->count())->toBe(2);
});

it('refuses an expired code', function () {
    $r = app(SyncDevices::class)->create(actorFor($this->owner), 'Late');
    $this->travel(16)->minutes();
    expect(fn () => app(SyncDevices::class)->register($r['code'], 'Late', base64_encode(str_repeat('a', 32)), null))->toThrow(DomainException::class);
});

it('refuses unsigned, tampered, stale, replayed and revoked requests', function () {
    $this->postJson('/api/license/sync/pull', ['cursor' => 0])->assertUnauthorized();
    syncCall($this, 'pull', ['cursor' => 0], time: time() - 301)->assertUnauthorized();
    $nonce = (string) Str::uuid7();
    syncCall($this, 'pull', ['cursor' => 0], nonce: $nonce)->assertOk();
    syncCall($this, 'pull', ['cursor' => 0], nonce: $nonce)->assertStatus(409);

    // Body changed after signing.
    $json = json_encode(['cursor' => 0]);
    $time = (string) time();
    $n = (string) Str::uuid7();
    $sig = Signer::b64(sodium_crypto_sign_detached(VerifySyncSignature::message('POST', 'api/license/sync/pull', $time, $n, $json), sodium_crypto_sign_secretkey($this->pair)));
    $this->call('POST', '/api/license/sync/pull', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_SYNC_DEVICE' => $this->device->id,
        'HTTP_X_SYNC_TIME' => $time, 'HTTP_X_SYNC_NONCE' => $n, 'HTTP_X_SYNC_SIGNATURE' => $sig], '{"cursor":5}')->assertUnauthorized();

    app(SyncDevices::class)->revoke(actorFor($this->owner), $this->device);
    syncCall($this, 'pull', ['cursor' => 0])->assertUnauthorized();
});

it('answers nothing unless this installation is the licence server', function () {
    config(['license.server.enabled' => false]);
    syncCall($this, 'pull', ['cursor' => 0])->assertNotFound();
    $this->postJson('/api/license/sync/register', ['code' => 'x', 'name' => 'x', 'public_key' => 'x'])->assertNotFound();
});

it('requires https outside development', function () {
    app()->detectEnvironment(fn () => 'production');
    syncCall($this, 'pull', ['cursor' => 0])->assertStatus(426);
});

it('pulls changes after a cursor, each record once, as it stands now', function () {
    $c = VendorCustomer::create(['code' => 'PULL', 'name' => 'First']);
    $c->update(['name' => 'Second']);
    $p = VendorPlan::create(['code' => 'P1', 'name' => 'Plan']);
    $r = syncCall($this, 'pull', ['cursor' => 0])->assertOk()->json();
    $mine = collect($r['changes'])->where('id', $c->id)->values();
    expect($mine)->toHaveCount(1)->and($mine[0]['version'])->toBe(2)->and($mine[0]['data']['name'])->toBe('Second')
        ->and($r['has_more'])->toBeFalse()->and($r['meta']['features'])->toHaveKey('crm')->and($r['meta']['addon_features'])->toContain('iot');
    expect(DB::table('audit_events')->where('action', 'vendor.sync.full_pull')->count())->toBe(1);

    $again = syncCall($this, 'pull', ['cursor' => $r['cursor']])->assertOk()->json();
    expect($again['changes'])->toBe([])->and($again['cursor'])->toBe($r['cursor']);

    $p->delete();
    $del = syncCall($this, 'pull', ['cursor' => $r['cursor']])->json();
    expect($del['changes'][0])->toMatchArray(['entity' => 'plan', 'id' => $p->id, 'deleted' => true]);
});

it('pages through the feed', function () {
    foreach (range(1, 3) as $i) {
        VendorCustomer::create(['code' => "PAGE{$i}", 'name' => "Page {$i}"]);
    }
    $start = (int) DB::table('vendor_sync_changes')->max('seq') - 3;
    $a = syncCall($this, 'pull', ['cursor' => $start, 'limit' => 2])->json();
    expect($a['changes'])->toHaveCount(2)->and($a['has_more'])->toBeTrue();
    $b = syncCall($this, 'pull', ['cursor' => $a['cursor'], 'limit' => 2])->json();
    expect($b['changes'])->toHaveCount(1)->and($b['has_more'])->toBeFalse();
});

it('does not count check-in bookkeeping as a change', function () {
    $c = VendorCustomer::create(['code' => 'V1', 'name' => 'V']);
    expect($c->fresh()->version)->toBe(1);
    $c->update(['updated_at' => now()->addDay()]);
    expect($c->fresh()->version)->toBe(1);
    $c->update(['name' => 'W']);
    expect($c->fresh()->version)->toBe(2);
});

it('accepts a new record, and the same push again changes nothing', function () {
    $id = (string) Str::uuid7();
    $key = (string) Str::uuid7();
    $change = ['entity' => 'customer', 'id' => $id, 'base_version' => 0, 'data' => syncCustomer()];
    syncPush($this, [$change], $key)->assertOk()->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.0.version', 1);
    syncPush($this, [$change], $key)->assertOk()->assertHeader('Idempotency-Replayed', 'true')->assertJsonPath('results.0.status', 'applied');
    expect(VendorCustomer::where('code', 'ACME')->count())->toBe(1)->and(VendorCustomer::find($id)->name)->toBe('Acme Stores');
    expect(DB::table('audit_events')->where('action', 'vendor.sync.created')->where('subject_id', $id)->count())->toBe(1);
});

it('wants an idempotency key on a push', function () {
    syncCall($this, 'push', ['changes' => []])->assertStatus(400);
});

it('applies a change based on the current version and reports a conflict otherwise', function () {
    $c = VendorCustomer::create(['code' => 'CONF', 'name' => 'Before']);
    $data = syncCustomer(['code' => 'CONF', 'name' => 'From app']);
    syncPush($this, [['entity' => 'customer', 'id' => $c->id, 'base_version' => 1, 'data' => $data]])->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.0.version', 2);
    expect($c->fresh()->name)->toBe('From app');

    $c->fresh()->update(['name' => 'From /vendor']); // version 3
    $r = syncPush($this, [['entity' => 'customer', 'id' => $c->id, 'base_version' => 2, 'data' => syncCustomer(['code' => 'CONF', 'name' => 'App again'])]]);
    $r->assertJsonPath('results.0.status', 'conflict')->assertJsonPath('results.0.server.data.name', 'From /vendor')->assertJsonPath('results.0.server.version', 3);
    expect($c->fresh()->name)->toBe('From /vendor');

    syncPush($this, [['entity' => 'customer', 'id' => $c->id, 'base_version' => 3, 'data' => syncCustomer(['code' => 'CONF', 'name' => 'From /vendor'])]])->assertJsonPath('results.0.status', 'unchanged');
});

it('rejects bad records without losing the good ones in the batch', function () {
    $good = (string) Str::uuid7();
    VendorCustomer::create(['code' => 'TAKEN', 'name' => 'Taken']);
    $r = syncPush($this, [
        ['entity' => 'customer', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => syncCustomer(['code' => 'TAKEN'])],
        ['entity' => 'customer', 'id' => $good, 'base_version' => 0, 'data' => syncCustomer(['code' => 'GOOD'])],
        ['entity' => 'wizard', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => ['x' => 1]],
        ['entity' => 'customer', 'id' => (string) Str::uuid7(), 'base_version' => 4, 'data' => syncCustomer(['code' => 'GONE'])],
    ])->assertOk()->json('results');
    expect(array_column($r, 'status'))->toBe(['rejected', 'applied', 'rejected', 'rejected']);
    expect(VendorCustomer::find($good))->not->toBeNull();
});

it('takes a licence only with a key this server trusts, and reads it from the key', function () {
    $c = VendorCustomer::create(['code' => 'LIC', 'name' => 'Acme']);
    $k = syncKey();
    $id = $k['license_id'];
    syncPush($this, [
        ['entity' => 'license', 'id' => $id, 'base_version' => 0, 'data' => ['license_key' => $k['key'], 'customer_id' => $c->id, 'kind' => 'paid', 'price_minor' => 120000, 'currency' => 'GHS', 'expires_on' => '2099-01-01', 'installation_id' => 'forged']],
    ])->assertJsonPath('results.0.status', 'applied');
    $l = VendorLicense::find($id);
    expect($l->expires_on->toDateString())->toBe('2027-11-03')->and($l->installation_id)->toBe('inst-1')->and($l->payload['limits']['users'])->toBe(5)->and($l->version)->toBe(1)->and($l->client->id)->toBe($c->id);
    expect(LicenseKey::verify($l->license_key)['license_id'])->toBe($id);

    // The check-in server now knows it.
    expect(syncCheckin($id)['status'])->toBe('active');

    // Signed by someone else.
    $pair = sodium_crypto_sign_keypair();
    $forged = LicenseIssuer::issue(['customer' => 'X', 'installation' => ['installation_id' => 'i', 'fingerprint' => 'f'], 'expires_at' => '2030-01-01'], ['kid' => 'dev', 'secret' => sodium_crypto_sign_secretkey($pair)], 'x', false);
    syncPush($this, [['entity' => 'license', 'id' => $forged['license_id'], 'base_version' => 0, 'data' => ['license_key' => $forged['key']]]])->assertJsonPath('results.0.status', 'rejected');

    // A key that belongs to a different record.
    syncPush($this, [['entity' => 'license', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => ['license_key' => $k['key']]]])->assertJsonPath('results.0.status', 'rejected');
});

it('keeps signed fields out of reach and revocation final', function () {
    $k = syncKey();
    $id = $k['license_id'];
    syncPush($this, [['entity' => 'license', 'id' => $id, 'base_version' => 0, 'data' => ['license_key' => $k['key']]]]);
    $revokedAt = '2026-11-04T10:00:00+00:00';
    syncPush($this, [['entity' => 'license', 'id' => $id, 'base_version' => 1, 'data' => ['license_key' => 'SYN1-other', 'expires_on' => '2099-01-01', 'revoked_at' => $revokedAt, 'revoked_reason' => 'Stopped paying', 'revoked_by' => 'Owner']]])
        ->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.0.version', 2);
    $l = VendorLicense::find($id);
    expect($l->license_key)->toBe($k['key'])->and($l->revoked_reason)->toBe('Stopped paying')->and($l->status())->toBe('revoked');
    expect(DB::table('audit_events')->where('action', 'vendor.license.revoked')->where('subject_id', $id)->count())->toBe(1);
    expect(syncCheckin($id)['status'])->toBe('revoked');

    syncPush($this, [['entity' => 'license', 'id' => $id, 'base_version' => 2, 'data' => ['revoked_at' => null, 'revoked_reason' => null, 'notes' => 'still here']]])->assertJsonPath('results.0.status', 'applied');
    expect(VendorLicense::find($id)->revoked_at)->not->toBeNull()->and(VendorLicense::find($id)->notes)->toBe('still here');
});

it('hands a renewal pushed from the app to the installation at check-in', function () {
    $old = syncKey();
    $new = syncKey(['expires_at' => '2028-11-03']);
    syncPush($this, [
        ['entity' => 'license', 'id' => $new['license_id'], 'base_version' => 0, 'data' => ['license_key' => $new['key'], 'replaces' => $old['license_id']]],
        ['entity' => 'license', 'id' => $old['license_id'], 'base_version' => 0, 'data' => ['license_key' => $old['key'], 'superseded_by' => $new['license_id']]],
    ])->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.1.status', 'applied');
    expect(syncCheckin($old['license_id'])['license_key'])->toBe($new['key']);
});

it('feeds licences issued in /vendor to the app, and a cursor only moves forward', function () {
    $customer = VendorCustomer::create(['code' => 'VEND', 'name' => 'Vend']);
    $start = (int) DB::table('vendor_sync_changes')->max('seq');
    $lic = app(VendorLicensing::class)->issue(actorFor($this->owner), ['customer_id' => $customer->id, 'request_code' => LicenseService::installationCode(), 'kind' => 'trial'], TestCase::$licenseKeys);
    $r = syncCall($this, 'pull', ['cursor' => $start])->assertOk()->json();
    expect(collect($r['changes'])->firstWhere('id', $lic->id)['data']['license_key'])->toBe($lic->license_key)->and($r['cursor'])->toBeGreaterThan($start);

    // Licences per product: the key names the product and edition, an edition's industry joins its modules, and the
    // app is told the products and editions it can offer.
    expect($lic->payload['product'])->toBe('zionex')->and($lic->payload['edition'])->toBe('suite')
        ->and($r['meta']['editions']['pharmacy'])->toBe(['name' => 'ZionEX Pharmacy', 'industry' => 'pharmacy'])
        ->and($r['meta']['products']['zoe'])->toBe('ZionEX Zoe');
    $ph = app(VendorLicensing::class)->issue(actorFor($this->owner), ['customer_id' => $customer->id, 'request_code' => LicenseService::installationCode(), 'kind' => 'trial',
        'edition' => 'pharmacy', 'modules' => ['storefront']], TestCase::$licenseKeys);
    expect($ph->payload['edition'])->toBe('pharmacy')->and($ph->payload['modules'])->toBe(['storefront', 'pharmacy'])
        ->and(app(VendorLicensing::class)->renew(actorFor($this->owner), $ph, [], TestCase::$licenseKeys)->payload['edition'])->toBe('pharmacy');
});

it('lets SyncLytics staff add, list and stop devices from the command line, and offers a code once', function () {
    $this->artisan('license:sync-device', ['name' => 'Laptop'])->assertSuccessful()->expectsOutputToContain('It works once');
    expect(VendorSyncDevice::where('name', 'Laptop')->value('status'))->toBe('pending');
    $this->artisan('license:sync-device', ['--list' => true])->assertSuccessful();
    $this->artisan('license:sync-device', ['--revoke' => $this->device->id])->assertSuccessful()->expectsOutput('Revoked.');
    expect($this->device->fresh()->status)->toBe('revoked');
});

it('prunes used nonces and old answers', function () {
    syncCall($this, 'pull', ['cursor' => 0]);
    syncPush($this, []);
    $this->travel(31)->days();
    $this->artisan('license:sync-prune')->assertSuccessful();
    expect(DB::table('vendor_sync_nonces')->count())->toBe(0)->and(DB::table('vendor_sync_requests')->count())->toBe(0);
});

/** An invoice as the app sends it. */
function syncInvoice(string $customerId, array $over = []): array
{
    return $over + ['number' => 'SES-2026-0001', 'customer_id' => $customerId, 'license_id' => null, 'issued_on' => '2026-11-05', 'due_on' => '2026-11-19',
        'lines' => [['description' => 'Licence, 12 months', 'qty' => 1, 'unit_minor' => 500000, 'total_minor' => 500000]], 'total_minor' => 500000, 'currency' => 'GHS', 'status' => 'open',
        'void_reason' => null, 'notes' => null, 'created_by' => 'Owner'];
}

function syncPayment(string $invoiceId, array $over = []): array
{
    return $over + ['invoice_id' => $invoiceId, 'customer_id' => null, 'received_on' => '2026-11-06', 'amount_minor' => 500000, 'method' => 'momo', 'reference' => 'MM-1', 'recorded_by' => 'Owner'];
}

it('takes an invoice and its payment from the app, and works out paid itself', function () {
    $c = VendorCustomer::create(syncCustomer());
    $inv = (string) Str::uuid7();
    $pay = (string) Str::uuid7();
    // Sent in the wrong order on purpose: the invoice still goes first.
    $r = syncPush($this, [['entity' => 'payment', 'id' => $pay, 'base_version' => 0, 'data' => syncPayment($inv)], ['entity' => 'invoice', 'id' => $inv, 'base_version' => 0, 'data' => syncInvoice($c->id)]])->assertOk();
    expect(collect($r->json('results'))->pluck('status')->all())->toBe(['applied', 'applied']);
    $i = VendorInvoice::find($inv);
    expect($i->status)->toBe('paid')->and($i->version)->toBe(2)->and($i->balanceMinor())->toBe(0)
        ->and(VendorPayment::find($pay)->recorded_by)->toBe('Owner')->and(VendorPayment::find($pay)->customer_id)->toBe($c->id)
        ->and(DB::table('audit_events')->where('action', 'vendor.invoice.issued')->count())->toBe(1)
        ->and(DB::table('audit_events')->where('action', 'vendor.payment.received')->count())->toBe(1);
    $p = syncCall($this, 'pull', ['cursor' => 0])->assertOk()->json('changes');
    $back = collect($p)->firstWhere('entity', 'invoice');
    expect($back['data']['status'])->toBe('paid')->and($back['data']['issued_on'])->toBe('2026-11-05')->and(collect($p)->firstWhere('entity', 'payment')['data']['received_on'])->toBe('2026-11-06');
});

it('sends invoices and payments made on the server to the app', function () {
    $c = VendorCustomer::create(syncCustomer());
    $billing = app(VendorBilling::class);
    $inv = $billing->invoice(actorFor($this->owner), $c, [['description' => 'Set-up', 'qty' => 1, 'unit_minor' => 10000]], 'GHS');
    $cursor = syncCall($this, 'pull', ['cursor' => 0])->assertOk()->json('cursor');
    $billing->pay(actorFor($this->owner), $inv, 10000, 'cash', null);
    $p = collect(syncCall($this, 'pull', ['cursor' => $cursor])->json('changes'));
    expect($p->firstWhere('entity', 'payment')['data']['amount_minor'])->toBe(10000)->and($p->firstWhere('entity', 'invoice')['data']['status'])->toBe('paid');
});

it('refuses an invoice whose total does not match, a taken number, or an overpayment', function () {
    $c = VendorCustomer::create(syncCustomer());
    $good = (string) Str::uuid7();
    $bad = fn (array $d) => syncPush($this, [['entity' => 'invoice', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => $d]])->json('results.0');
    expect($bad(syncInvoice($c->id, ['total_minor' => 1]))['message'])->toContain('total')
        ->and($bad(syncInvoice($c->id, ['number' => 'SYN-2026-0001']))['message'])->toContain('SES-');
    syncPush($this, [['entity' => 'invoice', 'id' => $good, 'base_version' => 0, 'data' => syncInvoice($c->id)]]);
    expect($bad(syncInvoice($c->id))['status'])->toBe('rejected');
    $r = syncPush($this, [['entity' => 'payment', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => syncPayment($good, ['amount_minor' => 500001])]])->json('results.0');
    expect($r['status'])->toBe('rejected')->and($r['message'])->toContain('still owed')->and(VendorPayment::count())->toBe(0);
});

it('never edits a posted invoice or payment; voiding is the one change, and is final', function () {
    $c = VendorCustomer::create(syncCustomer());
    $inv = (string) Str::uuid7();
    syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 0, 'data' => syncInvoice($c->id)]]);
    $r = syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 1, 'data' => syncInvoice($c->id, ['total_minor' => 1, 'notes' => 'changed'])]])->json('results.0');
    expect($r['status'])->toBe('unchanged')->and(VendorInvoice::find($inv)->total_minor)->toBe(500000);
    expect(syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 1, 'data' => syncInvoice($c->id, ['status' => 'void'])]])->json('results.0.message'))->toContain('reason');
    expect(syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 1, 'data' => syncInvoice($c->id, ['status' => 'void', 'void_reason' => 'Wrong client'])]])->json('results.0.status'))->toBe('applied');
    expect(VendorInvoice::find($inv)->status)->toBe('void')->and(syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 2, 'data' => syncInvoice($c->id)]])->json('results.0.status'))->toBe('unchanged')
        ->and(VendorInvoice::find($inv)->status)->toBe('void');
    $r = syncPush($this, [['entity' => 'payment', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => syncPayment($inv)]])->json('results.0');
    expect($r['message'])->toContain('voided');
});

it('will not void an invoice with payments, and answers a stale void with a conflict', function () {
    $c = VendorCustomer::create(syncCustomer());
    $inv = (string) Str::uuid7();
    syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 0, 'data' => syncInvoice($c->id)], ['entity' => 'payment', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => syncPayment($inv, ['amount_minor' => 1000])]]);
    $void = syncInvoice($c->id, ['status' => 'void', 'void_reason' => 'Oops']);
    expect(syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 1, 'data' => $void]])->json('results.0.message'))->toContain('payments');
    $i = (string) Str::uuid7();
    syncPush($this, [['entity' => 'invoice', 'id' => $i, 'base_version' => 0, 'data' => syncInvoice($c->id, ['number' => 'SES-2026-0002'])]]);
    VendorInvoice::find($i)->forceFill(['notes' => 'Changed on the server'])->save();
    expect(syncPush($this, [['entity' => 'invoice', 'id' => $i, 'base_version' => 1, 'data' => syncInvoice($c->id, ['number' => 'SES-2026-0002', 'status' => 'void', 'void_reason' => 'Oops'])]])->json('results.0.status'))->toBe('conflict');
});

it('hands updates of the app only to signed-in devices, through short-lived links', function () {
    $dir = storage_path('app/ses-licensing');
    expect(is_dir($dir))->toBeFalse(); // nothing of a real release is ever touched here
    expect(syncCall($this, 'update', [])->assertOk()->json('manifest'))->toBeNull();
    $this->call('POST', '/api/license/sync/update')->assertUnauthorized();
    mkdir($dir, 0777, true);
    try {
        file_put_contents("{$dir}/setup.exe", 'installer');
        file_put_contents("{$dir}/latest.json", json_encode(['version' => '1.2.0', 'notes' => 'New', 'signature' => 'sig', 'file' => '../setup.exe']));
        expect(json_decode(file_get_contents("{$dir}/latest.json"), true)['file'])->toBe('../setup.exe'); // the name is cut down to the file itself
        $link = syncCall($this, 'update', [])->assertOk()->json('manifest');
        $this->get(strtok($link, '?'))->assertForbidden();
        $m = $this->get($link)->assertOk()->assertJsonPath('version', '1.2.0')->assertJsonPath('platforms.windows-x86_64.signature', 'sig');
        $this->get($m->json('platforms.windows-x86_64.url'))->assertOk()->assertDownload('setup.exe');
    } finally {
        File::deleteDirectory($dir);
    }
});

it('publishes releases per product from the app, and a check-in answer names the newest published one (ZionEX Zoe update notice)', function () {
    $release = fn (string $number, bool $published = true, string $product = 'zoe') => ['entity' => 'release', 'id' => (string) Str::uuid7(), 'base_version' => 0,
        'data' => ['product' => $product, 'number' => $number, 'released_on' => '2026-12-20', 'notes' => "Zoe {$number}", 'is_published' => $published]];
    syncPush($this, [$release('1.9.0'), $release('1.10.0'), $release('2.0.0', false), $release('3.0.0', true, 'zionex')])->assertOk()
        ->assertJsonPath('results.0.status', 'applied')->assertJsonPath('results.1.status', 'applied');
    syncPush($this, [$release('1.10.0')])->assertJsonPath('results.0.status', 'rejected'); // the same number twice
    syncPush($this, [$release('1.2')])->assertJsonPath('results.0.status', 'rejected');
    syncPush($this, [$release('1.0.0', true, 'bakery')])->assertJsonPath('results.0.status', 'rejected');
    $pulled = collect(syncCall($this, 'pull', ['cursor' => 0])->assertOk()->json('changes'))->where('entity', 'release');
    expect($pulled)->toHaveCount(4)->and($pulled->first()['data']['released_on'])->toBe('2026-12-20');

    // A Zoe plan carries its product; the app learns Zoe's paid extras from the meta.
    syncPush($this, [['entity' => 'plan', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => ['code' => 'ZOE-STD', 'product' => 'zoe', 'name' => 'Zoe standard',
        'branches' => 10, 'devices' => null, 'users' => 20, 'modules' => null, 'features' => ['giving', 'member_app'], 'months' => 12, 'price_minor' => 100000, 'currency' => 'GHS', 'is_active' => true]]])
        ->assertJsonPath('results.0.status', 'applied');
    expect(VendorPlan::query()->where('code', 'ZOE-STD')->value('product'))->toBe('zoe')
        ->and(syncCall($this, 'pull', ['cursor' => 0])->json('meta.product_features.zoe'))->toHaveKey('member_app');

    // The check-in: newest published by version number (1.10.0 after 1.9.0; 2.0.0 is not published); ZionEX when no product is sent.
    // The endpoint signs with the server's key file: a throwaway one made from the test keys (CI has none).
    $keyFile = tempnam(sys_get_temp_dir(), 'lic');
    file_put_contents($keyFile, json_encode(['kid' => TestCase::$licenseKeys['kid'], 'secret' => base64_encode(TestCase::$licenseKeys['secret'])]));
    config(['license.server.private_key_path' => $keyFile, 'license.server.kid' => TestCase::$licenseKeys['kid']]);
    $issued = syncKey(['product' => 'zoe']);
    $report = ['license_id' => $issued['license_id'], 'installation_id' => 'inst-1', 'fingerprint' => 'fp', 'nonce' => 'n1', 'version' => '1.0.0'];
    $a = $this->postJson('/api/license/checkin', $report + ['product' => 'zoe'])->assertOk()->json();
    expect($a['answer']['latest'])->toBe(['version' => '1.10.0', 'released_on' => '2026-12-20', 'notes' => 'Zoe 1.10.0'])
        ->and($a['kid'])->toBeString();
    // Inside the signature, and still verified as the Suite's client verifies it (the signed answer survives JSON).
    $signed = json_decode(json_encode(CheckinServer::answer($report + ['product' => 'zoe'], null, TestCase::$licenseKeys)), true);
    expect(Signer::verifyWithTrusted($signed['answer'], $signed['sig'], $signed['kid']))->toBeTrue()->and($signed['answer']['latest']['version'])->toBe('1.10.0');
    expect($this->postJson('/api/license/checkin', $report)->json('answer.latest.version'))->toBe('3.0.0');
    unlink($keyFile);
});

it('adds SyncLytics message credit only on a paid invoice of the client, once, and never takes it below nothing', function () {
    $c = VendorCustomer::create(syncCustomer());
    $k = syncKey();
    syncPush($this, [['entity' => 'license', 'id' => $k['license_id'], 'base_version' => 0, 'data' => ['license_key' => $k['key'], 'customer_id' => $c->id]]])
        ->assertJsonPath('results.0.status', 'applied');
    $inv = (string) Str::uuid7();
    syncPush($this, [['entity' => 'invoice', 'id' => $inv, 'base_version' => 0, 'data' => syncInvoice($c->id)]]);
    $credit = fn (array $over = []) => ['entity' => 'credit', 'id' => (string) Str::uuid7(), 'base_version' => 0,
        'data' => $over + ['license_id' => $k['license_id'], 'channel' => 'sms', 'units' => 5000, 'invoice_id' => $inv, 'note' => null, 'recorded_by' => 'Owner']];
    expect(syncPush($this, [$credit()])->json('results.0.message'))->toContain('paid in full');
    syncPush($this, [['entity' => 'payment', 'id' => (string) Str::uuid7(), 'base_version' => 0, 'data' => syncPayment($inv)]]);
    $first = $credit();
    expect(syncPush($this, [$first])->json('results.0.status'))->toBe('applied')
        ->and(syncPush($this, [$first])->json('results.0.status'))->toBe('unchanged') // the same record again
        ->and(syncPush($this, [$credit()])->json('results.0.message'))->toContain('already added')
        ->and(syncPush($this, [$credit(['channel' => 'whatsapp', 'invoice_id' => null, 'units' => 200])])->json('results.0.message'))->toContain('needs a note')
        ->and(syncPush($this, [$credit(['channel' => 'whatsapp', 'invoice_id' => null, 'units' => 200, 'note' => 'Free to start'])])->json('results.0.status'))->toBe('applied')
        ->and(syncPush($this, [$credit(['channel' => 'whatsapp', 'invoice_id' => null, 'units' => -201, 'note' => 'Back'])])->json('results.0.message'))->toContain('200 is left')
        ->and(syncPush($this, [$credit(['units' => 0, 'invoice_id' => null, 'note' => 'x'])])->json('results.0.status'))->toBe('rejected');
    $other = VendorCustomer::create(syncCustomer(['code' => 'OTHER', 'name' => 'Other']));
    $theirs = (string) Str::uuid7();
    syncPush($this, [['entity' => 'invoice', 'id' => $theirs, 'base_version' => 0, 'data' => syncInvoice($other->id, ['number' => 'SES-2026-0002'])]]);
    expect(syncPush($this, [$credit(['invoice_id' => $theirs])])->json('results.0.message'))->toContain('not this client');

    $meta = syncCall($this, 'pull', ['cursor' => 0])->json('meta.message_credit');
    expect($meta['enabled'])->toBeFalse()->and($meta['balances'][$k['license_id']])->toBe(['sms' => 5000, 'whatsapp' => 200])
        ->and(DB::table('audit_events')->where('action', 'vendor.message_credit.added')->count())->toBe(2);
});

it('relays messages for an installation with credit, charges what went, and refuses others and a batch it cannot pay for', function () {
    config(['license.messages' => ['enabled' => true, 'sms_provider' => 'arkesel', 'sms_keys' => ['api_key' => 'syn-key'], 'sms_sender' => 'SyncLytics',
        'whatsapp' => ['phone_number_id' => '555', 'access_token' => 'syn-wa'], 'whatsapp_template' => 'client_message', 'whatsapp_language' => 'en']]);
    $c = VendorCustomer::create(syncCustomer());
    $k = syncKey();
    syncPush($this, [['entity' => 'license', 'id' => $k['license_id'], 'base_version' => 0, 'data' => ['license_key' => $k['key'], 'customer_id' => $c->id]]]);
    // No credit yet: the check-in carries nothing, and the relay refuses.
    expect(syncCheckin($k['license_id']))->not->toHaveKey('messages');
    syncPush($this, [['entity' => 'credit', 'id' => (string) Str::uuid7(), 'base_version' => 0,
        'data' => ['license_id' => $k['license_id'], 'channel' => 'sms', 'units' => 3, 'invoice_id' => null, 'note' => 'Trial', 'recorded_by' => 'Owner']]]);
    VendorLicense::whereKey($k['license_id'])->first()->forceFill(['message_sender' => 'AcmeStores'])->save();
    $grant = syncCheckin($k['license_id'])['messages'];
    expect($grant)->toMatchArray(['sms' => 3, 'whatsapp' => 0, 'sender' => 'AcmeStores'])->and($grant['token'])->toHaveLength(48)
        ->and(syncCheckin($k['license_id'])['messages']['token'])->toBe($grant['token']); // the same token each day

    $relay = ['license_id' => $k['license_id'], 'installation_id' => 'inst-1', 'token' => $grant['token']];
    $this->postJson('/api/license/messages/balance', ['token' => 'wrong'] + $relay)->assertStatus(422);
    $this->postJson('/api/license/messages/balance', ['installation_id' => 'inst-2'] + $relay)->assertStatus(422);
    $this->postJson('/api/license/messages/balance', $relay)->assertOk()->assertJson(['sms' => 3, 'whatsapp' => 0]);

    Http::fake(['sms.arkesel.com/*' => fn ($r) => $r['recipients'] === ['233249999999'] ? Http::response(['status' => 'error', 'message' => 'Invalid number'], 200)
        : Http::response(['status' => 'success', 'data' => [['id' => 'ark-'.$r['recipients'][0]]]])]);
    $long = str_repeat('a', 161); // two parts
    expect($this->postJson('/api/license/messages/send', $relay + ['channel' => 'sms', 'messages' => [['to' => '233241111111', 'text' => $long], ['to' => '233242222222', 'text' => $long]]])
        ->assertStatus(422)->json('message'))->toContain('4 needed, 3 left');
    Http::assertNothingSent();
    $r = $this->postJson('/api/license/messages/send', $relay + ['channel' => 'sms', 'sender' => 'acmestores',
        'messages' => [['to' => '233241111111', 'text' => $long], ['to' => '233249999999', 'text' => 'Hi']]])->assertOk()->json();
    expect($r['results'][0])->toMatchArray(['ok' => true, 'ref' => 'ark-233241111111'])->and($r['results'][1]['ok'])->toBeFalse()->and($r['sms'])->toBe(1);
    Http::assertSent(fn ($req) => $req->hasHeader('api-key', 'syn-key') && $req['sender'] === 'AcmeStores');
    $this->postJson('/api/license/messages/send', $relay + ['channel' => 'whatsapp', 'messages' => [['to' => '233241111111', 'text' => 'Hi']]])
        ->assertStatus(422)->assertJsonPath('message', 'Not enough SyncLytics WhatsApp credit: 1 needed, 0 left.');

    // A revoked licence, or a server that does not sell credit, relays nothing.
    config(['license.messages.enabled' => false]);
    $this->postJson('/api/license/messages/balance', $relay)->assertNotFound();
    expect(syncCheckin($k['license_id']))->not->toHaveKey('messages');
    config(['license.messages.enabled' => true]);
    VendorLicense::whereKey($k['license_id'])->update(['revoked_at' => now()]);
    $this->postJson('/api/license/messages/balance', $relay)->assertStatus(422);
});

it('counts SMS parts the way phones split them', function () {
    expect(MessageCredit::parts(str_repeat('a', 160)))->toBe(1)->and(MessageCredit::parts(str_repeat('a', 161)))->toBe(2)
        ->and(MessageCredit::parts(str_repeat('a', 159).'€'))->toBe(2) // the euro sign takes two places
        ->and(MessageCredit::parts('Akwaaba ɛ'))->toBe(1)->and(MessageCredit::parts(str_repeat('ɛ', 71)))->toBe(2);
});
