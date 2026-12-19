<?php

namespace App\Domain\Demo;

use App\Domain\Channels\ChannelAdmin;
use App\Domain\Channels\OnlineOrderService;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Modules\Hooks\DemoLife;
use App\Modules\ModuleParts;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use stdClass;

/** Online shops of the sales demo: one for each business with the storefront, with an order every day or two, packed the day after and collected, or brought home. */
final class DemoOnline implements DemoLife
{
    public function __construct(private readonly ChannelAdmin $channels, private readonly OnlineOrderService $orders) {}

    public function open(DemoScene $scene): void
    {
        foreach ($scene->businesses as $module => $business) {
            if (! in_array('storefront', config("demo.industries.{$module}.addons", []), true)) {
                continue;
            }
            $branch = $business['branches'][0];
            $store = $scene->store($branch);
            $shop = $this->channels->activate($scene->owner, $this->channels->save($scene->owner, new SalesChannel, ['type' => 'storefront', 'name' => $business['industry']->name.' Online',
                'branch_id' => $branch->id, 'warehouse_id' => $store->id, 'price_list_id' => PriceList::where('code', 'RETAIL')->value('id'), 'safety_stock' => '2',
                'settings' => ['slug' => Str::slug($business['industry']->name)]]));
            $manager = $scene->manager($module);
            $scene->every(in_array('logistics', config("demo.industries.{$module}.addons"), true) ? 1 : 2, 19, function (CarbonImmutable $when, int $n) use ($scene, $module, $store, $shop, $manager) {
                $scene->story($when, [
                    [0, 19, function (stdClass $s) use ($scene, $module, $store, $shop, $n) {
                        $customer = $scene->customer($module);
                        $eve = CarbonImmutable::now()->isSameDay($scene->lastWorkday()->subDay()); // brought home on the last working day and paid there: cash to count in
                        $paid = ! $eve && $n % 5 < 3;
                        $code = strtoupper(Str::random(8));
                        $lines = array_map(function (Product $p) use ($scene) {
                            $item = DemoCounter::item($p);

                            return ['product_uom_id' => $item['uom'], 'qty' => (string) $scene->dice->between(1, 2), 'unit_price_minor' => $item['price']];
                        }, $scene->plenty($module, $store, $scene->dice->between(1, 3), 5));
                        [$address, $fee] = $n % 3 === 1 && ! $eve ? [null, null] : $this->home($shop, $n, $lines);
                        $s->last = $eve;
                        $s->byRider = isset($address['zone_id']); // whoever delivers completes it at the door
                        $s->order = $this->orders->ingest($shop, ['external_id' => (string) Str::uuid7(), 'number' => 'WEB-'.strtoupper(substr(md5($module.$n), 0, 6)),
                            'customer' => ['name' => $customer->name, 'phone' => $customer->phone], 'fulfilment' => $address ? 'delivery' : 'pickup', 'address' => $address,
                            'payment_status' => $paid ? 'paid' : 'pay_at_pickup', 'payment_method' => $paid ? 'momo' : null, 'payment_reference' => $paid ? $code : null,
                            'lines' => $fee ? [...$lines, $fee] : $lines])['order'];
                        $scene->tally('online orders');
                    }],
                    [1, 10, function (stdClass $s) use ($manager, $n) {
                        if ($n % 17 === 11 && ! $s->last) {
                            $this->orders->cancel($manager, $s->order, 'Customer changed their mind');
                            $s->gone = true;
                        } else {
                            $s->order = $this->orders->markReady($manager, $s->order);
                        }
                    }],
                    [1, 15, fn (stdClass $s) => isset($s->gone) || $s->byRider || $this->orders->fulfil($manager, $s->order->fresh('lines'), 'momo', strtoupper(Str::random(10)))],
                ]);
            });
        }
    }

    /**
     * Where to bring it: an area and the first free time, as the customer chooses them in the shop, with the fee as a line.
     *
     * @param  list<array{product_uom_id: string, qty: string, unit_price_minor: int}>  $lines
     * @return array{0: array<string, mixed>, 1: ?array<string, mixed>}
     */
    private function home(SalesChannel $shop, int $n, array $lines): array
    {
        $delivers = ModuleParts::get()->shopDelivery();
        if (! $offer = $delivers?->offer($shop->branch)) {
            return [['line1' => 'House '.($n + 4).', Ring Road', 'city' => 'Accra'], null];
        }
        $zone = $offer['zones'][$n % count($offer['zones'])];
        $goods = (int) array_sum(array_map(fn ($l) => $l['qty'] * $l['unit_price_minor'], $lines));
        $choice = $delivers->choose($shop->branch, $zone['id'], $offer['slots'][0]['value'] ?? null, $goods);

        return [['line1' => 'House '.($n % 80 + 4).', '.strtok($zone['places'], ','), 'landmark' => 'Call at the gate', 'city' => 'Accra'] + $choice['details'],
            $choice['line'] ? $choice['line'] + ['qty' => '1'] : null];
    }
}
