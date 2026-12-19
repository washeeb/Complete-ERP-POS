<?php

namespace Modules\Logistics\Domain;

use App\Domain\Catalog\CatalogService;
use App\Domain\Demo\DemoClock;
use App\Domain\Demo\DemoScene;
use App\Domain\Modules\ModuleService;
use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Delivery;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\TaxGroup;
use App\Models\Uom;
use App\Models\User;
use App\Modules\Hooks\DemoLife;
use App\Support\IndustryContext;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryJob;
use Modules\Logistics\Models\DeliveryRun;
use Modules\Logistics\Models\DeliverySlot;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\DeliveryZone;
use Modules\Logistics\Models\VehiclePaper;

/**
 * Deliveries in the sales demo: every business with Logistics sends its online orders, its delivery notes and a few phone
 * orders out each working day, with its own rider or an outside courier. Most are proved by the customer's code, now and
 * then nobody is home, and the cash taken at the door is counted in. The last working day is left at different points,
 * so the dispatch board has something to send, something on the road and cash to count.
 */
final class LogisticsDemoLife implements DemoLife
{
    /** [name, places, minutes, fee in GH₵] */
    private const ZONES = [['Central', ['Osu', 'Labone', 'Cantonments', 'Ridge'], 60, 15], ['East', ['East Legon', 'Spintex', 'Airport Hills'], 90, 25], ['Outer', ['Tema', 'Madina', 'Kasoa'], 150, 40]];

    private const PEOPLE = [['Nana Akoto', 'Osu'], ['Mariam Sule', 'East Legon'], ['Felix Dogbey', 'Spintex'], ['Cynthia Arhin', 'Labone'], ['Bernard Tagoe', 'Madina'], ['Josephine Ntim', 'Cantonments'],
        ['Alhassan Fuseini', 'Tema']];

    private const PHONED = ['pharmacy' => 'Monthly medicines, ordered by phone and paid for', 'grocery' => 'Weekly basket, ordered by phone and paid for', 'fashion' => 'Altered dress going back to the customer',
        'electronics' => 'Repaired phone going back to its owner', 'retail_wholesale' => 'Samples for a new shop'];

    public function __construct(private readonly DeliveryService $deliveries, private readonly RunService $runs, private readonly FleetService $fleet, private readonly ModuleService $modules,
        private readonly CatalogService $catalog, private readonly Settings $settings) {}

    public function open(DemoScene $scene): void
    {
        $n = 0;
        foreach ($scene->businesses as $module => $business) {
            $branch = $business['branches'][0];
            if (! $this->modules->isEnabled($branch, 'logistics')) {
                continue;
            }
            if ($n === 0) {
                $this->feeProduct($scene);
            }
            $this->branch($scene, $module, $branch, $n++);
        }
    }

    /** What the online shop charges for bringing it home. */
    private function feeProduct(DemoScene $scene): void
    {
        $category = $this->catalog->saveSimple($scene->owner, new Category, ['name' => 'Delivery', 'is_active' => true, 'industry_id' => IndustryContext::SHARED]);
        $product = $this->catalog->saveProduct($scene->owner, new Product, ['name' => 'Delivery', 'industry_id' => IndustryContext::SHARED, 'category_id' => $category->id, 'base_uom_id' => Uom::where('code', 'PC')->value('id'),
            'tax_group_id' => TaxGroup::where('code', 'STD')->value('id'), 'track_stock' => false, 'is_active' => true, 'units' => [], 'prices' => []], 'Sales demo');
        $this->settings->set($scene->owner, 'logistics.fee_sku', $product->sku, 'Sales demo');
    }

    private function branch(DemoScene $scene, string $module, Branch $branch, int $n): void
    {
        $manager = $scene->manager($module);
        foreach (self::ZONES as [$name, $places, $minutes, $fee]) {
            $this->deliveries->saveZone($manager, new DeliveryZone, $branch, ['name' => $name, 'areas' => $places, 'minutes' => $minutes, 'fee_minor' => $fee * 100, 'free_over_minor' => 100000]);
        }
        foreach ([['10:00', '13:00'], ['14:00', '17:00']] as [$from, $to]) {
            $this->deliveries->saveSlot($manager, new DeliverySlot, $branch, ['days' => [1, 2, 3, 4, 5, 6], 'starts_at' => $from, 'ends_at' => $to, 'cutoff_minutes' => 60, 'capacity' => 12]);
        }

        $vehicle = null;
        $plan = collect(config("demo.industries.{$module}.branches"))->firstWhere('code', $branch->code)['rider'] ?? null;
        if ($plan) {
            $who = User::where('username', 'rider.'.strtolower($branch->code))->firstOrFail();
            $vehicle = $this->vehicle($scene, $manager, $branch, $who, $plan, $n);
        } else {
            $who = $this->fleet->saveCourier($manager, new DeliveryCourier, $branch, ['name' => 'Swift Okada Couriers', 'phone' => '0200 100 900', 'charge_minor' => 2500]);
        }

        $last = $scene->lastWorkday();
        $scene->weekly([1, 2, 3, 4, 5, 6], 17, function (CarbonImmutable $when, int $k) use ($scene, $module, $branch, $who, $vehicle, $last, $n) { // the round is over by then
            if ($when->lte($last->endOfDay())) {
                $this->round($scene, $module, $branch, $who, $vehicle, $when, $k + $n, $when->isSameDay($last) ? $n % 4 : null);
            }
        }, 30);
    }

    private function vehicle(DemoScene $scene, Actor $manager, Branch $branch, User $rider, array $plan, int $n): DeliveryVehicle
    {
        $km = 8000 + $n * 5300;
        $v = $this->fleet->saveVehicle($manager, new DeliveryVehicle, $branch, ['reg_no' => $plan['reg'], 'name' => $plan['vehicle'], 'kind' => $plan['kind'], 'fuel' => 'petrol', 'odometer_km' => $km]);
        $soon = $scene->until->addDays($n === 0 ? 9 : 150 + $n * 20); // one paper runs out next week
        foreach ([['insurance', 65000, $soon], ['roadworthy', 18000, $scene->until->addDays(95 + $n * 10)]] as [$kind, $cost, $ends]) {
            $this->fleet->savePaper($manager, $v, new VehiclePaper, ['kind' => $kind, 'number' => strtoupper(substr($kind, 0, 3)).'-'.(40210 + $n),
                'starts_on' => $ends->subYear()->toDateString(), 'expires_on' => $ends->toDateString(), 'cost_minor' => $cost]);
        }
        $scene->weekly([1], 7, function () use ($scene, $rider, $v, $plan, &$km) {
            $drove = $scene->dice->between(180, 320);
            $km += $drove;
            $litres = round($drove / ($plan['kind'] === 'motorbike' ? 36 : 21), 1);
            $this->fleet->fuel(Actor::user($rider, 'cli'), $v->fresh(), ['litres' => $litres, 'amount_minor' => (int) round($litres * 1480), 'odometer_km' => $km]);
        }, 20);

        return $v;
    }

    /** @param  int|null  $leave  the last day: 0 = cash to count, 1 = still on the road, 2 = planned, not gone, 3 = not planned yet */
    private function round(DemoScene $scene, string $module, Branch $branch, User|DeliveryCourier $who, ?DeliveryVehicle $vehicle, CarbonImmutable $when, int $k, ?int $leave): void
    {
        $manager = $scene->manager($module);
        DemoClock::at($when->setTime(10, 30));
        $jobs = [];
        foreach (DeliveryJob::where('branch_id', $branch->id)->where('status', 'failed')->orderBy('number')->get() as $back) {
            $jobs[] = $this->deliveries->retry($manager, $back);
        }
        foreach (SalesOrder::where('branch_id', $branch->id)->where('fulfilment', 'delivery')->where('status', 'ready')->whereNotIn('id', $this->sent('sales_order'))->orderBy('placed_at')->get() as $order) {
            $jobs[] = $this->deliveries->create($manager, 'sales_order', $order->id);
        }
        $notes = Delivery::where('branch_id', $branch->id)->where('delivered_at', '>=', $when->subDay()->startOfDay())->whereNotIn('id', $this->sent('delivery'))->orderBy('number')->limit(4)->get();
        foreach ($notes as $i => $note) {
            $jobs[] = $this->deliveries->create($manager, 'delivery', $note->id, ['address' => 'Shop '.(4 + $k % 30 + $i).', '.self::PEOPLE[($k + $i) % 7][1].' market', 'packages' => 1 + $i % 3]);
        }
        for ($i = $leave === null ? $k % 2 : max(1, 4 - count($jobs)); $i > 0; $i--) {
            [$name, $place] = self::PEOPLE[($k * 3 + $i) % 7];
            $jobs[] = $this->deliveries->create($manager, 'errand', null, ['branch_id' => $branch->id, 'contact_name' => $name, 'contact_phone' => sprintf('0200 300 %03d', ($k * 3 + $i) % 7 + 1),
                'address' => 'House '.(3 + ($k * 7 + $i) % 60).", {$place}", 'landmark' => $i % 2 ? 'Blue gate, after the filling station' : null, 'note' => self::PHONED[$module] ?? null]);
        }
        $scene->tally('home deliveries', count($jobs));
        if ($jobs === [] || $leave === 3) {
            return;
        }
        if ($leave !== null) {
            array_pop($jobs); // one came in too late for the run
        }
        $run = $this->runs->plan($manager, $branch, $who, array_map(fn (DeliveryJob $j) => $j->id, $jobs), $vehicle);
        if ($leave === 2) {
            return;
        }
        $rider = $who instanceof User ? Actor::user($who, 'cli') : $manager; // an outside courier reports back by phone
        DemoClock::at($when->setTime(11, 0));
        $this->runs->start($rider, $run);
        foreach ($jobs as $i => $job) {
            if ($leave === 1 && $i > 0) {
                break;
            }
            DemoClock::at($when->setTime(11, 20)->addMinutes(min($i * 35, 330) + $k % 10));
            $this->atTheDoor($scene, $rider, $job->fresh(), $leave === 0 ? 0 : $k + $i, $when); // the rider to be counted took cash
        }
        $run = DeliveryRun::findOrFail($run->id);
        if ($run->status === 'back' && $leave === null) {
            DemoClock::at($when->setTime(17, 15));
            $short = $k % 19 === 7 && $run->cash_expected_minor > 1000 ? 500 : 0; // now and then it does not add up
            $this->runs->settle($manager, $run, $run->cash_expected_minor - $short, $short ? 'Gave a customer too much change' : null);
        }
    }

    private function atTheDoor(DemoScene $scene, Actor $rider, DeliveryJob $job, int $k, CarbonImmutable $when): void
    {
        $at = ['lat' => 5.56 + $scene->dice->rand() * 0.12, 'lng' => -0.22 + $scene->dice->rand() * 0.18];
        if ($k % 11 === 6 && $job->attempts < 2) {
            $this->deliveries->fail($rider, $job, $k % 2 ? 'Nobody at home and the phone is off' : 'Customer asked for tomorrow', $at);

            return;
        }
        $signed = $k % 3 === 1 && $when->diffInDays($scene->until) < 14 ? $this->signature($k) : null; // pictures only for what will be looked at
        $momo = $k % 4 === 1;
        $this->deliveries->deliver($rider, $job, $at + ['received_by' => $job->contact_name] + ($signed ? ['signature' => $signed] : ['code' => $job->code])
            + ($job->collect_minor > 0 ? ['paid_method' => $momo ? 'momo' : 'cash', 'paid_reference' => $momo ? 'MP'.(700000 + $scene->dice->between(1, 99999)) : null] : []));
    }

    /** A scribble, as a finger leaves it on the rider's phone. */
    private function signature(int $k): ?string
    {
        if (! function_exists('imagecreatetruecolor')) {
            return null;
        }
        $im = imagecreatetruecolor(320, 120);
        imagefill($im, 0, 0, imagecolorallocate($im, 255, 255, 255));
        $ink = imagecolorallocate($im, 20, 30, 90);
        imagesetthickness($im, 3);
        [$x, $y] = [30, 70];
        for ($t = 1; $t <= 60; $t++) {
            $nx = 30 + (int) ($t * 4.2 + 12 * sin($t * 0.9 + $k));
            $ny = 62 + (int) (28 * sin($t * (0.5 + $k % 5 * 0.07)) * cos($t * 0.13 + $k));
            imageline($im, $x, $y, $nx, $ny, $ink);
            [$x, $y] = [$nx, $ny];
        }
        ob_start();
        imagepng($im);

        return (string) ob_get_clean();
    }

    /** @return Builder<DeliveryJob> the documents of this kind that already have a delivery */
    private function sent(string $type): Builder
    {
        return DeliveryJob::where('source_type', $type)->whereNotNull('source_id')->where('status', '<>', 'cancelled')->select('source_id');
    }
}
