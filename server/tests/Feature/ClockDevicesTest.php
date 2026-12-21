<?php

use App\Domain\Clock\ClockService;
use App\Domain\Hr\HrService;
use App\Domain\Hr\Timesheet;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\ClockDevice;
use App\Models\ClockScan;
use App\Models\Employee;
use App\Security\ScopeType;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

// Clock-in devices (HR part 3, paid add-on): Hikvision and ZKTeco devices simulated as their makers describe them, and a
// file of scans from any brand. Staff without a sign-in clock in too; only the number and the time are kept.
beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-10 18:00', 'UTC'));
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = $this->branches['HQ'];
    activateTestLicense(['features' => ['finance', 'hr', 'clock_devices']]);
    config(['clock.brands' => ['hikvision', 'zkteco']]);
    $this->hrm = withMfa(staff($this->owner, 'abena', 4, 'hr_manager'));
    $this->bm = withMfa(staff($this->owner, 'kofi', 4, 'branch_manager', ScopeType::Branch, $this->hq->id));
    $this->clock = app(ClockService::class);
    $mk = fn (string $name, ?string $no) => tap(app(HrService::class)->saveEmployee(actorFor($this->hrm), new Employee, ['name' => $name, 'branch_id' => $this->hq->id,
        'hire_date' => '2027-01-01', 'employment_type' => 'permanent', 'pay_method' => 'cash', 'basic_salary_minor' => 230000]),
        fn ($e) => $no ? $e->forceFill(['clock_no' => $no])->save() : null);
    $this->ama = $mk('Ama Cleaner', '7');     // no sign-in: only the device
    $this->yaw = $mk('Yaw Guard', null);
    $this->hik = $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'Front door', 'brand' => 'hikvision', 'branch_id' => $this->hq->id, 'connection' => 'push']);
    $this->zk = $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'Store', 'brand' => 'zkteco', 'branch_id' => $this->hq->id, 'serial_no' => 'cqz7231560012']);
});

function hikEvent(string $no, string $time, array $more = []): array
{
    return ['ipAddress' => '192.168.1.64', 'macAddress' => 'aa:bb:cc:dd:ee:ff', 'dateTime' => $time, 'activePostCount' => 1, 'eventType' => 'AccessControllerEvent',
        'eventState' => 'active', 'eventDescription' => 'Access Controller Event',
        'AccessControllerEvent' => $more + ['deviceName' => 'Access Controller', 'majorEventType' => 5, 'subEventType' => 75, 'name' => 'Ama', 'cardReaderNo' => 1,
            'employeeNoString' => $no, 'serialNo' => 101, 'userType' => 'normal', 'currentVerifyMode' => 'face', 'attendanceStatus' => 'undefined', 'mask' => 'no']];
}

it('is a paid add-on, and each brand stays off until switched on', function () {
    activateTestLicense(['features' => ['finance', 'hr']]);
    expect(fn () => $this->clock->link(actorFor($this->hrm), $this->yaw, '9'))->toThrow(DomainException::class, 'paid add-on');
    $this->actingAs($this->hrm, 'web')->getJson('/office-api/clock-devices')->assertForbidden();
    $this->post(route('clock.hikvision', ['token' => $this->hik->token]), hikEvent('7', '2027-03-10T08:00:00+00:00'))->assertNotFound();

    activateTestLicense(['features' => ['finance', 'hr', 'clock_devices']]);
    config(['clock.brands' => []]);
    $this->get('/iclock/cdata?SN=CQZ7231560012&options=all')->assertNotFound();
    expect(fn () => $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'X', 'brand' => 'zkteco', 'branch_id' => $this->hq->id, 'serial_no' => 'A1']))
        ->toThrow(DomainException::class, 'not switched on');
    expect(ClockService::brands())->toBe([]);
    // A branch manager sees the devices of their branch but sets nothing up.
    config(['clock.brands' => ['hikvision', 'zkteco']]);
    $page = $this->actingAs($this->bm, 'web')->getJson('/office-api/clock-devices')->assertOk()->json();
    expect(collect($page['devices'])->pluck('name')->all())->toBe(['Front door', 'Store'])->and($page['can_manage'])->toBeFalse()->and($page['devices'][0]['setup'])->toBeNull();
    $this->postJson('/office-api/clock-devices', ['name' => 'X', 'brand' => 'hikvision', 'branch_id' => $this->hq->id, 'connection' => 'push', 'kind_from' => 'device'])->assertForbidden();
    expect(fn () => $this->clock->link(actorFor($this->bm), $this->yaw, '9'))->toThrow(AccessDenied::class);
});

it('takes a Hikvision event pushed as JSON or as a form part, and counts in then out for someone without a sign-in', function () {
    $url = route('clock.hikvision', ['token' => $this->hik->token]);
    $this->postJson($url, hikEvent('7', '2027-03-10T07:58:12+00:00'))->assertOk()->assertSee('OK');
    // Multipart, as many terminals send it: the event in one part, a picture in another (not kept).
    $this->post($url, ['AccessControllerEvent' => json_encode(hikEvent('7', '2027-03-10T17:03:40+00:00')),
        'Picture' => UploadedFile::fake()->image('face.jpg')], ['Content-Type' => 'multipart/form-data'])->assertOk();
    $this->postJson($url, hikEvent('7', '2027-03-10T17:04:10+00:00'))->assertOk(); // checked it took: a repeat
    $this->postJson($url, hikEvent('7', '2027-03-10T17:03:40+00:00'))->assertOk(); // sent again: kept once
    $this->postJson($url, ['ipAddress' => '192.168.1.64', 'dateTime' => '2027-03-10T17:05:00+00:00', 'eventType' => 'heartBeat'])->assertOk();
    $this->postJson($url, hikEvent('', '2027-03-10T17:06:00+00:00', ['subEventType' => 76]))->assertOk(); // face not recognised: no number, nothing to count

    expect(ClockScan::orderBy('occurred_at')->pluck('status')->all())->toBe(['counted', 'counted', 'repeat'])
        ->and(DB::table('attendance_events')->where('employee_id', $this->ama->id)->orderBy('occurred_at')->pluck('kind')->all())->toBe(['in', 'out'])
        ->and(DB::table('attendance_events')->where('employee_id', $this->ama->id)->whereNotNull('user_id')->count())->toBe(0)
        ->and($this->hik->fresh()->state())->toBe('ok');
    $sheet = (new Timesheet(collect([$this->ama->fresh()]), '2027-03-10', '2027-03-10', 'UTC'))->of($this->ama->id);
    expect($sheet['total_centi'])->toBe(909); // 07:58:12 to 17:03:40
    // A wrong address or one from somewhere else is refused.
    $this->postJson(route('clock.hikvision', ['token' => str_repeat('a', 40)]), hikEvent('7', '2027-03-10T18:00:00+00:00'))->assertNotFound();
    $this->hik->forceFill(['allowed_ip' => '41.66.1.1'])->save();
    $this->postJson($url, hikEvent('7', '2027-03-10T17:30:00+00:00'))->assertNotFound();
});

it('speaks ZKTeco push: the handshake, attendance lines answered OK: n, other tables taken and dropped, commands none', function () {
    $hello = $this->get('/iclock/cdata?SN=CQZ7231560012&options=all&pushver=2.4.1&language=69')->assertOk();
    expect($hello->getContent())->toContain("GET OPTION FROM: CQZ7231560012\n")->toContain('ATTLOGStamp=None')->toContain('TransFlag=TransData AttLog')
        ->toContain('TimeZone=0')->not->toContain('FingerTmp');
    $this->get('/iclock/cdata?SN=NOBODY123&options=all')->assertNotFound(); // not added here: it keeps its scans for later

    $lines = "7\t2027-03-10 08:01:00\t0\t15\t0\t0\n7\t2027-03-10 16:59:30\t1\t15\t0\t0\n99\t2027-03-10 09:00:00\t255\t1\t0\t0\nbad line\n";
    $this->call('POST', '/iclock/cdata?SN=CQZ7231560012&table=ATTLOG&Stamp=9999', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $lines)->assertOk()->assertSeeText('OK: 4');
    $this->call('POST', '/iclock/cdata?SN=CQZ7231560012&table=OPERLOG&Stamp=1', [], [], [], ['CONTENT_TYPE' => 'text/plain'], "OPLOG 4\t0\t2027-03-10 08:00:00\t0\t0\t0\t0\n")
        ->assertOk()->assertSeeText('OK: 1');
    $this->get('/iclock/getrequest?SN=CQZ7231560012')->assertOk()->assertSeeText('OK');

    expect(DB::table('attendance_events')->where('employee_id', $this->ama->id)->orderBy('occurred_at')->pluck('kind')->all())->toBe(['in', 'out'])
        ->and(ClockScan::where('clock_no', '99')->value('status'))->toBe('unknown')
        ->and($this->zk->fresh()->info['attlog_stamp'])->toBe('9999')
        ->and($this->get('/iclock/cdata?SN=CQZ7231560012&options=all')->getContent())->toContain('ATTLOGStamp=9999');
    // Sent again after a lost answer: kept once.
    $this->call('POST', '/iclock/cdata?SN=CQZ7231560012&table=ATTLOG&Stamp=9999', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $lines)->assertSeeText('OK: 4');
    expect(ClockScan::count())->toBe(3);

    // Giving the waiting number to Yaw counts his scan.
    $page = $this->actingAs($this->hrm, 'web')->getJson('/office-api/clock-devices')->assertOk()->json();
    expect($page['waiting'])->toHaveCount(1)->and($page['waiting'][0])->toMatchArray(['number' => '99', 'scans' => 1]);
    $this->postJson('/office-api/clock-devices/link', ['employee' => $this->yaw->id, 'number' => '99'])->assertOk()->assertJsonPath('message', 'Linked; 1 waiting scan now counts.');
    expect(DB::table('attendance_events')->where('employee_id', $this->yaw->id)->pluck('kind')->all())->toBe(['in'])
        ->and($this->yaw->fresh()->clock_no)->toBe('99');
    $this->postJson('/office-api/clock-devices/link', ['employee' => $this->ama->id, 'number' => '99'])->assertStatus(422);
});

it('asks a Hikvision device in the building for its events, page by page, with its own user and password', function () {
    $d = $this->clock->save(actorFor($this->hrm), new ClockDevice, ['name' => 'Gate', 'brand' => 'hikvision', 'branch_id' => $this->hq->id, 'connection' => 'fetch',
        'host' => '192.168.1.70', 'username' => 'operator', 'password' => 'device-pass-1']);
    $pages = [
        ['AcsEvent' => ['searchID' => 'x', 'responseStatusStrg' => 'MORE', 'numOfMatches' => 2, 'totalMatches' => 3, 'InfoList' => [
            ['major' => 5, 'minor' => 75, 'time' => '2027-03-10T08:05:00+00:00', 'employeeNoString' => '7', 'name' => 'Ama', 'serialNo' => 1, 'currentVerifyMode' => 'face', 'attendanceStatus' => 'checkIn'],
            ['major' => 5, 'minor' => 21, 'time' => '2027-03-10T08:05:01+00:00', 'serialNo' => 2], // the door opened: no person
        ]]],
        ['AcsEvent' => ['searchID' => 'x', 'responseStatusStrg' => 'OK', 'numOfMatches' => 1, 'totalMatches' => 3, 'InfoList' => [
            ['major' => 5, 'minor' => 38, 'time' => '2027-03-10T12:30:00+00:00', 'employeeNoString' => '7', 'serialNo' => 3, 'currentVerifyMode' => 'fingerPrint', 'attendanceStatus' => 'breakOut'],
        ]]],
    ];
    $sent = [];
    Http::fake(['192.168.1.70/ISAPI/AccessControl/AcsEvent*' => function ($request) use (&$pages, &$sent) {
        $sent[] = $request->data()['AcsEventCond'];

        return $pages ? Http::response(array_shift($pages)) : Http::response('', 401); // after these two: the password was changed on the device
    }, '192.168.1.70/ISAPI/System/deviceInfo' => Http::response('<DeviceInfo><deviceName>Gate</deviceName><model>DS-K1T343MFX</model><serialNumber>DS-K1T343MFX20230101</serialNumber><firmwareVersion>V3.2.30</firmwareVersion></DeviceInfo>')]);

    $this->actingAs($this->hrm, 'web')->postJson("/office-api/clock-devices/{$d->id}/action", ['action' => 'test'])->assertOk()->assertJsonPath('message', 'The device answered: DS-K1T343MFX, V3.2.30.');
    $this->postJson("/office-api/clock-devices/{$d->id}/action", ['action' => 'fetch'])->assertOk();
    expect($sent)->toHaveCount(2)->and($sent[0])->toMatchArray(['major' => 5, 'minor' => 0, 'searchResultPosition' => 0, 'maxResults' => 30])
        ->and($sent[1]['searchResultPosition'])->toBe(30)->and($sent[0]['endTime'])->toBe('2027-03-10T18:00:00+00:00')
        ->and(DB::table('attendance_events')->where('employee_id', $this->ama->id)->orderBy('occurred_at')->pluck('kind')->all())->toBe(['in', 'out'])
        ->and($d->fresh()->fetched_until->toIso8601String())->toBe('2027-03-10T18:00:00+00:00');
    Http::assertSent(fn ($r) => str_contains($r->url(), 'http://192.168.1.70/ISAPI/'));
    // The password is kept encrypted, never shown.
    expect(DB::table('clock_devices')->where('id', $d->id)->value('secret'))->not->toContain('device-pass-1')
        ->and(json_encode($this->getJson('/office-api/clock-devices')->json()))->not->toContain('device-pass-1');

    $this->postJson("/office-api/clock-devices/{$d->id}/action", ['action' => 'fetch'])->assertStatus(422);
    expect($d->fresh()->state())->toBe('error');
});

it('brings in a file of scans from any brand, with dates and times in their own columns', function () {
    $csv = "AC-No.,Name,Date,Time,State\n7,Ama,10/03/2027,08:10,C/In\n7,Ama,10/03/2027,17:00,C/Out\n12,Kojo,10/03/2027,09:00,C/In\n,,,,\n7,Ama,someday,09:00,C/In\n";
    $file = fn () => UploadedFile::fake()->createWithContent('attlog.csv', $csv);
    $look = $this->actingAs($this->hrm, 'web')->post('/office-api/clock-devices/import', ['file' => $file(), 'branch_id' => $this->hq->id, 'preview' => 1], ['Accept' => 'application/json'])
        ->assertOk()->json();
    expect($look)->toMatchArray(['good' => 3, 'bad_count' => 1, 'unknown' => 1])->and($look['columns'])->toMatchArray(['number' => 'ac_no', 'date' => 'date', 'time' => 'time', 'state' => 'state'])
        ->and($look['sample'][0])->toMatchArray(['number' => '7', 'person' => 'Ama Cleaner', 'when' => '10 Mar 2027 08:10:00', 'state' => 'in']);
    expect(ClockScan::count())->toBe(0);

    $this->post('/office-api/clock-devices/import', ['file' => $file(), 'branch_id' => $this->hq->id], ['Accept' => 'application/json'])->assertOk()
        ->assertJsonPath('tally', ['counted' => 2, 'unknown' => 1, 'repeat' => 0, 'ahead' => 0, 'duplicate' => 0]);
    $this->post('/office-api/clock-devices/import', ['file' => $file(), 'branch_id' => $this->hq->id], ['Accept' => 'application/json'])->assertJsonPath('tally.duplicate', 3);
    expect(DB::table('attendance_events')->where('employee_id', $this->ama->id)->orderBy('occurred_at')->pluck('kind')->all())->toBe(['in', 'out']);

    // A file without the usual names: the columns are chosen by hand.
    $odd = UploadedFile::fake()->createWithContent('odd.csv', "Who,Stamp\n7,2027-03-09 08:00:00\n");
    $this->post('/office-api/clock-devices/import', ['file' => $odd, 'branch_id' => $this->hq->id, 'preview' => 1], ['Accept' => 'application/json'])->assertStatus(422)
        ->assertJsonPath('headings', ['who', 'stamp']);
    $odd = UploadedFile::fake()->createWithContent('odd.csv', "Who,Stamp\n7,2027-03-09 08:00:00\n");
    $this->post('/office-api/clock-devices/import', ['file' => $odd, 'branch_id' => $this->hq->id, 'number' => 'who', 'time' => 'stamp'], ['Accept' => 'application/json'])
        ->assertJsonPath('tally.counted', 1);

    // The scans list and its export.
    $list = $this->getJson('/office-api/clock-devices/scans?status=unknown')->assertOk()->json();
    expect($list['total'])->toBe(1)->and($list['rows'][0])->toMatchArray(['number' => '12', 'person' => 'Kojo (on the device)', 'device' => 'File: attlog.csv']);
    $this->get('/office-api/clock-devices/scans/export?format=csv')->assertOk();
});

it('keeps clock-ins of staff without a sign-in on the timesheet, and HR gives the number on the employee form', function () {
    $this->postJson(route('clock.hikvision', ['token' => $this->hik->token]), hikEvent('31', '2027-03-10T08:00:00+00:00'))->assertOk();
    $form = $this->actingAs($this->hrm, 'web')->getJson("/office-api/employees/{$this->yaw->id}/form")->assertOk()->json();
    expect($form['clock'])->toBeTrue()->and($form['values']['clock_no'])->toBe('');
    $values = array_merge($form['values'], ['clock_no' => '31', 'basic_salary' => '2300']);
    $this->postJson("/office-api/employees/{$this->yaw->id}", $values)->assertOk()->assertJsonPath('message', 'Saved; 1 waiting clock-in scan now counts.');
    $sheets = $this->getJson('/office-api/timesheets?month=2027-03')->assertOk()->json();
    expect(collect($sheets['rows'])->pluck('name')->all())->toContain('Ama Cleaner', 'Yaw Guard')->and($sheets['unlinked'])->toBe(0);
    // A manual clock-out for someone without a sign-in.
    $this->postJson('/office-api/timesheets/clock', ['action' => 'add', 'person' => $this->yaw->id, 'kind' => 'out', 'at' => '2027-03-10 16:00', 'reason' => 'Device was off'])->assertOk();
    expect(DB::table('attendance_events')->where('employee_id', $this->yaw->id)->orderBy('occurred_at')->pluck('kind')->all())->toBe(['in', 'out']);
});
