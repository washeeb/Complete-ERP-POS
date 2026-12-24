<?php

namespace App\Domain\Clock;

use App\Domain\Hr\AttendanceService;
use App\Domain\Hr\Timesheet;
use App\Domain\Licensing\LicenseManager;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\ClockDevice;
use App\Models\ClockScan;
use App\Models\Employee;
use App\Models\Tenant;
use App\Security\Authorizer;
use App\Support\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Clock-in devices (HR part 3; paid add-on "clock_devices", owner 2026-12-20). A scan from a device or a file is kept
 * as it came, then counted as a clock-in or clock-out of the employee with that number on the devices:
 *  - the in / out the person pressed on the device, when the device says (and is set to be trusted), else the order of
 *    the day: the first scan is in, the next out (a night shift's out the next morning still pairs, up to 16 hours);
 *  - a scan again within two minutes is a repeat (a person checking it took), kept but not counted;
 *  - a number nobody has yet waits until HR gives it to an employee; then its scans count, in order.
 * Only the number and the time are kept, never a fingerprint or a face.
 */
final class ClockService
{
    public const ADDON = 'clock_devices';

    /** A scan this soon after the person's last one is a repeat. */
    public const REPEAT_SECONDS = 120;

    /** An out pairs with an in up to this long before (a night shift). */
    public const SHIFT_HOURS = 16;

    public const STATES_IN = ['in', 'break_in', 'ot_in'];

    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz, private readonly AttendanceService $attendance,
        private readonly LicenseManager $license) {}

    public static function enabled(): bool
    {
        return app(LicenseManager::class)->hasAddon(self::ADDON);
    }

    /** Brands switched on for this installation: each stays off until it has been proven on a real device (config/clock.php). */
    public static function brands(): array
    {
        return array_values(array_intersect(array_keys(ClockDevice::BRANDS), (array) config('clock.brands')));
    }

    public function require(Actor $actor, string $permission = 'clock.manage', ?Branch $branch = null): void
    {
        if (! self::enabled()) {
            throw new DomainException('Clock-in devices are a paid add-on that is not on this licence.', 'not_licensed');
        }
        if (! $actor->user || ! ($branch ? $this->authz->allows($actor->user, $permission, $branch) : $this->authz->allowsAnywhere($actor->user, $permission))) {
            throw new AccessDenied;
        }
    }

    /** Add or change a device. */
    public function save(Actor $actor, ClockDevice $d, array $in): ClockDevice
    {
        $branch = Branch::findOrFail($in['branch_id'] ?? $d->branch_id);
        $this->require($actor, 'clock.manage', $branch);
        $brand = $in['brand'] ?? $d->brand;
        if (! in_array($brand, self::brands(), true) && ! $d->exists) {
            throw new DomainException('That brand is not switched on here yet.');
        }
        $connection = in_array($brand, Fetchers::FETCH_ONLY, true) ? 'fetch' : ($in['connection'] ?? $d->connection ?? 'push'); // Suprema and Anviz are only asked
        if ($brand === 'zkteco' && $connection !== 'push') {
            throw new DomainException('ZKTeco devices send their scans themselves (ADMS); this server cannot ask them.');
        }
        if (in_array($brand, Fetchers::FETCH_ONLY, true) && ! $d->exists && (trim((string) ($in['username'] ?? '')) === '' || (string) ($in['password'] ?? '') === '')) {
            throw new DomainException($brand === 'anviz' ? 'Enter the CrossChex Cloud API key and secret (Developer mode in the account).' : 'Enter a BioStar 2 user and password this server signs in with.');
        }
        $serial = $brand === 'zkteco' ? strtoupper(trim((string) ($in['serial_no'] ?? $d->serial_no))) : null;
        if ($brand === 'zkteco' && $serial === '') {
            throw new DomainException('Enter the device\'s serial number (on its label, or in its menu under System info).');
        }
        if ($serial && ClockDevice::withoutGlobalScopes()->where('serial_no', $serial)->whereKeyNot($d->id)->exists()) {
            throw new DomainException('Another device already has that serial number.');
        }
        $host = trim((string) ($in['host'] ?? $d->host));
        if (in_array($connection, ['fetch', 'both'], true) && $host === '' && $brand !== 'anviz') { // Anviz: its cloud, unless another region is entered
            throw new DomainException('Enter the device\'s address in the building (for example 192.168.1.64) for this server to ask it.');
        }

        return $this->recorder->transaction(function () use ($actor, $d, $in, $branch, $brand, $connection, $serial, $host) {
            $new = ! $d->exists;
            $d->fill(['branch_id' => $branch->id, 'name' => trim((string) ($in['name'] ?? $d->name)), 'brand' => $brand, 'connection' => $connection, 'serial_no' => $serial,
                'host' => $host !== '' ? $host : null, 'port' => ($in['port'] ?? null) ? (int) $in['port'] : ($host !== '' ? $d->port : null),
                'username' => ($in['username'] ?? '') !== '' ? $in['username'] : $d->username, 'allowed_ip' => ($in['allowed_ip'] ?? '') !== '' ? trim($in['allowed_ip']) : null,
                'time_zone' => ($in['time_zone'] ?? '') !== '' ? $in['time_zone'] : null, 'kind_from' => in_array($in['kind_from'] ?? '', ['device', 'order'], true) ? $in['kind_from'] : ($d->kind_from ?? 'device'),
                'is_active' => (bool) ($in['is_active'] ?? $d->is_active ?? true)]);
            if (($in['password'] ?? '') !== '') {
                $d->secret = $in['password'];
            }
            if ($new) {
                $d->token = Str::random(40);
                $d->created_by_name = $actor->name;
                $d->status = 'waiting';
            } else {
                $d->version++;
            }
            $changes = array_diff_key(Recorder::diff($d), ['secret' => 1, 'token' => 1]);
            $d->save();
            $this->recorder->audit->record($actor, $new ? 'clock_device.added' : 'clock_device.changed', $d, $changes, null, $d->branch_id);
            $this->recorder->outbox->publish($actor, $d, $new ? 'clock_device.added' : 'clock_device.changed');

            return $d;
        });
    }

    /** A new secret address for a Hikvision device (the old one stops working at once). */
    public function newAddress(Actor $actor, ClockDevice $d): ClockDevice
    {
        $this->require($actor, 'clock.manage', $d->branch);

        return $this->recorder->transaction(function () use ($actor, $d) {
            $d->forceFill(['token' => Str::random(40), 'version' => $d->version + 1])->save();
            $this->recorder->audit->record($actor, 'clock_device.new_address', $d, [], null, $d->branch_id);
            $this->recorder->outbox->publish($actor, $d, 'clock_device.changed');

            return $d;
        });
    }

    /**
     * Keep scans and count them (one transaction for the lot).
     *
     * @param  list<array{clock_no: string, at: CarbonImmutable, state?: ?string, verify?: ?string, code?: ?string, name?: ?string}>  $scans
     * @return array{counted: int, unknown: int, repeat: int, ahead: int, duplicate: int}
     */
    public function record(Actor $actor, ?ClockDevice $device, string $branchId, array $scans, ?string $fileName = null): array
    {
        $tally = ['counted' => 0, 'unknown' => 0, 'repeat' => 0, 'ahead' => 0, 'duplicate' => 0];
        $scans = array_values(array_filter($scans, fn ($s) => trim((string) $s['clock_no']) !== ''));
        if (! $scans) {
            return $tally;
        }
        usort($scans, fn ($a, $b) => $a['at'] <=> $b['at']);
        $source = $device?->brand ?? 'file';
        $kindFrom = $device?->kind_from ?? 'device';

        return $this->recorder->transaction(function () use ($actor, $device, $branchId, $scans, $fileName, $source, $kindFrom, $tally) {
            $people = Employee::whereIn('clock_no', array_unique(array_map(fn ($s) => trim((string) $s['clock_no']), $scans)))->get()->keyBy('clock_no');
            $latest = null;
            foreach ($scans as $s) {
                $no = mb_substr(trim((string) $s['clock_no']), 0, 32);
                $at = $s['at']->utc()->startOfSecond();
                $dedupe = ($device->id ?? 'file').'|'.$no.'|'.$at->format('Y-m-d H:i:s');
                if (ClockScan::where('dedupe', $dedupe)->exists()) {
                    $tally['duplicate']++;

                    continue;
                }
                $e = $people->get($no);
                $status = $at->isAfter(now()->addMinutes(5)) ? 'ahead' : ($e ? 'counted' : 'unknown');
                $eventId = null;
                if ($status === 'counted') {
                    $kind = $this->kind($e, $at, $kindFrom === 'device' ? ($s['state'] ?? null) : null);
                    if ($kind === null) {
                        $status = 'repeat';
                    } else {
                        $eventId = $this->attendance->fromScan($actor, $e, $e->branch_id ?? $branchId, $device?->id, $kind, $at, 'clock');
                    }
                }
                ClockScan::create(['device_id' => $device?->id, 'branch_id' => $branchId, 'source' => $source, 'clock_no' => $no,
                    'name_on_device' => isset($s['name']) && $s['name'] !== '' ? mb_substr((string) $s['name'], 0, 80) : null, 'occurred_at' => $at,
                    'state' => $s['state'] ?? null, 'verify' => isset($s['verify']) ? mb_substr((string) $s['verify'], 0, 12) : null,
                    'code' => isset($s['code']) ? mb_substr((string) $s['code'], 0, 24) : null, 'dedupe' => $dedupe, 'status' => $status,
                    'employee_id' => $e?->id, 'attendance_event_id' => $eventId, 'file_name' => $fileName ? mb_substr($fileName, 0, 120) : null, 'received_at' => now()]);
                $tally[$status]++;
                $latest = max($latest, $at);
            }
            if ($device && $latest) {
                $device->forceFill(['last_scan_at' => max($device->last_scan_at ? CarbonImmutable::parse($device->last_scan_at) : $latest, $latest)])->saveQuietly();
            }
            $this->recorder->audit->recordRef($actor, 'clock.scans_received', $device ? 'clock_device' : 'clock_file', $device->id ?? $branchId,
                array_map(fn ($n) => [null, $n], $tally + ['file' => $fileName]), null, $branchId);
            $this->recorder->outbox->publishRaw($actor, 'clock_scans', $device->id ?? $branchId, 1, 'clock.scans_received', $tally);

            return $tally;
        });
    }

    /**
     * Give an employee their number on the clock-in devices (empty: take it away); scans already waiting with that
     * number count now.
     *
     * @return int the scans counted
     */
    public function link(Actor $actor, Employee $e, string $number): int
    {
        $this->require($actor);
        $number = mb_substr(trim($number), 0, 32);
        if ($number === '') {
            return $this->recorder->transaction(function () use ($actor, $e) {
                if ($e->clock_no !== null) {
                    $before = $e->clock_no;
                    $e->forceFill(['clock_no' => null])->save();
                    $this->recorder->audit->record($actor, 'employee.clock_no', $e, ['clock_no' => [$before, null]], null, $e->branch_id);
                    $this->recorder->outbox->publish($actor, $e, 'employee.updated');
                }

                return 0;
            });
        }
        if (Employee::where('clock_no', $number)->whereKeyNot($e->id)->exists()) {
            throw new DomainException('Another employee already has that clock-in number.');
        }

        return $this->recorder->transaction(function () use ($actor, $e, $number) {
            if ($e->clock_no !== $number) {
                $before = $e->clock_no;
                $e->forceFill(['clock_no' => $number])->save();
                $this->recorder->audit->record($actor, 'employee.clock_no', $e, ['clock_no' => [$before, $number]], null, $e->branch_id);
                $this->recorder->outbox->publish($actor, $e, 'employee.updated');
            }

            return $this->settle($actor, $e);
        });
    }

    /** Count the waiting scans of this employee's number, oldest first (inside a transaction). */
    public function settle(Actor $actor, Employee $e): int
    {
        if (($e->clock_no ?? '') === '') {
            return 0;
        }
        $n = 0;
        foreach (ClockScan::with('device')->where('status', 'unknown')->where('clock_no', $e->clock_no)->orderBy('occurred_at')->get() as $s) {
            $at = CarbonImmutable::parse($s->occurred_at);
            $kind = $this->kind($e, $at, ($s->device->kind_from ?? 'device') === 'device' ? $s->state : null);
            $eventId = $kind ? $this->attendance->fromScan($actor, $e, $e->branch_id ?? $s->branch_id, $s->device_id, $kind, $at, 'clock') : null;
            $s->forceFill(['employee_id' => $e->id, 'status' => $kind ? 'counted' : 'repeat', 'attendance_event_id' => $eventId])->save();
            $n += $kind ? 1 : 0;
        }

        return $n;
    }

    /** in or out for a scan at this time (null: a repeat of the last one). */
    private function kind(Employee $e, CarbonImmutable $at, ?string $state): ?string
    {
        $events = Timesheet::query(collect([$e]));
        $voided = (clone $events)->whereNotNull('voids_id')->pluck('voids_id')->all();
        $last = (clone $events)->whereNull('voids_id')->whereNotIn('id', $voided)->where('occurred_at', '<=', $at->format('Y-m-d H:i:s.u'))
            ->orderByDesc('occurred_at')->first(['kind', 'occurred_at']);
        $gap = $last ? $at->getTimestamp() - CarbonImmutable::parse($last->occurred_at, 'UTC')->getTimestamp() : null;
        if ($gap !== null && $gap < self::REPEAT_SECONDS) {
            return null;
        }
        if ($state) {
            return in_array($state, self::STATES_IN, true) ? 'in' : 'out';
        }

        return $last && $last->kind === 'in' && $gap <= self::SHIFT_HOURS * 3600 ? 'out' : 'in';
    }

    /** The device has been in touch (a heartbeat, a handshake or scans). */
    public static function seen(ClockDevice $d, array $info = []): void
    {
        $d->forceFill(['last_seen_at' => now(), 'status' => 'ok', 'last_error' => null] + ($info ? ['info' => array_merge($d->info ?? [], $info)] : []))->saveQuietly();
    }

    /** Is this request allowed to speak for the device (its only-from address, when set)? */
    public static function fromAllowedAddress(ClockDevice $d, ?string $ip): bool
    {
        return ! $d->allowed_ip || $d->allowed_ip === $ip;
    }

    /** The device whose clock this is, for times without a zone (ZKTeco and files): the device's zone, else the company's. */
    public static function zone(?ClockDevice $d): string
    {
        return $d?->time_zone ?: (Tenant::find($d->tenant_id ?? app(TenantContext::class)->id())?->timezone ?: 'UTC');
    }
}
