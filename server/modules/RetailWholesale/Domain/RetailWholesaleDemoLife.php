<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Demo\DemoClock;
use App\Domain\Demo\DemoScene;
use App\Domain\Inventory\BinService;
use App\Domain\Messaging\Messenger;
use App\Domain\Sales\CustomerOrderService;
use App\Models\Bin;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\Delivery;
use App\Models\Invoice;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\User;
use App\Models\Warehouse;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\RetailWholesale\Models\PickList;
use Modules\RetailWholesale\Models\TradeDeal;
use Modules\RetailWholesale\Models\TradePortalContact;
use Modules\RetailWholesale\Models\TradeRebate;
use Modules\RetailWholesale\Models\TradeRebateScheme;
use Modules\RetailWholesale\Models\TradeTier;

/**
 * The wholesaler of the sales demo: trade customers on two tiers, deals on mixed cartons, a store with bins, carton orders
 * picked, packed and sent twice a week with something short now and then, rebates each month and quarter, monthly
 * statements, and two customers who order for themselves on the trade portal. It ends with one list being picked, one
 * packed, a portal order to pick, one waiting for the manager, and last month's rebates to check.
 */
final class RetailWholesaleDemoLife implements DemoLife
{
    private const MODULE = 'retail_wholesale';

    private DemoScene $scene;

    private Branch $branch;

    private Warehouse $store;

    /** @var list<Bin> */
    private array $bins = [];

    public function __construct(private readonly TradeService $trade, private readonly PickService $picks, private readonly RebateService $rebates, private readonly TradeStatements $statements,
        private readonly PortalPeople $people, private readonly TradePortal $portal, private readonly BinService $binService, private readonly CustomerOrderService $orders) {}

    public function open(DemoScene $scene): void
    {
        if (! $scene->has(self::MODULE)) {
            return;
        }
        $this->scene = $scene;
        $this->branch = $scene->branches(self::MODULE)[0];
        $contacts = $this->terms();
        $this->shelves();
        $last = $scene->lastWorkday();

        $scene->weekly([1, 4], 8, function (CarbonImmutable $when, int $n) use ($last) {
            if ($when->lt($last->startOfDay())) {
                $this->order($n * 2 + 1);
                $this->order($n * 2 + 2);
                $this->send($when, $n);
            }
        }, 40);
        $scene->weekly([3], 15, function (CarbonImmutable $when, int $n) use ($last, $contacts) {
            if ($when->lt($last->startOfDay())) {
                $this->fromPortal($contacts[$n % count($contacts)], $this->cartons(2));
            }
        });
        $this->endings($last, $contacts);
        $this->monthly();
    }

    /** @return list<TradePortalContact> */
    private function terms(): array
    {
        $owner = $this->scene->owner;
        $list = PriceList::where('code', 'WHOLESALE')->value('id');
        $distributor = $this->trade->saveTier($owner, new TradeTier, ['name' => 'Distributor', 'price_list_id' => $list, 'discount_bp' => 300, 'min_order_minor' => 50000]);
        $shop = $this->trade->saveTier($owner, new TradeTier, ['name' => 'Shopkeeper', 'price_list_id' => $list, 'discount_bp' => 0, 'min_order_minor' => 20000]);
        $rep = User::where('username', 'rep.'.strtolower($this->branch->code))->value('id') ?? $this->scene->manager(self::MODULE)->user->id;
        $category = fn (string $name) => Category::where('industry_id', $this->scene->businesses[self::MODULE]['industry']->id)->whereRaw('lower(name) = ?', [mb_strtolower($name)])->firstOrFail()->id;

        $contacts = [];
        foreach ($this->scene->accounts[self::MODULE] as $i => $customer) {
            $big = $i === 1 || $i === 2;
            $account = $this->trade->saveAccount($owner, $customer->fresh(), ['tier_id' => $big ? $distributor->id : $shop->id, 'rep_id' => $rep,
                'order_note' => $i === 2 ? 'Deliver before noon, the market closes early on Fridays' : null, 'backorders' => $i !== 4]);
            if ($big) {
                $account = $this->people->warehouse($owner, $account, $this->scene->store($this->branch)->id);
                $contacts[] = $this->people->save($owner, $account, null, (string) $customer->contact_name, $customer->phone, $customer->email, true);
            }
        }
        $this->trade->saveDeal($owner, new TradeDeal, ['name' => 'Mixed drinks', 'count_in' => 'pack', 'steps' => [['from' => 5, 'bp' => 400], ['from' => 15, 'bp' => 700]],
            'category_ids' => [$category('Dairy and drinks'), $category('Beer and spirits')]]);
        $this->trade->saveDeal($owner, new TradeDeal, ['name' => 'Household cartons for distributors', 'count_in' => 'pack', 'steps' => [['from' => 4, 'bp' => 500]],
            'category_ids' => [$category('Household')], 'tier_ids' => [$distributor->id]]);
        $this->rebates->saveScheme($owner, new TradeRebateScheme, ['name' => 'Monthly growth rebate', 'period' => 'month', 'vat' => 'outside', 'steps' => [['from' => 200000, 'bp' => 100], ['from' => 800000, 'bp' => 200]]]);
        $this->rebates->saveScheme($owner, new TradeRebateScheme, ['name' => 'Distributor quarterly rebate', 'period' => 'quarter', 'vat' => 'lower', 'tier_ids' => [$distributor->id],
            'steps' => [['from' => 1000000, 'bp' => 100], ['from' => 3000000, 'bp' => 200]]]);

        return $contacts;
    }

    /** The main store keeps its goods in bins; what comes in is put away twice a week. */
    private function shelves(): void
    {
        $this->store = $this->scene->store($this->branch); // the same object everyone in the demo works with, so they all see the bins
        $this->binService->setUseBins($this->scene->owner, $this->store, true);
        foreach (['A' => 'Left wall', 'B' => 'Middle row', 'C' => 'Back wall'] as $row => $where) {
            foreach ([1, 2, 3, 4] as $i) {
                $this->bins[] = $this->binService->saveBin($this->scene->owner, new Bin, ['warehouse_id' => $this->store->id, 'code' => "{$row}-0{$i}", 'name' => $where, 'pick_order' => (count($this->bins) + 1) * 10]);
            }
        }
        $this->putAway();
        $this->scene->weekly([2, 5], 7, fn () => $this->putAway());
    }

    private function putAway(): void
    {
        $receiving = BinService::receivingBin($this->store);
        foreach (DB::table('stock_bin_levels')->where('bin_id', $receiving->id)->where('on_hand', '>', 0)->orderBy('product_id')->pluck('on_hand', 'product_id') as $id => $qty) {
            $product = Product::with('units')->findOrFail($id);
            $this->binService->putAway($this->scene->owner, $this->store, $product, $product->units->firstWhere('is_base', true), (string) $qty, $receiving->id,
                $this->bins[hexdec(substr(md5($product->sku), 0, 4)) % count($this->bins)]->id);
        }
    }

    /** Two or three kinds of carton, at the customer's own terms. */
    private function order(int $n): CustomerOrder
    {
        $accounts = $this->scene->accounts[self::MODULE];
        $customer = $accounts[1 + $n % (count($accounts) - 1)]; // the first one pays late: no more on credit
        $manager = $this->scene->manager(self::MODULE);
        $quote = $this->orders->saveQuotation($manager, new CustomerOrder, ['customer_id' => $customer->id, 'warehouse_id' => $this->store->id, 'customer_ref' => 'PO-'.(5000 + $n), 'lines' => $this->cartons(3)]);
        $this->scene->tally('carton orders');
        $order = $this->orders->confirm($manager, $quote, 'Small top-up for a regular customer');

        // Over their limit: the owner rings them and lets it go, so held orders do not pile up and hold every later one.
        return $order->status === 'on_hold' ? $this->orders->release($this->scene->owner, $order, 'They pay for the last delivery when this one arrives') : $order;
    }

    /** @return list<array{product_uom_id: string, qty: string}> */
    private function cartons(int $want): array
    {
        $lines = [];
        foreach ($this->scene->plenty(self::MODULE, $this->store, $want * 3, 60, 'WHOLESALE') as $p) {
            $carton = $p->units->firstWhere('is_base', false);
            $fits = $carton ? (int) ($this->scene->onHand($this->store, $p->id) * 0.4 / (float) $carton->factor) : 0;
            if ($fits >= 2 && count($lines) < $want) {
                $lines[] = ['product_uom_id' => $carton->id, 'qty' => (string) min($fits, $this->scene->dice->between(2, 4))];
            }
        }

        return $lines ?: $this->aFew(12);
    }

    /** @return list<array{product_uom_id: string, qty: string}> */
    private function aFew(int $pieces): array
    {
        $unit = $this->scene->product(self::MODULE, 'Gino Tomato Paste 70g')->units->firstWhere('is_base', true);

        return [['product_uom_id' => $unit->id, 'qty' => (string) $pieces]];
    }

    /** Everything that can go today, in one walk: picked, packed, sent and invoiced. What is not found is sent with the next. */
    private function send(CarbonImmutable $when, int $n): void
    {
        $orders = CustomerOrder::where('warehouse_id', $this->store->id)->whereIn('status', ['confirmed', 'partially_delivered'])->orderBy('confirmed_at')->limit(12)->pluck('id')->all();
        if ($orders === []) {
            return;
        }
        $manager = $this->scene->manager(self::MODULE);
        DemoClock::at($when->setTime(9, 0));
        $list = $this->packed($this->picks->create($manager, $this->store, $orders), $when, $n % 3 === 1);
        DemoClock::at($when->setTime(10, 15));
        foreach (Delivery::whereIn('number', $this->picks->dispatch($manager, $list, ['vehicle' => 'GN 3310-24'])['deliveries'])->get() as $d) {
            $customer = Customer::findOrFail($d->customer_id);
            $this->scene->collect($customer, $this->branch, Invoice::where('delivery_id', $d->id)->firstOrFail(), max(2, $customer->payment_terms_days - 6));
        }
        $this->scene->tally('pick lists');
    }

    private function packed(PickList $list, CarbonImmutable $when, bool $short): PickList
    {
        $manager = $this->scene->manager(self::MODULE);
        $found = [];
        foreach ($list->lines as $l) {
            $less = $short && (float) $l->qty >= 2; // one carton could not be found
            $found[$l->id] = (string) ((float) $l->qty - ($less ? 1 : 0));
            $short = $short && ! $less;
        }
        DemoClock::at($when->setTime($when->hour < 11 ? 9 : $when->hour, 25));
        $list = $this->picks->picked($manager, $list, $found);
        $packages = [];
        foreach ($list->lines->groupBy('customer_order_id') as $order => $lines) {
            $in = $lines->groupBy('customer_order_line_id')->map(fn ($same) => (string) $same->sum(fn ($l) => (float) $l->picked_qty))->filter(fn ($q) => (float) $q > 0)->all();
            if ($in !== []) {
                $many = array_sum(array_map('floatval', $in));
                $packages[] = ['kind' => $many > 6 ? 'pallet' : 'carton', 'order_id' => (string) $order, 'weight' => (string) round(4 + $many * 8.5, 1), 'lines' => $in];
            }
        }
        DemoClock::at(CarbonImmutable::now()->addMinutes(25));

        return $this->picks->pack($manager, $list, $packages);
    }

    /** @param  list<array{product_uom_id: string, qty: string}>  $lines */
    private function fromPortal(TradePortalContact $contact, array $lines, ?string $note = null): void
    {
        foreach ($lines as $line) {
            $this->portal->putInCart($contact, $line['product_uom_id'], $line['qty']);
        }
        $this->portal->place($contact, null, $note);
        $this->scene->tally('portal orders');
    }

    /** @param  list<TradePortalContact>  $contacts */
    private function endings(CarbonImmutable $last, array $contacts): void
    {
        $this->scene->on($last->setTime(8, 40), function () use ($last) {
            $this->order(901);
            $this->send($last->setTime(8, 40), 1); // something short: a back-order
        });
        $this->scene->on($last->setTime(11, 0), function () use ($last) {
            if ($ids = $this->free([$this->order(902), $this->order(903)])) {
                $this->packed($this->picks->create($this->scene->manager(self::MODULE), $this->store, $ids), $last->setTime(11, 0), false); // packed, waiting for the van
            }
        });
        $this->scene->on($last->setTime(13, 0), function () {
            if ($ids = $this->free([$this->order(904), $this->order(905)])) {
                $this->picks->create($this->scene->manager(self::MODULE), $this->store, $ids); // being picked
            }
        });
        $this->scene->on($last->setTime(16, 0), fn () => $this->fromPortal($contacts[0], $this->cartons(2))); // to pick
        $this->scene->on($last->setTime(16, 30), fn () => $this->fromPortal($contacts[1], $this->aFew(6), 'Please add it to our next delivery')); // too small: the manager decides
    }

    /**
     * @param  list<CustomerOrder>  $orders
     * @return list<string> those that did not go on credit hold
     */
    private function free(array $orders): array
    {
        return array_values(array_map(fn (CustomerOrder $o) => $o->id, array_filter($orders, fn (CustomerOrder $o) => $o->status === 'confirmed')));
    }

    /** Statements on the 1st, rebates on the 2nd: issued, but most of the newest month's wait for the manager. */
    private function monthly(): void
    {
        $tenant = $this->scene->owner->tenantId;
        for ($m = $this->scene->start->startOfMonth()->addMonth(); $m->lte($this->scene->until); $m = $m->addMonth()) {
            $this->scene->on($m->setTime(7, 10), function () use ($tenant) {
                $this->scene->tally('statements sent', $this->statements->monthly($tenant));
                app(Messenger::class)->deliverDue(200); // written to the log; nothing leaves a demo
            });
            $this->scene->on($m->addDay()->setTime(9, 0), function () use ($tenant, $m) {
                $this->rebates->workOutDue($tenant);
                $newest = $m->addMonth()->addDay()->setTime(9, 0)->gt($this->scene->until); // one is issued, the manager still checks the rest
                foreach (TradeRebate::where('status', 'proposed')->orderBy('created_at')->orderBy('id')->limit($newest ? 1 : 100)->get() as $i => $rebate) {
                    $this->rebates->issue($this->scene->manager(self::MODULE), $rebate, $i % 3 === 2 ? 'goods' : 'credit');
                    $this->scene->tally('rebates');
                }
            });
        }
    }
}
