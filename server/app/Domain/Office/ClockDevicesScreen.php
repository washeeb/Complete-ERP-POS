<?php

namespace App\Domain\Office;

use App\Domain\Clock\Anviz;
use App\Domain\Clock\ClockService;
use App\Models\ClockDevice;
use App\Models\ClockScan;
use App\Models\Employee;
use App\Models\Tenant;
use App\Models\User;
use App\Support\Erp;
use App\Support\Ui\FinanceUi;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Clock-in devices in the new back office (paid add-on): the devices with how each is doing and what to type into it,
 * the scans they sent (numbers nobody has yet first, to give to an employee), and files of scans from any brand.
 * HR sets them up (clock.manage); branch managers see their branches' devices and scans (attendance.manage). Head
 * office only: employees and their numbers live there.
 */
final class ClockDevicesScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public function __construct(private readonly User $user) {}

    public static function canView(): bool
    {
        return ClockService::enabled() && config('erp.node.role') !== 'branch' && (Erp::canAnywhere('clock.manage') || Erp::canAnywhere('attendance.manage'));
    }

    public static function canManage(): bool
    {
        return ClockService::enabled() && config('erp.node.role') !== 'branch' && Erp::canAnywhere('clock.manage');
    }

    public function tz(): string
    {
        return Tenant::find($this->user->tenant_id)?->timezone ?: 'UTC';
    }

    private static function branches(): ?array
    {
        return Erp::canAnywhere('clock.manage') ? Erp::branchIds('clock.manage') : Erp::branchIds('attendance.manage');
    }

    public function devices(): Builder
    {
        $b = self::branches();

        return ClockDevice::with('branch')->when($b !== null, fn ($q) => $q->whereIn('branch_id', $b));
    }

    public function scans(): Builder
    {
        $b = self::branches();

        return ClockScan::with(['device', 'employee'])->when($b !== null, fn ($q) => $q->whereIn('branch_id', $b));
    }

    private static function choices(array $map): array
    {
        return array_map(fn ($k, $v) => ['id' => (string) $k, 'label' => $v], array_keys($map), $map);
    }

    /** The page: devices, numbers waiting for an employee, and the choices for the forms. */
    public function page(): array
    {
        $tz = $this->tz();
        $manage = self::canManage();
        $today = CarbonImmutable::now($tz)->startOfDay()->utc();
        $counts = ClockScan::whereIn('device_id', $this->devices()->pluck('id'))->where('occurred_at', '>=', $today)->where('status', 'counted')
            ->selectRaw('device_id, count(*) as n')->groupBy('device_id')->pluck('n', 'device_id');
        $devices = $this->devices()->orderByRaw('archived_at is not null')->orderBy('name')->get()->map(fn (ClockDevice $d) => [
            'id' => $d->id, 'name' => $d->name, 'brand' => $d->brand, 'brand_label' => explode(' (', ClockDevice::BRANDS[$d->brand] ?? $d->brand)[0],
            'branch' => $d->branch?->name, 'branch_id' => $d->branch_id, 'connection' => $d->connection, 'connection_label' => ClockDevice::CONNECTIONS[$d->connection] ?? '',
            'state' => $state = ($d->archived_at ? 'off' : $d->state()), 'state_label' => ClockDevice::STATUSES[$state], 'last_seen' => self::when($d->last_seen_at, $tz),
            'last_scan' => self::when($d->last_scan_at, $tz), 'today' => (int) ($counts[$d->id] ?? 0), 'error' => $d->last_error, 'archived' => (bool) $d->archived_at,
            'values' => ['name' => $d->name, 'brand' => $d->brand, 'branch_id' => $d->branch_id, 'connection' => $d->connection, 'serial_no' => (string) $d->serial_no,
                'host' => (string) $d->host, 'port' => $d->port ? (string) $d->port : '', 'username' => (string) $d->username, 'allowed_ip' => (string) $d->allowed_ip,
                'time_zone' => (string) $d->time_zone, 'kind_from' => $d->kind_from, 'is_active' => $d->is_active, 'has_password' => $d->secret !== null],
            'setup' => $manage ? $this->setup($d) : null,
            'about' => array_values(array_filter([isset($d->info['model']) ? 'Model '.$d->info['model'] : null, isset($d->info['firmware']) ? 'Firmware '.$d->info['firmware'] : null])),
        ])->values()->all();
        $b = self::branches();
        $waiting = ClockScan::query()->when($b !== null, fn ($q) => $q->whereIn('branch_id', $b))->where('status', 'unknown')
            ->selectRaw('clock_no, max(name_on_device) as name, count(*) as n, min(occurred_at) as first, max(occurred_at) as last')->groupBy('clock_no')->orderByDesc('n')->limit(200)->get()
            ->map(fn ($r) => ['number' => $r->clock_no, 'name' => (string) $r->name, 'scans' => (int) $r->n, 'first' => self::when($r->first, $tz), 'last' => self::when($r->last, $tz)])->all();
        $branches = Erp::canAnywhere('clock.manage') ? FinanceUi::branches() : array_intersect_key(FinanceUi::branches(), array_flip(self::branches() ?? array_keys(FinanceUi::branches())));

        return ['devices' => $devices, 'waiting' => $waiting, 'can_manage' => $manage, 'brands' => self::choices(array_intersect_key(ClockDevice::BRANDS, array_flip(ClockService::brands()))),
            'all_brands' => self::choices(ClockDevice::BRANDS), 'connections' => self::choices(ClockDevice::CONNECTIONS), 'branches' => self::choices($branches),
            'kind_from' => self::choices(['device' => 'The in / out pressed on the device (else the order of the day)', 'order' => 'The order of the day: first scan in, next out']),
            'employees' => $manage ? Employee::where('status', 'active')->orderBy('name')->get(['id', 'name', 'number', 'clock_no'])
                ->map(fn ($e) => ['id' => $e->id, 'label' => $e->name.' ('.$e->number.')'.($e->clock_no ? ' · has '.$e->clock_no : '')])->all() : [],
            'statuses' => self::choices(ClockScan::STATUSES), 'zone' => $this->tz()];
    }

    /** What to type into the device so it sends its scans here. */
    private function setup(ClockDevice $d): array
    {
        $url = parse_url((string) config('app.url'));
        $host = $url['host'] ?? '';
        $port = $url['port'] ?? (($url['scheme'] ?? 'http') === 'https' ? 443 : 80);
        if ($d->brand === 'zkteco') {
            return ['steps' => ['On the device: Menu → Comm. (or COMM) → Cloud Server Setting (ADMS).', 'Server address: '.$host, 'Server port: '.$port,
                'Turn on "Enable domain name" if the address is a name rather than numbers; turn off "HTTPS" unless the device offers it and this server has a certificate.',
                'Check the serial number here matches the device (Menu → System Info → Device Info).', 'Save, then restart the device. It appears here as Working within a minute.'],
                'fields' => [['label' => 'Server address', 'value' => $host], ['label' => 'Server port', 'value' => (string) $port], ['label' => 'Serial number', 'value' => (string) $d->serial_no]]];
        }
        if ($d->brand === 'suprema') {
            return ['steps' => ['This server asks the BioStar 2 server every 5 minutes at '.$d->host.($d->port ? ':'.$d->port : '').' (https), with the user and password entered here.',
                'In BioStar 2: Settings → Account → add a user for this server (an operator who can see the event log is enough).',
                'In BioStar 2: Settings → T&A key on each reader, so staff press in or out (else the order of the day counts).',
                'Give each employee the same User ID as in BioStar 2 as their clock-in number here.'], 'fields' => []];
        }
        if ($d->brand === 'anviz') {
            return ['steps' => ['In CrossChex Cloud: ask Anviz to switch on Developer mode for the account, then copy the API key and secret into this device here.',
                'This server asks CrossChex Cloud every 5 minutes for new records ('.Anviz::host($d).').',
                'Give each employee the same work number (Person ID) as in CrossChex Cloud as their clock-in number here.'], 'fields' => []];
        }
        $push = route('clock.hikvision', ['token' => $d->token]);
        $p = parse_url($push);

        return ['steps' => array_values(array_filter([
            in_array($d->connection, ['push', 'both'], true) ? 'In the device\'s web page (its address in a browser): Configuration → Network → Advanced → HTTP Listening (on some models: Event → Alarm Server / HTTP Host).' : null,
            in_array($d->connection, ['push', 'both'], true) ? 'Event alarm IP / domain: '.($p['host'] ?? '').'; port: '.($p['port'] ?? ((($p['scheme'] ?? '') === 'https') ? 443 : 80)).'; URL: '.($p['path'] ?? '').'; protocol: '.strtoupper($p['scheme'] ?? 'http').'.' : null,
            in_array($d->connection, ['push', 'both'], true) ? 'Save, then scan a face or finger: it appears in Scans here.' : null,
            in_array($d->connection, ['fetch', 'both'], true) ? 'This server asks the device every 5 minutes at '.$d->host.($d->port ? ':'.$d->port : '').' with the user and password entered here (an operator account is enough).' : null,
            'Give each employee the same number on the device (Employee No. / ID) as their clock-in number here.',
        ])), 'fields' => in_array($d->connection, ['push', 'both'], true) ? [['label' => 'Full address', 'value' => $push]] : []];
    }

    /** The scans, newest first, with filters: status, device (or file), dates, number or name. */
    public function scanList(array $p): array
    {
        $tz = $this->tz();
        [$per, $page] = [in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25, max(1, (int) ($p['page'] ?? 1))];
        $q = $this->filtered($p);
        $total = (clone $q)->count();
        $rows = $q->orderByDesc('occurred_at')->orderByDesc('id')->forPage($page, $per)->get()->map(fn (ClockScan $s) => self::row($s, $tz))->all();

        return ['total' => $total, 'page' => $page, 'per' => $per, 'rows' => $rows];
    }

    public function scanFile(array $p): array
    {
        $tz = $this->tz();
        $rows = $this->filtered($p)->orderByDesc('occurred_at')->limit(20000)->get()->map(fn (ClockScan $s) => array_values(array_map('strval', array_intersect_key(self::row($s, $tz),
            array_flip(['when', 'number', 'person', 'device', 'state_label', 'status_label'])))))->all();

        return ['title' => 'Clock-in scans', 'count' => count($rows), 'filters' => array_values(array_filter([($p['from'] ?? '') ? 'From '.$p['from'] : null, ($p['to'] ?? '') ? 'To '.$p['to'] : null,
            ($p['status'] ?? '') ? 'Shown: '.(ClockScan::STATUSES[$p['status']] ?? $p['status']) : null])),
            'sheet' => ['title' => 'Scans', 'headings' => ['When', 'Number', 'Person', 'Device', 'In / out', 'Counted'], 'rows' => array_map(fn ($r) => [$r[0], $r[1], $r[2], $r[3], $r[4], $r[5]], $rows)]];
    }

    private function filtered(array $p): Builder
    {
        $tz = $this->tz();

        return $this->scans()
            ->when(($p['status'] ?? '') !== '' && isset(ClockScan::STATUSES[$p['status']]), fn ($q) => $q->where('status', $p['status']))
            ->when(($p['device'] ?? '') === 'file', fn ($q) => $q->whereNull('device_id'))
            ->when(($p['device'] ?? '') !== '' && $p['device'] !== 'file', fn ($q) => $q->where('device_id', $p['device']))
            ->when(($p['from'] ?? '') !== '', fn ($q) => $q->where('occurred_at', '>=', CarbonImmutable::parse($p['from'], $tz)->startOfDay()->utc()))
            ->when(($p['to'] ?? '') !== '', fn ($q) => $q->where('occurred_at', '<=', CarbonImmutable::parse($p['to'], $tz)->endOfDay()->utc()))
            ->when(trim((string) ($p['q'] ?? '')) !== '', function ($q) use ($p) {
                $t = '%'.mb_strtolower(trim((string) $p['q'])).'%';
                $q->where(fn ($q) => $q->where('clock_no', 'like', $t)->orWhereRaw('lower(name_on_device) like ?', [$t])
                    ->orWhereHas('employee', fn ($e) => $e->whereRaw('lower(name) like ?', [$t])));
            });
    }

    private static function row(ClockScan $s, string $tz): array
    {
        $states = ['in' => 'In', 'out' => 'Out', 'break_out' => 'Break out', 'break_in' => 'Break in', 'ot_in' => 'Overtime in', 'ot_out' => 'Overtime out'];

        return ['id' => $s->id, 'when' => CarbonImmutable::parse($s->occurred_at)->setTimezone($tz)->format('j M Y H:i:s'), 'number' => $s->clock_no,
            'person' => $s->employee?->name ?? ($s->name_on_device ? $s->name_on_device.' (on the device)' : ''), 'device' => $s->device?->name ?? ($s->file_name ? 'File: '.$s->file_name : 'File'),
            'state_label' => $s->state ? ($states[$s->state] ?? $s->state) : '', 'status' => $s->status, 'status_label' => ClockScan::STATUSES[$s->status] ?? $s->status,
            'verify' => (string) $s->verify, 'code' => (string) $s->code];
    }

    private static function when(mixed $at, string $tz): ?string
    {
        return $at ? CarbonImmutable::parse($at)->setTimezone($tz)->format('j M Y H:i') : null;
    }
}
