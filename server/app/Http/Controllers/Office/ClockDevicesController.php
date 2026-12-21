<?php

namespace App\Http\Controllers\Office;

use App\Domain\Clock\ClockFile;
use App\Domain\Clock\ClockService;
use App\Domain\Clock\Hikvision;
use App\Domain\Imports\SheetFile;
use App\Domain\Office\ClockDevicesScreen;
use App\Domain\Org\ArchiveService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\Branch;
use App\Models\ClockDevice;
use App\Models\Employee;
use App\Support\Exports\Exporter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Clock-in devices in the new back office (App\Domain\Office\ClockDevicesScreen): devices (save, a new address, test,
 * fetch now, archive), the scans (list, export), giving a number to an employee, and a file of scans (look, then bring
 * in) — each through ClockService.
 */
class ClockDevicesController extends Controller
{
    use ActsOnAccess;

    private function screen(Request $r, bool $can): ClockDevicesScreen
    {
        $this->allowed($can);

        return new ClockDevicesScreen($r->user());
    }

    public function index(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, ClockDevicesScreen::canView())->page());
    }

    public function scans(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, ClockDevicesScreen::canView())->scanList($request->query()));
    }

    public function scansExport(Request $request, Exporter $exporter, ExportController $exports): StreamedResponse|JsonResponse
    {
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 422, 'Choose Excel, CSV or PDF.');

        return $exports->send($request, $exporter, $this->screen($request, ClockDevicesScreen::canView())->scanFile($request->query()), $format);
    }

    public function save(Request $request, ClockService $clock, ?string $id = null): JsonResponse
    {
        $screen = $this->screen($request, ClockDevicesScreen::canManage());
        $d = $request->validate(['name' => ['required', 'string', 'max:80'], 'brand' => ['required', Rule::in(array_keys(ClockDevice::BRANDS))], 'branch_id' => ['required', 'uuid'],
            'connection' => ['required', Rule::in(array_keys(ClockDevice::CONNECTIONS))], 'serial_no' => ['nullable', 'string', 'max:64'], 'host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'],
            'port' => ['nullable', 'integer', 'min:1', 'max:65535'], 'username' => ['nullable', 'string', 'max:64'], 'password' => ['nullable', 'string', 'max:128'],
            'allowed_ip' => ['nullable', 'ip'], 'time_zone' => ['nullable', 'timezone:all'], 'kind_from' => ['required', 'in:device,order'], 'is_active' => ['boolean']],
            ['name.*' => 'Name the device (e.g. “Front door, Kejetia”).', 'branch_id.*' => 'Choose the branch the device is at.', 'host.*' => 'The device\'s address: numbers like 192.168.1.64, or a name.',
                'allowed_ip.*' => 'An address like 41.66.12.34, or leave it empty.']);
        $device = $id ? $screen->devices()->findOrFail($id) : new ClockDevice;

        return $this->act(fn (Actor $actor) => ['id' => $clock->save($actor, $device, $d)->id, 'message' => 'Saved.']);
    }

    /** new_address · test (ask the device who it is) · fetch (ask it for scans now) · archive · restore. */
    public function action(Request $request, string $id, ClockService $clock, Hikvision $hik, ArchiveService $archive): JsonResponse
    {
        $screen = $this->screen($request, ClockDevicesScreen::canManage());
        $d = $screen->devices()->findOrFail($id);
        $a = $request->validate(['action' => ['required', 'in:new_address,test,fetch,archive,restore'], 'reason' => ['required_if:action,archive', 'nullable', 'string', 'max:255']],
            ['reason.*' => 'Say why.'])['action'];
        if (in_array($a, ['archive', 'restore'], true)) {
            $this->allowed($archive->allowed($request->user(), $d));

            return $this->act(function (Actor $actor) use ($archive, $d, $a, $request) {
                $a === 'archive' ? $archive->archive($actor, $d, (string) $request->input('reason')) : $archive->restore($actor, $d);

                return ['message' => $a === 'archive' ? 'Archived.' : 'Restored.'];
            });
        }
        if ($a === 'new_address') {
            return $this->act(fn (Actor $actor) => ['message' => $clock->newAddress($actor, $d) ? 'New address made. Type it into the device.' : '']);
        }
        abort_unless($d->brand === 'hikvision' && in_array($d->connection, ['fetch', 'both'], true) && in_array('hikvision', ClockService::brands(), true), 422,
            'Only a Hikvision device this server asks can be tested from here.');
        try {
            if ($a === 'test') {
                $info = $hik->about($d);

                return response()->json(['message' => 'The device answered'.($info ? ': '.implode(', ', array_filter([$info['model'] ?? null, $info['firmware'] ?? null])) : '').'.']);
            }
            $n = $hik->fetch($d);

            return response()->json(['message' => $n ? "{$n} new or repeated scans read." : 'No new scans.']);
        } catch (Throwable) {
            return response()->json(['error' => 'device', 'detail' => $d->fresh()->last_error ?: 'The device did not answer.'], 422);
        }
    }

    /** Give an employee their number on the devices (empty: take it away); waiting scans with it count now. */
    public function link(Request $request, ClockService $clock): JsonResponse
    {
        $this->screen($request, ClockDevicesScreen::canManage());
        $d = $request->validate(['employee' => ['required', 'uuid'], 'number' => ['nullable', 'string', 'max:32']], ['employee.*' => 'Choose the employee.']);
        $e = Employee::findOrFail($d['employee']);

        return $this->act(function (Actor $actor) use ($clock, $e, $d) {
            $n = $clock->link($actor, $e, (string) ($d['number'] ?? ''));

            return ['message' => ($d['number'] ?? '') === '' ? 'Clock-in number taken away.' : ($n ? 'Linked; '.trans_choice(':count waiting scan now counts.|:count waiting scans now count.', $n) : 'Linked.')];
        });
    }

    /** A file of scans: preview=1 shows what would come in; without it the scans are brought in. */
    public function import(Request $request, ClockService $clock): JsonResponse
    {
        $screen = $this->screen($request, ClockDevicesScreen::canManage());
        $d = $request->validate(['file' => ['required', 'file', 'max:20480', 'mimes:csv,txt,xlsx'], 'branch_id' => ['required', 'uuid'], 'preview' => ['boolean'],
            'number' => ['nullable', 'string', 'max:100'], 'time' => ['nullable', 'string', 'max:100'], 'date' => ['nullable', 'string', 'max:100'], 'state' => ['nullable', 'string', 'max:100']],
            ['file.*' => 'Choose an Excel (.xlsx) or CSV file of no more than 20 MB.', 'branch_id.*' => 'Choose the branch the device is at.']);
        $branch = Branch::findOrFail($d['branch_id']);
        $file = $request->file('file');
        try {
            $read = ClockFile::read($file->getRealPath(), $file->getClientOriginalName(), $screen->tz(), array_filter(array_intersect_key($d, array_flip(['number', 'time', 'date', 'state']))));
        } catch (DomainException $e) {
            return response()->json(['error' => $e->errorCode, 'detail' => $e->getMessage(), 'headings' => SheetFile::read($file->getRealPath(), $file->getClientOriginalName())['headings']], 422);
        }
        if ($request->boolean('preview')) {
            $known = Employee::whereIn('clock_no', array_unique(array_column($read['scans'], 'clock_no')))->pluck('name', 'clock_no');
            $tz = $screen->tz();

            return response()->json(['headings' => $read['headings'], 'columns' => $read['columns'], 'total' => $read['total'], 'good' => count($read['scans']), 'bad' => array_slice($read['bad'], 0, 50),
                'bad_count' => count($read['bad']), 'unknown' => count(array_unique(array_diff(array_column($read['scans'], 'clock_no'), $known->keys()->all()))),
                'sample' => array_map(fn ($s) => ['number' => $s['clock_no'], 'person' => $known[$s['clock_no']] ?? '', 'when' => $s['at']->setTimezone($tz)->format('j M Y H:i:s'),
                    'state' => (string) $s['state']], array_slice($read['scans'], 0, 15))]);
        }

        return $this->act(function (Actor $actor) use ($clock, $read, $branch, $file) {
            $clock->require($actor, 'clock.manage', $branch);
            $t = $clock->record($actor, null, $branch->id, $read['scans'], $file->getClientOriginalName());

            return ['message' => "{$t['counted']} counted, {$t['unknown']} with ".($t['unknown'] === 1 ? 'a number' : 'numbers').' nobody has yet, '.trans_choice(':count repeat|:count repeats', $t['repeat']).", {$t['duplicate']} already in.", 'tally' => $t];
        });
    }
}
