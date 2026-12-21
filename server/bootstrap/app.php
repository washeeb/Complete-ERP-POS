<?php

use App\Domain\Support\AccessDenied;
use App\Domain\Support\DomainException;
use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\BlockSiteCopiers;
use App\Http\Middleware\EnforceLicense;
use App\Http\Middleware\EnsureApiClient;
use App\Http\Middleware\EnsureDeviceToken;
use App\Http\Middleware\EnsureMfaForLevel;
use App\Http\Middleware\RecordSlowRequests;
use App\Http\Middleware\SecurityHeaders;
use App\Support\PlainError;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
        then: fn () => Route::group([], __DIR__.'/../routes/clock.php'), // clock-in devices call /iclock/… (no session)
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Caddy runs on the same machine: trust its X-Forwarded-For so the audit log has the visitor's address, not 127.0.0.1.
        $middleware->trustProxies(at: ['127.0.0.1', '::1']);
        $middleware->encryptCookies(except: ['ses_client']); // set by the desktop till app's own page script, not by Laravel
        $middleware->prepend(AssignRequestId::class);
        $middleware->append(SecurityHeaders::class); // browser protections on every answer
        $middleware->web(append: [BlockSiteCopiers::class]); // website copiers refused, crawling slowed (after the session, to know who is signed in)
        $middleware->prepend(RecordSlowRequests::class); // slow pages, for System → Health
        $middleware->redirectGuestsTo('/office/sign-in'); // printable documents live outside the panel
        $middleware->alias([
            'device.token' => EnsureDeviceToken::class,
            'api.client' => EnsureApiClient::class,
            'erp.mfa' => EnsureMfaForLevel::class,
            'license' => EnforceLicense::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // API error shape: {"error": "stable_code", "detail": "safe explanation"}
        $exceptions->render(function (DomainException $e, Request $request) {
            if ($request->is('api/*')) {
                $status = match (true) {
                    $e instanceof AccessDenied => 403,
                    in_array($e->errorCode, ['invalid_credentials', 'device_revoked', 'enrollment_failed', 'bad_signature'], true) => 401,
                    in_array($e->errorCode, ['pin_locked', 'license_read_only', 'license_missing'], true) => 423,
                    $e->errorCode === 'conflict' => 409,
                    $e->errorCode === 'not_found' => 404,
                    default => 422,
                };

                return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage()] + ($e->data ? ['data' => $e->data] : []), $status);
            }
        });
        // Back-office pages: the person is told what really failed, with the reference to find it in the server log
        // (the new back office's connection.ts shows it). Status errors (signed out, not allowed, updating) keep their own words.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('office-api/*') || config('app.debug') || $e instanceof HttpExceptionInterface || $e instanceof ValidationException
                || $e instanceof AuthenticationException || $e instanceof DomainException) {
                return null;
            }

            return response()->json(['problem' => PlainError::explain($e), 'reference' => $request->attributes->get('request_id')], 500);
        });
    })->create();
