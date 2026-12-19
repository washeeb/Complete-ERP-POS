<?php

namespace App\Domain\Demo;

use App\Domain\Devices\DeviceService;
use App\Domain\Payables\BillService;
use App\Domain\Pos\CashControl;
use App\Domain\Pos\SaleService;
use App\Domain\Pos\ShiftService;
use App\Domain\Purchasing\DirectPurchases;
use App\Domain\Purchasing\GoodsReceiptService;
use App\Domain\Purchasing\SupplierService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Device;
use App\Models\DirectPurchase;
use App\Models\Industry;
use App\Models\Price;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Supplier;
use App\Models\Till;
use App\Models\User;
use App\Models\Warehouse;
use App\Modules\ModuleParts;
use App\Security\Authorizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Sales demo, parts 3 to 5: months of trading, posted day by day through the till's own services with the clock set to that
 * day, so shifts, receipts, stock, the books and the audit trail all carry the dates they would have. Each branch's
 * first till is shared by two people a day, sells through it (busier on Fridays, Saturdays and after payday, and growing
 * month by month), and is counted note by note at the end of each shift. What will run out is ordered each Monday on
 * credit. The office's day (DemoPeople, DemoBooks) and what else goes on (DemoLife, in
 * the DemoScene's agenda) run beside it.
 */
final class DemoTrading
{
    /** Receipts a branch of each industry takes on an ordinary day, recently. */
    private const DAILY = ['pharmacy' => 26, 'restaurant' => 30, 'grocery' => 36, 'fashion' => 9, 'electronics' => 6, 'retail_wholesale' => 22,
        'manufacturing' => 12, 'services' => 9];

    /** When customers come, by hour (08:00 to 20:00). */
    private const HOURS = [8 => 3, 9 => 5, 10 => 7, 11 => 8, 12 => 10, 13 => 10, 14 => 7, 15 => 6, 16 => 7, 17 => 9, 18 => 9, 19 => 6, 20 => 3];

    private DemoStock $stock;

    private DemoClock $dice;

    private DemoScene $scene;

    private Actor $accountant;

    private CarbonImmutable $until;

    /** @var array<string, array{device: Device, user: User, warehouse: Warehouse, module: string, short: bool, counter: DemoCounter}> by branch id */
    private array $tills = [];

    /** @var array<string, list<array<string, mixed>>> by branch id: what it sells */
    private array $menus = [];

    private array $notes = ['sales' => 0, 'skipped' => 0, 'shifts' => 0, 'purchases' => 0, 'problems' => []];

    public function __construct(
        private readonly DeviceService $devices,
        private readonly ShiftService $shifts,
        private readonly SaleService $sales,
        private readonly SupplierService $suppliers,
        private readonly DirectPurchases $purchases,
        private readonly GoodsReceiptService $receipts,
        private readonly BillService $bills,
        private readonly DemoBooks $books,
        private readonly DemoPeople $people,
    ) {
        $this->dice = new DemoClock;
    }

    /**
     * @param  array<string, array{industry: Industry, branches: list<Branch>}>  $businesses  by module key
     * @return string what was added
     */
    /** @param  CarbonImmutable  $until  the real time now: the build itself runs with the clock set back to the opening day */
    public function run(Actor $actor, array $businesses, DemoStock $stock, CarbonImmutable $until, int $days, float $density = 1.0): string
    {
        $this->stock = $stock;
        $this->until = $until;
        $today = $until->startOfDay();
        $start = $today->subDays($days);
        $this->prepare($actor, $businesses, $start);
        DemoClock::at($start->setTime(7, 0));
        $this->people->open($actor, $businesses, $start);
        $this->books->open($actor, $businesses, $start, $until);
        foreach ([DemoCustomers::class, DemoStockroom::class, DemoOnline::class, DemoCrm::class, DemoProjects::class, DemoCare::class, ...ModuleParts::get()->demoLives()] as $life) {
            $this->scene->opening(trim((string) preg_replace('/^Demo|Demo|Life$/', '', class_basename($life))), fn () => app($life)->open($this->scene)); // what will happen in the months ahead
        }
        try {
            for ($day = $start; $day->lte($today); $day = $day->addDay()) {
                config(['queue.default' => $day->gte($today->subDay()) ? 'sync' : 'null']); // the bell: yesterday's and today's notices, not six months of unread ones
                if ($day->lt($today) || $until->hour >= 17) { // today's office work only once the day is over
                    $this->people->day($day, $start, $until, $this->books->bank());
                    $this->books->day($day);
                    if ($day->isMonday() && ! $day->equalTo($start)) {
                        $this->restock($actor, $day, $start);
                    }
                }
                $this->scene->day($day);
                foreach (array_keys($this->tills) as $branchId) {
                    $this->tradeDay($branchId, $this->tills[$branchId], $day, $start, $today, $density);
                }
                $this->books->night($day);
            }
            $this->books->finish();
        } finally {
            config(['queue.default' => 'sync']);
            DemoClock::release();
        }

        $this->notes['problems'] += $this->books->problems() + $this->scene->problems;
        $this->notes['sales'] = array_sum(array_map(fn (DemoCounter $c) => $c->sold, $this->scene->counters));

        return sprintf('%s receipts over %d days, %s shifts counted, %s restock purchases; %s; %s; %s%s', number_format($this->notes['sales']), $days,
            number_format($this->notes['shifts']), number_format($this->notes['purchases']), $this->people->summary(), $this->books->summary(), $this->scene->summary(),
            $this->notes['problems'] ? '. Left out: '.collect($this->notes['problems'])->sortDesc()->map(fn ($n, $why) => "{$n} × {$why}")->implode('; ') : '');
    }

    /** How a branch's two tellers share the week: null = mornings and afternoons, else straight days (config/demo.php). */
    public static function straight(string $branchCode): ?string
    {
        return collect(config('demo.industries'))->flatMap(fn ($b) => $b['branches'])->firstWhere('code', $branchCode)['straight'] ?? null;
    }

    private function prepare(Actor $actor, array $businesses, CarbonImmutable $start): void
    {
        // The build is one long request: what the access checks remembered before the branches and tills existed is stale.
        app(Authorizer::class)->forget();
        app(Authorizer::class)->forgetBranches();
        $this->accountant = Actor::user(User::where('username', config('demo.people.accountant.username'))->firstOrFail(), 'cli');
        $this->scene = new DemoScene($actor, $this->accountant, $start, $this->until, collect($businesses)->map(fn ($b, $module) => $b + [
            'manager' => Actor::user(User::where('username', 'mgr.'.str_replace('_', '', $module))->firstOrFail(), 'cli')])->all());
        $retail = PriceList::where('code', 'RETAIL')->firstOrFail();
        foreach ($businesses as $module => $b) {
            $supplier = $this->suppliers->save($actor, new Supplier, ['name' => $b['industry']->name.' Supplies', 'code' => 'SUP'.strtoupper(substr(md5($module), 0, 4))]);
            foreach ($b['branches'] as $i => $branch) {
                $till = Till::where('branch_id', $branch->id)->orderBy('code')->firstOrFail();
                [$device, $code] = $this->devices->register($actor, ['branch_id' => $branch->id, 'till_id' => $till->id, 'name' => "{$branch->name} {$till->name}", 'kind' => 'pos']);
                $this->devices->enroll($code, base64_encode(sodium_crypto_sign_publickey(sodium_crypto_sign_keypair())));
                $user = User::where('username', 'till.'.strtolower($branch->code))->firstOrFail();
                $warehouse = Warehouse::findOrFail($till->warehouse_id);
                // One branch's teller is often a little short: the shortage report, the entry checks and the alerts find her.
                $manager = User::where('username', 'mgr.'.str_replace('_', '', $module))->firstOrFail();
                $relief = User::where('username', 'relief.'.strtolower($branch->code))->firstOrFail();
                $this->scene->counters[$branch->id] = $counter = new DemoCounter($this->sales, $device->fresh(), $branch, $warehouse);
                $this->tills[$branch->id] = ['counter' => $counter, 'device' => $device->fresh(), 'branch' => $branch, 'user' => $user, 'relief' => $relief, 'manager' => $manager, 'warehouse' => $warehouse, 'module' => $module,
                    'straight' => self::straight($branch->code), 'short' => $module === 'restaurant' && $i === 0, 'supplier' => $supplier];
                $this->menus[$branch->id] = $this->menu($b['industry'], $retail);
            }
        }
    }

    /** What a branch sells at the till: priced, active products of its business; walk-in sales leave prescription medicines out. */
    private function menu(Industry $industry, PriceList $retail): array
    {
        return Price::with('productUom.product.taxGroup.rates')->where('price_list_id', $retail->id)->where('min_qty', 1)
            ->whereHas('productUom', fn ($q) => $q->where('is_base', true)->whereHas('product', fn ($p) => $p->where('industry_id', $industry->id)->where('is_active', true)
                ->whereNull('pack')->where(fn ($d) => $d->whereNull('drug_schedule')->orWhere('drug_schedule', 'otc'))))
            ->get()->map(fn (Price $pr) => ['product' => $pr->productUom->product, 'uom' => $pr->product_uom_id, 'price' => $pr->amount_minor,
                'tax' => $pr->productUom->product->taxGroup?->rates->map(fn ($r) => ['code' => $r->code, 'name' => $r->name, 'rate_bp' => $r->rate_bp])->values()->all() ?? []])
            ->values()->all();
    }

    private function tradeDay(string $branchId, array $till, CarbonImmutable $day, CarbonImmutable $start, CarbonImmutable $today, float $density): void
    {
        $menu = $this->menus[$branchId];
        if ($menu === [] || ($day->isSunday() && in_array($till['module'], ['manufacturing', 'retail_wholesale'], true))) {
            return; // the factory shop and the wholesale market rest on Sundays
        }
        $growth = 0.75 + 0.25 * ($start->diffInDays($day) / max(1, $start->diffInDays($today))); // business grows month by month
        $week = match (true) {
            $day->isFriday() => 1.25, $day->isSaturday() => 1.35, $day->isSunday() => 0.6, default => 1.0
        };
        $payday = $day->day >= 25 || $day->day <= 2 ? 1.2 : 1.0;
        $festive = $day->month === 12 && $day->day >= 10 ? 1.3 : 1.0;
        $count = max(1, (int) round(self::DAILY[$till['module']] * $growth * $week * $payday * $festive * $density * (0.85 + $this->dice->rand() * 0.3))); // an open shop sells something
        $lastHour = $day->equalTo($today) ? min(20, (int) $this->until->format('G') - 1) : 20; // today: only the hours gone by
        if ($lastHour < 8) {
            return;
        }

        $straight = $till['straight'];
        $hours = array_filter(self::HOURS, fn ($h) => $h <= $lastHour && ! ($straight && ($h === 14 || $h > 18)), ARRAY_FILTER_USE_KEY);
        $weight = array_sum($hours);
        $passed = $served = 0;
        // Two people share the till: one until two o'clock, the other until closing; or a straight day each in turn, with an
        // hour's lunch at two and the shop shut by seven.
        $turns = $straight
            ? [[$start->diffInDays($day) % 2 ? $till['relief'] : $till['user'], 0, 18, $day->setTime(7, 45), $day->setTime(19, 5)]]
            : [[$till['user'], 0, 13, $day->setTime(7, 45), $day->setTime(14, 5)], [$till['relief'], 14, 20, $day->setTime(14, 10), $day->setTime(20, 59)]];
        foreach ($turns as [$user, $from, $to, $opens, $closes]) {
            $mine = array_filter($hours, fn ($h) => $h >= $from && $h <= $to, ARRAY_FILTER_USE_KEY);
            if ($opens->gt($this->until) || $mine === []) {
                continue;
            }
            $this->people->clock($till['device'], $user, 'in', $opens->subMinutes(5 + (int) ($this->dice->rand() * 10)), $this->until);
            DemoClock::at($opens);
            $shift = $this->shifts->open($till['device'], $user, 50000); // GH₵ 500 float
            $till['counter']->user = $user;
            $till['counter']->shiftId = $shift->id;
            foreach ($mine as $hour => $w) {
                if ($straight && $hour === 15) {
                    $this->people->clock($till['device'], $user, 'out', $day->setTime(14, 1), $this->until);
                    $this->people->clock($till['device'], $user, 'in', $day->setTime(14, 59), $this->until);
                }
                $passed += $w;
                $n = (int) round($count * $passed / $weight) - $served; // whole receipts, none lost to rounding on a quiet day
                $served += $n;
                $first = $hour === 14 ? 12 : 0;
                for ($k = 0; $k < $n; $k++) {
                    DemoClock::at($day->setTime($hour, $first + (int) ($k * (56 - $first) / $n) + (int) ($this->dice->rand() * 3)));
                    $this->sale($till, $menu);
                }
                $this->scene->serve($till['counter'], $day->setTime($hour, 57)); // repairs collected, bookings, returns…
            }
            if ($closes->gt($this->until)) {
                return; // the shift on now is still open
            }

            DemoClock::at($closes);
            $expected = $this->shifts->expectedCash($shift->fresh());
            $off = match (true) {
                $till['short'] && $from === 0 && $this->dice->rand() < 0.45 => -100 * (5 + (int) ($this->dice->rand() * 35)),
                $this->dice->rand() < 0.08 => (int) round(($this->dice->rand() - 0.5) * 400),
                default => 0,
            };
            $counted = max(0, $expected + $off);
            $this->shifts->close($till['device'], $user, $counted, $off < -1000 ? 'Customer may have been given too much change' : null, $shift->id,
                denoms: $this->notes($counted));
            $this->notes['shifts']++;
            $this->people->clock($till['device'], $user, 'out', $closes->addMinutes(3 + (int) ($this->dice->rand() * 8)), $this->until);
        }
    }

    private function sale(array $till, array $menu): void
    {
        $basket = [];
        $items = 1 + (int) ($this->dice->rand() * ($till['module'] === 'grocery' ? 6 : 3));
        $picks = [];
        while (count($picks) < min($items, count($menu))) {
            $picks[(int) ($this->dice->rand() * count($menu))] = true; // different products, chosen the same way every build
        }
        foreach (array_keys($picks) as $pick) {
            $m = $menu[$pick];
            $qty = match (true) {
                $till['module'] === 'manufacturing' => $this->dice->between(3, 15), // market sellers buy from the factory by the dozen
                in_array($till['module'], ['grocery', 'retail_wholesale'], true) && $this->dice->rand() < 0.3 => $this->dice->between(2, 4),
                default => 1,
            };
            $line = [];
            if ($m['product']->track_serials) {
                $serial = DB::table('serial_numbers')->where('product_id', $m['product']->id)->where('warehouse_id', $till['warehouse']->id)->where('status', 'in_stock')->value('serial');
                if (! $serial) {
                    continue;
                }
                $line['serials'] = [$serial];
                $qty = 1;
            }
            $left = DB::table('stock_levels')->where('warehouse_id', $till['warehouse']->id)->where('product_id', $m['product']->id)->value('on_hand');
            if ($left !== null && (float) $left < $qty) {
                continue; // not on the shelf (no level at all: a dish or a service, which is made when sold)
            }
            $basket[] = $m + ['qty' => $qty, 'line' => $line];
        }
        if ($basket === []) {
            return;
        }
        $regular = $this->dice->rand() < 0.2 && ($this->scene->customers[$till['module']] ?? []) !== [];
        try {
            $till['counter']->sell($basket, $regular ? ['customer_id' => $this->scene->customer($till['module'])->id] : [], $this->dice->rand());
        } catch (DomainException $e) { // a line ran out of stock between restocks, as in any shop
            $this->notes['skipped']++;
            $this->notes['problems'][$e->getMessage()] = ($this->notes['problems'][$e->getMessage()] ?? 0) + 1;
        }
    }

    /** Each Monday every branch orders what will not last, up to three weeks of what it sells, on credit from its business's supplier. */
    private function restock(Actor $actor, CarbonImmutable $day, CarbonImmutable $start): void
    {
        $weeks = min(2, max(1, $start->diffInDays($day) / 7));
        foreach ($this->tills as $till) {
            DemoClock::at($day->setTime(9, 0));
            $used = DB::table('stock_movements')->where('warehouse_id', $till['warehouse']->id)->where('qty_base', '<', 0)
                ->where('occurred_at', '>=', $day->subWeeks(2))->groupBy('product_id')->selectRaw('product_id, -sum(qty_base) as q')->pluck('q', 'product_id');
            $order = []; // product id => quantity
            foreach (DB::table('stock_levels')->where('warehouse_id', $till['warehouse']->id)->whereIn('product_id', $used->keys())->pluck('on_hand', 'product_id') as $id => $left) {
                if ($this->scene->isMade($id)) {
                    continue; // the group's own factories make it
                }
                $weekly = (float) $used[$id] / $weeks;
                if ((float) $left < $weekly * 1.8) {
                    $order[$id] = max(1, (int) ceil($weekly * 3 - (float) $left));
                }
            }
            [$serials, $plain] = Product::with('units')->whereIn('id', array_keys($order))->orderBy('sku')->get()->partition(fn (Product $p) => (bool) $p->track_serials);
            try {
                if ($serials->isNotEmpty()) {
                    $this->receiveSerials($actor, $till, $day, $serials, $order);
                }
                if ($plain->isNotEmpty()) {
                    $this->buy($actor, $till, $day, $plain, $order);
                }
            } catch (DomainException $e) {
                $this->notes['problems']['Restock: '.$e->getMessage()] = ($this->notes['problems']['Restock: '.$e->getMessage()] ?? 0) + 1;
            }
        }
    }

    /** Serial-numbered goods come in on a goods receipt, each unit's number scanned; the accountant enters the bill the same day. */
    private function receiveSerials(Actor $actor, array $till, CarbonImmutable $day, Collection $products, array $order): void
    {
        $grn = $this->receipts->receive($actor, null, ['supplier_id' => $till['supplier']->id, 'warehouse_id' => $till['warehouse']->id,
            'supplier_ref' => 'DN-'.$day->format('ymd'), 'lines' => $products->map(fn (Product $p) => [
                'product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => (string) $order[$p->id],
                'unit_cost' => number_format($this->cost($p, $till['warehouse']) / 100, 2, '.', ''),
                'serials' => array_map(fn () => $this->stock->nextSerial(), range(1, $order[$p->id]))])->values()->all()], authorised: true);
        $this->bills->create($this->accountant, $till['supplier'], $till['branch'], ['supplier_invoice_no' => 'SN-'.$day->format('ymd').'-'.$till['branch']->code,
            'bill_date' => $day->toDateString(), 'due_on' => $day->addDays(30)->toDateString(), 'lines' => array_map(fn ($l) => [
                'goods_receipt_line_id' => $l['goods_receipt_line_id'], 'qty' => $l['open_qty'], 'unit_cost_minor' => $l['grn_cost_minor']], $this->bills->billable($grn))]);
        $this->notes['purchases']++;
    }

    /** The business's manager prepares it; above the buying limit it waits for the owner, who approves it the same morning. */
    private function buy(Actor $actor, array $till, CarbonImmutable $day, Collection $products, array $order): void
    {
        $manager = Actor::user($till['manager'], 'web');
        $invoice = ['supplier_id' => $till['supplier']->id, 'warehouse_id' => $till['warehouse']->id,
            'invoice_no' => 'INV-'.$day->format('ymd').'-'.$till['branch']->code, 'invoice_date' => $day->toDateString(),
            'due_on' => $day->addDays(30)->toDateString(), 'settlement' => 'credit', 'tax_mode' => 'added', 'lines' => $products->map(fn (Product $p) => [
                'product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => (string) $order[$p->id],
                'unit_price' => number_format(max(1, $this->cost($p, $till['warehouse'])) / 100, 2, '.', ''),
            ] + ($p->track_batches ? ['batch_no' => 'R'.$day->format('ymd').substr($p->id, -4), 'expires_on' => $day->addMonths(14)->toDateString()] : []))->values()->all()];
        $printed = $this->purchases->preview($invoice, 'GHS')['worked']['total'];
        $doc = $this->purchases->save($manager, new DirectPurchase, $invoice + ['printed_total' => number_format($printed / 100, 2, '.', '')]);
        if ($this->purchases->whyNotPost($manager, $doc) === null) {
            $this->purchases->post($manager, $doc);
        } else {
            $this->purchases->submit($manager, $doc);
            DemoClock::at($day->setTime(10, 30));
            $this->purchases->post($actor, $doc->fresh());
        }
        $this->notes['purchases']++;
    }

    private function cost(Product $p, Warehouse $w): int
    {
        return (int) DB::table('stock_movements')->where('product_id', $p->id)->where('warehouse_id', $w->id)->where('qty_base', '>', 0)->orderByDesc('occurred_at')->value('unit_cost_minor');
    }

    /** The drawer counted note by note, largest first (GH₵ 200 notes down to 10 pesewa coins). */
    private function notes(int $amount): array
    {
        $out = [];
        foreach (CashControl::DENOMINATIONS['GHS'] as $key => [, $value]) {
            if (in_array($key, ['n2', 'n1'], true)) {
                continue; // the coins are what tills hold
            }
            if ($value > 0 && $amount >= $value) {
                $out[$key] = intdiv($amount, $value);
                $amount %= $value;
            }
        }

        return $out;
    }
}
