<?php

use App\Domain\Demo\DemoBuilder;
use App\Domain\Demo\DemoMode;
use App\Domain\Demo\DemoPairings;
use App\Domain\Demo\DemoSwap;
use App\Domain\Devices\DeviceService;
use App\Domain\Payments\MomoCollections;
use App\Domain\Support\DomainException;
use App\Models\Device;
use App\Models\Tenant;
use App\Models\Till;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

// The sales demo as it is used (part 6): nothing leaves it, and building it again does not show.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    $this->till = Till::where('branch_id', $this->hq->id)->first();
    $this->pair = function (string $name): array {
        [$device, $code] = app(DeviceService::class)->register(actorFor($this->owner), ['branch_id' => $this->hq->id, 'till_id' => $this->till->id, 'name' => $name, 'kind' => 'pos']);

        return [$device->fresh(), $this->postJson('/api/v1/devices/enroll', ['code' => $code, 'public_key' => str_repeat('k', 64)])->assertCreated()->json('token')];
    };
});

it('calls no outside system but the ones named, and looks like the real product', function () {
    expect(Tenant::isPractice($this->tenant->id))->toBeFalse();
    config(['demo.enabled' => true]);
    DemoMode::boot();
    expect(fn () => Http::get('https://api.paystack.co/charge'))->toThrow(ConnectionException::class)
        ->and(DemoMode::mayCall('api.anthropic.com'))->toBeTrue()->and(DemoMode::mayCall('api.anthropic.com.example.com'))->toBeFalse()
        ->and(config('mail.default'))->toBe('array')
        ->and(Tenant::isPractice($this->tenant->id))->toBeTrue(); // GRA, webhooks, online stores and messages ask this
    $this->actingAs(withMfa($this->owner), 'web');
    expect(collect($this->getJson('/office-api/frame')->assertOk()->json('banners'))->pluck('kind')->intersect(['demo', 'practice']))->toBeEmpty(); // no bar on the screens (owner 2026-12-25)
});

it('hands out its sign-ins on the presenter\'s own computer only, unless told otherwise', function () {
    DemoMode::rememberSignIns([['who' => 'Ama (owner)', 'username' => 'owner', 'pin' => null, 'where' => 'Back office']]);
    expect(DemoMode::signIns('localhost'))->toBeNull(); // not a demo
    config(['demo.enabled' => true, 'demo.show_sign_ins' => null]);
    expect(DemoMode::signIns('localhost')['people'][0]['username'])->toBe('owner')->and(DemoMode::signIns('demo.example.com'))->toBeNull();
    config(['demo.show_sign_ins' => true]);
    expect(DemoMode::signIns('demo.example.com'))->not->toBeNull();
});

it('opens a branch\'s till in one click on the presenter\'s computer: a spare till and its one-time code', function () {
    DemoMode::rememberSignIns([['who' => 'Ama (owner)', 'username' => $this->owner->username, 'pin' => null, 'where' => 'Back office']]);
    $this->postJson('/office-auth/demo-till', ['branch' => $this->hq->code])->assertNotFound(); // not a demo: no such button
    config(['demo.enabled' => true, 'demo.show_sign_ins' => null, 'demo.people.owner.username' => $this->owner->username]);
    expect(collect($this->getJson('/office-auth/state')->json('demo.tills'))->pluck('code'))->toContain($this->hq->code);

    $open = $this->postJson('/office-auth/demo-till', ['branch' => $this->hq->code])->assertOk()->json('open');
    expect($open)->toMatch('~^/pos/#pair=[A-Z0-9]{4}-[A-Z0-9]{4}-[A-Z0-9]{4}$~');
    $again = $this->postJson('/office-auth/demo-till', ['branch' => $this->hq->code])->assertOk()->json('open'); // the same spare till, a new code
    expect(Device::where('name', 'Presenter till')->count())->toBe(1);
    $this->postJson('/api/v1/devices/enroll', ['code' => substr($open, 11), 'public_key' => str_repeat('k', 64)])->assertUnauthorized(); // the old code no longer works
    $this->postJson('/api/v1/devices/enroll', ['code' => substr($again, 11), 'public_key' => str_repeat('k', 64)])->assertCreated();
    expect(Device::where('name', 'Presenter till')->sole()->status)->toBe('active');
    $this->postJson('/office-auth/demo-till', ['branch' => $this->hq->code])->assertOk(); // paired: the next click makes another spare
    expect(Device::where('name', 'Presenter till')->count())->toBe(2)
        ->and($this->postJson('/office-auth/demo-till', ['branch' => 'NOPE'])->assertStatus(422)->json('message'))->toBe('That branch has no till in the demo.');
    // A server others can reach does not hand them out.
    $this->withServerVariables(['HTTP_HOST' => 'demo.example.com'])->postJson('http://demo.example.com/office-auth/demo-till', ['branch' => $this->hq->code])->assertNotFound();
});

it('plays a mobile money request out: approved after a moment, refused by a number ending in 00', function () {
    config(['demo.enabled' => true]);
    $momo = app(MomoCollections::class);
    $momo->saveGateway(actorFor($this->owner), ['provider' => 'paystack', 'is_active' => true, 'credentials' => ['secret_key' => 'sk_test_demo']]);
    [$device] = ($this->pair)('T1');
    $ask = fn (string $phone) => $momo->request($device, $this->owner, ['id' => (string) Str::uuid7(), 'network' => 'mtn', 'phone' => $phone, 'amount_minor' => 5000]);
    Http::preventStrayRequests();
    [$yes, $no] = [$ask('0241234567'), $ask('0241234500')];
    expect($yes->status)->toBe('pending');
    $this->travel(8)->seconds();
    expect($momo->status($device, $yes->id)->status)->toBe('success')->and($momo->status($device, $no->id)->status)->toBe('failed');
});

it('keeps the presenter\'s paired till when the demo is built again', function () {
    ($this->pair)('Own till');
    $this->travel(1)->minutes();
    DemoPairings::built();
    $this->travel(1)->minutes();
    [$device, $token] = ($this->pair)('Presenter');
    ($this->pair)('Never called in'); // like the build's own tills: their keys are thrown away, so they are not carried
    DB::table('devices')->where('id', $device->id)->update(['last_seen_at' => now()]); // the presenter's till has called in
    $paired = DemoPairings::read();
    expect($paired)->toHaveCount(1)->and($paired[0]['device']['name'])->toBe('Presenter');

    DB::table('personal_access_tokens')->where('tokenable_id', $device->id)->delete();
    DB::table('devices')->where('id', $device->id)->delete();
    expect(DemoPairings::restore($paired))->toBe(1)->and(Device::withoutGlobalScopes()->find($device->id)->till_id)->toBe($this->till->id);
    app('auth')->forgetGuards();
    $this->withToken($token)->postJson('/api/v1/pos/login', ['username' => 'nobody', 'pin' => '0000'])->assertJsonMissing(['message' => 'Unauthenticated.']);
    [, $next] = ($this->pair)('Another'); // the next key gets a number of its own
    expect((int) $next)->toBeGreaterThan((int) $token);
});

it('puts the finished demo in the place of the old one', function () {
    foreach (['t_live' => 'old', 't_next' => 'new'] as $schema => $value) {
        DB::statement("CREATE SCHEMA {$schema}");
        DB::statement("CREATE TABLE {$schema}.demo AS SELECT '{$value}'::text AS v");
    }
    app(DemoSwap::class)->swap('t_live', 't_next');
    expect(DB::selectOne('SELECT v FROM t_live.demo')->v)->toBe('new')
        ->and(DB::table('pg_namespace')->whereIn('nspname', ['t_next', 'demo_old'])->exists())->toBeFalse();
});

it('is not built on a server others can reach with the password everyone can read', function () {
    config(['demo.enabled' => true, 'demo.own_password' => false, 'app.url' => 'https://demo.example.com']);
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'password of its own');
    config(['demo.own_password' => true]);
    expect(fn () => DemoBuilder::assertDemoDatabase())->toThrow(DomainException::class, 'not the demo'); // and never over a real company
});
