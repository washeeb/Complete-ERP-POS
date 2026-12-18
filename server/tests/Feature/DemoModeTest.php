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

it('calls no outside system but the ones named, and says so on every screen', function () {
    expect(Tenant::isPractice($this->tenant->id))->toBeFalse();
    config(['demo.enabled' => true]);
    DemoMode::boot();
    expect(fn () => Http::get('https://api.paystack.co/charge'))->toThrow(ConnectionException::class)
        ->and(DemoMode::mayCall('api.anthropic.com'))->toBeTrue()->and(DemoMode::mayCall('api.anthropic.com.example.com'))->toBeFalse()
        ->and(config('mail.default'))->toBe('array')
        ->and(Tenant::isPractice($this->tenant->id))->toBeTrue(); // GRA, webhooks, online stores and messages ask this
    $this->actingAs(withMfa($this->owner), 'web');
    expect(collect($this->getJson('/office-api/frame')->assertOk()->json('banners'))->firstWhere('kind', 'demo')['text'])->toBe(DemoMode::NOTICE);
});

it('hands out its sign-ins on the presenter\'s own computer only, unless told otherwise', function () {
    DemoMode::rememberSignIns([['who' => 'Ama (owner)', 'username' => 'owner', 'pin' => null, 'where' => 'Back office']]);
    expect(DemoMode::signIns('localhost'))->toBeNull(); // not a demo
    config(['demo.enabled' => true, 'demo.show_sign_ins' => null]);
    expect(DemoMode::signIns('localhost')['people'][0]['username'])->toBe('owner')->and(DemoMode::signIns('demo.example.com'))->toBeNull();
    config(['demo.show_sign_ins' => true]);
    expect(DemoMode::signIns('demo.example.com'))->not->toBeNull();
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
