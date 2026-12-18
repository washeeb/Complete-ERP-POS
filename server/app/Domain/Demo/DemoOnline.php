<?php

namespace App\Domain\Demo;

use App\Domain\Channels\ChannelAdmin;
use App\Domain\Channels\OnlineOrderService;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\SalesChannel;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use stdClass;

/** Online shops of the sales demo: one for each business with the storefront, with an order every other day, packed and collected the day after. */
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
            $scene->every(2, 19, function (CarbonImmutable $when, int $n) use ($scene, $module, $store, $shop, $manager) {
                $scene->story($when, [
                    [0, 19, function (stdClass $s) use ($scene, $module, $store, $shop, $n) {
                        $customer = $scene->customer($module);
                        $paid = $n % 5 < 3;
                        $code = strtoupper(Str::random(8));
                        $s->order = $this->orders->ingest($shop, ['external_id' => (string) Str::uuid7(), 'number' => 'WEB-'.strtoupper(substr(md5($module.$n), 0, 6)),
                            'customer' => ['name' => $customer->name, 'phone' => $customer->phone], 'fulfilment' => $n % 3 ? 'pickup' : 'delivery',
                            'address' => $n % 3 ? null : ['line1' => 'House '.($n + 4).', Ring Road', 'city' => 'Accra'],
                            'payment_status' => $paid ? 'paid' : 'pay_at_pickup', 'payment_method' => $paid ? 'momo' : null, 'payment_reference' => $paid ? $code : null,
                            'lines' => array_map(function (Product $p) use ($scene) {
                                $item = DemoCounter::item($p);

                                return ['product_uom_id' => $item['uom'], 'qty' => (string) $scene->dice->between(1, 2), 'unit_price_minor' => $item['price']];
                            }, $scene->plenty($module, $store, $scene->dice->between(1, 3), 5))])['order'];
                        $scene->tally('online orders');
                    }],
                    [1, 10, function (stdClass $s) use ($manager, $n) {
                        if ($n % 17 === 11) {
                            $this->orders->cancel($manager, $s->order, 'Customer changed their mind');
                            $s->gone = true;
                        } else {
                            $s->order = $this->orders->markReady($manager, $s->order);
                        }
                    }],
                    [1, 15, fn (stdClass $s) => isset($s->gone) || $this->orders->fulfil($manager, $s->order->fresh('lines'), 'momo', strtoupper(Str::random(10)))],
                ]);
            });
        }
    }
}
