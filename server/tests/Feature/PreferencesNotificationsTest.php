<?php

use App\Domain\Access\AccessService;
use App\Domain\Messaging\Notifier;
use App\Http\Responses\HomeLoginResponse;
use App\Office\Rules\IntegrationsRules;
use App\Support\NotifyPrefs;
use App\Support\UserPrefs;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
});

it('keeps only allowed preferences and opens the chosen home page after signing in', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    app(AccessService::class)->updateOwnProfile(actorFor($this->owner), $this->owner->fresh(),
        ['ui_prefs' => ['home' => 'today', 'rows' => '50', 'theme' => 'dark', 'date' => 'iso', 'density' => 'compact', 'evil' => 'x']]);
    expect($this->owner->fresh()->ui_prefs)->toBe(['home' => 'today', 'rows' => 50, 'theme' => 'dark', 'date' => 'iso', 'density' => 'compact', 'office_look' => 'top']);
    $this->actingAs(withMfa($this->owner->fresh()), 'web');
    expect(UserPrefs::dateFormat())->toBe('Y-m-d')
        ->and((new HomeLoginResponse)->toResponse(tap(Request::create('/'), fn ($r) => $r->setUserResolver(fn () => $this->owner->fresh())))->getTargetUrl())->toEndWith('/office/today'); // the person's own home page, in the new look (part 42)
    expect($this->getJson('/office-api/me')->assertOk()->json('prefs'))->toMatchArray(['theme' => 'dark', 'density' => 'compact']);
    // Unknown values fall back to the standard; a page that is not a favourite cannot be home.
    app(AccessService::class)->updateOwnProfile(actorFor($this->owner), $this->owner->fresh(), ['ui_prefs' => ['home' => '/admin/users', 'rows' => 7, 'date' => 'roman']]);
    expect($this->owner->fresh()->ui_prefs)->toMatchArray(['home' => 'dashboard', 'rows' => 10, 'date' => 'words']);
});

it('lets a person turn notification topics and channels off, never security notices', function () {
    $keeper = staff($this->owner, 'yaw', 4, 'warehouse_manager');
    $notifier = app(Notifier::class);
    expect($notifier->toPermission($this->tenant->id, 'stock.view', null, 'Low stock', topic: 'stock'))->toBeGreaterThanOrEqual(2);

    app(AccessService::class)->updateOwnProfile(actorFor($keeper), $keeper, ['notify_prefs' => ['stock' => ['in_app' => false], 'summary' => ['email' => false], 'made_up' => ['x' => true]]]);
    $keeper = $keeper->fresh();
    expect($keeper->notify_prefs)->not->toHaveKey('made_up')
        ->and(NotifyPrefs::wants($keeper, 'stock'))->toBeFalse()
        ->and(NotifyPrefs::wants($keeper, 'summary', 'email'))->toBeFalse()
        ->and(NotifyPrefs::wants($keeper, 'summary', 'in_app'))->toBeTrue()
        ->and(NotifyPrefs::wants($keeper, 'security'))->toBeTrue();

    $before = DB::table('notifications')->where('notifiable_id', $keeper->id)->count();
    $notifier->toPermission($this->tenant->id, 'stock.view', null, 'Low stock again', topic: 'stock');
    $notifier->toPermission($this->tenant->id, 'stock.view', null, 'Support signed in', topic: 'security');
    expect(DB::table('notifications')->where('notifiable_id', $keeper->id)->count())->toBe($before + 1); // only the security notice
});

it('shows the profile page with its preferences and notifications', function () {
    $profile = json_encode($this->actingAs(withMfa($this->owner), 'web')->getJson('/office-api/profile')->assertOk()->json(), JSON_UNESCAPED_UNICODE);
    expect($profile)->toContain('Waiting for your approval')->toContain('Payments received');
});

it('shows Integrations only when the licence names the add-on, with each connection\'s state', function () {
    $this->actingAs(withMfa($this->owner), 'web');
    expect(IntegrationsRules::canAccess())->toBeFalse();
    $this->getJson('/office-api/system/integrations')->assertForbidden();
    activateTestLicense(['features' => ['integrations']]);
    DB::table('messages')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'channel' => 'sms', 'to' => '0240000000',
        'body' => 'x', 'status' => 'failed', 'attempts' => 3, 'sent_by_name' => 'Test', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('message_providers')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'channel' => 'sms', 'provider' => 'arkesel',
        'credentials' => encrypt('{}'), 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs(withMfa($this->owner->fresh()), 'web');
    expect(IntegrationsRules::canAccess())->toBeTrue();
    expect(json_encode($this->getJson('/office-api/system/integrations')->assertOk()->json(), JSON_UNESCAPED_UNICODE))->toContain('GRA E-VAT')->toContain('Mobile money')
        ->toContain('Branch servers')->toContain('Needs attention')->toContain('Through Arkesel');
});
