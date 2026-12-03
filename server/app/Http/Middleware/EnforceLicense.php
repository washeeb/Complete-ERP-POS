<?php

namespace App\Http\Middleware;

use App\Domain\Licensing\LicenseManager;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * license:output — printing and downloads stop when the licence is read-only (owner decision 2026-10-15: no output at all).
 */
class EnforceLicense
{
    public function handle(Request $request, Closure $next, string $mode = 'output'): Response
    {
        // The back office sends everyone to its licence page itself until the installation is activated (OfficeController).
        $license = app(LicenseManager::class);
        if (! $license->canOutput()) {
            $s = $license->status();

            return response()->view('license.blocked', ['message' => $s['message']], 423);
        }

        return $next($request);
    }
}
