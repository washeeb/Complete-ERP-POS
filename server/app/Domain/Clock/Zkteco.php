<?php

namespace App\Domain\Clock;

use App\Domain\Support\Actor;
use App\Models\ClockDevice;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;

/**
 * ZKTeco and lookalikes (eSSL and others with "ADMS" / cloud server in their menu): the device calls this server over
 * plain HTTP at /iclock/… (its "push" protocol), naming itself by its serial number (SN):
 *  - GET /iclock/cdata?SN=…&options=all: the handshake; the answer tells it what to send (attendance logs only — no
 *    photos, no fingerprints or faces) and from which point (the stamp it last sent);
 *  - POST /iclock/cdata?SN=…&table=ATTLOG&Stamp=…: attendance lines "PIN \t time \t status \t verify …"; the answer
 *    "OK: n" tells it they are in (anything else and it sends them again);
 *  - GET /iclock/getrequest?SN=…: asks for commands (there are none: "OK").
 * A device nobody has added here gets 404, so it keeps its scans and sends them once it is added.
 * Built from the protocol as ZKTeco publishes it to integrators; not yet proven on a real device (off until it is).
 */
final class Zkteco
{
    /** status on the device => our state (0 check-in, 1 check-out, 2 break-out, 3 break-in, 4 overtime-in, 5 overtime-out). */
    public const STATES = ['0' => 'in', '1' => 'out', '2' => 'break_out', '3' => 'break_in', '4' => 'ot_in', '5' => 'ot_out'];

    public function __construct(private readonly ClockService $clock) {}

    public static function device(?string $serial, ?string $ip): ?ClockDevice
    {
        $serial = strtoupper(trim((string) $serial));
        if ($serial === '' || ! ClockService::enabled() || ! in_array('zkteco', ClockService::brands(), true)) {
            return null;
        }
        $d = ClockDevice::withoutGlobalScopes()->where('serial_no', $serial)->where('brand', 'zkteco')->whereNull('archived_at')->first();
        if (! $d || ! $d->is_active || ! ClockService::fromAllowedAddress($d, $ip)) {
            return null;
        }
        app(TenantContext::class)->set($d->tenant_id);

        return $d;
    }

    /** The handshake answer: what to send and from where. */
    public function handshake(ClockDevice $d, array $query): string
    {
        $info = array_filter(['push_version' => $query['pushver'] ?? null, 'language' => $query['language'] ?? null]);
        ClockService::seen($d, $info);
        $offset = intdiv(CarbonImmutable::now(ClockService::zone($d))->getOffset(), 3600);

        return implode("\n", ['GET OPTION FROM: '.$d->serial_no, 'ATTLOGStamp='.($d->info['attlog_stamp'] ?? 'None'), 'OPERLOGStamp=9999',
            'ATTPHOTOStamp=None', 'ErrorDelay=60', 'Delay=30', 'TransTimes=00:00;14:05', 'TransInterval=1', 'TransFlag=TransData AttLog',
            'TimeZone='.$offset, 'Realtime=1', 'Encrypt=None'])."\n";
    }

    /** A table the device posts: attendance lines are counted; anything else (operation logs, users, photos) is taken and dropped. */
    public function receive(ClockDevice $d, array $query, string $body): string
    {
        ClockService::seen($d);
        $lines = array_values(array_filter(preg_split('/\r\n|\n|\r/', $body), fn ($l) => trim($l) !== ''));
        if (strtoupper((string) ($query['table'] ?? '')) !== 'ATTLOG') {
            return 'OK: '.count($lines);
        }
        $zone = ClockService::zone($d);
        $scans = [];
        foreach ($lines as $line) {
            $f = explode("\t", $line);
            if (count($f) < 2 || ! ($at = self::time(trim($f[1]), $zone))) {
                continue;
            }
            $status = trim($f[2] ?? '');
            $scans[] = ['clock_no' => trim($f[0]), 'at' => $at, 'state' => self::STATES[$status] ?? null, 'verify' => trim($f[3] ?? '') ?: null,
                'code' => $status !== '' ? 'status '.$status : null];
        }
        $this->clock->record(Actor::system($d->tenant_id, $d->name, 'device'), $d, $d->branch_id, $scans);
        if (isset($query['Stamp']) && $query['Stamp'] !== '') {
            $d->forceFill(['info' => array_merge($d->info ?? [], ['attlog_stamp' => (string) $query['Stamp']])])->saveQuietly();
        }

        return 'OK: '.count($lines);
    }

    private static function time(string $s, string $zone): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}(:\d{2})?$/', $s)) {
            return null;
        }

        return CarbonImmutable::parse($s, $zone);
    }
}
