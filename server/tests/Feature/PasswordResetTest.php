<?php

use App\Mail\PlainMessage;
use App\Models\AuditEvent;
use App\Models\Message;
use App\Models\User;
use App\Security\ScopeType;
use App\Support\Settings;
use Illuminate\Support\Facades\Mail;
use PragmaRX\Google2FA\Google2FA;

// Forgot username / forgot password on the back-office sign-in (owner decisions 2026-12-19): the same answers for
// unknown accounts, a code to the phone and e-mail, the authenticator app as well where there is one (always for
// owners, who are told about each other), the "ask an administrator" choice, and choosing one's own password at the
// first sign-in after someone else set it.

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->b = setUpBranches($this->owner);
    $this->esi = staff($this->owner, 'esi', 3, 'cashier', ScopeType::Branch, $this->b['HQ']->id);
    $this->esi->forceFill(['password' => 'Esi-pass-2026!', 'signin_method' => 'password', 'email' => 'esi@shop.test'])->saveQuietly();
    $this->owner->forceFill(['password' => 'Owner-pass-2026!'])->saveQuietly();
    Mail::fake();
});

/** The six-digit code from the last e-mail to that address. */
function mailedCode(string $to): string
{
    $m = Mail::sent(PlainMessage::class, fn (PlainMessage $m) => $m->hasTo($to))->last();
    expect($m)->not->toBeNull();
    preg_match('/\b(\d{6})\b/', $m->text, $x);

    return $x[1];
}

it('sends the username to the address on the account, and answers the same for an unknown one', function () {
    $known = $this->postJson('/office-auth/forgot-username', ['login' => 'ESI@shop.test'])->assertOk()->json('message');
    $unknown = $this->postJson('/office-auth/forgot-username', ['login' => 'nobody@nowhere.test'])->assertOk()->json('message');
    expect($known)->toBe($unknown);
    Mail::assertSent(PlainMessage::class, fn (PlainMessage $m) => $m->hasTo('esi@shop.test') && str_contains($m->text, 'esi'));
    Mail::assertNotSent(PlainMessage::class, fn (PlainMessage $m) => $m->hasTo('nobody@nowhere.test'));
    expect(AuditEvent::where('action', 'auth.username_sent')->count())->toBe(1);
});

it('resets a password with a code, keeps the code out of the log, and the new password signs in', function () {
    $unknown = $this->postJson('/office-auth/forgot-password', ['login' => 'ghost'])->assertOk()->json();
    expect($unknown['step'])->toBe('code');
    $this->postJson('/office-auth/forgot-password/code', ['code' => '123456'])->assertStatus(422)->assertJsonValidationErrors('code');

    $known = $this->postJson('/office-auth/forgot-password', ['login' => 'esi'])->assertOk()->json();
    expect($known)->toBe($unknown); // nobody learns who has an account
    $code = mailedCode('esi@shop.test');
    expect(Message::withoutGlobalScopes()->where('body', 'like', "%{$code}%")->exists())->toBeFalse()
        ->and(Message::withoutGlobalScopes()->where('body', 'like', '%······%')->exists())->toBeTrue();

    $this->postJson('/office-auth/forgot-password/new', ['password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1'])
        ->assertStatus(422); // not before the code
    $this->postJson('/office-auth/forgot-password/code', ['code' => '000000'])->assertStatus(422);
    $this->postJson('/office-auth/forgot-password/code', ['code' => $code])->assertOk()->assertJson(['step' => 'new']);
    $this->postJson('/office-auth/forgot-password/new', ['password' => 'short', 'password_confirmation' => 'short'])->assertStatus(422)->assertJsonValidationErrors('password');
    $this->postJson('/office-auth/forgot-password/new', ['password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1'])
        ->assertOk()->assertJson(['step' => 'done', 'login' => 'esi']);
    expect(auth()->check())->toBeFalse()
        ->and(AuditEvent::where('action', 'user.password_reset')->where('actor_id', $this->esi->id)->exists())->toBeTrue();
    Mail::assertSent(PlainMessage::class, fn (PlainMessage $m) => $m->hasTo('esi@shop.test') && $m->subjectLine === 'Your password was changed');

    $this->postJson('/office-auth/sign-in', ['login' => 'esi', 'password' => 'Esi-pass-2026!'])->assertStatus(422);
    $this->postJson('/office-auth/sign-in', ['login' => 'esi', 'password' => 'Brand-new-pass-1'])->assertOk()->assertJson(['signed_in' => true]);
});

it('asks an owner for their authenticator too, and tells the other owners and user managers', function () {
    $owner = withMfa($this->owner->fresh());
    $other = staff($this->owner, 'kofi', 6);
    $other->forceFill(['email' => 'kofi@shop.test'])->saveQuietly();

    $this->postJson('/office-auth/forgot-password', ['login' => $owner->email])->assertOk();
    $this->postJson('/office-auth/forgot-password/code', ['code' => mailedCode($owner->email)])->assertOk()->assertJson(['step' => 'second']);
    $this->postJson('/office-auth/forgot-password/new', ['password' => 'Owner-new-pass-1', 'password_confirmation' => 'Owner-new-pass-1'])->assertStatus(422);
    $this->postJson('/office-auth/forgot-password/second', ['code' => '000000'])->assertStatus(422)->assertJsonValidationErrors('code');
    $this->postJson('/office-auth/forgot-password/second', ['code' => (new Google2FA)->getCurrentOtp('JBSWY3DPEHPK3PXP')])->assertOk()->assertJson(['step' => 'new']);
    $this->postJson('/office-auth/forgot-password/new', ['password' => 'Owner-new-pass-1', 'password_confirmation' => 'Owner-new-pass-1'])->assertOk();

    Mail::assertSent(PlainMessage::class, fn (PlainMessage $m) => $m->hasTo('kofi@shop.test') && str_contains($m->subjectLine, 'chose a new password'));
    expect($other->fresh()->notifications()->where('data', 'like', '%chose a new password%')->exists())->toBeTrue();
});

it('lets an owner without an authenticator app reset nothing this way', function () {
    $this->postJson('/office-auth/forgot-password', ['login' => $this->owner->email])->assertOk();
    $this->postJson('/office-auth/forgot-password/code', ['code' => mailedCode($this->owner->email)])->assertStatus(422)
        ->assertJson(fn ($j) => $j->where('errors.code.0', fn ($m) => str_contains($m, 'another owner'))->etc());
});

it('asks the people who manage users instead, when the company chose so', function () {
    app(Settings::class)->set(actorFor($this->owner), 'security.password_reset', 'admin');
    $r = $this->postJson('/office-auth/forgot-password', ['login' => 'esi'])->assertOk()->json();
    expect($r['step'])->toBe('asked')->and($this->postJson('/office-auth/forgot-password', ['login' => 'ghost'])->json())->toBe($r);
    Mail::assertNotSent(PlainMessage::class, fn (PlainMessage $m) => $m->hasTo('esi@shop.test'));
    expect($this->owner->fresh()->notifications()->where('data', 'like', '%cannot sign in%')->exists())->toBeTrue()
        ->and(AuditEvent::where('action', 'auth.reset_requested')->exists())->toBeTrue();
});

it('has a person whose password someone else set choose their own at sign-in', function () {
    $this->actingAs(withMfa($this->owner->fresh()));
    $id = $this->postJson('/office-api/users', ['name' => 'Ama New', 'username' => 'ama', 'email' => 'ama@shop.test', 'signin_method' => 'password',
        'security_level' => 2, 'password' => 'Given-by-admin-1', 'must_change_password' => true])->assertOk()->json('user.id');
    expect(User::find($id)->must_change_password)->toBeTrue();
    auth()->logout();
    $this->flushSession();

    $r = $this->postJson('/office-auth/sign-in', ['login' => 'ama', 'password' => 'Given-by-admin-1'])->assertOk()->json();
    expect($r['change_password'] ?? null)->toMatchArray(['name' => 'Ama New'])->and(auth()->check())->toBeFalse();
    $this->postJson('/office-auth/new-password', ['password' => 'Given-by-admin-1', 'password_confirmation' => 'Given-by-admin-1'])->assertStatus(422)->assertJsonValidationErrors('password');
    $this->postJson('/office-auth/new-password', ['password' => 'Ama-own-choice-1', 'password_confirmation' => 'Ama-own-choice-1'])->assertOk()->assertJson(['signed_in' => true]);
    expect(auth()->id())->toBe($id)->and(User::find($id)->must_change_password)->toBeFalse()
        ->and(AuditEvent::where('action', 'user.password_chosen')->where('actor_id', $id)->exists())->toBeTrue();
});
