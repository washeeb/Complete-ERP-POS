<?php

namespace App\Domain\Clock;

use App\Domain\Support\Actor;
use App\Models\ClockDevice;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

/**
 * Hikvision face and fingerprint terminals (ISAPI, the device's own web interface):
 *  - push: the device's "HTTP listening" / event notification posts each event to its secret address on this server,
 *    as JSON or as a form with the JSON in one part (and a picture, which is not kept);
 *  - fetch: a server in the same building asks the device for its access events since the last ones
 *    (POST /ISAPI/AccessControl/AcsEvent?format=json, page by page), with the device's user and password (digest).
 * An access-control event (major 5) naming a person (employeeNoString) is a scan; heartbeats only show it is alive.
 * Built from Hikvision's ISAPI as published to integrators; not yet proven on a real device (off until it is).
 */
final class Hikvision
{
    /** attendanceStatus on the device => our state. */
    public const STATES = ['checkIn' => 'in', 'checkOut' => 'out', 'breakOut' => 'break_out', 'breakIn' => 'break_in', 'overtimeIn' => 'ot_in', 'overtimeOut' => 'ot_out', 'overTimeOut' => 'ot_out'];

    public const PAGE = 30;

    public function __construct(private readonly ClockService $clock) {}

    public static function device(string $token, ?string $ip): ?ClockDevice
    {
        if (! ClockService::enabled() || ! in_array('hikvision', ClockService::brands(), true)) {
            return null;
        }
        $d = ClockDevice::withoutGlobalScopes()->where('token', $token)->where('brand', 'hikvision')->whereNull('archived_at')->first();
        if (! $d || ! $d->is_active || ! ClockService::fromAllowedAddress($d, $ip)) {
            return null;
        }
        app(TenantContext::class)->set($d->tenant_id);

        return $d;
    }

    /**
     * The events in a posted body: JSON, or form fields / uploaded parts holding the JSON.
     *
     * @param  array<string, mixed>  $fields
     * @param  list<string>  $parts  the text of uploaded JSON parts
     * @return list<array<string, mixed>>
     */
    public static function alerts(?array $json, array $fields, array $parts = []): array
    {
        $found = [];
        foreach (array_merge($json ? [$json] : [], $fields, $parts) as $v) {
            $a = is_array($v) ? $v : (is_string($v) && str_starts_with(ltrim($v), '{') ? json_decode($v, true) : null);
            if (is_array($a)) {
                $a = $a['EventNotificationAlert'] ?? $a;
                if (isset($a['eventType'])) {
                    $found[] = $a;
                }
            }
        }

        return $found;
    }

    /** Events the device posted. */
    public function receive(ClockDevice $d, array $alerts): int
    {
        ClockService::seen($d, array_filter(['mac' => $alerts[0]['macAddress'] ?? null, 'ip' => $alerts[0]['ipAddress'] ?? null]));
        $scans = [];
        foreach ($alerts as $a) {
            if (($a['eventType'] ?? '') !== 'AccessControllerEvent' || ! is_array($e = $a['AccessControllerEvent'] ?? null)) {
                continue; // heartBeat and the rest: alive, nothing to count
            }
            if ($s = self::scan($e + ['time' => $a['dateTime'] ?? null], 'majorEventType', 'subEventType')) {
                $scans[] = $s;
            }
        }
        if ($scans) {
            $this->clock->record(Actor::system($d->tenant_id, $d->name, 'device'), $d, $d->branch_id, $scans);
        }

        return count($scans);
    }

    /**
     * Ask the device for its events since the last ones (fetch). Returns the scans received.
     *
     * @throws Throwable when the device cannot be reached or refuses (kept on the device as its last error)
     */
    public function fetch(ClockDevice $d, ?CarbonImmutable $until = null): int
    {
        $until ??= CarbonImmutable::now();
        $from = $d->fetched_until ? CarbonImmutable::parse($d->fetched_until)->subMinutes(10) : $until->subDays(3); // a little overlap: repeats are kept once
        $zone = ClockService::zone($d);
        $search = (string) Str::uuid();
        $scans = [];
        try {
            for ($position = 0; $position < 5000; $position += self::PAGE) {
                $body = ['AcsEventCond' => ['searchID' => $search, 'searchResultPosition' => $position, 'maxResults' => self::PAGE, 'major' => 5, 'minor' => 0,
                    'startTime' => $from->setTimezone($zone)->format('Y-m-d\TH:i:sP'), 'endTime' => $until->setTimezone($zone)->format('Y-m-d\TH:i:sP')]];
                $r = $this->http($d)->post($this->url($d, '/ISAPI/AccessControl/AcsEvent?format=json'), $body);
                if (! $r->successful()) {
                    throw new \RuntimeException('The device answered '.$r->status().($r->json('subStatusCode') ? ' ('.$r->json('subStatusCode').')' : '').'.');
                }
                $page = (array) $r->json('AcsEvent', []);
                foreach ((array) ($page['InfoList'] ?? []) as $e) {
                    if (is_array($e) && ($s = self::scan($e, 'major', 'minor'))) {
                        $scans[] = $s;
                    }
                }
                if (($page['responseStatusStrg'] ?? '') !== 'MORE' || empty($page['InfoList'])) {
                    break;
                }
            }
        } catch (ConnectionException $e) {
            $d->forceFill(['status' => 'error', 'last_error' => 'Cannot reach the device at '.$this->url($d, '').'.'])->saveQuietly();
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

    /** Model, serial number and firmware, as the device tells them (Test connection). */
    public function about(ClockDevice $d): array
    {
        $r = $this->http($d)->get($this->url($d, '/ISAPI/System/deviceInfo'));
        if (! $r->successful()) {
            throw new \RuntimeException($r->status() === 401 ? 'The device refused the user name or password.' : 'The device answered '.$r->status().'.');
        }
        $x = @simplexml_load_string($r->body());
        $info = $x ? array_filter(['model' => (string) $x->model, 'serial' => (string) $x->serialNumber, 'firmware' => (string) $x->firmwareVersion,
            'name' => (string) $x->deviceName]) : [];
        ClockService::seen($d, $info);

        return $info;
    }

    /** One event as a scan, when it is an access-control event naming a person. */
    private static function scan(array $e, string $majorKey, string $minorKey): ?array
    {
        $no = trim((string) ($e['employeeNoString'] ?? $e['employeeNo'] ?? ''));
        $major = (int) ($e[$majorKey] ?? 5);
        if ($no === '' || $major !== 5 || empty($e['time'])) {
            return null;
        }
        try {
            $at = CarbonImmutable::parse((string) $e['time']);
        } catch (Throwable) {
            return null;
        }

        return ['clock_no' => $no, 'at' => $at, 'state' => self::STATES[$e['attendanceStatus'] ?? ''] ?? null, 'verify' => $e['currentVerifyMode'] ?? null,
            'code' => $major.'/'.($e[$minorKey] ?? ''), 'name' => $e['name'] ?? null];
    }

    private function http(ClockDevice $d): PendingRequest
    {
        return Http::withDigestAuth((string) $d->username, (string) $d->secret)->timeout(15)->connectTimeout(5)->acceptJson();
    }

    private function url(ClockDevice $d, string $path): string
    {
        $host = preg_replace('#^https?://#', '', rtrim((string) $d->host, '/'));
        $scheme = $d->port === 443 ? 'https' : 'http';

        return $scheme.'://'.$host.($d->port && ! in_array($d->port, [80, 443], true) ? ':'.$d->port : '').$path;
    }
}
