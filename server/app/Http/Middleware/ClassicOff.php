<?php

namespace App\Http\Middleware;

use App\Support\OfficeUrl;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The classic back office (/admin) is gone (owner 2026-12-02, classic removal): a saved link, a bookmark or a phone's
 * shortcut to one of its pages opens that page in the new back office instead (its home when there is none).
 */
class ClassicOff
{
    /** The route of last resort (routes/web.php): a classic page that no longer exists; anything else stays 404. */
    public function fallback(Request $request): Response
    {
        abort_unless($request->isMethodSafe() && $request->is('admin', 'admin/*'), 404);

        return self::redirect($request);
    }

    /** To the classic page's page in the new back office (its home when there is none). */
    public static function redirect(Request $request): Response
    {
        $q = $request->getQueryString();

        return redirect()->away(rtrim(url('/'), '/').(OfficeUrl::from('/'.ltrim($request->path(), '/').($q ? "?{$q}" : '')) ?? '/office/'));
    }
}
