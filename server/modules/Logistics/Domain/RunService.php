<?php

namespace Modules\Logistics\Domain;

use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Domain\Sync\ReviewQueue;
use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\SalesOrder;
use App\Models\User;
use App\Security\Authorizer;
use Illuminate\Support\Carbon;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliveryVehicle;

/**
 * Runs: a rider's deliveries in order, the start, and the cash handed in at the end. Cash taken at the door is in "Cash
 * with delivery riders" from the moment of delivery; someone other than the rider counts it into the office, and a
 * difference goes to cash over/short with a review item, never silently.
 */
final class RunService
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly DocumentNumbers $numbers,
        private readonly ReviewQueue $reviews,
    ) {}

    /** @param  list<string>  $jobIds  in the order to visit them */
    public function plan(Actor $actor, Branch $branch, User|DeliveryCourier $rider, array $jobIds, string|DeliveryVehicle|null $vehicle = null, ?string $note = null): DeliveryRun
    {
        $this->require($actor, 'logistics.dispatch', $branch);
        $this->checkRider($rider, $branch);
        self::checkVehicle($vehicle, $branch);

        return $this->recorder->transaction(function () use ($actor, $branch, $rider, $jobIds, $vehicle, $note) {
            $run = (new DeliveryRun)->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $branch->id, 'number' => $this->numbers->next($actor->tenantId, 'delivery_run'),
                'status' => 'planned', 'created_by_name' => $actor->name] + self::details($rider, $vehicle, $note, count(array_unique($jobIds))));
            $this->recorder->save($actor, $run, 'delivery_run.planned', branchId: $branch->id);
            $this->put($actor, $run, $jobIds);

            return $run->fresh('jobs');
        });
    }

    /**
     * Another rider, other deliveries or another order, until it leaves.
     *
     * @param  list<string>  $jobIds
     */
    public function change(Actor $actor, DeliveryRun $run, User|DeliveryCourier $rider, array $jobIds, string|DeliveryVehicle|null $vehicle = null, ?string $note = null): DeliveryRun
    {
        $this->require($actor, 'logistics.dispatch', $run->branch);
        $this->checkRider($rider, $run->branch);
        self::checkVehicle($vehicle, $run->branch);

        return $this->recorder->transaction(function () use ($actor, $run, $rider, $jobIds, $vehicle, $note) {
            $run = $this->planned($run);
            $run->forceFill(self::details($rider, $vehicle, $note, count(array_unique($jobIds))));
            $this->recorder->save($actor, $run, 'delivery_run.changed', branchId: $run->branch_id);
            $this->put($actor, $run, $jobIds);

            return $run->fresh('jobs');
        });
    }

    /** Leaves with the goods: the rider starts it, or whoever sends them. */
    public function start(Actor $actor, DeliveryRun $run, ?Carbon $at = null): DeliveryRun
    {
        $mine = $actor->user && $actor->user->id === $run->rider_id && $this->authz->allows($actor->user, 'logistics.ride', $run->branch);
        if (! $mine) {
            $this->require($actor, 'logistics.dispatch', $run->branch);
        }

        return $this->recorder->transaction(function () use ($actor, $run, $at) {
            $run = DeliveryRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status === 'out') {
                return $run; // pressed twice
            }
            $run = $this->planned($run);
            $jobs = DeliveryJob::where('run_id', $run->id)->orderBy('sequence')->lockForUpdate()->get();
            if ($jobs->isEmpty()) {
                throw new DomainException('Put at least one delivery on the run.');
            }
            foreach ($jobs as $job) {
                $order = $job->source_type === 'sales_order' ? SalesOrder::find($job->source_id) : null;
                if ($order && ! in_array($order->status, ['confirmed', 'ready'], true)) {
                    throw new DomainException("Order {$job->source_number} is ".strtolower(SalesOrder::STATUSES[$order->status]).': take it off the run.');
                }
                $job->forceFill(['status' => 'out', 'out_at' => $at ?? now(), 'attempts' => $job->attempts + 1]
                    + ($order ? ['collect_minor' => $order->payment_status === 'paid' ? 0 : (int) $order->total_minor] : []));
                $this->recorder->save($actor, $job, 'delivery_job.sent', branchId: $job->branch_id);
            }
            $run->forceFill(['status' => 'out', 'started_at' => $at ?? now()]);

            return $this->recorder->save($actor, $run, 'delivery_run.started', branchId: $run->branch_id);
        });
    }

    public function cancel(Actor $actor, DeliveryRun $run, string $reason): DeliveryRun
    {
        $this->require($actor, 'logistics.dispatch', $run->branch);
        if (trim($reason) === '') {
            throw new DomainException('Give the reason.');
        }

        return $this->recorder->transaction(function () use ($actor, $run, $reason) {
            $run = $this->planned($run);
            $this->put($actor, $run, []);
            $run->status = 'cancelled';

            return $this->recorder->save($actor, $run, 'delivery_run.cancelled', $reason, $run->branch_id);
        });
    }

    /** The rider's cash counted into the office by someone else. */
    public function settle(Actor $actor, DeliveryRun $run, int $countedMinor, ?string $note = null): DeliveryRun
    {
        $this->require($actor, 'logistics.cash', $run->branch);
        if ($actor->user->id === $run->rider_id) {
            throw new DomainException('Someone other than the rider counts the cash.');
        }
        if ($countedMinor < 0) {
            throw new DomainException('Enter the cash counted.');
        }
        $note = trim((string) $note);

        return $this->recorder->transaction(function () use ($actor, $run, $countedMinor, $note) {
            $run = DeliveryRun::lockForUpdate()->findOrFail($run->id);
            if ($run->status !== 'back') {
                throw new DomainException($run->status === 'out' ? 'Some deliveries are still on the road.' : 'This run has no cash to hand in.');
            }
            $difference = $countedMinor - $run->cash_expected_minor;
            if ($difference !== 0 && $note === '') {
                throw new DomainException('The cash does not match what was collected. Count again, or say why.', 'difference');
            }
            $run->forceFill(['status' => 'closed', 'cash_counted_minor' => $countedMinor, 'settled_at' => now(), 'settled_by' => $actor->user->id, 'settled_by_name' => $actor->name,
                'note' => $note === '' ? $run->note : mb_substr($note, 0, 500)]);
            $this->recorder->save($actor, $run, 'delivery_run.settled', $note ?: null, $run->branch_id);
            $this->move($actor, $run, 'rider_cash_in', 'cash_riders', 'cash_office', $countedMinor, "Cash from {$run->rider_name}, run {$run->number}");
            $short = $difference < 0;
            $this->move($actor, $run, 'rider_cash_difference', $short ? 'cash_riders' : 'cash_over_short', $short ? 'cash_over_short' : 'cash_riders', abs($difference),
                'Cash '.($short ? 'short' : 'over').", run {$run->number} ({$run->rider_name})");
            if ($difference !== 0) {
                $this->reviews->add($actor, 'rider_cash', 'delivery_run', $run->id, "Run {$run->number}: {$run->rider_name} handed in ".number_format(abs($difference) / 100, 2).' '.($short ? 'less' : 'more')
                    ." than was collected. {$note}", ['expected_minor' => $run->cash_expected_minor, 'counted_minor' => $countedMinor], $run->branch_id);
            }

            return $run;
        });
    }

    private static function details(User|DeliveryCourier $rider, string|DeliveryVehicle|null $vehicle, ?string $note, int $stops): array
    {
        $courier = $rider instanceof DeliveryCourier ? $rider : null;
        $no = $vehicle instanceof DeliveryVehicle ? $vehicle->reg_no : $vehicle;

        return ['rider_id' => $courier ? null : $rider->id, 'courier_id' => $courier?->id, 'courier_charge_minor' => $courier ? $courier->charge_minor * $stops : 0, 'rider_name' => $rider->name,
            'vehicle_id' => $vehicle instanceof DeliveryVehicle ? $vehicle->id : null, 'vehicle_no' => mb_strtoupper(mb_substr(trim((string) $no), 0, 30)) ?: null,
            'note' => mb_substr(trim((string) $note), 0, 500) ?: null];
    }

    /** @param  list<string>  $jobIds */
    private function put(Actor $actor, DeliveryRun $run, array $jobIds): void
    {
        $jobIds = array_values(array_unique($jobIds));
        foreach (DeliveryJob::where('run_id', $run->id)->whereNotIn('id', $jobIds)->lockForUpdate()->get() as $off) {
            $off->forceFill(['status' => 'waiting', 'run_id' => null, 'sequence' => null]);
            $this->recorder->save($actor, $off, 'delivery_job.off_run', branchId: $off->branch_id);
        }
        $jobs = DeliveryJob::whereIn('id', $jobIds)->where('branch_id', $run->branch_id)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        foreach ($jobIds as $i => $id) {
            $job = $jobs[$id] ?? throw new DomainException('Choose deliveries of this branch.');
            if ($job->status !== 'waiting' && $job->run_id !== $run->id) {
                throw new DomainException("{$job->number} is ".strtolower(DeliveryJob::STATUSES[$job->status]).' already.');
            }
            $job->forceFill(['status' => 'planned', 'run_id' => $run->id, 'sequence' => $i + 1]);
            $this->recorder->save($actor, $job, 'delivery_job.on_run', branchId: $job->branch_id);
        }
    }

    private function planned(DeliveryRun $run): DeliveryRun
    {
        $run = DeliveryRun::lockForUpdate()->findOrFail($run->id);
        if ($run->status !== 'planned') {
            throw new DomainException('This run is '.strtolower(DeliveryRun::STATUSES[$run->status]).'; it can no longer be changed.');
        }

        return $run;
    }

    private function checkRider(User|DeliveryCourier $rider, Branch $branch): void
    {
        if ($rider instanceof DeliveryCourier) {
            if ($rider->branch_id !== $branch->id || $rider->archived_at) {
                throw new DomainException("{$rider->name} is not a courier of {$branch->name}.");
            }

            return;
        }
        if (! $rider->is_active || ! $this->authz->allows($rider, 'logistics.ride', $branch)) {
            throw new DomainException("{$rider->name} is not a rider at {$branch->name}.");
        }
    }

    private static function checkVehicle(string|DeliveryVehicle|null $vehicle, Branch $branch): void
    {
        if ($vehicle instanceof DeliveryVehicle && ($vehicle->branch_id !== $branch->id || $vehicle->archived_at)) {
            throw new DomainException("{$vehicle->reg_no} is not a vehicle of {$branch->name}.");
        }
    }

    private function move(Actor $actor, DeliveryRun $run, string $kind, string $from, string $to, int $amount, string $memo): void
    {
        if ($amount > 0) {
            $this->recorder->save($actor, (new CashMovement)->forceFill(['tenant_id' => $actor->tenantId, 'branch_id' => $run->branch_id, 'kind' => $kind, 'from_account' => $from, 'to_account' => $to,
                'amount_minor' => $amount, 'source_type' => 'delivery_runs', 'source_id' => $run->id, 'memo' => mb_substr($memo, 0, 255), 'occurred_at' => now()]), 'cash.moved', branchId: $run->branch_id);
        }
    }

    private function require(Actor $actor, string $permission, Branch $branch): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, $permission, $branch)) {
            throw new AccessDenied;
        }
    }
}
