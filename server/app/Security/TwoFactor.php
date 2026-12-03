<?php

namespace App\Security;

use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A person's second step at sign-in (classic removal part 5, as the classic panel chose it): the authenticator app when
 * they set one up, then a code by WhatsApp or e-mail when their administrator chose "Password and a code". The first one
 * they have is asked for; they may switch to another they have. At most 5 wrong codes, then a wait.
 */
final class TwoFactor
{
    public const TRIES = 5;

    public const LABELS = [AuthenticatorApp::ID => 'Authenticator app', SignInCode::ID => 'Code by WhatsApp or e-mail'];

    /** @return array<string, AuthenticatorApp|SignInCode> the ways this person has, first one first */
    public static function enabled(User $user): array
    {
        $out = [];
        if (($app = app(AuthenticatorApp::class))->isEnabled($user)) {
            $out[AuthenticatorApp::ID] = $app;
        }
        if (($code = app(SignInCode::class))->isEnabled($user)) {
            $out[SignInCode::ID] = $code;
        }

        return $out;
    }

    public static function has(User $user): bool
    {
        return self::enabled($user) !== [];
    }

    /** The way asked for first; a code by message is sent now. */
    public static function start(User $user): ?string
    {
        $first = array_key_first(self::enabled($user));
        if ($first === SignInCode::ID) {
            app(SignInCode::class)->send($user);
        }

        return $first;
    }

    public static function tooManyTries(User $user): ?int
    {
        return RateLimiter::tooManyAttempts(self::key($user), self::TRIES) ? RateLimiter::availableIn(self::key($user)) : null;
    }

    public static function tried(User $user): void
    {
        RateLimiter::hit(self::key($user));
    }

    private static function key(User $user): string
    {
        return 'office:two-factor:'.$user->getAuthIdentifier();
    }
}
