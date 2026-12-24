<?php

namespace App\Domain\Hr;

use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\LeaveRequest;
use App\Models\LeaveType;
use App\Security\Authorizer;
use App\Support\Codes;

/** The kinds of leave a company gives (owner 2026-12-24): HR adds its own, changes the days a year and hides what is not used. */
final class LeaveTypes
{
    public function __construct(private readonly Recorder $recorder, private readonly Authorizer $authz) {}

    /** @param  array{name: string, days_per_year?: ?int, paid?: bool, needs_document?: bool}  $d */
    public function save(Actor $actor, LeaveType $type, array $d): LeaveType
    {
        $this->require($actor);
        $name = trim((string) preg_replace('/\s+/', ' ', $d['name']));
        $days = $d['days_per_year'] ?? null;
        if ($name === '' || mb_strlen($name) > 60) {
            throw new DomainException('Enter the name (at most 60 letters).');
        }
        if ($days !== null && ($days < 1 || $days > 366)) {
            throw new DomainException('Enter the days a year, from 1 to 366, or leave it empty for no limit.');
        }

        return $this->recorder->transaction(function () use ($actor, $type, $d, $name, $days) {
            if (LeaveType::whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($type->exists, fn ($q) => $q->whereKeyNot($type->id))->exists()) {
                throw new DomainException('There is already a type of leave with that name (it may be hidden).');
            }
            $paid = (bool) ($d['paid'] ?? true);
            if ($type->exists && $type->paid !== $paid && LeaveRequest::where('leave_type_id', $type->id)->exists()) {
                throw new DomainException('People have already taken this leave, so whether it is paid stays as it is. Add another type instead.');
            }
            $type->forceFill(['tenant_id' => $actor->tenantId, 'name' => $name, 'days_per_year' => $days, 'paid' => $paid, 'needs_document' => (bool) ($d['needs_document'] ?? false),
                'code' => $type->exists ? $type->code : Codes::fromName($name, LeaveType::pluck('code'), 20, '_', 'LEAVE')]);

            return $this->recorder->save($actor, $type, $type->exists ? 'leave_type.updated' : 'leave_type.created');
        });
    }

    public function show(Actor $actor, LeaveType $type, bool $shown): LeaveType
    {
        $this->require($actor);

        return $this->recorder->transaction(fn () => $this->recorder->save($actor, $type->forceFill(['is_active' => $shown]), $shown ? 'leave_type.shown' : 'leave_type.hidden'));
    }

    private function require(Actor $actor): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'hr.manage')) {
            throw new AccessDenied;
        }
    }
}
