<?php

namespace App\Domain\Demo;

use App\Domain\Sales\ReceivablesService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Industry;
use App\Models\Invoice;
use App\Models\Product;
use App\Models\Warehouse;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * The sales demo's stage, shared by everything that happens in its months of trading (DemoLife): who works where, the
 * customers, and an agenda of dated happenings that DemoTrading walks through day by day. A happening the rules refuse is
 * counted and reported at the end of the build, never hidden.
 */
final class DemoScene
{
    public readonly DemoClock $dice;

    /** @var array<string, list<Customer>> by module key */
    public array $customers = [];

    /** @var array<string, list<Customer>> trade accounts, by module key */
    public array $accounts = [];

    /** @var array<string, DemoCounter> each branch's first till, by branch id */
    public array $counters = [];

    /** @var array<string, int> */
    public array $problems = [];

    /** @var array<string, array<string, array{0: CarbonImmutable, 1: Closure, 2: string}>> by day */
    private array $agenda = [];

    /** @var array<string, list<array{0: int, 1: Closure, 2: string}>> by branch id */
    private array $atTill = [];

    /** @var array<string, true> products made in the group, so never bought */
    private array $made = [];

    /** @var array<string, int> what was done, for the summary */
    private array $tally = [];

    private int $n = 0;

    private string $who = '';

    /**
     * @param  array<string, array{industry: Industry, branches: list<Branch>, manager: Actor}>  $businesses  by module key
     */
    public function __construct(public readonly Actor $owner, public readonly Actor $accountant, public readonly CarbonImmutable $start, public readonly CarbonImmutable $until,
        public readonly array $businesses)
    {
        $this->dice = new DemoClock(11);
    }

    // --- the agenda ------------------------------------------------------------------------------------------------------

    /** So many days before today, at that time. */
    public function ago(int $days, int $hour, int $minute = 0): CarbonImmutable
    {
        return $this->until->startOfDay()->subDays($days)->setTime($hour, $minute);
    }

    /**
     * Today at that time, or now if that is still to come: what is "under way today" is there whenever the demo is built
     * (a build before 9 o'clock used to leave out today's work orders and the campaign draft).
     */
    public function today(int $hour, int $minute = 0): CarbonImmutable
    {
        return $this->ago(0, $hour, $minute)->min($this->until);
    }

    /** The newest working day that is over: yesterday, or Saturday when yesterday was a Sunday. What is left unfinished is left there. */
    public function lastWorkday(): CarbonImmutable
    {
        $day = $this->ago(1, 0);

        return $day->isSunday() ? $day->subDay() : $day;
    }

    /** It happens then, unless that is before the opening day or still to come. */
    public function on(CarbonImmutable $when, Closure $do): void
    {
        if ($when->gte($this->start->startOfDay()) && $when->lte($this->until)) {
            $this->agenda[$when->toDateString()][sprintf('%s-%06d', $when->format('H:i'), ++$this->n)] = [$when, $do, $this->who];
        }
    }

    /** Every so many days from the opening day plus $first, at that hour: fn (CarbonImmutable $when, int $n). */
    public function every(int $days, int $hour, Closure $do, int $first = 1, int $minute = 0): void
    {
        $n = 0;
        for ($when = $this->start->startOfDay()->addDays($first)->setTime($hour, $minute); $when->lte($this->until); $when = $when->addDays($days)) {
            $k = $n++;
            $this->on($when, fn () => $do($when, $k));
        }
    }

    /** On those weekdays (1 Monday … 7 Sunday), at that hour: fn (CarbonImmutable $when, int $n). */
    public function weekly(array $weekdays, int $hour, Closure $do, int $minute = 0): void
    {
        $n = 0;
        for ($when = $this->start->startOfDay()->addDay()->setTime($hour, $minute); $when->lte($this->until); $when = $when->addDay()) {
            if (in_array($when->dayOfWeekIso, $weekdays, true)) {
                $k = $n++;
                $this->on($when, fn () => $do($when, $k));
            }
        }
    }

    /**
     * Steps of one story, each [days after $begins, hour, fn (stdClass $s)], sharing $s. The whole story is left out when it
     * begins before the opening day; when a step is refused, the rest of it does not happen either.
     *
     * @param  list<array{0: int, 1: int, 2: Closure}>  $steps
     */
    public function story(CarbonImmutable $begins, array $steps): void
    {
        if ($begins->lt($this->start->startOfDay())) {
            return;
        }
        $s = new stdClass;
        $s->reached = 0;
        foreach ($steps as $i => [$after, $hour, $do]) {
            $this->on($begins->startOfDay()->addDays($after)->setTime($hour, 0), function () use ($s, $i, $do) {
                if ($s->reached === $i) {
                    $do($s);
                    $s->reached = $i + 1;
                }
            });
        }
    }

    /** At the branch's till, from that hour on, the next time it is open: fn (DemoCounter $till). */
    public function atTill(Branch $branch, Closure $do, int $fromHour = 10): void
    {
        $this->atTill[$branch->id][] = [$fromHour, $do, $this->who];
    }

    /** The day's happenings, in order (one may add others to the same day). */
    public function day(CarbonImmutable $day): void
    {
        $key = $day->toDateString();
        while (! empty($this->agenda[$key])) {
            ksort($this->agenda[$key]);
            $next = array_key_first($this->agenda[$key]);
            [$when, $do, $who] = $this->agenda[$key][$next];
            unset($this->agenda[$key][$next]);
            $this->attempt($who, $when, $do);
        }
        unset($this->agenda[$key]);
    }

    /** What was waiting for the branch's till to reach this hour. */
    public function serve(DemoCounter $till, CarbonImmutable $when): void
    {
        $waiting = $this->atTill[$till->branch->id] ?? [];
        $this->atTill[$till->branch->id] = array_values(array_filter($waiting, fn ($w) => $w[0] > $when->hour));
        foreach (array_filter($waiting, fn ($w) => $w[0] <= $when->hour) as [, $do, $who]) {
            $this->attempt($who, $when, fn () => $do($till));
        }
    }

    /** Whoever opens puts their happenings in the agenda under their name. */
    public function opening(string $who, Closure $open): void
    {
        $this->who = $who;
        $this->attempt($who, CarbonImmutable::now(), $open);
        $this->who = '';
    }

    private function attempt(string $who, CarbonImmutable $when, Closure $do): void
    {
        $before = $this->who;
        $this->who = $who;
        DemoClock::at($when);
        try {
            $do();
        } catch (DomainException $e) {
            $this->problem("{$who}: ".($e->getMessage() ?: class_basename($e)));
        } finally {
            $this->who = $before;
        }
    }

    public function problem(string $why): void
    {
        $this->problems[$why] = ($this->problems[$why] ?? 0) + 1;
    }

    public function tally(string $what, int $n = 1): void
    {
        $this->tally[$what] = ($this->tally[$what] ?? 0) + $n;
    }

    public function summary(): string
    {
        return collect($this->tally)->map(fn ($n, $what) => number_format($n)." {$what}")->implode(', ');
    }

    // --- people and things -------------------------------------------------------------------------------------------------

    public function has(string $module): bool
    {
        return isset($this->businesses[$module]);
    }

    /** @return list<Branch> */
    public function branches(string $module): array
    {
        return $this->businesses[$module]['branches'] ?? [];
    }

    public function manager(string $module): Actor
    {
        return $this->businesses[$module]['manager'];
    }

    public function store(Branch $branch): Warehouse
    {
        return $this->counters[$branch->id]->warehouse;
    }

    /** @param list<string> $productIds */
    public function makes(array $productIds): void
    {
        $this->made += array_fill_keys($productIds, true);
    }

    public function isMade(string $productId): bool
    {
        return isset($this->made[$productId]);
    }

    public function product(string $module, string $name): Product
    {
        return Product::with('units', 'taxGroup.rates')->where('industry_id', $this->businesses[$module]['industry']->id)->whereRaw('upper(name) = ?', [mb_strtoupper($name)])->firstOrFail();
    }

    public function onHand(Warehouse $warehouse, string $productId): float
    {
        return (float) DB::table('stock_levels')->where('warehouse_id', $warehouse->id)->where('product_id', $productId)->value('on_hand');
    }

    /**
     * Products of the business with plenty on that store's shelves, in an order that changes with the dice.
     *
     * @return list<Product>
     */
    public function plenty(string $module, Warehouse $warehouse, int $want, float $atLeast, ?string $list = null): array
    {
        $ids = DB::table('stock_levels as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('l.warehouse_id', $warehouse->id)->where('l.on_hand', '>=', $atLeast)
            ->where('p.industry_id', $this->businesses[$module]['industry']->id)->where('p.is_active', true)->where('p.track_serials', false)
            ->where(fn ($q) => $q->whereNull('p.drug_schedule')->orWhere('p.drug_schedule', 'otc'))
            ->whereExists(fn ($q) => $q->from('prices as pr')->join('price_lists as pl', 'pl.id', '=', 'pr.price_list_id')->join('product_uoms as u', 'u.id', '=', 'pr.product_uom_id')
                ->whereColumn('u.product_id', 'p.id')->where('u.is_base', true)->where('pl.code', $list ?? 'RETAIL'))
            ->orderBy('p.sku')->pluck('p.id')->all();
        $picked = [];
        while (count($picked) < min($want, count($ids))) {
            $picked[$ids[(int) ($this->dice->rand() * count($ids))]] = true;
        }

        return Product::with('units', 'taxGroup.rates')->whereIn('id', array_keys($picked))->orderBy('sku')->get()->all();
    }

    public function customer(string $module, ?int $n = null): Customer
    {
        $all = $this->customers[$module];

        return $all[($n ?? (int) ($this->dice->rand() * count($all))) % count($all)];
    }

    /** The invoice is paid so many days from now, by bank transfer or MoMo, against that invoice. */
    public function collect(Customer $customer, Branch $branch, Invoice $invoice, int $days): void
    {
        $momo = $this->dice->rand() < 0.3;
        $this->on(CarbonImmutable::now()->startOfDay()->addDays($days)->setTime(12, 0), function () use ($customer, $branch, $invoice, $momo) {
            app(ReceivablesService::class)->recordPayment($this->accountant, $customer, $branch, $momo ? 'momo' : 'bank', $invoice->total_minor,
                ($momo ? 'MM' : 'TRF').'-'.$invoice->number, invoiceIds: [$invoice->id], provider: $momo ? 'mtn' : null);
            $this->tally('customer payments');
        });
    }
}
