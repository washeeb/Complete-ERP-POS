<?php

use App\Domain\Access\AccessService;
use App\Domain\Launch\GoLiveService;
use App\Domain\Launch\PracticeCompany;
use App\Domain\Remote\RemoteAccess;
use App\Mail\PlainMessage;
use App\Models\SupportAccessGrant;
use App\Models\SupportReport;
use App\Models\User;
use App\Security\ScopeType;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;

/*
 * What the classic back office showed around every page, now in the new one (classic removal part 4): the notices across
 * the top, Powered by, Report a problem, and the page's support and licence metas. Moved from LaunchTest's classic checks.
 */
beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    $this->owner = withMfa($this->owner);
});

$kinds = fn ($r) => collect($r->json('banners'))->pluck('kind')->all();

it('tells the owner they still do IT\'s work, and says Powered by', function () use ($kinds) {
    $r = $this->actingAs($this->owner, 'web')->getJson('/office-api/frame')->assertOk();
    expect($kinds($r))->toContain('owner_technical')
        ->and(collect($r->json('banners'))->firstWhere('kind', 'owner_technical')['text'])->toContain('no IT administrator is set up')
        ->and($r->json('powered_by.text'))->toStartWith('Powered by')
        ->and($r->json('can_let_support_connect'))->toBeTrue();

    // Someone else signed in does not see the owner's notice.
    $clerk = withMfa(staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->branches['HQ']->id));
    $this->flushSession();
    app('auth')->forgetGuards();
    $r = $this->actingAs($clerk, 'web')->getJson('/office-api/frame')->assertOk();
    expect($kinds($r))->not->toContain('owner_technical')->and($r->json('can_let_support_connect'))->toBeFalse();
});

it('shows the practice company notice on every page of the practice company, to its staff', function () use ($kinds) {
    $o = actorFor($this->owner);
    $practice = app(PracticeCompany::class)->create($o, [])['tenant'];
    app(TenantContext::class)->set($this->tenant->id);
    $copy = withMfa(User::withoutGlobalScopes()->where('tenant_id', $practice->id)->where('username', $this->owner->username)->first());

    expect($kinds($this->actingAs($this->owner, 'web')->getJson('/office-api/frame')))->not->toContain('practice');
    $this->flushSession();
    app('auth')->forgetGuards();
    $r = $this->actingAs($copy, 'web')->getJson('/office-api/frame')->assertOk();
    expect(collect($r->json('banners'))->firstWhere('kind', 'practice')['text'])->toContain('PRACTICE COMPANY');
    // The go-live tools belong to the real company only.
    $this->getJson('/office-api/system/go-live')->assertForbidden();
});

it('says while SyncLytics support may connect, with Withdraw for who may change it', function () {
    app(RemoteAccess::class)->grant(actorFor($this->owner), ['level' => 'control', 'hours' => 4, 'reason' => 'Printer setup']);
    expect(SupportAccessGrant::withoutGlobalScopes()->active()->count())->toBe(1);

    $b = collect($this->actingAs($this->owner, 'web')->getJson('/office-api/frame')->json('banners'))->firstWhere('kind', 'support');
    expect($b['text'])->toContain('SyncLytics support can see and control all devices until')->toContain('(Printer setup)')
        ->and($b['link'])->toBe('/office/support-access');

    $clerk = withMfa(staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->branches['HQ']->id));
    $this->flushSession();
    app('auth')->forgetGuards();
    $b = collect($this->actingAs($clerk, 'web')->getJson('/office-api/frame')->json('banners'))->firstWhere('kind', 'support');
    expect($b['text'])->toContain('see and control')->and($b['link'])->toBeNull(); // everyone is told; only who may change it gets the link
});

it('takes a problem report from the back office, with a picture, and can let support connect until it is solved', function () {
    Mail::fake();
    app(GoLiveService::class)->savePlan(actorFor($this->owner), ['support_email' => 'help@synclytics.test']);
    $this->actingAs($this->owner, 'web');

    $this->postJson('/office-api/problems', ['message' => 'hi'])->assertStatus(422)->assertJsonPath('detail', 'Describe the problem in a few words: what you did, and what happened.');
    $r = $this->post('/office-api/problems', ['message' => 'The dashboard shows yesterday twice.', 'page' => '/office/', 'browser' => 'Edge 141',
        'screenshot' => UploadedFile::fake()->image('screen.png', 40, 30), 'let_support_connect' => '1'], ['Accept' => 'application/json'])
        ->assertCreated()->assertJsonPath('sent', true);
    expect($r->json('message'))->toContain('recorded')->toContain('told by e-mail');
    $rep = SupportReport::where('source', 'back_office')->sole();
    expect($rep->page)->toBe('/office/')->and($rep->number)->toBe($r->json('number'))->and($rep->context['browser'])->toBe('Edge 141')->and($rep->screenshot_path)->not->toBeNull();
    Mail::assertSent(PlainMessage::class, fn ($m) => $m->hasTo('help@synclytics.test') && str_contains($m->text, 'yesterday twice'));
    expect(SupportAccessGrant::withoutGlobalScopes()->active()->where('support_report_id', $rep->id)->exists())->toBeTrue();

    // Someone who may not give support access reports too; support is not let in for them.
    $clerk = withMfa(staff($this->owner, 'ama', 2, 'teller', ScopeType::Branch, $this->branches['HQ']->id));
    app(AccessService::class)->setPin(actorFor($this->owner), $clerk, '4826');
    $this->flushSession();
    app('auth')->forgetGuards();
    $this->actingAs($clerk, 'web')->postJson('/office-api/problems', ['message' => 'The receipt shows the wrong branch.', 'let_support_connect' => true])->assertCreated();
    expect(SupportAccessGrant::withoutGlobalScopes()->count())->toBe(1);
});

it('puts who supports this installation and the licence reference in the page, for the desktop app', function () {
    $page = $this->actingAs($this->owner, 'web')->get('/office/sales');
    if (! is_file(public_path('office/index.html'))) {
        $page->assertNotFound(); // no built back office (CI)

        return;
    }
    $html = $page->assertOk()->getContent();
    expect($html)->toContain('<meta name="zx-support" content="')->toContain('<meta name="x-ref" content="')
        ->and($page->headers->get('Cache-Control'))->toContain('no-cache');
    $this->flushSession();
    app('auth')->forgetGuards();
    expect($this->get('/office/sign-in')->assertOk()->getContent())->toContain('<meta name="zx-support" content="');
});
