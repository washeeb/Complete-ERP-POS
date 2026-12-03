<?php

namespace App\Http\Middleware;

use App\Domain\Access\SignInGuard;
use App\Domain\Support\Actor;
use App\Domain\Support\AuditLog;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * IT Admin and SyncLytics support are signed out after 15 minutes without a click or key (owner decision 2026-11-13): an
 * unattended screen with the technical side open is the easiest way in. The page's own background refreshes (the bell
 * every 30 seconds) are not activity. resources/views/access/idle.blade.php signs the open page out on time too.
 *
 * The new back office (/office, /office-api) sends with every request how long ago the person last clicked or typed
 * (INPUT_AGE_HEADER, seconds; pos/office/src/idle.ts): its last use is then that moment, so its own refreshes keep
 * nobody signed in. A request without it (a page opened) counts as use. It is told it was signed out with a 401
 * (error signed_out_idle), and an /office page opened after the limit goes to its sign-in page.
 */
final class SignOutWhenIdle
{
    public const SESSION_KEY = 'erp.active_at';

    public const INPUT_AGE_HEADER = 'X-Zx-Input-Age';

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();
        if (! $user instanceof User || ! SignInGuard::isStrict($user)) {
            return $next($request);
        }
        $session = $request->session();
        $now = now()->getTimestamp();
        $last = (int) $session->get(self::SESSION_KEY, 0);
        $age = self::inputAge($request);
        if ($age !== null) {
            $last = max($last, $now - $age); // the new back office: its last click or key, however often it refreshes itself
        }
        if ($last && $now - $last > SignInGuard::IDLE_MINUTES * 60) {
            DB::transaction(fn () => app(AuditLog::class)->record(Actor::user($user, 'web'), 'auth.idle_signed_out', $user, [], 'No click or key for '.SignInGuard::IDLE_MINUTES.' minutes'));
            Auth::guard('web')->logout();
            $session->invalidate();
            $session->regenerateToken();
            if ($request->hasHeader('X-Livewire')) {
                abort(419); // the page says "You were signed out" (layout/connection-notices)
            }
            if ($request->is('office-api/*') || $request->expectsJson()) {
                return response()->json(['error' => 'signed_out_idle', 'detail' => 'You were signed out after '.SignInGuard::IDLE_MINUTES.' minutes without use.'], 401);
            }

            return redirect()->guest($request->is('office', 'office/*') ? route('office.sign-in-page', absolute: false) : Filament::getPanel('admin')->getLoginUrl());
        }
        if ($age !== null || ! $last || self::isActivity($request)) {
            $session->put(self::SESSION_KEY, $age !== null ? $last : $now);
        }

        return $next($request);
    }

    /** Seconds since the new back office's last click or key, when it says (never negative); null when it does not. */
    public static function inputAge(Request $request): ?int
    {
        $v = $request->header(self::INPUT_AGE_HEADER);

        return is_string($v) && ctype_digit($v) ? (int) $v : null;
    }

    /** A page opened, or something the person did on it; not a background refresh (only "$refresh" calls, nothing typed). */
    public static function isActivity(Request $request): bool
    {
        if (! $request->hasHeader('X-Livewire')) {
            return true;
        }
        foreach ((array) $request->input('components', []) as $c) {
            if (! empty($c['updates'])) {
                return true;
            }
            foreach ((array) ($c['calls'] ?? []) as $call) {
                if (($call['method'] ?? '') !== '$refresh') {
                    return true;
                }
            }
        }

        return false;
    }
}
