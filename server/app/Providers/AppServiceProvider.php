<?php

namespace App\Providers;

use App\Domain\Access\SignInGuard;
use App\Domain\Access\SupportAccount;
use App\Domain\Demo\DemoMode;
use App\Domain\Licensing\Edition;
use App\Domain\Modules\EnabledModules;
use App\Domain\Support\Actor;
use App\Domain\Support\AuditLog;
use App\Domain\Sync\Transport\HttpSyncTransport;
use App\Domain\Sync\Transport\SyncTransport;
use App\Http\Middleware\RecordSlowRequests;
use App\Models\User;
use App\Modules\ModuleParts;
use App\Modules\ModuleRegistry;
use App\Security\Authorizer;
use App\Support\RequestMemo;
use App\Support\Settings;
use App\Support\TenantContext;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Console\ServeCommand;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RecordSlowRequests::class); // terminate() reads what handle() measured
        $this->app->singleton(ModuleRegistry::class, fn () => new ModuleRegistry(config('erp.modules_path')));
        $this->app->singleton(ModuleParts::class, fn () => new ModuleParts(config('erp.modules_path')));
        // Request-scoped: memoised grants and settings never leak between requests or queue jobs.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(Authorizer::class);
        $this->app->scoped(Settings::class);
        $this->app->scoped(EnabledModules::class);
        $this->app->scoped(RequestMemo::class);
        $this->app->bind(SyncTransport::class, HttpSyncTransport::class);
        // `php artisan serve` (development) hands the PHP it starts only a short list of settings; on Windows, without
        // TMP/TEMP that PHP has no temporary folder and every file upload fails ("unable to create a temporary file").
        ServeCommand::$passthroughVariables = array_values(array_unique([...ServeCommand::$passthroughVariables, 'TMP', 'TEMP']));
    }

    public function boot(): void
    {
        if (DemoMode::on()) {
            DemoMode::boot(); // the sales demo: nothing leaves this copy
        }
        Edition::applyBrand(); // an edition copy is named after its edition (ZionEX Pharmacy), unless a reseller renamed it
        $this->commands(ModuleParts::get()->commands()); // industry and add-on modules' artisan commands
        // Back-office sign-ins and sign-outs, with the computer, in the audit log (tills record theirs as pos.login).
        $signIn = function (string $action, $user) {
            if (! $user instanceof User || ! $user->tenant_id || app()->runningInConsole() && ! app()->runningUnitTests()) {
                return;
            }
            DB::transaction(fn () => app(AuditLog::class)->record(Actor::user($user, 'web'), $action, $user));
        };
        Event::listen(Login::class, function (Login $e) use ($signIn) {
            if ($e->guard === 'web') {
                if ($e->user instanceof User) {
                    app(SignInGuard::class)->signedIn($e->user, request()); // a new computer: the owner or IT is told (before this sign-in is recorded)
                }
                $signIn('auth.signed_in', $e->user);
                if ($e->user instanceof User) {
                    app(SupportAccount::class)->signedIn($e->user); // the owner is told each time SyncLytics support signs in
                }
            }
        });
        Event::listen(Logout::class, fn (Logout $e) => $e->guard === 'web' ? $signIn('auth.signed_out', $e->user) : null);
        Event::listen(Failed::class, fn (Failed $e) => $e->guard === 'web' ? $signIn('auth.sign_in_failed', $e->user) : null);

        if (! in_array(config('erp.node.role'), ['hq', 'branch', 'standalone'], true)) {
            throw new \RuntimeException('ERP_NODE_ROLE must be hq, branch or standalone.');
        }

        // Dotted abilities are ERP permissions: $user->can('admin.users.manage', $branch).
        // No target = only a company-wide grant counts. Anything else falls through to policies.
        Gate::before(function ($user, string $ability, array $args) {
            if (! $user instanceof User || ! str_contains($ability, '.')) {
                return null;
            }

            return app(Authorizer::class)->allows($user, $ability, $args[0] ?? null);
        });

        // SyncLytics' licence server only: the licence and invoice printouts, and the SES Licensing app's sync. Their files
        // are left out of client builds (release:build); the /vendor screens are gone (owner 2026-12-03: the app does that).
        if (config('license.server.enabled') && is_file(base_path('routes/vendor.php'))) {
            $this->loadRoutesFrom(base_path('routes/vendor.php'));
            Route::prefix('api/license/sync')->middleware('api')->group(base_path('routes/license-sync.php'));
        }

        RateLimiter::for('public-api', fn (Request $r) => Limit::perMinute(120)->by('api:'.(string) $r->user()?->getKey()));
        RateLimiter::for('device-enroll', fn (Request $r) => Limit::perMinute(5)->by($r->ip()));
        RateLimiter::for('webhooks', fn (Request $r) => Limit::perMinute(300)->by((string) $r->route('channel')));
        RateLimiter::for('clock', fn (Request $r) => Limit::perMinute(240)->by((string) ($r->route('token') ?? $r->query('SN') ?? $r->ip()))); // a device sends a heartbeat every few seconds to a minute, and catches up after an outage
        RateLimiter::for('iot', fn (Request $r) => Limit::perMinute(30)->by((string) $r->route('token'))); // a sensor reports every minute or few; more is a fault or an attack
        RateLimiter::for('node-sync', fn (Request $r) => Limit::perMinute(600)->by($r->header('X-Sync-Node').'|'.$r->ip()));
        RateLimiter::for('wms', fn (Request $r) => Limit::perMinute(300)->by((string) $r->user()?->getKey())); // scanning is bursty
        RateLimiter::for('kds', fn (Request $r) => Limit::perMinute(240)->by((string) $r->user()?->getKey())); // kitchen screens poll every few seconds
        RateLimiter::for('pos-sync', fn (Request $r) => Limit::perMinute(120)->by((string) $r->user()?->getKey()));
        RateLimiter::for('pos-login', fn (Request $r) => [
            Limit::perMinute(10)->by($r->ip()),
            Limit::perMinute(20)->by((string) $r->user()?->getKey()),
        ]);
    }
}
