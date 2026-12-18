<?php

namespace App\Domain\Demo;

use App\Domain\Iot\Sensors;
use App\Domain\Service\Maintenance;
use App\Domain\Service\ServiceDesk;
use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\IotAlarm;
use App\Models\IotSensor;
use App\Models\MaintenanceAsset;
use App\Models\MaintenanceOrder;
use App\Models\MaintenancePlan;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * Looking after customers and equipment in the sales demo: service desk tickets, machines with their servicing plans, and
 * fridge sensors. The vaccine fridge had a power cut nine days ago (alarm, work order, stock moved); a freezer is too warm
 * right now, for the presenter to answer.
 */
final class DemoCare implements DemoLife
{
    /** [days ago, business, kind, priority, how it came in, subject, what they said, the answer, how it was solved (null: still open), days to solve, stars] */
    private const TICKETS = [
        [140, 'grocery', 'complaint', 'high', 'whatsapp', 'Milk was sour', 'The milk I bought yesterday was sour when we opened it.', 'Sorry about this. Please bring the pack and the receipt; we will replace it.', 'Replaced the milk and checked the chiller', 1, 5],
        [118, 'electronics', 'warranty', 'normal', 'counter', 'TV shows lines', 'Lines across the screen after two months.', 'Please bring it in, it is under warranty.', 'Screen replaced under warranty', 6, 4],
        [101, 'fashion', 'request', 'low', 'web', 'Is the kaftan back in size L?', 'I would like the white linen kaftan in L.', 'It arrives on Friday; we have put one aside for you.', 'Customer collected it', 3, 5],
        [84, 'restaurant', 'complaint', 'urgent', 'phone', 'Waited an hour for food', 'We waited an hour on Saturday evening.', 'We are sorry. The kitchen was short of one cook.', 'Apology and a free dessert on the next visit', 2, 3],
        [63, 'pharmacy', 'support', 'normal', 'whatsapp', 'Do you have Metformin 500mg?', 'Good morning, do you have it in stock?', 'Yes, at both branches. Bring your prescription.', 'Answered; customer bought it at Osu', 0, 5],
        [47, 'retail_wholesale', 'complaint', 'high', 'phone', 'Two cartons missing from delivery', 'We ordered ten cartons and got eight.', 'We are checking with the driver now.', 'The two cartons were still on the van; delivered the same day', 1, 4],
        [33, 'services', 'request', 'normal', 'web', 'Change my appointment', 'Can I move my massage from Thursday to Saturday?', 'Saturday at 10:00 is free. Shall we book it?', 'Moved to Saturday 10:00', 1, 5],
        [21, 'electronics', 'return', 'normal', 'counter', 'Wants to return a speaker', 'It is not loud enough for our church.', 'You can return it within seven days with the receipt.', 'Exchanged for a bigger one', 2, 4],
        [12, 'manufacturing', 'complaint', 'high', 'email', 'Bread arrived late twice', 'The bread came after the children had eaten.', 'We have moved your delivery to 5:30.', 'Delivery moved to the first round', 3, 4],
        [6, 'grocery', 'support', 'normal', 'whatsapp', 'Do you deliver to Sakumono?', 'How much is delivery?', 'Yes, GHS 25 within the hour.', 'Answered', 0, 5],
        [3, 'fashion', 'complaint', 'high', 'whatsapp', 'Colour ran in the wash', 'The blue print dress lost its colour.', 'Sorry to hear that. Could you send a photo of the label?', null, 0, 0],
        [2, 'electronics', 'warranty', 'high', 'phone', 'Laptop does not charge', 'It stopped charging this morning and I have an exam.', 'Please bring it in today; we will lend you a charger.', null, 0, 0],
        [1, 'pharmacy', 'support', 'normal', 'web', 'Price of a blood pressure machine', 'How much is it, and is there a warranty?', null, null, 0, 0],
        [1, 'restaurant', 'request', 'normal', 'whatsapp', 'Table for 12 on Saturday', 'Is the upstairs room free on Saturday evening?', null, null, 0, 0],
        [0, 'retail_wholesale', 'complaint', 'urgent', 'phone', 'Invoice shows the wrong price', 'We agreed the old price for the rice.', null, null, 0, 0],
    ];

    /** [days ago, business, subject, details, how it was solved (null: open)] */
    private const STAFF_REQUESTS = [
        [75, 'restaurant', 'Kitchen printer is fading', 'The cooks can hardly read the orders.', 'Printer head cleaned, works again'],
        [2, 'fashion', 'More hangers for the new stock', '200 hangers needed before the weekend.', null],
    ];

    /** [business, branch number, name, kind, make, meter, servicing, every days, every so many on the meter, checklist] */
    private const MACHINES = [
        ['grocery', 0, 'Generator 60 kVA', 'generator', 'Perkins', 'hours', 'Oil and filter change', 60, 250, ['Change oil', 'Change oil and fuel filters', 'Check battery and belts', 'Run for 15 minutes under load']],
        ['grocery', 1, 'Walk-in freezer', 'fridge', 'Carrier', null, 'Clean the condenser', 90, null, ['Clean condenser', 'Check door seals', 'Check gas pressure']],
        ['pharmacy', 0, 'Vaccine fridge', 'fridge', 'Vestfrost', null, 'Quarterly service', 90, null, ['Clean coils', 'Check seals', 'Compare with a second thermometer']],
        ['restaurant', 0, 'Dining room air conditioners', 'air_conditioner', 'Midea', null, 'Clean filters', 45, null, ['Wash filters', 'Check drain']],
        ['manufacturing', 0, 'Delivery truck', 'vehicle', 'Hyundai', 'km', 'Service', 80, 5000, ['Oil and filters', 'Brakes', 'Tyres', 'Lights']],
        ['manufacturing', 1, 'Bakery oven', 'machine', 'Sveba', null, 'Monthly check', 30, null, ['Check burners', 'Clean flue', 'Check the thermostat']],
    ];

    /** [business, branch number, name, kind, machine it watches, usual temperature] */
    private const SENSORS = [
        ['pharmacy', 0, 'Vaccine fridge, dispensary', 'fridge', 'Vaccine fridge', 4.6], ['pharmacy', 1, 'Medicine fridge', 'fridge', null, 5.1],
        ['grocery', 0, 'Dairy cold room', 'cold_room', null, 4.0], ['grocery', 1, 'Walk-in freezer', 'freezer', 'Walk-in freezer', -19.0],
    ];

    /** @var array<string, MaintenanceAsset> by name */
    private array $machines = [];

    public function __construct(private readonly ServiceDesk $desk, private readonly Maintenance $maintenance, private readonly Sensors $sensors) {}

    public function open(DemoScene $scene): void
    {
        if (ServiceDesk::enabled()) {
            $this->tickets($scene);
            $this->machines($scene);
        }
        if (Sensors::enabled()) {
            $this->sensors($scene);
        }
    }

    private function tickets(DemoScene $scene): void
    {
        foreach (self::TICKETS as $i => [$ago, $module, $kind, $priority, $source, $subject, $said, $answer, $solved, $days, $stars]) {
            if (! $scene->has($module)) {
                continue;
            }
            $manager = $scene->manager($module);
            $by = in_array($source, ['email', 'web'], true) ? 'sms' : 'whatsapp';
            $steps = [[0, 8, function (stdClass $s) use ($scene, $module, $kind, $priority, $source, $subject, $said, $manager, $i, $ago) {
                $customer = $scene->customer($module, $i);
                $s->ticket = $this->desk->open($manager, ['subject' => $subject, 'description' => $said, 'kind' => $kind, 'priority' => $priority, 'source' => $source, 'customer_id' => $customer->id,
                    'contact_phone' => $customer->phone, 'branch_id' => $scene->branches($module)[0]->id, 'assigned_to' => $ago > 1 ? $manager->id : null]);
                $scene->tally('tickets');
            }]];
            if ($answer) {
                $steps[] = [0, 9, fn (stdClass $s) => $this->desk->reply($manager, $s->ticket->fresh(), $answer, $by, $ago === 3)];
            }
            if ($solved) {
                $steps[] = [$days, 17, fn (stdClass $s) => $this->desk->resolve($manager, $s->ticket->fresh(), $solved, $by)];
                $steps[] = [$days + 1, 12, fn (stdClass $s) => $this->desk->rate($s->ticket->fresh(), $stars)];
            }
            $scene->story($scene->ago($ago, 8), $steps);
        }
        foreach (self::STAFF_REQUESTS as [$ago, $module, $subject, $details, $solved]) {
            if ($scene->has($module)) {
                $scene->story($scene->ago($ago, 10), [
                    [0, 10, function (stdClass $s) use ($scene, $module, $subject, $details) {
                        $s->ticket = $this->desk->open($scene->manager($module), ['subject' => $subject, 'description' => $details, 'kind' => 'internal', 'branch_id' => $scene->branches($module)[0]->id]);
                    }],
                    ...($solved ? [[2, 14, fn (stdClass $s) => $this->desk->resolve($scene->owner, $s->ticket->fresh(), $solved)]] : []),
                ]);
            }
        }
    }

    private function machines(DemoScene $scene): void
    {
        foreach (self::MACHINES as [$module, $n, $name, $category, $make, $meter, $work, $days, $every, $checklist]) {
            $branch = $scene->branches($module)[$n] ?? null;
            if (! $branch) {
                continue;
            }
            $manager = $scene->manager($module);
            $machine = $this->maintenance->saveAsset($manager, new MaintenanceAsset, ['name' => $name, 'category' => $category, 'make' => $make, 'branch_id' => $branch->id, 'meter_unit' => $meter,
                'serial_no' => strtoupper(substr(md5($name), 0, 10)), 'acquired_on' => $scene->start->subMonths(14)->toDateString(), 'warranty_until' => $scene->start->addMonths(10)->toDateString()]);
            $this->machines[$name] = $machine;
            if ($meter) {
                $this->maintenance->meter($manager, $machine, $meter === 'km' ? 41200 : 1830);
                $scene->every(14, 17, function (CarbonImmutable $when, int $k) use ($manager, $machine, $meter) {
                    $now = $machine->fresh();
                    $this->maintenance->meter($manager, $now, (float) $now->meter_reading + ($meter === 'km' ? 780 + $k % 4 * 35 : 44 + $k % 5));
                }, 10);
            }
            $this->maintenance->savePlan($manager, $machine->fresh(), new MaintenancePlan, ['name' => $work, 'every_days' => $days, 'every_meter' => $every, 'checklist' => $checklist,
                'assigned_to' => $manager->id, 'last_done_on' => $scene->start->subDays(20)->toDateString()]);
        }
        $scene->every(1, 6, fn () => $this->maintenance->duePlans($scene->owner->tenantId));
        $scene->every(1, 16, function (CarbonImmutable $when) use ($scene) { // done three days after it falls due; the latest is still to do
            if ($when->diffInDays($scene->until) < 5) {
                return;
            }
            foreach (MaintenanceOrder::with('asset')->where('kind', 'planned')->whereIn('status', ['open', 'working'])->where('created_at', '<', $when->subDays(3))->get() as $o) {
                $who = $this->managerAt($scene, $o->asset->branch_id);
                $this->maintenance->labour($who, $o, 90, 'Servicing');
                $this->maintenance->complete($who, $o->fresh('asset'), ['outcome' => 'Serviced, all in order', 'checklist' => array_map(fn ($c) => ['done' => true] + (array) $c, $o->checklist ?? []),
                    'meter_reading' => $o->asset->meter_reading]);
                $scene->tally('services done');
            }
        });
    }

    private function sensors(DemoScene $scene): void
    {
        foreach (self::SENSORS as $n => [$module, $at, $name, $kind, $machine, $usual]) {
            $branch = $scene->branches($module)[$at] ?? null;
            if (! $branch) {
                continue;
            }
            $sensor = $this->sensors->save($scene->manager($module), new IotSensor, ['branch_id' => $branch->id, 'kind' => $kind, 'name' => $name,
                'asset_id' => isset($this->machines[$machine]) ? $this->machines[$machine]->id : null, 'delay_minutes' => 20, 'silent_minutes' => 1440]); // a demo's sensor may rest overnight
            // Every three hours; every half-hour in the days someone will look at closely.
            for ($when = $scene->start->startOfDay()->addDay()->addMinutes(7 * $n); $when->lte($scene->until); $when = $when->addMinutes($when->diffInDays($scene->until) < 12 ? 30 : 180)) {
                $temp = round($usual + sin($when->hour / 24 * 6.28 - 2) * 0.6 + ($scene->dice->rand() - 0.5) * 0.5 + $this->trouble($scene, $n, $when), 1);
                $scene->on($when, function () use ($scene, $sensor, $temp, $when) {
                    $this->sensors->record($sensor, ['read_at' => $when, 'temperature' => $temp, 'battery' => max(40, 100 - (int) ($scene->start->diffInDays($when) / 4))]);
                    $scene->tally('sensor readings');
                });
            }
        }
        if ($scene->has('pharmacy')) {
            $this->powerCut($scene, $scene->branches('pharmacy')[0]);
        }
    }

    /** How far off the usual temperature: the vaccine fridge for two hours nine days ago, the freezer for the last two hours. */
    private function trouble(DemoScene $scene, int $n, CarbonImmutable $when): float
    {
        return match (true) {
            $n === 0 && $when->between($scene->ago(9, 13, 30), $scene->ago(9, 15, 45)) => 5.5,
            $n === 3 && $when->gt($scene->until->subHours(2)) => 8.5,
            default => 0.0,
        };
    }

    private function powerCut(DemoScene $scene, Branch $branch): void
    {
        $manager = $scene->manager('pharmacy');
        $scene->on($scene->ago(9, 16, 30), function () use ($scene, $manager, $branch) {
            $alarm = IotAlarm::where('branch_id', $branch->id)->whereIn('status', ['open', 'acknowledged'])->latest('started_at')->first();
            if ($alarm) {
                $this->sensors->acknowledge($manager, $alarm, 'moved', 'Power cut on Oxford Street. Vaccines moved to the cold box within 40 minutes, all still below 8 °C.');
                $scene->tally('fridge alarms answered');
            }
        });
        $scene->on($scene->ago(8, 11), function () use ($manager) {
            $order = isset($this->machines['Vaccine fridge']) ? MaintenanceOrder::with('asset')->where('asset_id', $this->machines['Vaccine fridge']->id)->where('kind', 'breakdown')
                ->whereIn('status', ['open', 'working'])->first() : null;
            if ($order) {
                $this->maintenance->labour($manager, $order, 60, 'Voltage guard fitted');
                $this->maintenance->complete($manager, $order->fresh('asset'), ['outcome' => 'Voltage guard replaced; fridge holds 4.5 °C']);
            }
        });
    }

    private function managerAt(DemoScene $scene, string $branchId): Actor
    {
        foreach ($scene->businesses as $b) {
            foreach ($b['branches'] as $branch) {
                if ($branch->id === $branchId) {
                    return $b['manager'];
                }
            }
        }

        return $scene->owner;
    }
}
