<?php

namespace App\Security;

use App\Models\User;
use App\Support\Ui\PanelBrand;
use Closure;
use Illuminate\Cache\Lock;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use PragmaRX\Google2FAQRCode\Google2FA;
use SensitiveParameter;

/**
 * Two-factor sign-in with an authenticator app (classic removal part 5): what the classic panel's own provider did, so
 * every secret, recovery code and replay record already saved keeps working unchanged:
 *   - a 16-character secret, kept encrypted on the person (users.app_authentication_secret);
 *   - 8 recovery codes, each "10 letters-10 letters", kept hashed; each works once;
 *   - a code is accepted within 8 periods either side (4 minutes), and once accepted no earlier or equal code works
 *     again (the last accepted period is kept in the cache under the panel's same keys).
 */
final class AuthenticatorApp
{
    public const ID = 'app';

    public const RECOVERY_CODES = 8;

    public const WINDOW = 8;

    public function __construct(private Google2FA $google2fa) {}

    public function isEnabled(User $user): bool
    {
        return filled($user->getAppAuthenticationSecret());
    }

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(16);
    }

    /** The picture to scan: the company's name and the person's e-mail, as the app will show them. */
    public function qrCodeDataUri(User $user, #[SensitiveParameter] string $secret): string
    {
        $qr = $this->google2fa->getQRCodeInline(strip_tags(PanelBrand::name()), $user->getAppAuthenticationHolderName(), $secret);

        return str_starts_with($qr, 'data:') ? $qr : 'data:image/svg+xml;base64,'.base64_encode($qr);
    }

    /** @return list<string> */
    public function generateRecoveryCodes(): array
    {
        return array_map(fn () => Str::random(10).'-'.Str::random(10), range(1, self::RECOVERY_CODES));
    }

    /** @param  list<string>|null  $codes */
    public function saveRecoveryCodes(User $user, #[SensitiveParameter] ?array $codes): void
    {
        $user->saveAppAuthenticationRecoveryCodes($codes === null ? null : array_map(fn (string $c) => Hash::make($c), $codes));
    }

    /** The code the app shows now (tests). */
    public function currentCode(#[SensitiveParameter] string $secret): string
    {
        return $this->google2fa->getCurrentOtp($secret);
    }

    /**
     * Whether the code is right for the secret. With $once, a code (and every earlier one) is accepted only once:
     * someone who saw it cannot use it again.
     */
    public function verifyCode(#[SensitiveParameter] string $code, #[SensitiveParameter] string $secret, bool $once = false): bool
    {
        if (! $once) {
            return (bool) $this->google2fa->verifyKey($secret, $code, self::WINDOW);
        }
        // The panel's keys, so a code used just before an update cannot be used again just after it.
        $key = 'filament:auth:app_authentication:code:'.hash('sha256', $secret);
        $legacy = 'filament.app_authentication_codes.'.md5($secret);

        return $this->withLock("{$key}:lock", function (?Lock $lock, Repository $cache) use ($key, $legacy, $code, $secret): bool {
            $last = $this->lastAccepted($cache, $key, $legacy);
            if ($last === false) {
                return false;
            }
            $period = $this->google2fa->verifyKeyNewer($secret, $code, $last ?? $this->google2fa->getTimestamp() - self::WINDOW - 1, self::WINDOW);
            if ($period === false) {
                return false;
            }
            $last = $this->lastAccepted($cache, $key, $legacy);
            if ($last === false || ($last !== null && $period <= $last) || ($lock !== null && ! $lock->isOwnedByCurrentProcess())) {
                return false;
            }

            return $cache->forever($legacy, $period) && $cache->forever($key, $period);
        });
    }

    /** A recovery code: right and not used yet; it is then used up. */
    public function verifyRecoveryCode(User $user, #[SensitiveParameter] string $code): bool
    {
        $lock = 'filament:auth:app_authentication:recovery_codes:'.hash('sha256', implode('', array_map(fn (string $s) => strlen($s).':'.$s, [$user::class, (string) $user->getAuthIdentifier()]))).':lock';

        return $this->withLock($lock, fn (?Lock $held) => DB::transaction(function () use ($user, $code, $held): bool {
            $locked = User::whereKey($user->getKey())->lockForUpdate()->first();
            $left = [];
            $ok = false;
            foreach ($locked?->getAppAuthenticationRecoveryCodes() ?? [] as $hash) {
                if (! $ok && Hash::check($code, $hash)) {
                    $ok = true;

                    continue;
                }
                $left[] = $hash;
            }
            if (! $ok || ($held !== null && ! $held->isOwnedByCurrentProcess())) {
                return false;
            }
            $locked->saveAppAuthenticationRecoveryCodes($left);
            $user->setRawAttributes($locked->getAttributes(), true);

            return true;
        }));
    }

    private function lastAccepted(Repository $cache, string ...$keys): int|false|null
    {
        $last = null;
        foreach ($keys as $k) {
            $t = $cache->get($k);
            if (is_string($t) && ctype_digit($t)) {
                $t = (int) $t;
            }
            if ($t === null) {
                continue;
            }
            if (! is_int($t)) {
                return false;
            }
            $last = $last === null ? $t : max($last, $t);
        }

        return $last;
    }

    /** @param  Closure(?Lock, Repository): bool  $run */
    private function withLock(string $name, Closure $run): bool
    {
        /** @var Repository $cache */
        $cache = Cache::store();
        $store = $cache->getStore();
        $lock = $store instanceof LockProvider ? $store->lock($name, 60) : null;
        if (! $lock instanceof Lock) {
            return $run(null, $cache);
        }

        return $lock->block(10, fn () => $run($lock, $cache));
    }
}
