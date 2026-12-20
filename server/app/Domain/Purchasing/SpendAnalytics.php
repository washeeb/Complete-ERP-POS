<?php

namespace App\Domain\Purchasing;

use App\Support\Qty;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Spend analytics (procurement stage 5): where the money goes, from posted supplier bills (before VAT, by bill date),
 * and how well buying is controlled:
 *   - by supplier (with how much the biggest one and five take), by category (the product's category for goods, the
 *     account for services and charges), by department, by month;
 *   - on an order or not ("off-order" spend skips approval), and how much went through contracts / blanket orders;
 *   - bills above or below the order price, and what requests for quotation saved (each line awarded against the
 *     average of the other prices quoted for it).
 * Read only; nothing is stored.
 */
final class SpendAnalytics
{
    public function __construct(private readonly string $tenantId, private readonly string $from, private readonly string $to, private readonly ?string $branchId = null,
        private readonly ?array $branchIds = null) {}

    /** @param  list<string>|null  $branchIds  the branches the person may see (null = the whole company); $branchId picks one of them */
    public static function for(string $tenantId, string $from, string $to, ?string $branchId = null, ?array $branchIds = null): self
    {
        return new self($tenantId, $from, $to, $branchId, $branchIds);
    }

    /** Only the branch chosen, and only branches the person may see. */
    private function inBranch($query, string $column)
    {
        return $query->when($this->branchId, fn ($q) => $q->where($column, $this->branchId))->when($this->branchIds !== null, fn ($q) => $q->whereIn($column, $this->branchIds));
    }

    private function bills()
    {
        return $this->inBranch(DB::table('supplier_bills as b')->where('b.tenant_id', $this->tenantId)->where('b.status', 'posted')
            ->whereBetween('b.bill_date', [$this->from, $this->to]), 'b.branch_id');
    }

    /** Every billed line with what it was for: supplier, category, department, how it was ordered. */
    private function lines(): Collection
    {
        return $this->lines ??= $this->sortKinds(DB::table('supplier_bill_lines as l')->joinSub($this->bills()->select('b.id', 'b.supplier_id', 'b.bill_date', 'b.variance_minor'), 'b', 'b.id', '=', 'l.supplier_bill_id')
            ->leftJoin('goods_receipt_lines as g', 'g.id', '=', 'l.goods_receipt_line_id')
            ->leftJoin('purchase_order_lines as o', 'o.id', '=', DB::raw('COALESCE(l.purchase_order_line_id, g.purchase_order_line_id)'))
            ->leftJoin('products as p', 'p.id', '=', DB::raw('COALESCE(l.product_id, g.product_id)'))
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('accounts as a', 'a.id', '=', 'l.account_id')
            ->leftJoin('departments as d', 'd.id', '=', DB::raw('COALESCE(l.department_id, o.department_id)'))
            ->get(['b.id as bill_id', 'b.supplier_id', 'b.bill_date', 'b.variance_minor', 'l.net_minor', 'l.goods_receipt_line_id', 'o.id as order_line_id', 'o.agreement_line_id',
                'p.id as product_id', 'p.name as product', 'c.name as category', 'a.code as account_code', 'a.name as account_name', 'd.name as department', 'l.description', 'l.qty',
                'l.unit_cost_minor', 'l.order_cost_minor']));
    }

    /** Each line with the name it is added up under, by category and by department (goods for resale have no department). */
    private function sortKinds(Collection $lines): Collection
    {
        return $lines->each(function ($l) {
            $l->category_name = $l->product_id ? ($l->category ?? 'Goods without a category') : trim(($l->account_code ?? '').' '.($l->account_name ?? 'Other charges'));
            $l->department_name = $l->product_id ? null : ($l->department ?? 'No department given');
        });
    }

    /** How a line was bought, as "How it was bought" adds it up ('off_order' = both kinds without an approved order). */
    public const BOUGHT = ['on_order' => 'On an approved purchase order', 'on_contract' => 'Under a contract or blanket order', 'received_no_order' => 'Received without an order',
        'no_order' => 'Billed with no order (charges, services)', 'off_order' => 'Bought without an approved order'];

    /**
     * Only one part of this spend, for the details behind a figure: a supplier (id), a category or department (its name),
     * how it was bought (BOUGHT), or 'above' (the bills above their order prices).
     */
    public function part(string $by, string $key): self
    {
        $is = match ($by) {
            'supplier' => fn ($l) => $l->supplier_id === $key,
            'category' => fn ($l) => $l->category_name === $key,
            'department' => fn ($l) => $l->department_name === $key,
            'above' => fn ($l) => (int) $l->variance_minor > 0,
            'bought' => match ($key) {
                'on_order' => fn ($l) => $l->order_line_id !== null,
                'on_contract' => fn ($l) => $l->agreement_line_id !== null,
                'received_no_order' => fn ($l) => $l->order_line_id === null && $l->goods_receipt_line_id !== null,
                'no_order' => fn ($l) => $l->order_line_id === null && $l->goods_receipt_line_id === null,
                'off_order' => fn ($l) => $l->order_line_id === null,
                default => fn () => false,
            },
            default => fn () => false,
        };
        $part = clone $this;
        $part->lines = $this->lines()->filter($is)->values();

        return $part;
    }

    /**
     * The bills these lines are on, newest first; 'spend' is what of each bill belongs here.
     *
     * @return list<array{id: string, number: string, invoice: ?string, date: string, supplier_id: string, supplier: string, branch: string, spend: int, net: int, above: int, approved_by: ?string}>
     */
    public function billList(): array
    {
        $spend = $this->lines()->groupBy('bill_id')->map(fn ($g) => (int) $g->sum('net_minor'));

        return $spend->keys()->chunk(1000)->flatMap(fn ($ids) => DB::table('supplier_bills as b')->join('suppliers as s', 's.id', '=', 'b.supplier_id')->join('branches as r', 'r.id', '=', 'b.branch_id')
            ->whereIn('b.id', $ids->all())->get(['b.id', 'b.number', 'b.supplier_invoice_no', 'b.bill_date', 'b.supplier_id', 's.name as supplier', 'r.name as branch', 'b.net_minor', 'b.variance_minor', 'b.approved_by_name']))
            ->map(fn ($b) => ['id' => $b->id, 'number' => $b->number, 'invoice' => $b->supplier_invoice_no, 'date' => (string) $b->bill_date, 'supplier_id' => $b->supplier_id, 'supplier' => $b->supplier,
                'branch' => $b->branch, 'spend' => $spend[$b->id], 'net' => (int) $b->net_minor, 'above' => max(0, (int) $b->variance_minor), 'approved_by' => $b->approved_by_name])
            ->sortBy([['date', 'desc'], ['number', 'desc']])->values()->all();
    }

    /** @return list<array{product_id: ?string, name: string, spend: int, share: float, bills: int}> what was bought, biggest first */
    public function byItem(int $top = 15): array
    {
        $total = max(1, $this->totals()['spend']);

        return $this->lines()->groupBy(fn ($l) => $l->product_id ?? 'x:'.($l->description ?: $l->category_name))->map(fn ($g) => ['product_id' => $g[0]->product_id,
            'name' => $g[0]->product ?? ($g[0]->description ?: $g[0]->category_name), 'spend' => (int) $g->sum('net_minor'), 'share' => round(100 * $g->sum('net_minor') / $total, 1),
            'bills' => $g->pluck('bill_id')->unique()->count()])->sortByDesc('spend')->take($top)->values()->all();
    }

    /** @return list<array{product_id: ?string, name: string, bill_id: string, qty: string, ordered: int, billed: int, above: int}> lines billed above the price ordered, most first */
    public function linesAbove(): array
    {
        return $this->lines()->filter(fn ($l) => $l->order_cost_minor !== null && (int) $l->unit_cost_minor > (int) $l->order_cost_minor)
            ->map(fn ($l) => ['product_id' => $l->product_id, 'name' => $l->product ?? ($l->description ?: $l->category_name), 'bill_id' => $l->bill_id, 'qty' => (string) $l->qty,
                'ordered' => (int) $l->order_cost_minor, 'billed' => (int) $l->unit_cost_minor,
                'above' => Qty::divRound(Qty::toMilli((string) $l->qty) * ((int) $l->unit_cost_minor - (int) $l->order_cost_minor), 1000)])->sortByDesc('above')->values()->all();
    }

    private ?Collection $lines = null;

    /** @return array{spend: int, bills: int, suppliers: int} */
    public function totals(): array
    {
        return ['spend' => (int) $this->lines()->sum('net_minor'), 'bills' => $this->lines()->pluck('bill_id')->unique()->count(), 'suppliers' => $this->lines()->pluck('supplier_id')->unique()->count()];
    }

    /** @return list<array{name: string, spend: int, share: float, bills: int}> biggest first */
    public function bySupplier(int $top = 15): array
    {
        $total = max(1, $this->totals()['spend']);
        $names = DB::table('suppliers')->whereIn('id', $this->lines()->pluck('supplier_id')->unique())->pluck('name', 'id');

        return $this->lines()->groupBy('supplier_id')->map(fn ($g, $id) => ['id' => $id, 'name' => $names[$id] ?? '—', 'spend' => (int) $g->sum('net_minor'),
            'share' => round(100 * $g->sum('net_minor') / $total, 1), 'bills' => $g->pluck('bill_id')->unique()->count()])->sortByDesc('spend')->take($top)->values()->all();
    }

    /** How much the biggest supplier, and the biggest five, take (a single source is a risk; many tiny ones waste effort). */
    public function concentration(): array
    {
        $total = max(1, $this->totals()['spend']);
        $sorted = $this->lines()->groupBy('supplier_id')->map(fn ($g) => (int) $g->sum('net_minor'))->sortDesc()->values();

        return ['top1' => round(100 * ($sorted[0] ?? 0) / $total, 1), 'top5' => round(100 * $sorted->take(5)->sum() / $total, 1)];
    }

    /** @return list<array{name: string, spend: int, share: float}> */
    public function byCategory(int $top = 15): array
    {
        $total = max(1, $this->totals()['spend']);

        return $this->lines()->groupBy('category_name')
            ->map(fn ($g, $name) => ['name' => $name, 'spend' => (int) $g->sum('net_minor'), 'share' => round(100 * $g->sum('net_minor') / $total, 1)])
            ->sortByDesc('spend')->take($top)->values()->all();
    }

    /** Services, non-stock items and charges by department (goods for resale have none). */
    public function byDepartment(): array
    {
        return $this->lines()->whereNotNull('department_name')->groupBy('department_name')
            ->map(fn ($g, $name) => ['name' => $name, 'spend' => (int) $g->sum('net_minor')])->sortByDesc('spend')->values()->all();
    }

    /** @return list<array{key: string, month: string, spend: int}> the twelve months up to the end of the period */
    public function byMonth(): array
    {
        $end = Carbon::parse($this->to)->startOfMonth();
        $start = $end->copy()->subMonths(11);
        $rows = $this->inBranch(DB::table('supplier_bills as b')->where('b.tenant_id', $this->tenantId)->where('b.status', 'posted')
            ->whereBetween('b.bill_date', [$start->toDateString(), $end->copy()->endOfMonth()->toDateString()]), 'b.branch_id')
            ->selectRaw("to_char(b.bill_date, 'YYYY-MM') AS m, SUM(b.net_minor) AS s")->groupBy('m')->pluck('s', 'm');
        $out = [];
        for ($d = $start->copy(); $d->lte($end); $d->addMonth()) {
            $out[] = ['key' => $d->format('Y-m'), 'month' => $d->format('M Y'), 'spend' => (int) ($rows[$d->format('Y-m')] ?? 0)];
        }

        return $out;
    }

    /**
     * How the spend was bought: on an approved order (and of that, under a contract), received without an order, or
     * billed with no order at all (rent, utilities… or buying that skipped approval).
     *
     * @return array{on_order: int, on_contract: int, received_no_order: int, no_order: int, on_order_pct: float, on_contract_pct: float}
     */
    public function compliance(): array
    {
        $l = $this->lines();
        $total = max(1, (int) $l->sum('net_minor'));
        $onOrder = (int) $l->whereNotNull('order_line_id')->sum('net_minor');
        $contract = (int) $l->whereNotNull('agreement_line_id')->sum('net_minor');

        return ['on_order' => $onOrder, 'on_contract' => $contract,
            'received_no_order' => (int) $l->whereNull('order_line_id')->whereNotNull('goods_receipt_line_id')->sum('net_minor'),
            'no_order' => (int) $l->whereNull('order_line_id')->whereNull('goods_receipt_line_id')->sum('net_minor'),
            'on_order_pct' => round(100 * $onOrder / $total, 1), 'on_contract_pct' => round(100 * $contract / $total, 1)];
    }

    /** Bills against order prices: paid above (+) or below (−) what was ordered, and bills that needed approval for it. */
    public function priceVariance(): array
    {
        $b = $this->bills();

        return ['variance' => (int) (clone $b)->sum('b.variance_minor'), 'above' => (int) (clone $b)->where('b.variance_minor', '>', 0)->sum('b.variance_minor'),
            'bills_above' => (clone $b)->where('b.variance_minor', '>', 0)->count(), 'held' => (clone $b)->whereNotNull('b.approved_by_name')->count()];
    }

    /** The requests for quotation awarded in the period, newest first. */
    public function awarded(): Collection
    {
        return $this->inBranch(DB::table('rfqs')->where('tenant_id', $this->tenantId)->where('status', 'awarded')->whereBetween('awarded_at', [$this->from.' 00:00:00', $this->to.' 23:59:59']), 'branch_id')
            ->orderByDesc('awarded_at')->get(['id', 'number', 'title', 'awarded_at', 'awarded_by_name']);
    }

    /** What requests for quotation awarded in the period saved: each awarded line against the average of the other prices quoted. */
    public function rfqSavings(?string $only = null): array
    {
        $rfqs = $this->awarded()->when($only !== null, fn ($c) => $c->where('id', $only))->pluck('id');
        $quotes = DB::table('rfq_quote_lines as q')->join('rfq_suppliers as s', 's.id', '=', 'q.rfq_supplier_id')->whereIn('s.rfq_id', $rfqs)
            ->get(['q.rfq_line_id', 'q.unit_cost_minor', 'q.qty', 'q.awarded'])->groupBy('rfq_line_id');
        $saved = 0;
        $awardedValue = 0;
        foreach ($quotes as $lineQuotes) {
            foreach ($lineQuotes->where('awarded', true) as $won) {
                $value = Qty::divRound(Qty::toMilli((string) $won->qty) * (int) $won->unit_cost_minor, 1000);
                $awardedValue += $value;
                $others = $lineQuotes->where('awarded', false)->pluck('unit_cost_minor');
                if ($others->isNotEmpty()) {
                    $saved += Qty::divRound(Qty::toMilli((string) $won->qty) * (int) round($others->avg() - $won->unit_cost_minor), 1000);
                }
            }
        }
        $invited = DB::table('rfq_suppliers')->whereIn('rfq_id', $rfqs)->count();
        $quoted = DB::table('rfq_suppliers')->whereIn('rfq_id', $rfqs)->where('status', 'quoted')->count();

        return ['rfqs' => $rfqs->count(), 'awarded' => $awardedValue, 'saved' => $saved, 'quotes_per_rfq' => $rfqs->isEmpty() ? null : round($quoted / $rfqs->count(), 1),
            'response_pct' => $invited ? round(100 * $quoted / $invited, 1) : null];
    }
}
