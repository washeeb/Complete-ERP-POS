<?php

namespace App\Domain\Clock;

use App\Domain\Support\Actor;
use App\Models\ClockDevice;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Anviz terminals through CrossChex Cloud, Anviz's own online service the devices report to. This server asks it for
 * the attendance records since the last fetch with the account's API key and secret (Developer mode, which Anviz
 * switches on for the account): a token (authorize.token / token), then attendance.record / getrecord page by page.
 * Works from anywhere with internet. One account is one "device" here, standing for all its terminals.
 *
 * Built from what Anviz's staff published on the Anviz community forum. What checktype means is not published, so
 * in / out comes from the order of the day; the code is kept on each scan to check on the first real account (off
 * until proven, like every brand).
 */
final class Anviz
{
    public const HOST = 'api.ap.crosschexcloud.com';

    public const PER_PAGE = 100;

    public function __construct(private readonly ClockService $clock) {}

    /** Ask CrossChex Cloud for the records since the last ones. Returns the scans received. */
    public function fetch(ClockDevice $d, ?CarbonImmutable $until = null): int
    {
        $until ??= CarbonImmutable::now();
        $from = $d->fetched_until ? CarbonImmutable::parse($d->fetched_until)->subMinutes(10) : $until->subDays(3);
        $scans = [];
        try {
            $token = $this->token($d);
            for ($page = 1; $page <= 200; $page++) {
                $r = $this->call($d, 'attendance.record', 'getrecord', ['begin_time' => self::time($from), 'end_time' => self::time($until), 'order' => 'asc',
                    'page' => $page, 'per_page' => self::PER_PAGE], $token);
                foreach ((array) ($r['list'] ?? []) as $e) {
                    if (is_array($e) && ($s = self::scan($e))) {
                        $scans[] = $s;
                    }
                }
                if ($page >= (int) ($r['pageCount'] ?? 1) || empty($r['list'])) {
                    break;
                }
            }
        } catch (ConnectionException $e) {
            $d->forceFill(['status' => 'error', 'last_error' => 'Cannot reach CrossChex Cloud at '.self::host($d).'.'])->saveQuietly();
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

    /** Test the connection: CrossChex Cloud gives a token for the key and secret. */
    public function about(ClockDevice $d): array
    {
        $this->token($d);
        ClockService::seen($d, ['server' => 'CrossChex Cloud']);

        return ['server' => 'CrossChex Cloud'];
    }

    /** One record as a scan: the person's work number on the device and the time. */
    public static function scan(array $e): ?array
    {
        $no = trim((string) ($e['employee']['workno'] ?? ''));
        $time = (string) ($e['checktime'] ?? $e['check_time'] ?? '');
        if ($no === '' || $time === '') {
            return null;
        }
        try {
            $at = CarbonImmutable::parse($time, 'UTC');
        } catch (Throwable) {
            return null;
        }
        $name = trim(($e['employee']['first_name'] ?? '').' '.($e['employee']['last_name'] ?? ''));

        return ['clock_no' => $no, 'at' => $at, 'state' => null, 'code' => (string) ($e['checktype'] ?? $e['check_type'] ?? ''), 'name' => $name !== '' ? $name : null];
    }

    private function token(ClockDevice $d): string
    {
        $r = $this->call($d, 'authorize.token', 'token', ['api_key' => (string) $d->username, 'api_secret' => (string) $d->secret]);
        $token = (string) ($r['token'] ?? '');
        if ($token === '') {
            throw new RuntimeException('CrossChex Cloud refused the API key or secret (is Developer mode on for the account?).');
        }

        return $token;
    }

    /** @return array<string, mixed> the answer's payload */
    private function call(ClockDevice $d, string $space, string $action, array $payload, ?string $token = null): array
    {
        $body = ['header' => ['nameSpace' => $space, 'nameAction' => $action, 'version' => '1.0', 'requestId' => (string) Str::uuid(), 'timestamp' => self::time(CarbonImmutable::now())]]
            + ($token ? ['authorize' => ['type' => 'token', 'token' => $token]] : []) + ['payload' => $payload];
        $r = $this->http()->post('https://'.self::host($d).'/', $body);
        $error = $r->json('error');
        if (! $r->successful() || (is_array($error) && $error !== []) || ($r->json('code') !== null && (int) $r->json('code') !== 200)) {
            $why = is_array($error) ? ($error['message'] ?? $error['code'] ?? '') : '';
            throw new RuntimeException('CrossChex Cloud answered '.$r->status().($why !== '' ? " ({$why})" : '').'.');
        }

        return (array) $r->json('payload', $r->json('data.payload', []));
    }

    public static function host(ClockDevice $d): string
    {
        $h = preg_replace('#^https?://#', '', rtrim((string) $d->host, '/'));

        return $h !== '' ? $h : self::HOST;
    }

    private static function time(CarbonImmutable $t): string
    {
        return $t->utc()->format('Y-m-d\TH:i:sP');
    }

    private function http(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(5)->acceptJson()->asJson();
    }
}
