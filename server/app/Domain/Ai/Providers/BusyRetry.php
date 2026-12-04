<?php

namespace App\Domain\Ai\Providers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Sleep;

/**
 * A cloud AI service that is busy for a moment ("high demand", overloaded, a gateway hiccup) usually answers a few
 * seconds later (owner, 2026-12-04, after Gemini answered "high demand"). Busy answers are retried after 2 and then 5
 * seconds, or sooner when the service says when (Retry-After, up to 10 seconds). Limits (429), refused keys and wrong
 * requests are not retried: waiting does not change them.
 */
final class BusyRetry
{
    /** HTTP answers that mean "busy, try again": server errors, bad gateway, unavailable, gateway timeout, overloaded. */
    public const BUSY = [500, 502, 503, 504, 529];

    /** Waits before each retry, in milliseconds. */
    public const WAITS = [2000, 5000];

    /**
     * @param  callable(): Response  $send
     * @param  bool  $retry  Setup → Settings → AI "Ask a busy AI service again" (on unless switched off)
     */
    public static function send(callable $send, bool $retry = true): Response
    {
        $r = $send();
        foreach ($retry ? self::WAITS : [] as $wait) {
            if (! self::busy($r)) {
                break;
            }
            $after = $r->header('Retry-After');
            Sleep::for(ctype_digit($after) && (int) $after <= 10 ? (int) $after * 1000 : $wait)->milliseconds();
            $r = $send();
        }

        return $r;
    }

    public static function busy(Response $r): bool
    {
        return in_array($r->status(), self::BUSY, true);
    }
}
