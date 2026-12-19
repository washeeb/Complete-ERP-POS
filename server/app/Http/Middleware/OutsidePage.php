<?php

namespace App\Http\Middleware;

use App\Support\IndustryContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A page for customers or suppliers (the online shop, the trade and supplier portals, links in messages). It is the same
 * for everybody: staff signed in to the back office in the same browser must not narrow it to their own industry, which
 * hid groups, deals and even the customer (walk-through, 2026-12-19). The page's own controller decides what is shown.
 */
final class OutsidePage
{
    public function handle(Request $request, Closure $next): Response
    {
        $request->attributes->set(IndustryContext::OUTSIDE, true);

        return $next($request);
    }
}
