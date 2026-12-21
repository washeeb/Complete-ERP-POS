<?php

namespace App\Domain\Hr;

use App\Domain\Devices\PosAuthService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Employee;
use App\Models\User;
use App\Security\Authorizer;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Clock in / out (owner decision 2026-10-14: on the till with the staff PIN; works offline with the person's offline
 * sign-in on that till). Events are append-only; a manager corrects with a new event or by voiding one, with a reason.
 * Events made on a branch server travel up to head office for payroll. Each event belongs to the employee (and to their
 * sign-in when they have one), so staff without a sign-in can clock in on a clock-in device (HR part 3).
 */
final class AttendanceService
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz, private readonly PosAuthService $auth) {}

    /** Online clocking at a till: the PIN is checked here (with the usual lockout). */
    public function clockWithPin(Device $device, string $username, string $pin, string $kind, string $eventId, ?CarbonInterface $at = null): array
    {
        $user = $this->auth->verifyPin($device, $username, $pin);

        return $this->clock($device, $user, $kind, $eventId, $at ?? now(), 'till');
    }

    /** @return array{status: string, name: string, kind: string, at: string} */
    public function clock(Device $device, User $user, string $kind, string $eventId, CarbonInterface $at, string $source): array
    {
        if (! in_array($kind, ['in', 'out'], true)) {
            throw new DomainException('Clock in or clock out?', 'malformed');
        }
        if (Carbon::parse($at)->isAfter(now()->addMinutes(5))) {
            throw new DomainException('The till clock is ahead of the server. Fix the device time and try again.', 'clock_skew');
        }
        if (DB::table('attendance_events')->where('id', $eventId)->exists()) {
            return ['status' => 'duplicate', 'name' => $user->name, 'kind' => $kind, 'at' => Carbon::parse($at)->toIso8601String()];
        }
        $this->recorder->transaction(fn () => $this->insert(self::employeeOf($user), $user, $device->branch_id, $device->id, $kind, $at, $source, null, null, $user->name, $eventId,
            Actor::user($user, 'pos', $device->id)));

        return ['status' => 'accepted', 'name' => $user->name, 'kind' => $kind, 'at' => Carbon::parse($at)->toIso8601String()];
    }

    /** A manager adds a missing clock-in or clock-out, for an employee (or the employee of a sign-in). */
    public function addManual(Actor $actor, User|Employee $who, Branch $branch, string $kind, string $at, string $reason): void
    {
        $this->requireManager($actor, $branch);
        if (! in_array($kind, ['in', 'out'], true) || trim($reason) === '') {
            throw new DomainException('Choose in or out and give a reason.');
        }
        if (Carbon::parse($at)->isFuture()) {
            throw new DomainException('A time in the future cannot be recorded.');
        }
        [$employee, $user] = $who instanceof Employee ? [$who, $who->user] : [self::employeeOf($who), $who];
        $this->recorder->transaction(fn () => $this->insert($employee, $user, $branch->id, null, $kind, Carbon::parse($at), 'manual', null, $reason, $actor->name, null, $actor));
    }

    /** A manager cancels a wrong event (the event stays; a voiding event is added). */
    public function void(Actor $actor, string $eventId, string $reason): void
    {
        $e = DB::table('attendance_events')->where('id', $eventId)->first() ?? throw new DomainException('That clock event does not exist.');
        $this->requireManager($actor, Branch::findOrFail($e->branch_id));
        if (trim($reason) === '') {
            throw new DomainException('Give a reason.');
        }
        if (DB::table('attendance_events')->where('voids_id', $eventId)->exists() || $e->voids_id) {
            throw new DomainException('Already corrected.');
        }
        $employee = $e->employee_id ? Employee::find($e->employee_id) : null;
        $user = $e->user_id ? User::find($e->user_id) : null;
        $this->recorder->transaction(fn () => $this->insert($employee ?? ($user ? self::employeeOf($user) : null), $user, $e->branch_id, null, $e->kind, Carbon::parse($e->occurred_at), 'manual',
            $eventId, $reason, $actor->name, null, $actor));
    }

    /** Insert events received from another node (idempotent); one from a node without the employee column gets it here. */
    public function apply(array $rows): void
    {
        foreach ($rows as $r) {
            if (empty($r['employee_id']) && ! empty($r['user_id'])) {
                $r['employee_id'] = Employee::withoutGlobalScopes()->where('user_id', $r['user_id'])->value('id');
            }
            DB::table('attendance_events')->insertOrIgnore($r);
        }
    }

    /**
     * A clock event from a clock-in device or a file (ClockService, inside its own transaction): the id of the event.
     */
    public function fromScan(Actor $actor, Employee $employee, string $branchId, ?string $deviceId, string $kind, CarbonInterface $at, string $source): string
    {
        return $this->insert($employee, $employee->user, $branchId, $deviceId, $kind, $at, $source, null, null, $actor->name, null, $actor);
    }

    private static function employeeOf(User $user): ?Employee
    {
        return Employee::where('user_id', $user->id)->first();
    }

    private function insert(?Employee $employee, ?User $user, string $branchId, ?string $deviceId, string $kind, CarbonInterface $at, string $source, ?string $voids, ?string $reason,
        string $by, ?string $id, Actor $actor): string
    {
        if (! $employee && ! $user) {
            throw new DomainException('Whose clock event is this?');
        }
        $row = ['id' => $id ?? (string) Str::uuid7(), 'tenant_id' => $employee->tenant_id ?? $user->tenant_id, 'user_id' => $user?->id, 'employee_id' => $employee?->id,
            'branch_id' => $branchId, 'device_id' => $deviceId,
            'kind' => $kind, 'occurred_at' => Carbon::parse($at)->utc()->format('Y-m-d H:i:s.u'), 'source' => $source, 'voids_id' => $voids,
            'reason' => $reason ? mb_substr($reason, 0, 255) : null, 'recorded_by_name' => $by, 'origin_node' => (string) config('erp.node.id'),
            'received_at' => now()->format('Y-m-d H:i:s.u')];
        DB::table('attendance_events')->insert($row);
        $this->recorder->audit->recordRef($actor, $voids ? 'attendance.voided' : "attendance.clock_{$kind}", $user ? 'user' : 'employee', $user->id ?? $employee->id,
            ['at' => [null, $row['occurred_at']], 'source' => [null, $source]], $reason, $branchId);
        $this->recorder->outbox->publishRaw($actor, 'attendance_batch', $row['id'], 1, "attendance.{$kind}", ['events' => [$row]]);

        return $row['id'];
    }

    private function requireManager(Actor $actor, Branch $branch): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'attendance.manage', $branch)) {
            throw new AccessDenied;
        }
    }
}
