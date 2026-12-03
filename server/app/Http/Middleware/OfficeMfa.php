<?php

namespace App\Http\Middleware;

use App\Domain\Support\Actor;
use App\Domain\Support\AuditLog;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * The same two-factor rule as the current back office (EnsureMfaForLevel) for the new one: someone whose account needs
 * two-factor sign-in, and has none set up, is sent to set it up first. The page itself is redirected; its calls are
 * refused with where to go (the new back office then opens that page), so nothing is used without it.
 *
 * First, as the classic panel did on every request: an account that may no longer use the back office (switched off,
 * or the support account the company turned off) is signed out at once, not only at its next sign-in.
 */
class OfficeMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if ($user instanceof User && ! $user->canUseBackOffice()) {
            return self::signOut($request, $user);
        }
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        if ($request->is('office/two-factor-setup')) {
            return $next($request); // the page that sets it up
        }
        $passed = false;
        $out = app(EnsureMfaForLevel::class)->handle($request, function ($r) use ($next, &$passed) {
            $passed = true;

            return $next($r);
        });
        if ($passed || ! $out instanceof RedirectResponse) {
            return $out;
        }
        // Set it up on the new back office's own page (part 41).
        if (! $request->expectsJson()) {
            return redirect('/office/two-factor-setup');
        }

        return response()->json(['error' => 'mfa_setup', 'detail' => 'Your account needs two-factor sign-in. Set it up first.', 'url' => '/office/two-factor-setup'], 403);
    }

    private static function signOut(Request $request, User $user): Response
    {
        DB::transaction(fn () => app(AuditLog::class)->record(Actor::user($user, 'web'), 'auth.signed_out_no_access', $user, [], 'The account may no longer use the back office'));
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        if ($request->is('office-api/*') || $request->expectsJson()) {
            return response()->json(['error' => 'signed_out', 'detail' => 'This account may no longer use the back office.'], 401); // the app opens sign-in
        }

        return redirect()->route('office.sign-in-page');
    }
}
