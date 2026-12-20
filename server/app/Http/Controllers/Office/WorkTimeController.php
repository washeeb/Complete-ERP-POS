<?php

namespace App\Http\Controllers\Office;

use App\Domain\Hr\AttendanceService;
use App\Domain\Hr\WorkTimeService;
use App\Domain\Office\WorkTimeScreen;
use App\Domain\Org\ArchiveService;
use App\Domain\Support\Actor;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Office\Concerns\ActsOnAccess;
use App\Models\AttendanceRule;
use App\Models\Branch;
use App\Models\Employee;
use App\Models\User;
use App\Models\WorkPattern;
use App\Models\WorkShift;
use App\Support\Erp;
use App\Support\Exports\Exporter;
use App\Support\Words;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Working time (App\Domain\Office\WorkTimeScreen): Timesheets, Rota and Working hours, through WorkTimeService and AttendanceService. */
class WorkTimeController extends Controller
{
    use ActsOnAccess;

    private function screen(Request $r, bool $can): WorkTimeScreen
    {
        $this->allowed($can);

        return new WorkTimeScreen($r->user());
    }

    private function branch(string $id): Branch
    {
        $ids = Erp::branchIds('attendance.manage');
        $this->allowed($ids === null || in_array($id, $ids, true));

        return Branch::findOrFail($id);
    }

    private function format(Request $request): string
    {
        $format = (string) $request->query('format', 'xlsx');
        abort_unless(in_array($format, ['xlsx', 'csv', 'pdf'], true), 422, 'Choose Excel, CSV or PDF.');

        return $format;
    }

    // -------------------------------------------------------------------------------------------- Timesheets

    public function timesheets(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, WorkTimeScreen::canTimesheets())->timesheets($request->query()));
    }

    /** The list as it is filtered, or (daily=1) every person day by day. */
    public function timesheetsExport(Request $request, Exporter $exporter, ExportController $exports): StreamedResponse|JsonResponse
    {
        return $exports->send($request, $exporter, $this->screen($request, WorkTimeScreen::canTimesheets())->timesheetsFile($request->query(), $request->boolean('daily')), $this->format($request));
    }

    /** add (a missing clock-in or clock-out) or void (cancel one), each with the reason. */
    public function clock(Request $request, AttendanceService $svc): JsonResponse
    {
        $screen = $this->screen($request, WorkTimeScreen::canTimesheets());
        $d = $request->validate(['action' => ['required', 'in:add,void'], 'person' => ['required', 'uuid'], 'reason' => ['required', 'string', 'max:255'],
            'kind' => ['required_if:action,add', 'nullable', 'in:in,out'], 'at' => ['required_if:action,add', 'nullable', 'date'], 'event' => ['required_if:action,void', 'nullable', 'uuid']],
            ['reason.*' => 'Give the reason (needed to add or cancel).', 'at.*' => 'Enter when.']);
        $e = Employee::whereNotNull('user_id')->findOrFail($d['person']);
        $branch = $this->branch($e->branch_id);

        return $this->act(function (Actor $actor) use ($svc, $d, $branch, $e, $screen, $request) {
            $d['action'] === 'add'
                ? $svc->addManual($actor, User::findOrFail($e->user_id), $branch, $d['kind'], Carbon::parse($d['at'], $screen->tz())->utc()->toDateTimeString(), $d['reason'])
                : $svc->void($actor, $d['event'], $d['reason']);
            Cache::forget(WorkTimeScreen::waitingKey($request->user()->id));

            return ['message' => $d['action'] === 'add' ? 'Added.' : 'Cancelled.'];
        });
    }

    /** Approve or refuse the overtime of one or several days; hours = fewer than worked (one day only). */
    public function overtime(Request $request, WorkTimeService $svc): JsonResponse
    {
        $screen = $this->screen($request, WorkTimeScreen::canTimesheets());
        $d = $request->validate(['approve' => ['required', 'boolean'], 'days' => ['required', 'array', 'min:1', 'max:500'], 'days.*.employee' => ['required', 'uuid'], 'days.*.date' => ['required', 'date_format:Y-m-d'],
            'hours' => ['nullable', 'numeric', 'min:0.01', 'max:24'], 'note' => ['nullable', 'string', 'max:255']]);
        $days = array_map(fn ($x) => $x + (filled($d['hours'] ?? null) && count($d['days']) === 1 ? ['centi' => (int) round((float) $d['hours'] * 100)] : []), $d['days']);

        return $this->act(function (Actor $actor) use ($svc, $d, $days, $screen, $request) {
            $n = $svc->decideOvertime($actor, $days, (bool) $d['approve'], $d['note'] ?? null, $screen->tz());
            Cache::forget(WorkTimeScreen::waitingKey($request->user()->id));

            return ['message' => 'Overtime '.($d['approve'] ? 'approved' : 'refused').' for '.Words::count($n, 'day').'.'];
        });
    }

    // -------------------------------------------------------------------------------------------- Rota

    public function rota(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, WorkTimeScreen::canRota())->rota($request->query()));
    }

    public function rotaExport(Request $request, Exporter $exporter, ExportController $exports): StreamedResponse|JsonResponse
    {
        return $exports->send($request, $exporter, $this->screen($request, WorkTimeScreen::canRota())->rotaFile($request->query()), $this->format($request));
    }

    /** set (a shift, or none = day off, for some people and days) · clear · copy (last week) · publish. */
    public function rotaSave(Request $request, WorkTimeService $svc): JsonResponse
    {
        $this->screen($request, WorkTimeScreen::canRota());
        $d = $request->validate(['action' => ['required', 'in:set,clear,copy,publish'], 'branch' => ['required', 'uuid'], 'week' => ['required_if:action,copy,publish', 'nullable', 'date_format:Y-m-d'],
            'shift' => ['nullable', 'uuid'], 'cells' => ['required_if:action,set,clear', 'nullable', 'array', 'max:700'], 'cells.*.employee' => ['required', 'uuid'], 'cells.*.date' => ['required', 'date_format:Y-m-d']]);
        $branch = $this->branch($d['branch']);

        return $this->act(function (Actor $actor) use ($svc, $d, $branch) {
            $n = match ($d['action']) {
                'copy' => $svc->copyRota($actor, $branch, $d['week']),
                'publish' => $svc->publishRota($actor, $branch, $d['week']),
                default => $svc->setRota($actor, $branch, $d['cells'], $d['shift'] ?? null, $d['action'] === 'clear'),
            };

            return ['message' => match (true) {
                $d['action'] === 'copy' => $n ? Words::count($n, 'day').' copied from the week before.' : 'Nothing to copy: the week before is empty, or this week is already filled in.',
                $d['action'] === 'publish' => 'Published. Staff see it under My leave & payslips.',
                default => 'Saved.',
            }];
        });
    }

    // -------------------------------------------------------------------------------------------- Working hours (setup)

    public function setup(Request $request): JsonResponse
    {
        return response()->json($this->screen($request, WorkTimeScreen::canSetup())->setup($request->query()));
    }

    public function shiftSave(Request $request, WorkTimeService $svc, ?string $id = null): JsonResponse
    {
        $this->screen($request, WorkTimeScreen::canSetup());
        $d = $request->validate(['name' => ['required', 'string', 'max:60'], 'colour' => ['nullable', Rule::in(array_keys(WorkShift::COLOURS))], 'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['required', 'date_format:H:i'], 'break_minutes' => ['nullable', 'integer', 'min:0', 'max:480'], 'from' => ['nullable', 'date_format:Y-m-d']],
            ['name.*' => 'Name the shift.', 'starts_at.*' => 'Enter when it starts.', 'ends_at.*' => 'Enter when it ends.', 'break_minutes.*' => 'The break is in minutes (0 to 480).']);

        return $this->act(fn (Actor $actor) => ['id' => $svc->saveShift($actor, $id ? WorkShift::findOrFail($id) : new WorkShift, $d, $d['from'] ?? null)->id, 'message' => 'Saved.']);
    }

    public function weekSave(Request $request, WorkTimeService $svc, ?string $id = null): JsonResponse
    {
        $this->screen($request, WorkTimeScreen::canSetup());
        $d = $request->validate(['name' => ['required', 'string', 'max:60'], 'days' => ['required', 'array'], 'days.*' => ['nullable', 'uuid'], 'from' => ['nullable', 'date_format:Y-m-d']], ['name.*' => 'Name these hours.']);

        return $this->act(fn (Actor $actor) => ['id' => $svc->savePattern($actor, $id ? WorkPattern::findOrFail($id) : new WorkPattern, $d['name'], $d['days'], $d['from'] ?? null)->id, 'message' => 'Saved.']);
    }

    /** week empty = no fixed week of their own from that day. */
    public function assign(Request $request, WorkTimeService $svc): JsonResponse
    {
        $this->screen($request, WorkTimeScreen::canSetup());
        $d = $request->validate(['week' => ['nullable', 'uuid'], 'people' => ['array'], 'people.*' => ['uuid'], 'departments' => ['array'], 'departments.*' => ['uuid'], 'from' => ['required', 'date_format:Y-m-d']],
            ['from.*' => 'Enter from which day.']);

        return $this->act(fn (Actor $actor) => ['message' => 'Saved for '.Words::count($svc->assign($actor, filled($d['week'] ?? null) ? WorkPattern::findOrFail($d['week']) : null,
            $d['people'] ?? [], $d['departments'] ?? [], $d['from']), 'person or department', 'people or departments').'.']);
    }

    public function archive(Request $request, ArchiveService $svc, string $kind, string $id): JsonResponse
    {
        $this->screen($request, WorkTimeScreen::canSetup());
        $r = ($kind === 'shift' ? WorkShift::class : WorkPattern::class)::findOrFail($id);
        $v = $request->validate(['restore' => ['boolean'], 'reason' => ['required_unless:restore,true', 'nullable', 'string', 'min:3', 'max:255']], ['reason.*' => 'Say why (at least 3 letters).']);

        return $this->act(function (Actor $actor) use ($svc, $r, $v) {
            ($v['restore'] ?? false) ? $svc->restore($actor, $r) : $svc->archive($actor, $r, $v['reason']);

            return ['message' => ($v['restore'] ?? false) ? 'Restored.' : 'Archived.'];
        });
    }

    public function holiday(Request $request, WorkTimeService $svc): JsonResponse
    {
        $this->screen($request, WorkTimeScreen::canSetup());
        $d = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'name' => ['nullable', 'string', 'max:80'], 'is_holiday' => ['required', 'boolean']], ['date.*' => 'Enter the day.']);

        return $this->act(function (Actor $actor) use ($svc, $d) {
            $svc->saveHoliday($actor, $d['date'], (string) ($d['name'] ?? ''), (bool) $d['is_holiday']);

            return ['message' => 'Saved.'];
        });
    }

    public function rules(Request $request, WorkTimeService $svc): JsonResponse
    {
        $this->screen($request, WorkTimeScreen::canSetup());
        $modes = ['required', Rule::in(array_keys(AttendanceRule::MODES))];
        $rate = ['nullable', 'numeric', 'min:1', 'max:5'];
        $d = $request->validate(['grace_minutes' => ['required', 'integer', 'min:0', 'max:240'], 'late_mode' => $modes, 'absent_mode' => $modes, 'minimum_overtime_minutes' => ['required', 'integer', 'min:0', 'max:240'],
            'count_early' => ['required', 'boolean'], 'rest_day_overtime' => ['required', 'boolean'], 'holiday_overtime' => ['required', 'boolean'], 'rest_rate' => $rate, 'holiday_rate' => $rate,
            'weekly_hours' => ['nullable', 'integer', 'min:1', 'max:168']],
            ['rest_rate.*' => 'A rate from 1 to 5 times the hourly pay, or empty.', 'holiday_rate.*' => 'A rate from 1 to 5 times the hourly pay, or empty.', 'weekly_hours.*' => 'Hours a week: 1 to 168, or empty.']);
        $bp = fn ($v) => filled($v) ? (int) round((float) $v * 10000) : null;

        return $this->act(function (Actor $actor) use ($svc, $d, $bp) {
            $svc->saveRules($actor, ['rest_rate_bp' => $bp($d['rest_rate'] ?? null), 'holiday_rate_bp' => $bp($d['holiday_rate'] ?? null), 'weekly_hours' => filled($d['weekly_hours'] ?? null) ? (int) $d['weekly_hours'] : null,
                'grace_minutes' => (int) $d['grace_minutes'], 'minimum_overtime_minutes' => (int) $d['minimum_overtime_minutes'], 'count_early' => (bool) $d['count_early'],
                'rest_day_overtime' => (bool) $d['rest_day_overtime'], 'holiday_overtime' => (bool) $d['holiday_overtime']] + $d);

            return ['message' => 'Rules saved.'];
        });
    }
}
