<?php

namespace App\Security;

use App\Domain\Access\AccessService;
use App\Domain\Demo\DemoMode;
use App\Domain\Messaging\Messenger;
use App\Domain\Messaging\Notifier;
use App\Domain\Messaging\Phone;
use App\Domain\Messaging\PhonePush;
use App\Domain\Support\Actor;
use App\Domain\Support\AuditLog;
use App\Mail\PlainMessage;
use App\Models\Tenant;
use App\Models\User;
use App\Notifications\BellNotice;
use App\Support\Settings;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use SensitiveParameter;
use Throwable;

/**
 * "Forgot your username?" and "Forgot your password?" on the back-office sign-in (owner decisions 2026-12-19, free).
 *
 * - The username goes to the phone and e-mail already on the account; nobody learns whether an address is known.
 * - A new password, as the company chooses (Setup → Settings → Security):
 *   - **code** (default): a six-digit code goes to the person's phone (WhatsApp, else SMS) and e-mail. With an
 *     authenticator app on the account, its code is asked too. Owners and SyncLytics support need that second step,
 *     and every other owner and user manager is told.
 *   - **admin**: the people who manage users are told; one of them sets a new password on the account.
 *
 * Every answer is the same whether the person exists or not. The code is kept only as a hash in this browser's session,
 * five tries, three codes in 10 minutes; the message log shows "······" in its place. Not in the sales demo.
 */
final class PasswordReset
{
    public const SETTING = 'security.password_reset';

    public const MODES = ['code' => 'A code to their phone and e-mail (and their authenticator app, if they have one)', 'admin' => 'They ask; someone who manages users sets a new password'];

    private const KEY = 'office.reset';

    private const MINUTES = 10;

    private const TRIES = 5;

    /** The way this company resets passwords (before sign-in on a server with several companies: the default). */
    public static function mode(?string $tenantId): string
    {
        // An unknown login on a one-company server gets that company's way too, so it answers the same as a known one.
        $tenantId ??= Tenant::query()->limit(2)->pluck('id')->pipe(fn ($ids) => $ids->count() === 1 ? $ids->first() : null);
        $m = (string) app(Settings::class)->get(self::SETTING, $tenantId);

        return isset(self::MODES[$m]) ? $m : 'code';
    }

    /** The one account the e-mail or username names that may use the back office, or null. */
    public static function find(string $login): ?User
    {
        $login = mb_strtolower(trim($login));
        $q = User::withoutGlobalScopes()->where('is_active', true)->whereNull('archived_at');
        $users = str_contains($login, '@') ? $q->whereRaw('lower(email) = ?', [$login])->limit(2)->get() : $q->whereRaw('lower(username) = ?', [$login])->limit(2)->get();
        $user = $users->count() === 1 ? $users->first() : null;

        return $user && $user->canUseBackOffice() ? $user : null;
    }

    private static function notInDemo(): void
    {
        if (DemoMode::on()) {
            throw new DomainException('In the demo, passwords stay as they are, so everyone can sign in. Choose a person under "Demo: sign in as".');
        }
    }

    /** Forgot the username: it goes to each account with that e-mail address or phone number. */
    public function sendUsername(string $login): void
    {
        self::notInDemo();
        $login = trim($login);
        $key = 'office-forgot-username:'.sha1(mb_strtolower($login));
        if (RateLimiter::tooManyAttempts($key, 3)) {
            return; // the same answer: nobody can tell this from a sent message
        }
        RateLimiter::hit($key, 3600);
        $q = User::withoutGlobalScopes()->where('is_active', true)->whereNull('archived_at');
        if (str_contains($login, '@')) {
            $q->whereRaw('lower(email) = ?', [mb_strtolower($login)]);
        } elseif (Phone::looksValid($login)) {
            $q->whereIn('phone', array_unique([$login, Phone::international($login)]));
        } else {
            return;
        }
        foreach ($q->limit(5)->get() as $u) {
            if (! $u->canUseBackOffice()) {
                continue;
            }
            $company = Tenant::find($u->tenant_id)?->name ?? config('app.name');
            $this->send($u, 'signin_username', ['name' => $u->name, 'username' => $u->username, 'company' => $company, 'link' => url('/office/sign-in')], null);
            DB::transaction(fn () => app(AuditLog::class)->record(Actor::user($u, 'web'), 'auth.username_sent', $u, []));
        }
    }

    /**
     * Forgot the password, step 1: send a code (or, where the company chose so, tell the people who manage users).
     * Returns "code" or "admin": which page comes next. An unknown login gets the same as a known one.
     */
    public function start(string $login): string
    {
        self::notInDemo();
        $user = self::find($login);
        $mode = self::mode($user?->tenant_id);
        session()->forget(self::KEY);
        if ($mode === 'admin') {
            if ($user) {
                $this->askAdmins($user);
            }

            return 'admin';
        }
        if (! $user) { // a fake entry, so a code typed for it is simply "not right"
            session()->put(self::KEY, ['id' => null, 'hash' => null, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp(), 'tries' => 0, 'step' => 'code']);

            return 'code';
        }
        $key = "password-reset:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw new DomainException('Too many codes were sent. Wait 10 minutes and try again.');
        }
        RateLimiter::hit($key, self::MINUTES * 60);
        $code = str_pad((string) random_int(0, 999_999), 6, '0', STR_PAD_LEFT);
        session()->put(self::KEY, ['id' => $user->id, 'hash' => Hash::make($code), 'until' => now()->addMinutes(self::MINUTES)->getTimestamp(), 'tries' => 0, 'step' => 'code']);
        $company = Tenant::find($user->tenant_id)?->name ?? config('app.name');
        $this->send($user, 'password_reset_code', ['code' => $code, 'company' => $company, 'minutes' => self::MINUTES], $code);
        DB::transaction(fn () => app(AuditLog::class)->record(Actor::user($user, 'web'), 'auth.reset_code_sent', $user, []));

        return 'code';
    }

    /** To the person's phone (WhatsApp, else SMS) and e-mail; the code never stays in the message log. */
    private function send(User $user, string $template, array $vars, #[SensitiveParameter] ?string $secret): void
    {
        try {
            $sent = app(Messenger::class)->toCustomer($user->tenant_id, $template, $user->phone, $user->email, $vars, 'Signing in', 'Sign-in page');
        } catch (Throwable) {
            $sent = [];
        }
        foreach ($sent as $m) {
            if ($secret !== null) {
                $m->forceFill(['body' => str_replace($secret, '······', $m->body), 'params' => [], 'next_attempt_at' => null])->save();
            }
        }
    }

    /** The company chose "ask an administrator": the people who manage users are told (once in 30 minutes). */
    private function askAdmins(User $user): void
    {
        $key = "password-reset-ask:{$user->id}";
        if (RateLimiter::tooManyAttempts($key, 1)) {
            return;
        }
        RateLimiter::hit($key, 1800);
        app(Notifier::class)->toPermission($user->tenant_id, 'admin.users.manage', null, "{$user->name} cannot sign in",
            'They asked for a new password. Open their account in People → Users and set one; they choose their own when they next sign in.',
            "/office/users/{$user->id}", [$user->id], topic: 'security');
        DB::transaction(fn () => app(AuditLog::class)->record(Actor::user($user, 'web'), 'auth.reset_requested', $user, []));
    }

    /** @return array{user: ?User, step: string}|null the reset under way in this browser */
    public function pending(): ?array
    {
        $p = session(self::KEY);
        if (! is_array($p) || ($p['until'] ?? 0) < now()->getTimestamp()) {
            session()->forget(self::KEY);

            return null;
        }
        $user = $p['id'] ? User::withoutGlobalScopes()->find($p['id']) : null;

        return ['user' => $user, 'step' => (string) $p['step']];
    }

    private function tried(array $p): void
    {
        $p['tries']++;
        $p['tries'] >= self::TRIES ? session()->forget(self::KEY) : session()->put(self::KEY, $p);
    }

    /**
     * Step 2: the code that was sent. Returns the next step: "second" (their authenticator app) or "new" (choose the
     * password). An owner or support account without an authenticator app cannot go on this way.
     */
    public function checkCode(#[SensitiveParameter] string $code): string
    {
        $p = session(self::KEY);
        if (! is_array($p) || ($p['until'] ?? 0) < now()->getTimestamp() || ($p['step'] ?? '') !== 'code') {
            throw new DomainException('This step has expired. Ask for a new code.');
        }
        if (! $p['id'] || ! $p['hash'] || ! Hash::check(preg_replace('/\D/', '', $code), $p['hash'])) {
            $this->tried($p);
            throw new DomainException(($p['tries'] + 1) >= self::TRIES ? 'That code is not right. Ask for a new one.' : 'That code is not right. Enter the code from the message.');
        }
        $user = User::withoutGlobalScopes()->find($p['id']);
        if (! $user || ! $user->canUseBackOffice()) {
            session()->forget(self::KEY);
            throw new DomainException('This step has expired. Ask for a new code.');
        }
        $app = app(AuthenticatorApp::class);
        $hasApp = $app->isEnabled($user);
        if (! $hasApp && $user->security_level >= SecurityLevel::Owner->value) {
            session()->forget(self::KEY);
            throw new DomainException('An owner account needs its authenticator app to choose a new password here. Ask another owner or SyncLytics support to set one.');
        }
        $p['step'] = $hasApp ? 'second' : 'new';
        $p['tries'] = 0;
        $p['until'] = now()->addMinutes(self::MINUTES)->getTimestamp();
        session()->put(self::KEY, $p);

        return $p['step'];
    }

    /** Step 3, with an authenticator app on the account: its code, or a recovery code. */
    public function checkSecond(#[SensitiveParameter] ?string $code, #[SensitiveParameter] ?string $recovery): void
    {
        $p = session(self::KEY);
        if (is_array($p) && ($p['step'] ?? '') === 'code' && ($p['until'] ?? 0) >= now()->getTimestamp()) {
            throw new DomainException('Enter the code from the message first.');
        }
        $user = is_array($p) && ($p['step'] ?? '') === 'second' && ($p['until'] ?? 0) >= now()->getTimestamp() ? User::withoutGlobalScopes()->find($p['id']) : null;
        if (! $user) {
            session()->forget(self::KEY);
            throw new DomainException('This step has expired. Ask for a new code.');
        }
        $app = app(AuthenticatorApp::class);
        $code = preg_replace('/\s+/', '', (string) $code);
        $ok = filled($recovery) ? $app->verifyRecoveryCode($user, trim((string) $recovery))
            : $code !== '' && $app->verifyCode($code, (string) $user->getAppAuthenticationSecret(), once: true);
        if (! $ok) {
            $this->tried($p);
            throw new DomainException(filled($recovery) ? 'That recovery code is not right, or was already used.' : 'That code is not right. Enter the code your app shows now.');
        }
        $p['step'] = 'new';
        $p['until'] = now()->addMinutes(self::MINUTES)->getTimestamp();
        session()->put(self::KEY, $p);
    }

    /** Last step: the new password. The person then signs in with it as usual. */
    public function choose(#[SensitiveParameter] string $password): User
    {
        $p = session(self::KEY);
        $user = is_array($p) && ($p['step'] ?? '') === 'new' && ($p['until'] ?? 0) >= now()->getTimestamp() ? User::withoutGlobalScopes()->find($p['id']) : null;
        if (is_array($p) && ($p['until'] ?? 0) >= now()->getTimestamp() && in_array($p['step'] ?? '', ['code', 'second'], true)) {
            throw new DomainException($p['step'] === 'code' ? 'Enter the code from the message first.' : 'Enter the code from your authenticator app first.');
        }
        if (! $user || ! $user->canUseBackOffice()) {
            session()->forget(self::KEY);
            throw new DomainException('This step has expired. Ask for a new code.');
        }
        app(AccessService::class)->setOwnPassword($user, $password, 'user.password_reset');
        session()->forget(self::KEY);
        $this->told($user);

        return $user;
    }

    /** The person is told by e-mail; for an owner or support account, every other owner and user manager too. */
    private function told(User $user): void
    {
        $company = Tenant::find($user->tenant_id)?->name ?? config('app.name');
        try {
            Mail::to($user->email)->send(new PlainMessage('Your password was changed',
                "Your password for {$company} was changed on the sign-in page at ".now()->format('j M Y H:i').'. If this was not you, tell your manager or administrator at once.'));
        } catch (Throwable) {
            // the change stands; the audit log keeps it
        }
        if ($user->security_level < SecurityLevel::Owner->value) {
            return;
        }
        // Every other owner and everyone who manages users: on the bell, their phone and by e-mail, whatever their settings.
        $authz = app(Authorizer::class);
        $others = User::withoutGlobalScopes()->where('tenant_id', $user->tenant_id)->where('is_active', true)->whereKeyNot($user->id)->get()
            ->filter(fn (User $o) => $o->security_level >= SecurityLevel::Owner->value || $authz->allowsAnywhere($o, 'admin.users.manage'))->values();
        if ($others->isEmpty()) {
            return;
        }
        $title = "{$user->name} chose a new password";
        $body = "{$user->name} ({$user->username}) chose a new password on the sign-in page, with a code and their authenticator app. If this was not them, switch the account off in People → Users.";
        BellNotice::send($others, $title, $body, "/office/users/{$user->id}");
        app(PhonePush::class)->send($others, $title, $body, "/office/users/{$user->id}", 'security');
        foreach ($others as $o) {
            try {
                Mail::to($o->email)->send(new PlainMessage($title, $body));
            } catch (Throwable) {
                // the bell has it
            }
        }
    }
}
