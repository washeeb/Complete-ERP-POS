<?php

namespace Modules\Distribution\Domain;

use App\Domain\Demo\DemoClock;
use App\Domain\Demo\DemoCounter;
use App\Domain\Demo\DemoScene;
use App\Domain\Devices\DeviceService;
use App\Domain\Pos\SaleService;
use App\Domain\Pos\ShiftService;
use App\Domain\Sales\DeliveryService;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\Product;
use App\Models\Till;
use App\Models\User;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Distribution\Models\SalesRoute;

/**
 * The demo's vans: loaded in the morning, sold from shop to shop along a route with every visit on the map, an order
 * taken now and then, and counted and settled the same afternoon. Each rep has a monthly target.
 */
final class DistributionDemoLife implements DemoLife
{
    public function __construct(private readonly VanService $vans, private readonly RouteService $routes, private readonly VanSettlementService $settlements, private readonly DeviceService $devices,
        private readonly ShiftService $shifts, private readonly SaleService $sales, private readonly DeliveryService $deliveries) {}

    public function open(DemoScene $scene): void
    {
        foreach ($scene->businesses as $module => $business) {
            foreach ($business['branches'] as $branch) {
                $plan = collect(config("demo.industries.{$module}.branches"))->firstWhere('code', $branch->code)['van'] ?? null;
                if ($plan) {
                    $this->van($scene, $module, $branch, $plan);
                }
            }
        }
    }

    private function van(DemoScene $scene, string $module, Branch $branch, array $plan): void
    {
        $rep = User::where('username', 'rep.'.strtolower($branch->code))->firstOrFail();
        $van = $this->vans->create($scene->owner, $branch, ['code' => '', 'name' => $plan['route'], 'vehicle_reg' => $plan['reg'], 'rep_user_id' => $rep->id, 'home_warehouse_id' => $scene->store($branch)->id]);
        $till = Till::where('warehouse_id', $van->id)->firstOrFail();
        [$device, $code] = $this->devices->register($scene->owner, ['branch_id' => $branch->id, 'till_id' => $till->id, 'name' => "Van {$van->name}", 'kind' => 'pos']);
        $this->devices->enroll($code, base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())));
        $counter = new DemoCounter($this->sales, $device->fresh(), $branch, $van);
        $stops = $scene->accounts[$module];
        $route = $this->routes->save($scene->owner, new SalesRoute, ['name' => $plan['route'], 'branch_id' => $branch->id, 'van_warehouse_id' => $van->id, 'rep_user_id' => $rep->id,
            'days' => [2, 5], 'is_active' => true, 'customer_ids' => array_map(fn (Customer $c) => $c->id, $stops)]);
        for ($month = $scene->start->startOfMonth(); $month->lte($scene->until); $month = $month->addMonth()) {
            $this->routes->setTarget($scene->owner, ['user_id' => $rep->id, 'year' => $month->year, 'month' => $month->month, 'target' => $module === 'manufacturing' ? '9000' : '24000', 'visit_target' => 36]);
        }
        $scene->weekly([2, 5], 17, fn (CarbonImmutable $when, int $n) => $this->round($scene, $module, $branch, $counter, $route, $rep, $stops, $when, $n), 45); // the round is over by then
    }

    /** @param list<Customer> $stops */
    private function round(DemoScene $scene, string $module, Branch $branch, DemoCounter $counter, SalesRoute $route, User $rep, array $stops, CarbonImmutable $when, int $n): void
    {
        $manager = $scene->manager($module);
        $van = $counter->warehouse;
        DemoClock::at($when->setTime(7, 0));
        $goods = $scene->plenty($module, $scene->store($branch), 6, 24, 'WHOLESALE');
        if ($goods === []) {
            return;
        }
        $this->vans->load($manager, $van, array_map(fn (Product $p) => ['product_uom_id' => $p->units->firstWhere('is_base', true)->id,
            'qty' => (string) (int) min(30, $scene->onHand($scene->store($branch), $p->id) * 0.3)], $goods));
        DemoClock::at($when->setTime(7, 40));
        $counter->user = $rep;
        $counter->shiftId = $this->shifts->open($counter->device, $rep, 0)->id;
        $hour = 8;
        foreach ($stops as $i => $shop) {
            DemoClock::at($at = $when->setTime($hour, 20 + ($n * 7 + $i * 11) % 30));
            $hour += $i % 3 === 2 ? 2 : 1;
            $what = ($n + $i) % 7;
            $sold = null;
            if ($what < 4) { // sold from the van, at trade prices
                $basket = [];
                foreach ($goods as $p) {
                    $qty = min($scene->dice->between(2, 6), (int) $scene->onHand($van, $p->id));
                    if ($qty > 0 && count($basket) < 3 && $scene->dice->rand() < 0.7) {
                        $basket[] = DemoCounter::item($p, $qty, list: 'WHOLESALE');
                    }
                }
                $sold = $basket ? $counter->sell($basket, ['customer_id' => $shop->id], $scene->dice->rand() * 0.84, list: 'WHOLESALE') : null;
            }
            $order = $what === 4 ? $this->order($scene, $module, $branch, $counter, $rep, $shop, $goods, $at) : null;
            $this->routes->visit($counter->device, $rep, ['id' => (string) Str::uuid7(), 'customer_id' => $shop->id, 'route_id' => $route->id,
                'outcome' => $sold ? 'sold' : ($order ? 'order' : ($what === 6 ? 'closed' : 'no_order')), 'note' => $what === 5 ? 'Still has stock from last week' : null,
                'lat' => 5.56 + $i * 0.021 + $scene->dice->rand() * 0.002, 'lng' => -0.21 + $i * 0.017, 'accuracy_m' => 12, 'sale_id' => $sold?->id, 'customer_order_id' => $order?->id,
                'occurred_at' => $at->toIso8601String()]);
            $scene->tally('route visits');
        }
        DemoClock::at($when->setTime(16, 30));
        $cash = $this->shifts->expectedCash($this->shifts->current($counter->device));
        $this->shifts->close($counter->device, $rep, $cash, null, $counter->shiftId);
        DemoClock::at($when->setTime(17, 0));
        $settlement = $this->settlements->start($manager, $van);
        $missing = $n % 9 === 5; // once in a while one is missing
        $counts = [];
        foreach (DB::table('stock_levels')->where('warehouse_id', $van->id)->where('on_hand', '>', 0)->orderBy('product_id')->pluck('on_hand', 'product_id') as $id => $left) {
            $qty = (string) ((int) $left - (int) $missing);
            $missing = false;
            $counts[$id] = ['counted' => $qty, 'unload' => $qty];
        }
        $settlement = $this->settlements->submit($manager, $counts ? $this->settlements->count($manager, $settlement, $counts) : $settlement);
        if ($when->diffInDays($scene->until) >= 2) { // the latest waits for the owner
            DemoClock::at($when->setTime(17, 30));
            $this->settlements->post($scene->owner, $settlement);
        }
        $scene->tally('van rounds');
    }

    private function order(DemoScene $scene, string $module, Branch $branch, DemoCounter $counter, User $rep, Customer $shop, array $goods, CarbonImmutable $at): CustomerOrder
    {
        $order = $this->routes->takeOrder($counter->device, $rep, ['id' => (string) Str::uuid7(), 'customer_id' => $shop->id, 'note' => 'Taken on the road',
            'lines' => array_map(fn (Product $p) => ['product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => '6'], array_slice($goods, 0, 2))])['order'];
        $scene->on($at->addDay()->setTime(8, 30), function () use ($scene, $module, $branch, $shop, $order) {
            $order = $order->fresh();
            if ($order->isDeliverable()) {
                ['invoice' => $invoice] = $this->deliveries->deliver($scene->manager($module), $order);
                $scene->collect($shop, $branch, $invoice, $shop->payment_terms_days);
            }
        });

        return $order;
    }
}
