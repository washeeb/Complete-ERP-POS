<?php

namespace Modules\Services\Domain;

use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Device;
use App\Models\Employee;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Modules\Hooks\ReturnStep;
use App\Modules\Hooks\SaleLinePart;
use App\Modules\Hooks\SaleStep;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * How a till sale meets Services: who did each service (commission, recorded by the shared sale), sessions paid from a
 * customer's pass, appointments paid for, prepaid packs sold (they become passes) and licence keys handed out. Returns
 * undo the same things.
 */
final class ServiceSales implements ReturnStep, SaleLinePart, SaleStep
{
    public function __construct(
        private readonly PassService $passes,
        private readonly AppointmentService $appointments,
        private readonly LicenceKeyService $keys,
    ) {}

    /** One till line's Services fields, checked: who did it, a session paid from the customer's pass (no charge), the appointment paid for. */
    public function line(array $l, ?Customer $customer, Product $product, int $qtyMilli, Branch $branch, Carbon $at, bool $offline, array &$flags): array
    {
        $staffId = null;
        if (! empty($l['staff_id'])) {
            $staff = Employee::find($l['staff_id']);
            if (! $staff || (! $offline && $staff->status !== 'active')) {
                $offline ? $flags[] = ['staff_unknown', "{$product->name}: done by someone not on the staff list"]
                    : throw new DomainException('Choose who did the service from the staff list.', 'staff_invalid');
            }
            $staffId = $staff?->id;
        }
        $appointment = $this->appointments->forLine($l, $branch, $offline, $flags);
        $pass = $this->passes->forLine($l, $customer, $product, $qtyMilli, $at, $offline, $flags);

        return ['columns' => ['staff_id' => $staffId ?? $appointment?->employee_id, 'service_pass_id' => $pass['pass']->id ?? null,
            'pass_item' => $pass['item'] ?? null, 'appointment_id' => $appointment?->id]]
            + ($pass ? ['price' => 0, 'key' => 'pass:'.$pass['pass']->id] : []);
    }

    public function check(Device $device, User $user, array $p, array $lines, Branch $branch, bool $offline, array &$flags): array
    {
        return [];
    }

    public function tenders(array $found): array
    {
        return [];
    }

    /** Inside the sale's transaction, after its lines are saved. */
    public function settle(Actor $actor, Sale $sale, Warehouse $warehouse, array $found, array $p, array $lines, bool $offline, array &$flags): void
    {
        $customer = $sale->customer_id ? Customer::find($sale->customer_id) : null;
        $this->passes->settleSale($actor, $sale, $customer, $offline, $flags);
        $this->appointments->paidBySale($actor, $sale, DB::table('sale_lines')->where('sale_id', $sale->id)->whereNotNull('appointment_id')
            ->orderBy('line_no')->pluck('appointment_id')->all());
        $this->keys->handOut($actor, $sale, $offline, $flags);
    }

    /** Inside a return's transaction, after its lines are saved. */
    public function settleReturn(Actor $actor, Sale $return): void
    {
        $this->passes->settleReturn($actor, $return);
        $this->keys->takeBack($actor, $return);
    }
}
