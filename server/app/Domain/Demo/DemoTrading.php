<?php

namespace App\Domain\Demo;

use App\Domain\Devices\DeviceService;
use App\Domain\Pos\CashControl;
use App\Domain\Pos\SaleService;
use App\Domain\Pos\ShiftService;
use App\Domain\Pricing\PromotionEngine;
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
use App\Security\Authorizer;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Sales demo, part 3: months of trading, posted day by day through the till's own services with the clock set to that
 * day, so shifts, receipts, stock, the books and the audit trail all carry the dates they would have. Each branch's
 * first till opens a shift in the morning, sells through the day (busier on Fridays, Saturdays and after payday, and
 * growing month by month), and is counted note by note at night. Low stock is bought in each Monday on credit.
 */
final class DemoTrading
{
    /** Receipts a branch of each industry takes on an ordinary day, recently. */
    private const DAILY = ['pharmacy' => 26, 'restaurant' => 30, 'grocery' => 36, 'fashion' => 9, 'electronics' => 6, 'retail_wholesale' => 22,
        'manufacturing' => 12, 'services' => 9];

    /** When customers come, by hour (08:00 to 20:00). */
    private const HOURS = [8 => 3, 9 => 5, 10 => 7, 11 => 8, 12 => 10, 13 => 10, 14 => 7, 15 => 6, 16 => 7, 17 => 9, 18 => 9, 19 => 6, 20 => 3];

    private int $seed = 7;

    private DemoStock $stock;

    private CarbonImmutable $until;

    /** @var array<string, array{device: Device, user: User, warehouse: Warehouse, module: string, short: bool, seq: int}> by branch id */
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
    ) {}

    /**
     * @param  array<string, array{industry: Industry, branches: list<Branch>}>  $businesses  by module key
     * @return string what was added
     */
    /** @param  CarbonImmutable  $until  the real time now: the build itself runs with the clock set back to the opening day */
    public function run(Actor $actor, array $businesses, DemoStock $stock, CarbonImmutable $until, int $days, float $density = 1.0): string
    {
        $this->stock = $stock;
        $this->until = $until;
        $this->prepare($actor, $businesses);
        $today = $until->startOfDay();
        $start = $today->subDays($days);
        try {
            for ($day = $start; $day->lte($today); $day = $day->addDay()) {
                if ($day->isMonday() && ! $day->equalTo($start)) {
                    $this->restock($actor, $day);
                }
                foreach (array_keys($this->tills) as $branchId) {
                    $this->tradeDay($branchId, $this->tills[$branchId], $day, $start, $today, $density); // by reference: the receipt count carries on
                }
            }
        } finally {
            Carbon::setTestNow();
            CarbonImmutable::setTestNow();
        }

        return sprintf('%s receipts over %d days, %s shifts counted, %s restock purchases%s', number_format($this->notes['sales']), $days,
            number_format($this->notes['shifts']), number_format($this->notes['purchases']),
            $this->notes['problems'] ? '. Left out: '.collect($this->notes['problems'])->sortDesc()->map(fn ($n, $why) => "{$n} × {$why}")->implode('; ') : '');
    }

    private function prepare(Actor $actor, array $businesses): void
    {
        // The build is one long request: what the access checks remembered before the branches and tills existed is stale.
        app(Authorizer::class)->forget();
        app(Authorizer::class)->forgetBranches();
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
                $this->tills[$branch->id] = ['device' => $device->fresh(), 'user' => $user, 'manager' => $manager, 'warehouse' => $warehouse, 'module' => $module,
                    'short' => $module === 'restaurant' && $i === 0, 'seq' => 0, 'supplier' => $supplier];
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

    private function tradeDay(string $branchId, array &$till, CarbonImmutable $day, CarbonImmutable $start, CarbonImmutable $today, float $density): void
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
        $count = (int) round(self::DAILY[$till['module']] * $growth * $week * $payday * $festive * $density * (0.85 + $this->rand() * 0.3));
        $lastHour = $day->equalTo($today) ? min(20, (int) $this->until->format('G') - 1) : 20; // today: only the hours gone by
        if ($count < 1 || $lastHour < 8) {
            return;
        }

        $this->at($day->setTime(7, 45));
        $shift = $this->shifts->open($till['device'], $till['user'], 50000); // GH₵ 500 float
        $hours = array_filter(self::HOURS, fn ($h) => $h <= $lastHour, ARRAY_FILTER_USE_KEY);
        $weight = array_sum($hours);
        foreach ($hours as $hour => $w) {
            $n = (int) round($count * $w / $weight);
            for ($k = 0; $k < $n; $k++) {
                $this->at($day->setTime($hour, (int) ($k * 60 / max(1, $n)) + (int) ($this->rand() * 5)));
                $this->sale($till, $shift->id, $menu);
            }
        }
        if ($day->equalTo($today)) {
            return; // today's shifts are still open
        }

        $this->at($day->setTime(20, 30));
        $expected = $this->shifts->expectedCash($shift->fresh());
        $off = $till['short'] && $this->rand() < 0.45 ? -100 * (5 + (int) ($this->rand() * 35)) : ($this->rand() < 0.08 ? (int) round(($this->rand() - 0.5) * 400) : 0);
        $counted = max(0, $expected + $off);
        $this->shifts->close($till['device'], $till['user'], $counted, $off < -1000 ? 'Customer may have been given too much change' : null, $shift->id,
            denoms: $this->notes($counted));
        $this->notes['shifts']++;
    }

    private function sale(array &$till, string $shiftId, array $menu): void
    {
        $lines = $engine = [];
        $items = 1 + (int) ($this->rand() * ($till['module'] === 'grocery' ? 6 : 3));
        $picks = [];
        while (count($picks) < min($items, count($menu))) {
            $picks[(int) ($this->rand() * count($menu))] = true; // different products, chosen the same way every build
        }
        foreach (array_keys($picks) as $pick) {
            $m = $menu[$pick];
            $qty = in_array($till['module'], ['grocery', 'retail_wholesale'], true) && $this->rand() < 0.3 ? 2 + (int) ($this->rand() * 3) : 1;
            $line = ['product_id' => $m['product']->id, 'product_uom_id' => $m['uom'], 'qty' => (string) $qty, 'unit_price_minor' => $m['price']];
            if ($m['product']->track_serials) {
                $serial = DB::table('serial_numbers')->where('product_id', $m['product']->id)->where('warehouse_id', $till['warehouse']->id)->where('status', 'in_stock')->value('serial');
                if (! $serial) {
                    continue;
                }
                $line['serials'] = [$serial];
                $line['qty'] = '1';
                $qty = 1;
            }
            $i = (string) count($lines);
            $engine[] = ['key' => $i, 'product_id' => $m['product']->id, 'category_id' => null, 'qty_milli' => $qty * 1000, 'unit_price_minor' => $m['price'], 'tax' => $m['tax'], 'manual' => null];
            $lines[$i] = $line;
        }
        if ($lines === []) {
            return;
        }
        $calc = PromotionEngine::compute(['lines' => $engine, 'inclusive' => true, 'coupon' => null, 'sale_discount_bp' => 0, 'promotions' => []]);
        foreach ($calc['lines'] as $r) {
            $lines[$r['key']]['line_total_minor'] = $r['total'];
        }
        $r = $this->rand();
        $method = $r < 0.45 ? 'cash' : ($r < 0.85 ? 'momo' : 'card');
        $ref = $method === 'cash' ? null : strtoupper(Str::random(10));
        try {
            $this->sales->post($till['device'], $till['user'], ['id' => (string) Str::uuid7(), 'device_seq' => ++$till['seq'], 'occurred_at' => now()->toIso8601String(),
                'price_list_id' => PriceList::where('code', 'RETAIL')->value('id'), 'shift_id' => $shiftId, 'lines' => array_values($lines),
                'totals' => ['net_minor' => $calc['net'], 'tax_minor' => $calc['tax'], 'total_minor' => $calc['total']],
                'payments' => [['method' => $method, 'provider' => $method === 'momo' ? ($r < 0.7 ? 'mtn' : 'telecel') : null, 'amount_minor' => $calc['total'],
                    'tendered_minor' => $method === 'cash' ? (int) (ceil($calc['total'] / 1000) * 1000) : $calc['total'], 'reference' => $ref]]]);
            $this->notes['sales']++;
        } catch (DomainException $e) { // a line ran out of stock between restocks, as in any shop
            $this->notes['skipped']++;
            $this->notes['problems'][$e->getMessage()] = ($this->notes['problems'][$e->getMessage()] ?? 0) + 1;
        }
    }

    /** Each Monday every branch buys back what has run low, on credit from its business's supplier. */
    private function restock(Actor $actor, CarbonImmutable $day): void
    {
        $this->at($day->setTime(9, 0));
        foreach ($this->tills as $till) {
            $low = DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')->where('s.warehouse_id', $till['warehouse']->id)
                ->where('p.track_serials', false)->where('s.on_hand', '<', 15)->limit(40)->pluck('p.id');
            $serialLow = DB::table('stock_levels as s')->join('products as p', 'p.id', '=', 's.product_id')->where('s.warehouse_id', $till['warehouse']->id)
                ->where('p.track_serials', true)->where('s.on_hand', '<', 2)->pluck('p.id');
            if ($serialLow->isNotEmpty()) { // serial-numbered goods come in on a goods receipt, each unit's number scanned
                try {
                    $this->receipts->receive($actor, null, ['supplier_id' => $till['supplier']->id, 'warehouse_id' => $till['warehouse']->id,
                        'supplier_ref' => 'DN-'.$day->format('ymd'), 'lines' => Product::with('units')->whereIn('id', $serialLow)->get()->map(fn (Product $p) => [
                            'product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => '5', 'unit_cost' => number_format($this->cost($p, $till['warehouse']) / 100, 2, '.', ''),
                            'serials' => array_map(fn () => $this->stock->nextSerial(), range(1, 5))])->all()], authorised: true);
                    $this->notes['purchases']++;
                } catch (DomainException $e) {
                    $this->notes['problems']['Restock: '.$e->getMessage()] = ($this->notes['problems']['Restock: '.$e->getMessage()] ?? 0) + 1;
                }
            }
            if ($low->isEmpty()) {
                continue;
            }
            $lines = Product::with('units')->whereIn('id', $low)->get()->map(fn (Product $p) => [
                'product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => '40', 'unit_price' => number_format(max(0.5, ($this->cost($p, $till['warehouse']) ?: 100) / 100), 2, '.', ''),
            ] + ($p->track_batches ? ['batch_no' => 'R'.$day->format('ymd').substr($p->id, -4), 'expires_on' => $day->addMonths(14)->toDateString()] : []))->all();
            try {
                // The business's manager prepares it; above the buying limit it waits for the owner, who approves it the same morning.
                $manager = Actor::user($till['manager'], 'web');
                $doc = $this->purchases->save($manager, new DirectPurchase, ['supplier_id' => $till['supplier']->id, 'warehouse_id' => $till['warehouse']->id,
                    'invoice_no' => 'INV-'.$day->format('ymd').'-'.substr($till['warehouse']->code, 0, 6), 'invoice_date' => $day->toDateString(),
                    'due_on' => $day->addDays(30)->toDateString(), 'settlement' => 'credit', 'prices_include_tax' => true, 'lines' => $lines]);
                if ($this->purchases->whyNotPost($manager, $doc) === null) {
                    $this->purchases->post($manager, $doc);
                } else {
                    $this->purchases->submit($manager, $doc);
                    $this->at($day->setTime(10, 30));
                    $this->purchases->post($actor, $doc->fresh());
                    $this->at($day->setTime(9, 0));
                }
                $this->notes['purchases']++;
            } catch (DomainException $e) {
                $this->notes['problems']['Restock: '.$e->getMessage()] = ($this->notes['problems']['Restock: '.$e->getMessage()] ?? 0) + 1;
            }
        }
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

    private function at(CarbonImmutable $when): void
    {
        Carbon::setTestNow($when->toMutable());
        CarbonImmutable::setTestNow($when);
    }

    /** Repeatable from one build to the next (the same demo every night, only the dates move). */
    private function rand(): float
    {
        $this->seed = ($this->seed * 1103515245 + 12345) % 2147483648;

        return $this->seed / 2147483648;
    }
}
