<?php

namespace Modules\Services\Domain;

use App\Domain\Customers\CustomerLedger;
use App\Domain\Demo\DemoCounter;
use App\Domain\Demo\DemoScene;
use App\Domain\Sales\ReceivablesService;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Product;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Modules\Services\Models\Appointment;
use Modules\Services\Models\MembershipPlan;

/** The demo's salon and spa: appointments booked the day before and paid for at the till, the week ahead filling up, and members billed every month. */
final class ServicesDemoLife implements DemoLife
{
    private const SERVICES = ['Swedish Massage (60 min)', 'Classic Facial', 'Manicure', 'Pedicure', 'Gel Polish (hands)', 'Cornrows', 'Wash and Set', 'Body Scrub and Wrap', 'Hot Stone Massage'];

    /** The hours people book; each with the first or the second stylist. */
    private const SLOTS = [[10, 0], [12, 1], [15, 1], [17, 0]];

    public function __construct(private readonly AppointmentService $appointments, private readonly MembershipService $memberships, private readonly CustomerLedger $ledger,
        private readonly ReceivablesService $receivables) {}

    public function open(DemoScene $scene): void
    {
        foreach ($scene->branches('services') as $i => $branch) {
            $scene->every(1, 18, function (CarbonImmutable $when, int $n) use ($scene, $branch, $i) {
                foreach (array_slice([...self::SLOTS, ...self::SLOTS], ($n + $i) % 4, 2 + $n % 2) as $k => $slot) {
                    $this->appointment($scene, $branch, $when->addDay(), $slot, $n * 3 + $k + $i);
                }
            });
            $scene->on($scene->ago(0, 8), function () use ($scene, $branch, $i) { // the days ahead
                for ($d = 2; $d <= 6; $d++) {
                    foreach (array_slice(self::SLOTS, $d % 2, 3) as $k => $slot) {
                        $this->book($scene, $branch, CarbonImmutable::now()->addDays($d), $slot, $d * 4 + $k + $i);
                    }
                }
            });
        }
        if ($scene->has('services')) {
            $this->members($scene);
        }
    }

    private function book(DemoScene $scene, Branch $branch, CarbonImmutable $day, array $slot, int $n): ?Appointment
    {
        [$hour, $who] = $slot;
        $staff = AppointmentService::staff($branch->id);
        try {
            $a = $this->appointments->book($scene->manager('services'), new Appointment, ['branch_id' => $branch->id, 'employee_id' => $staff[$who % count($staff)]->id,
                'product_id' => $scene->product('services', self::SERVICES[$n % count(self::SERVICES)])->id, 'starts_at' => $day->setTime($hour, 0)->toDateTimeString(),
                'customer_id' => $scene->customer('services')->id, 'note' => $n % 6 === 0 ? 'Prefers no scent' : null]);
            $scene->tally('appointments');

            return $a;
        } catch (DomainException $e) {
            if ($e->errorCode !== 'staff_busy') { // that slot is taken, as happens
                throw $e;
            }

            return null;
        }
    }

    private function appointment(DemoScene $scene, Branch $branch, CarbonImmutable $day, array $slot, int $n): void
    {
        $manager = $scene->manager('services');
        $a = $this->book($scene, $branch, $day, $slot, $n);
        if (! $a) {
            return;
        }
        if ($n % 13 === 7) {
            $scene->on($day->setTime(19, 30), fn () => $this->appointments->setStatus($manager, $a->fresh(), 'no_show', 'Did not come, phone off'));

            return;
        }
        $scene->on($day->setTime(7, 30), fn () => $scene->atTill($branch, function (DemoCounter $till) use ($scene, $manager, $a) {
            $a = $this->appointments->setStatus($manager, $a->fresh(), 'arrived');
            $till->sell([DemoCounter::item(Product::findOrFail($a->product_id), line: ['appointment_id' => $a->id, 'staff_id' => $a->employee_id])], ['customer_id' => $a->customer_id], $scene->dice->rand());
        }, $slot[0] + 1));
    }

    /** Eight members join over the months; each is invoiced every month and pays within the week, one of them late. */
    private function members(DemoScene $scene): void
    {
        $branches = $scene->branches('services');
        $members = [];
        foreach (MembershipPlan::where('is_active', true)->orderBy('name')->get() as $p => $plan) {
            for ($i = 0; $i < 4; $i++) {
                $customer = $scene->customer('services', $p * 4 + $i);
                $scene->on($scene->ago(max(2, 150 - ($p * 4 + $i) * 20), 14), function () use ($scene, $customer, $plan, $branches, $i, &$members) {
                    $this->memberships->enrol($scene->owner, $customer, $plan, $branches[$i % count($branches)]);
                    $members[$customer->id] = [$customer, $branches[$i % count($branches)]];
                    $scene->tally('members');
                });
            }
        }
        $scene->every(1, 7, fn () => $this->memberships->billDue($scene->owner));
        $scene->weekly([5], 13, function (CarbonImmutable $when) use ($scene, &$members) {
            foreach (array_values($members) as $k => [$customer, $branch]) {
                foreach ($k === 2 && $when->diffInDays($scene->until) < 50 ? [] : $this->ledger->openItems($customer->id) as $open) {
                    $this->receivables->recordPayment($scene->accountant, $customer, $branch, 'momo', (int) $open->open_minor, 'MM-'.$open->doc_number, invoiceIds: [$open->doc_id], provider: 'mtn');
                    $scene->tally('customer payments');
                }
            }
        });
    }
}
