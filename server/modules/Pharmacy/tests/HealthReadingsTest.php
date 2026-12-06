<?php

use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Models\AuditEvent;
use App\Models\Customer;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Security\ScopeType;
use Modules\Pharmacy\Domain\HealthReadings;
use Modules\Pharmacy\Models\HealthReading;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->a = actorFor($this->owner);
    $this->svc = app(HealthReadings::class);
    $this->branch = $this->branches['HQ']->id;
});

it('flags readings by common screening limits', function (string $kind, ?int $s, ?int $d, ?float $v, string $flag) {
    expect(HealthReadings::flag($kind, $s, $d, $v))->toBe($flag);
})->with([
    ['bp', 120, 80, null, 'normal'], ['bp', 139, 89, null, 'normal'], ['bp', 140, 80, null, 'high'], ['bp', 130, 90, null, 'high'], ['bp', 180, 100, null, 'urgent'], ['bp', 150, 120, null, 'urgent'], ['bp', 88, 58, null, 'low'],
    ['sugar', null, null, 5.4, 'normal'], ['sugar', null, null, 11.1, 'high'], ['sugar', null, null, 3.5, 'low'], ['sugar', null, null, 2.5, 'urgent'], ['sugar', null, null, 20.0, 'urgent'],
    ['temperature', null, null, 36.8, 'normal'], ['temperature', null, null, 38.2, 'high'], ['temperature', null, null, 40.0, 'urgent'], ['weight', null, null, 70.0, 'normal'],
]);

it('keeps a reading on the patient, refuses nonsense, and is only for those who see patients', function () {
    $c = Customer::create(['code' => 'C1', 'name' => 'Abena', 'tenant_id' => $this->tenant->id]);
    $r = $this->svc->record($this->a, ['kind' => 'bp', 'branch_id' => $this->branch, 'customer_id' => $c->id, 'systolic' => 128, 'diastolic' => 82, 'pulse' => 74]);
    expect($r->flag)->toBe('normal')->and($r->summary())->toBe('128/82 mmHg, pulse 74')->and($r->customer_id)->toBe($c->id);
    expect(fn () => $this->svc->record($this->a, ['kind' => 'bp', 'branch_id' => $this->branch, 'systolic' => 80, 'diastolic' => 120]))->toThrow(DomainException::class, 'two blood pressure numbers');
    expect(fn () => $this->svc->record($this->a, ['kind' => 'sugar', 'branch_id' => $this->branch]))->toThrow(DomainException::class, 'Enter the reading');
    $store = staff($this->owner, 'store', 2, 'storekeeper', ScopeType::Tenant, $this->tenant->id);
    expect(fn () => $this->svc->record(actorFor($store), ['kind' => 'weight', 'branch_id' => $this->branch, 'value' => 70]))->toThrow(AccessDenied::class);
});

it('sets up a fee service, records and lists readings on the page', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    $this->getJson('/office-api/health-checks')->assertOk();
    $this->postJson('/office-api/health-checks/service', ['name' => 'Blood pressure check', 'price' => '5.00', 'reading_kind' => 'bp', 'tax_group_id' => TaxGroup::query()->value('id')])
        ->assertOk();
    $p = Product::where('reading_kind', 'bp')->sole();
    expect($p->track_stock)->toBeFalse();

    $this->postJson('/office-api/health-checks', ['branch_id' => $this->branch, 'kind' => 'bp', 'systolic' => '150', 'diastolic' => '95'])->assertOk();
    $list = $this->getJson('/office-api/health-checks')->assertOk()->json();
    expect($list['rows'])->toHaveCount(1)->and($list['rows'][0]['reading'])->toBe('150/95 mmHg')->and($list['rows'][0]['flag_label'])->toBe('High');
    expect($this->getJson('/office-api/health-checks?flags=normal')->json('rows'))->toHaveCount(0)->and($this->getJson('/office-api/health-checks?flags=high')->json('rows'))->toHaveCount(1);
    expect(HealthReading::sole()->taken_by_name)->toBe('Ama Owner');
});

it('records HB, HIV and typhoid tests and wound dressings, and keeps an HIV result out of the audit log', function () {
    expect(HealthReadings::flag('hb', null, null, 6.5))->toBe('urgent')->and(HealthReadings::flag('hb', null, null, 10.0))->toBe('low')
        ->and(HealthReadings::flag('hb', null, null, 13.5))->toBe('normal')->and(HealthReadings::flag('hiv', null, null, null, 'reactive'))->toBe('urgent')
        ->and(HealthReadings::flag('hiv', null, null, null, 'invalid'))->toBe('retest')->and(HealthReadings::flag('typhoid', null, null, null, 'positive'))->toBe('high');

    $hb = $this->svc->record($this->a, ['kind' => 'hb', 'branch_id' => $this->branch, 'value' => '11.2']);
    expect($hb->summary())->toBe('11.2 g/dL')->and($hb->flag)->toBe('low');
    expect(fn () => $this->svc->record($this->a, ['kind' => 'hb', 'branch_id' => $this->branch, 'value' => '112']))->toThrow(DomainException::class, 'g/dL');
    expect(fn () => $this->svc->record($this->a, ['kind' => 'typhoid', 'branch_id' => $this->branch, 'result' => 'maybe']))->toThrow(DomainException::class, 'test result');
    expect($this->svc->record($this->a, ['kind' => 'typhoid', 'branch_id' => $this->branch, 'result' => 'negative'])->summary())->toBe('Negative');
    expect(fn () => $this->svc->record($this->a, ['kind' => 'wound', 'branch_id' => $this->branch]))->toThrow(DomainException::class, 'what was done');
    $w = $this->svc->record($this->a, ['kind' => 'wound', 'branch_id' => $this->branch, 'note' => 'Left leg cleaned and dressed']);
    expect($w->flag)->toBe('done')->and($w->summary())->toBe('Left leg cleaned and dressed');

    $hiv = $this->svc->record($this->a, ['kind' => 'hiv', 'branch_id' => $this->branch, 'result' => 'reactive', 'note' => 'Referred']);
    expect($hiv->result)->toBe('reactive')->and($hiv->flag)->toBe('urgent')->and($hiv->summary())->toBe('Reactive');
    $audit = AuditEvent::where('subject_id', $hiv->id)->sole()->changes;
    expect($audit['result'])->toBe(['[redacted]', '[recorded]'])->and($audit['flag'])->toBe(['[redacted]', '[recorded]'])->and($audit['note'])->toBe(['[redacted]', '[recorded]'])
        ->and(json_encode($audit))->not->toContain('reactive')->and($audit['kind'][1])->toBe('hiv');
    expect(AuditEvent::where('subject_id', $hb->id)->sole()->changes['flag'][1])->toBe('low'); // other checks are logged as before
});
