<?php

namespace App\Domain\Demo;

use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\RequestInterface;
use Throwable;

/**
 * This copy is the sales demo (ERP_DEMO=true): nothing leaves it. Its company counts as a practice company
 * (Tenant::isPractice), so GRA, customers, online stores and webhooks hear nothing; here every other way out is shut too.
 * Mobile money requests are played out (MomoProviders). Never on a client's installation.
 * No bar says so on the screens: they look exactly as a client's would (owner 2026-12-25); the sign-in page shows it is the demo.
 */
final class DemoMode
{
    private const SIGN_INS = 'demo_sign_ins';

    public static function on(): bool
    {
        return (bool) config('demo.enabled');
    }

    /** On every start of a demo copy (AppServiceProvider). */
    public static function boot(): void
    {
        $db = (string) config('database.default');
        config(['mail.default' => 'array', 'queue.default' => 'sync', // no queue worker needed on the presenter's computer
            'queue.connections.null' => ['driver' => 'null'],
            "database.connections.{$db}.search_path" => DemoSwap::PATH]);
        Http::globalMiddleware(static fn (callable $next) => static fn (RequestInterface $request, array $options) => self::mayCall($request->getUri()->getHost())
            ? $next($request, $options)
            : throw new ConnectException('Sales demo: no outside system is called.', $request)); // handled everywhere as "could not be reached"
    }

    /** Only the AI assistant's provider, the licence server and this computer (config/demo.php). */
    public static function mayCall(string $host): bool
    {
        return in_array(strtolower(trim($host, '[]')), array_map(fn ($h) => strtolower(trim($h)), (array) config('demo.allow_hosts')), true);
    }

    /** The presenter's own computer, not a server others can reach. */
    public static function isLocal(string $host): bool
    {
        return in_array(trim($host, '[]'), ['localhost', '127.0.0.1', '::1'], true) || str_ends_with($host, '.localhost') || str_ends_with($host, '.test');
    }

    /** @param  list<array{who: string, username: string, pin: ?string, where: string}>  $people */
    public static function rememberSignIns(array $people): void
    {
        DB::table('system_meta')->updateOrInsert(['key' => self::SIGN_INS], ['value' => json_encode($people), 'updated_at' => now()]);
    }

    /**
     * The demo's people and their password, for its sign-in page. On the presenter's own computer, or where
     * ERP_DEMO_SHOW_SIGN_INS says so: a hosted demo open to the internet does not hand out its password by itself.
     *
     * @return array{password: string, people: list<array{who: string, username: string, pin: ?string, where: string}>, tills: list<array{code: string, name: string}>}|null
     */
    public static function signIns(string $host): ?array
    {
        if (! self::on() || ! (config('demo.show_sign_ins') ?? self::isLocal($host))) {
            return null;
        }
        try {
            $people = json_decode((string) DB::table('system_meta')->where('key', self::SIGN_INS)->value('value'), true);
        } catch (Throwable) {
            return null;
        }

        return $people ? ['password' => (string) config('demo.password'), 'people' => $people, 'tills' => DemoTill::branches()] : null;
    }
}
