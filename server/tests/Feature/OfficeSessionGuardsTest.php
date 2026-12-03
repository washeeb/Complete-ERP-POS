<?php

use App\Domain\Access\SignInGuard;
use App\Http\Middleware\TrackComputer;
use App\Models\AuditEvent;
use App\Models\Computer;

// What the classic back office did around every page, which the new one must do too now the classic one is off:
// give each browser its lasting computer ID, and sign IT and support out after 15 minutes without a click or key.
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    setUpBranches($this->owner);
    $this->owner = withMfa($this->owner);
    $this->it = withMfa(staff($this->owner, 'kofi', 4, 'it_admin'));
});

it('gives each computer its lasting ID from the new back office and its sign-in page', function () {
    $page = is_file(public_path('office/index.html')) ? 200 : 404; // 404 without a built back office (CI); the ID is given either way
    $signIn = $this->get('/office/sign-in')->assertStatus($page);
    expect(collect($signIn->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === TrackComputer::COOKIE))->not->toBeNull();

    $this->actingAs($this->owner, 'web');
    $first = $this->withHeaders(['X-Forwarded-For' => '41.66.1.2', 'User-Agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/141.0 Safari/537.36'])->get('/office/sales')
        ->assertStatus($page);
    expect(collect($first->headers->getCookies())->firstWhere(fn ($c) => $c->getName() === TrackComputer::COOKIE))->not->toBeNull();
    $pc = Computer::sole();
    expect($pc->last_ip)->toBe('41.66.1.2')->and($pc->last_user_name)->toBe($this->owner->name)->and($pc->last_client['browser'])->toBe('Chrome 141 on Windows');
});

it('signs IT out of the new back office after 15 minutes without a click or key, however often the page refreshes itself', function () {
    expect($this->actingAs($this->it, 'web')->getJson('/office-api/me')->assertOk()->json('idle_minutes'))->toBe(SignInGuard::IDLE_MINUTES);

    // The page refreshes itself (the to-do count every half minute) while nobody touches it: that is not use.
    $this->travel(10)->minutes();
    $this->withHeader('X-Zx-Input-Age', '600')->getJson('/office-api/me')->assertOk();
    $this->travel(6)->minutes();
    $this->withHeader('X-Zx-Input-Age', '960')->getJson('/office-api/me')->assertStatus(401)->assertJsonPath('error', 'signed_out_idle');
    expect(AuditEvent::where('action', 'auth.idle_signed_out')->where('actor_id', $this->it->id)->exists())->toBeTrue()
        ->and(auth('web')->check())->toBeFalse();
});

it('keeps IT signed in while they use the page, and sends a page opened after the limit to the sign-in page', function () {
    $this->actingAs($this->it, 'web')->getJson('/office-api/me')->assertOk();
    $this->travel(10)->minutes();
    $this->withHeader('X-Zx-Input-Age', '5')->getJson('/office-api/me')->assertOk(); // a click 5 seconds ago
    $this->travel(10)->minutes();
    $this->withHeader('X-Zx-Input-Age', '600')->getJson('/office-api/me')->assertOk(); // 10 minutes since that click

    $this->travel(16)->minutes();
    $this->flushHeaders()->get('/office/sales')->assertRedirect('/office/sign-in'); // a page opened: no input age
});

it('leaves everyone else signed in, and says so to the page', function () {
    expect($this->actingAs($this->owner, 'web')->getJson('/office-api/me')->assertOk()->json('idle_minutes'))->toBeNull();
    $this->travel(60)->minutes();
    $this->withHeader('X-Zx-Input-Age', '3600')->getJson('/office-api/me')->assertOk();
});
