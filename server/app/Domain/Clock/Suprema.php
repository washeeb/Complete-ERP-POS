<?php

namespace App\Domain\Clock;

use App\Domain\Support\Actor;
use App\Models\ClockDevice;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Suprema terminals through the site's BioStar 2 server (its "New Local API"): this server signs in
 * (POST /api/login, the session comes back in the bs-session-id header) and asks for the event log since the last
 * fetch (POST /api/events/search, times in UTC, oldest first). One BioStar 2 server stands for every Suprema reader
 * at the site, so it is added as one device.
 *
 * An event naming a person (user_id.user_id) whose code is in the verified or identified groups is a scan; its T&A key
 * (tna_key 1-6: check in, check out, break start and end, meal start and end) gives in or out. Built from Suprema's
 * published support articles; the code groups and where the person's number sits in an event are not in those
 * articles and are checked on the first real server (off until proven, like every brand).
 */
final class Suprema
{
    public const LIMIT = 500;

    /** Event code groups meaning someone was recognised: 0x1000-0x10FF verified (1:1), 0x1300-0x13FF identified (1:N). */
    public const SUCCESS = [[0x1000, 0x10FF], [0x1300, 0x13FF]];

    /** tna_key => our state. */
    public const STATES = ['1' => 'in', '2' => 'out', '3' => 'break_out', '4' => 'break_in', '5' => 'break_out', '6' => 'break_in'];

    public function __construct(private readonly ClockService $clock) {}

    /** Ask the BioStar 2 server for the events since the last ones. Returns the scans received. */
    public function fetch(ClockDevice $d, ?CarbonImmutable $until = null): int
    {
        $until ??= CarbonImmutable::now();
        $from = $d->fetched_until ? CarbonImmutable::parse($d->fetched_until)->subMinutes(10) : $until->subDays(3);
        $scans = [];
        try {
            $http = $this->session($d);
            for ($round = 0; $round < 20; $round++) { // the API pages by time: start again from the last event seen
                $r = $http->post($this->url($d, '/api/events/search'), ['Query' => ['limit' => self::LIMIT,
                    'conditions' => [['column' => 'datetime', 'operator' => 3, 'values' => [self::utc($from), self::utc($until)]]],
                    'orders' => [['column' => 'datetime', 'descending' => false]]]]);
                self::check($r->json('Response.code'), $r->status());
                $rows = (array) $r->json('EventCollection.rows', []);
                foreach ($rows as $e) {
                    if (is_array($e) && ($s = self::scan($e))) {
                        $scans[] = $s;
                    }
                }
                $last = $rows ? CarbonImmutable::parse((string) (end($rows)['datetime'] ?? '')) : null;
                if (count($rows) < self::LIMIT || ! $last || ! $last->isAfter($from)) {
                    break;
                }
                $from = $last;
            }
        } catch (ConnectionException $e) {
            $d->forceFill(['status' => 'error', 'last_error' => 'Cannot reach the BioStar 2 server at '.$this->url($d, '').'.'])->saveQuietly();
            throw $e;
        } catch (Throwable $e) {
            $d->forceFill(['status' => 'error', 'last_error' => mb_substr($e->getMessage(), 0, 500)])->saveQuietly();
            throw $e;
        }
        if ($scans) {
            $this->clock->record(Actor::system($d->tenant_id, $d->name, 'device'), $d, $d->branch_id, $scans);
        }
        $d->forceFill(['fetched_until' => $until])->saveQuietly();
        ClockService::seen($d);

        return count($scans);
    }

    /** Test the connection: the BioStar 2 server accepts the user and password. */
    public function about(ClockDevice $d): array
    {
        $this->session($d);
        ClockService::seen($d, ['server' => 'BioStar 2']);

        return ['server' => 'BioStar 2'];
    }

    /** One event as a scan, when it names a person who was recognised. */
    public static function scan(array $e): ?array
    {
        $user = $e['user_id'] ?? null;
        $no = trim((string) (is_array($user) ? ($user['user_id'] ?? '') : ($user ?? '')));
        $code = (int) ($e['event_type_id']['code'] ?? $e['event_type_id'] ?? 0);
        if ($no === '' || empty($e['datetime']) || ! self::recognised($code)) {
            return null;
        }
        try {
            $at = CarbonImmutable::parse((string) $e['datetime'], 'UTC');
        } catch (Throwable) {
            return null;
        }
        $key = isset($e['tna_key']) ? (string) $e['tna_key'] : '';

        return ['clock_no' => $no, 'at' => $at, 'state' => self::STATES[$key] ?? null, 'code' => (string) $code,
            'name' => is_array($user) ? ($user['name'] ?? null) : null];
    }

    public static function recognised(int $code): bool
    {
        foreach (self::SUCCESS as [$lo, $hi]) {
            if ($code >= $lo && $code <= $hi) {
                return true;
            }
        }

        return false;
    }

    private function session(ClockDevice $d): PendingRequest
    {
        $r = $this->http($d)->post($this->url($d, '/api/login'), ['User' => ['login_id' => (string) $d->username, 'password' => (string) $d->secret]]);
        $session = $r->header('bs-session-id');
        if (! $r->successful() || $session === '') {
            throw new RuntimeException(in_array($r->status(), [400, 401], true) || $r->json('Response.code') === '101'
                ? 'The BioStar 2 server refused the user name or password.' : 'The BioStar 2 server answered '.$r->status().'.');
        }

        return $this->http($d)->withHeaders(['bs-session-id' => $session]);
    }

    private static function check(mixed $code, int $status): void
    {
        if ($status >= 400 || ($code !== null && (string) $code !== '0')) {
            throw new RuntimeException('The BioStar 2 server answered '.$status.($code !== null ? " (code {$code})" : '').'.');
        }
    }

    private static function utc(CarbonImmutable $t): string
    {
        return $t->utc()->format('Y-m-d\TH:i:s.v\Z');
    }

    private function http(ClockDevice $d): PendingRequest
    {
        $http = Http::timeout(20)->connectTimeout(5)->acceptJson()->asJson();

        // A BioStar 2 server in the building usually has its own (self-signed) certificate: trusted only inside the network.
        return self::inBuilding((string) $d->host) ? $http->withoutVerifying() : $http;
    }

    private function url(ClockDevice $d, string $path): string
    {
        $host = preg_replace('#^https?://#', '', rtrim((string) $d->host, '/'));

        return 'https://'.$host.($d->port && $d->port !== 443 ? ':'.$d->port : '').$path;
    }

    /** A private (in the building) address: 10.x, 172.16-31.x, 192.168.x or a name without dots. */
    public static function inBuilding(string $host): bool
    {
        $h = strtolower((string) parse_url(str_contains($host, '://') ? $host : 'https://'.$host, PHP_URL_HOST));
        if ($h === '') {
            return false;
        }
        if (filter_var($h, FILTER_VALIDATE_IP)) {
            return ! filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
        }

        return ! str_contains($h, '.') || str_ends_with($h, '.local') || str_ends_with($h, '.lan');
    }
}
