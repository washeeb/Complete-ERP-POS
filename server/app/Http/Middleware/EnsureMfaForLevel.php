<?php

namespace App\Http\Middleware;

use App\Domain\Access\SignInGuard;
use App\Models\User;
use App\Security\Passkeys\PasskeyLoginController;
use App\Security\TwoFactor;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Two-factor sign-in is required per person, not for everyone: anyone at or above
 * the configured security level (Settings → security.mfa_from_level) must either sign in with
 * a passkey (user-verified) or have an authenticator app set up before using the back office.
 * Owning a passkey is not enough on its own: a password sign-in by someone with a passkey
 * but no authenticator app would otherwise be single-factor.
 */
class EnsureMfaForLevel
{
    public const SET_UP = '/office/two-factor-setup';

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if (! $user instanceof User || ! $user->requiresMfa()) {
            return $next($request);
        }
        if ($request->session()->get(PasskeyLoginController::SESSION_KEY) === $user->id) {
            return $next($request);
        }
        // IT and SyncLytics support: the authenticator app or a passkey, not a WhatsApp or e-mail code alone (a code by
        // message can be intercepted; owner decision 2026-11-13).
        if (SignInGuard::isStrict($user)) {
            return filled($user->app_authentication_secret) ? $next($request) : redirect()->guest(self::SET_UP);
        }
        if (TwoFactor::has($user)) {
            return $next($request);
        }

        return redirect()->guest(self::SET_UP);
    }
}
