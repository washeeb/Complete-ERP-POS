<?php

use App\Domain\Clock\ClockService;
use App\Domain\Clock\Suprema;
use App\Domain\Hr\HrService;
use App\Domain\Support\DomainException;
use App\Models\ClockDevice;
use App\Models\Employee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Clock-in devices, HR part 4: Suprema (through the site's BioStar 2 server) and Anviz (through CrossChex Cloud), both
// asked by this server, simulated as their makers describe them. Off until each is proven on a real one.
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 18:00', 'UTC'));
    [$this->tenant, $this->owner] = installCompany();
    $this->hq = setUpBranches($this->owner)['HQ'];
    activateTestLicense(['features' => ['finance', 'hr', 'clock_devices']]);
    config(['clock.brands' => ['suprema', 'anviz']]);
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->clock = app(ClockService::class);
    $this->ama = tap(app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, ['name' => 'Ama Cleaner', 'branch_id' => $this->hq->id,
        'hire_date' => '2027-01-01', 'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 230000]), fn ($e) => $e->forceFill(['clock_no' => '7'])->save());
});

it('asks the BioStar 2 server for its event log: signs in, keeps the session, counts recognised people with their T&A key', function () {
    expect(fn () => $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'BioStar', 'brand' => 'suprema', 'branch_id' => $this->hq->id, 'host' => '192.168.1.20']))
        ->toThrow(DomainException::class, 'Enter a BioStar 2 user and password');
    $d = $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'BioStar', 'brand' => 'suprema', 'branch_id' => $this->hq->id, 'connection' => 'push',
        'host' => '192.168.1.20', 'username' => 'zionex', 'password' => 'bs-pass-1']);
    expect($d->connection)->toBe('fetch'); // only ever asked

    $sent = [];
    $refuse = false;
    Http::fake(['192.168.1.20/api/login' => function () use (&$refuse) {
        return $refuse ? Http::response(['Response' => ['code' => '101', 'message' => 'Failed to login']], 401)
            : Http::response(['Response' => ['code' => '0', 'message' => 'Success']], 200, ['bs-session-id' => 'sess-123']);
    },
        '192.168.1.20/api/events/search' => function ($request) use (&$sent) {
            $sent[] = ['session' => $request->header('bs-session-id')[0] ?? null, 'query' => $request->data()['Query']];

            return Http::response(['EventCollection' => ['rows' => [
                ['id' => '1', 'datetime' => '2027-03-10T07:58:00.00Z', 'event_type_id' => ['code' => '4867'], 'user_id' => ['user_id' => '7', 'name' => 'Ama', 'photo_exists' => 'false'], 'tna_key' => '1',
                    'device_id' => ['id' => '939271697', 'name' => 'BioStation A2']],
                ['id' => '2', 'datetime' => '2027-03-10T07:59:00.00Z', 'event_type_id' => ['code' => '20736'], 'user_id' => ['photo_exists' => 'false']], // a door: no person
                ['id' => '3', 'datetime' => '2027-03-10T08:00:00.00Z', 'event_type_id' => ['code' => '5888'], 'user_id' => ['user_id' => '7']], // not recognised
                ['id' => '4', 'datetime' => '2027-03-10T16:31:00.00Z', 'event_type_id' => ['code' => '4097'], 'user_id' => ['user_id' => '7'], 'tna_key' => '2'],
            ]], 'Response' => ['code' => '0']]);
        }]);

    $this->actingAs($this->hrm, 'web')->postJson("/office-api/clock-devices/{$d->id}/action", ['action' => 'test'])->assertOk()->assertJsonPath('message', 'The device answered: BioStar 2.');
    $this->postJson("/office-api/clock-devices/{$d->id}/action", ['action' => 'fetch'])->assertOk()->assertJsonPath('message', '2 new or repeated scans read.');
    expect($sent[0]['session'])->toBe('sess-123')
        ->and($sent[0]['query']['conditions'][0])->toMatchArray(['column' => 'datetime', 'operator' => 3])
        ->and($sent[0]['query']['conditions'][0]['values'][1])->toBe('2027-03-10T18:00:00.000Z')
        ->and(DB::table('attendance_events')->where('employee_id', $this->ama->id)->orderBy('occurred_at')->pluck('kind')->all())->toBe(['in', 'out'])
        ->and(DB::table('clock_scans')->where('device_id', $d->id)->pluck('code')->sort()->values()->all())->toBe(['4097', '4867']);
    Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://192.168.1.20/api/'));
    expect(json_encode($this->getJson('/office-api/clock-devices')->json()))->not->toContain('bs-pass-1');

    // A refused password is shown on the device, not thrown at the user.
    $refuse = true; // the password was changed in BioStar 2
    $this->postJson("/office-api/clock-devices/{$d->id}/action", ['action' => 'fetch'])->assertStatus(422)->assertJsonPath('detail', 'The BioStar 2 server refused the user name or password.');
});

it('trusts a self-signed certificate only for a BioStar 2 server inside the building', function () {
    expect(Suprema::inBuilding('192.168.1.20'))->toBeTrue()->and(Suprema::inBuilding('10.0.0.5:8443'))->toBeTrue()->and(Suprema::inBuilding('biostar'))->toBeTrue()
        ->and(Suprema::inBuilding('biostar.example.com'))->toBeFalse()->and(Suprema::inBuilding('41.66.1.10'))->toBeFalse();
});

it('asks CrossChex Cloud for attendance records with the API key and secret, page by page', function () {
    $d = $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'Anviz cloud', 'brand' => 'anviz', 'branch_id' => $this->hq->id, 'username' => 'key-1', 'password' => 'secret-1', 'kind_from' => 'order']);
    expect($d->connection)->toBe('fetch')->and($d->host)->toBeNull();
    $calls = [];
    Http::fake(['api.ap.crosschexcloud.com/*' => function ($request) use (&$calls) {
        $b = $request->data();
        $calls[] = $b;
        if ($b['header']['nameSpace'] === 'authorize.token') {
            return Http::response(['code' => 200, 'data' => ['payload' => ['token' => 'jwt-1', 'expires' => '2027-03-11T18:00:00+00:00']], 'error' => []]);
        }
        $page = (int) $b['payload']['page'];
        $list = $page === 1
            ? [['checktype' => 0, 'checktime' => '2027-03-10T07:55:00+00:00', 'employee' => ['workno' => '7', 'first_name' => 'Ama', 'last_name' => 'Cleaner'], 'device' => ['serial_number' => '1750120622290025', 'name' => 'FaceDeep3']]]
            : [['checktype' => 1, 'checktime' => '2027-03-10T16:40:00+00:00', 'employee' => ['workno' => '7'], 'device' => ['serial_number' => '1750120622290025']]];

        return Http::response(['code' => 200, 'data' => ['payload' => ['count' => 2, 'page' => $page, 'perPage' => 1, 'pageCount' => 2, 'list' => $list]], 'error' => []]);
    }]);

    $this->actingAs($this->hrm, 'web')->postJson("/office-api/clock-devices/{$d->id}/action", ['action' => 'fetch'])->assertOk();
    expect($calls)->toHaveCount(3)
        ->and($calls[0]['payload'])->toBe(['api_key' => 'key-1', 'api_secret' => 'secret-1'])
        ->and($calls[1]['authorize'])->toBe(['type' => 'token', 'token' => 'jwt-1'])
        ->and($calls[1]['header'])->toMatchArray(['nameSpace' => 'attendance.record', 'nameAction' => 'getrecord'])
        ->and($calls[1]['payload'])->toMatchArray(['end_time' => '2027-03-10T18:00:00+00:00', 'page' => 1, 'order' => 'asc'])
        ->and($calls[2]['payload']['page'])->toBe(2)
        ->and(DB::table('attendance_events')->where('employee_id', $this->ama->id)->orderBy('occurred_at')->pluck('kind')->all())->toBe(['in', 'out']);
});

it('keeps Suprema and Anviz off until switched on', function () {
    config(['clock.brands' => []]);
    expect(fn () => $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'X', 'brand' => 'anviz', 'branch_id' => $this->hq->id, 'username' => 'k', 'password' => 's']))
        ->toThrow(DomainException::class, 'not switched on');
});
