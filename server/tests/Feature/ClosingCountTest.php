<?php

use App\Domain\Access\AccessService;
use App\Domain\Devices\DeviceService;
use App\Domain\Pos\ShiftService;
use App\Models\Till;
use App\Security\ScopeType;
use App\Support\Settings;

// The closing money count in the till reports (owner 2026-12-17, free): the notes and coins counted at each close on
// the shift report, the day's notes and coins on Close the day, the closes in the report builder, and the setting
// that has the till print an end-of-shift slip.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->hq = $this->branches['HQ'];
    $till = Till::where('branch_id', $this->hq->id)->first();
    [$this->device] = app(DeviceService::class)->register(actorFor($this->owner), ['branch_id' => $this->hq->id, 'till_id' => $till->id, 'name' => 'T1', 'kind' => 'pos']);
    $this->device->forceFill(['status' => 'active'])->save();
    $this->teller = staff($this->owner, 'janet', 2, 'teller', ScopeType::Till, $till->id);
    $this->shifts = app(ShiftService::class);
    $this->owner = withMfa($this->owner->fresh());
});

/** A shift opened with a GH₵ 100 float and closed with GH₵ 340 counted note by note (GH₵ 240 over: no sales). */
function closeByNotes($t)
{
    $t->shifts->open($t->device, $t->teller, 10000);

    return $t->shifts->close($t->device, $t->teller, 0, denoms: ['n200' => 1, 'n50' => 2, 'c1' => 40]);
}

it('puts the notes and coins counted at the close on the shift report, largest first', function () {
    $shift = closeByNotes($this);
    expect($shift->counted_cash_minor)->toBe(34000);
    $this->actingAs($this->owner, 'web');
    $sheet = collect($this->getJson("/office-api/shifts/{$shift->id}")->assertOk()->json('sheets'))->firstWhere('title', 'Notes and coins counted at the close');
    expect($sheet['headings'])->toBe(['Note or coin', 'Pieces', 'Amount'])
        ->and(array_column($sheet['rows'], 0))->toBe(['GH₵200 note', 'GH₵50 note', 'GH₵1 coin'])
        ->and($sheet['rows'][1])->toBe(['GH₵50 note', '2', 'GH₵ 100.00'])
        ->and($sheet['foot'])->toBe(['Total', '43', 'GH₵ 340.00']);
    $this->get("/office-api/shifts/{$shift->id}/report")->assertOk()->assertHeader('content-type', 'application/pdf');
});

it('leaves the notes table out when the count was one amount', function () {
    $this->shifts->open($this->device, $this->teller, 0);
    $shift = $this->shifts->close($this->device, $this->teller, 5000);
    $this->actingAs($this->owner, 'web');
    expect(collect($this->getJson("/office-api/shifts/{$shift->id}")->assertOk()->json('sheets'))->pluck('title'))
        ->not->toContain('Notes and coins counted at the close');
});

it('adds the day\'s notes and coins up on Close the day, with each till\'s close', function () {
    $shift = closeByNotes($this);
    $this->actingAs($this->owner, 'web');
    $d = $this->getJson("/office-api/cash/close-day?branch={$this->hq->id}")->assertOk()->json();
    expect($d['closes'])->toHaveCount(1)
        ->and($d['closes'][0])->toMatchArray(['id' => $shift->id, 'counted' => 34000, 'expected' => 10000, 'over_short' => 24000, 'by_notes' => true, 'blind' => false])
        ->and($d['notes'])->toBe([
            ['label' => 'GH₵200 note', 'kind' => 'note', 'pieces' => 1, 'amount' => 20000],
            ['label' => 'GH₵50 note', 'kind' => 'note', 'pieces' => 2, 'amount' => 10000],
            ['label' => 'GH₵1 coin', 'kind' => 'coin', 'pieces' => 40, 'amount' => 4000],
        ])
        ->and($d['notes_total'])->toBe(34000)->and($d['not_by_notes'])->toBe(0);
});

it('reports the closes in the report builder: expected, counted and over / short per teller', function () {
    closeByNotes($this);
    $this->actingAs($this->owner, 'web');
    expect(array_column($this->getJson('/office-api/report-builder/options')->assertOk()->json('datasets'), 'id'))->toContain('shift_closes');
    $r = $this->postJson('/office-api/report-builder/run', ['dataset' => 'shift_closes', 'dimensions' => ['teller'], 'measures' => ['count', 'expected', 'counted', 'over_short', 'short'],
        'period' => 'today'])->assertOk()->json();
    $line = collect($r['table']['rows'])->first(fn ($x) => $x['cells'][0] === $this->teller->name);
    expect($line['cells'])->toBe([$this->teller->name, '1', 'GH₵ 100.00', 'GH₵ 340.00', 'GH₵ 240.00', 'GH₵ 0.00']);
    $detail = $this->postJson('/office-api/report-builder/run', ['dataset' => 'shift_closes', 'dimensions' => ['till', 'result'], 'measures' => [], 'period' => 'today'])->assertOk()->json();
    expect($detail['table']['rows'][0]['cells'][1])->toBe('over');
});

it('tells the till whether to print an end-of-shift slip (off until the company switches it on)', function () {
    $till = Till::where('branch_id', $this->hq->id)->first();
    [, $code] = app(DeviceService::class)->register(actorFor($this->owner), ['branch_id' => $this->hq->id, 'till_id' => $till->id, 'name' => 'T2', 'kind' => 'pos']);
    $deviceToken = $this->postJson('/api/v1/devices/enroll', ['code' => $code, 'public_key' => str_repeat('k', 64)])->assertCreated()->json('token');
    app(AccessService::class)->setPin(actorFor($this->owner), $this->teller, '4826');
    $token = $this->withToken($deviceToken)->postJson('/api/v1/pos/login', ['username' => 'janet', 'pin' => '4826'])->assertOk()->json('token');
    app('auth')->forgetGuards();
    $boot = fn () => $this->withToken($token)->getJson('/api/v1/pos/bootstrap')->assertOk()->json('close_slip');
    expect($boot())->toBeFalse();
    app(Settings::class)->set(actorFor($this->owner), 'pos.close_slip', true);
    expect($boot())->toBeTrue();
});
