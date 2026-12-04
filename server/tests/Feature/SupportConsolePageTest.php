<?php

use App\Domain\Licensing\LicenseService;
use App\Domain\Licensing\Vendor\LicenseSync;
use App\Domain\Licensing\Vendor\SupportConsole;
use App\Domain\Licensing\Vendor\VendorLicensing;
use App\Models\Vendor\VendorCustomer;
use App\Models\Vendor\VendorLicense;
use App\Office\Rules\SupportConsoleRules;
use App\Security\ScopeType;
use App\Support\Look;
use Tests\TestCase;

// The support console, restored 2026-12-03: on the licence server, every client's hourly health report worst first
// (Licences → Support console), and its summary in the SES Licensing app through sync.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    config(['license.server.enabled' => true, 'license.server.url' => 'https://licence.example']);
    $issue = function (string $name, ?array $health, ?string $at) {
        $c = VendorCustomer::create(['code' => strtoupper(substr($name, 0, 6)), 'name' => $name]);
        $l = app(VendorLicensing::class)->issue(actorFor($this->owner), ['customer_id' => $c->id, 'request_code' => LicenseService::installationCode(), 'kind' => 'trial'], TestCase::$licenseKeys);
        VendorLicense::whereKey($l->id)->update(['health' => $health === null ? null : json_encode($health), 'health_at' => $at]);

        return $l->id;
    };
    $ok = ['version' => '1.4.0', 'checks' => [['check' => 'Backups', 'status' => 'ok', 'detail' => 'Last backup 1 hour ago']], 'devices' => ['active' => 2, 'with_problems' => 0, 'problems' => []],
        'support' => ['open_reports' => [], 'access_open' => []], 'sent_at' => now()->toIso8601String()];
    $this->okId = $issue('Calm Stores', $ok, now()->subMinutes(20));
    $this->failId = $issue('Busy Pharmacy', array_replace_recursive($ok, ['checks' => [['check' => 'Backups', 'status' => 'fail', 'detail' => 'No backup for 2 days']],
        'devices' => ['active' => 3, 'with_problems' => 1, 'problems' => ['Till 2: printer offline']],
        'support' => ['open_reports' => [['number' => 'PR-0007', 'summary' => 'Receipt printer stops', 'opened_at' => now()->toIso8601String()]], 'access_open' => ['view']]]), now()->subMinutes(10));
    $this->silentId = $issue('Quiet Shop', $ok, now()->subHours(5));
    $this->noneId = $issue('New Client', null, null);
    $this->owner = withMfa($this->owner->fresh());
});

it('lists every client worst first and opens one whole report', function () {
    $this->actingAs($this->owner, 'web');
    $r = $this->getJson('/office-api/support-console')->assertOk()->json();
    expect(collect($r['rows'])->pluck('license_id')->all())->toBe([$this->failId, $this->silentId, $this->noneId, $this->okId])
        ->and($r['counts'])->toMatchArray(['fail' => 1, 'silent' => 1, 'none' => 1, 'ok' => 1]);
    $busy = $r['rows'][0];
    expect($busy['label'])->toBe('Needs attention')->and($busy['problems'])->toBe(['Backups: No backup for 2 days', '1 till(s) with problems'])
        ->and($busy['open_reports'])->toBe(1)->and($busy['access'])->toBe('See only');

    expect(collect($this->getJson('/office-api/support-console?show=attention')->json('rows'))->pluck('client')->all())->toBe(['Busy Pharmacy', 'Quiet Shop'])
        ->and($this->getJson('/office-api/support-console?q=calm')->json('total'))->toBe(1);

    $d = $this->getJson("/office-api/support-console/{$this->failId}")->assertOk()->json();
    expect($d['checks'][0])->toBe(['check' => 'Backups', 'status' => 'fail', 'detail' => 'No backup for 2 days'])
        ->and($d['devices']['problems'])->toBe(['Till 2: printer offline'])->and($d['reports'][0]['number'])->toBe('PR-0007');

    expect(SupportConsoleRules::canAccess())->toBeTrue()->and(SupportConsoleRules::getNavigationBadge())->toBe('2')
        ->and(json_encode(Look::tabs()))->toContain('\/office\/support-console'); // System → Safety & support, with the count
});

it('is for SyncLytics staff on the licence server only', function () {
    $clerk = withMfa(staff($this->owner, 'clerk', 2, 'teller', ScopeType::Tenant, $this->tenant->id));
    $this->actingAs($clerk, 'web');
    $this->getJson('/office-api/support-console')->assertForbidden();
    expect(SupportConsoleRules::canAccess())->toBeFalse();

    config(['license.server.enabled' => false]); // a client's own server
    $this->actingAs($this->owner, 'web');
    $this->getJson('/office-api/support-console')->assertForbidden();
    $this->getJson("/office-api/support-console/{$this->failId}")->assertForbidden();
    expect(SupportConsoleRules::canAccess())->toBeFalse();
});

it('gives the SES Licensing app a summary with links to the details', function () {
    $s = LicenseSync::meta()['support'];
    expect($s['console_url'])->toBe('https://licence.example/office/support-console')
        ->and($s['counts'])->toMatchArray(['fail' => 1, 'silent' => 1])
        ->and($s['rows'][0])->toMatchArray(['license_id' => $this->failId, 'client' => 'Busy Pharmacy', 'state' => 'fail',
            'details_url' => "https://licence.example/office/support-console?licence={$this->failId}"])
        ->and($s['rows'][0])->not->toHaveKey('backups');
    expect(SupportConsole::summary()['rows'])->toHaveCount(4);
});
