<?php

namespace App\Office\Reports;

use App\Models\Warehouse;
use App\Support\Erp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The figures and filters of ShrinkReport (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's ShrinkReport both use this one copy.
 */
trait ShrinkReportData
{
    public string $from = '';

    public string $to = '';

    public string $warehouse = '';

    /** Only a store the person may see; empty = all of them. */
    public function updatedWarehouse(): void
    {
        if ($this->warehouse && ! array_key_exists($this->warehouse, $this->warehouses())) {
            $this->warehouse = '';
        }
    }

    public function warehouses(): array
    {
        $ids = Erp::branchIds('stock.view');

        return Warehouse::when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))->mainFirst()->get()->mapWithKeys(fn ($w) => [$w->id => "{$w->code} · {$w->name}"])->all();
    }

    /** @var array{0: string, 1: string}|null only one reason, product (id), category or person, for the details behind a figure */
    public ?array $only = null;

    private const REASON = "CASE WHEN m.type = 'count' THEN 'Stock count shortage' ELSE split_part(COALESCE(m.reason, 'Other'), ':', 1) END";

    private function base(?string $from = null)
    {
        [$by, $key] = $this->only ?? ['', ''];
        $mine = array_keys($this->warehouses());
        $ids = $this->warehouse && in_array($this->warehouse, $mine, true) ? [$this->warehouse] : $mine;

        return DB::table('stock_movements as m')->join('products as p', 'p.id', '=', 'm.product_id')
            ->whereIn('m.type', ['adjustment', 'count'])->where('m.qty_base', '<', 0)->whereIn('m.warehouse_id', $ids)
            ->whereBetween('m.occurred_at', [($from ?? $this->from).' 00:00:00', $this->to.' 23:59:59'])
            ->when($by === 'reason', fn ($q) => $q->whereRaw(self::REASON.' = ?', [$key]))
            ->when($by === 'product', fn ($q) => $q->where('m.product_id', $key))
            ->when($by === 'person', fn ($q) => $key === '' ? $q->whereNull('m.actor_name') : $q->where('m.actor_name', $key))
            ->when($by === 'category', fn ($q) => $key === 'No category' ? $q->whereNull('p.category_id')
                : $q->whereIn('p.category_id', DB::table('categories')->select('id')->where('name', $key)));
    }

    /** Every loss behind the figures, newest first. */
    public function entries()
    {
        return $this->base()->join('warehouses as w', 'w.id', '=', 'm.warehouse_id')->orderByDesc('m.occurred_at')->orderByDesc('m.id')
            ->selectRaw('m.occurred_at, p.id AS product_id, p.name, p.sku, w.code AS warehouse, m.type, m.reason, -m.qty_base AS qty,
                -ROUND(m.qty_entered * COALESCE(m.unit_cost_minor, 0))::bigint AS value, m.actor_name AS person, m.source_type, m.source_id')->get();
    }

    private const VALUE = '-SUM(ROUND(m.qty_entered * COALESCE(m.unit_cost_minor, 0)))::bigint';

    /** The last six months to the end date, month by month: is it getting better or worse? */
    public function byMonth()
    {
        $from = Carbon::parse($this->to)->startOfMonth()->subMonths(5)->toDateString();

        return $this->base($from)->selectRaw("to_char(date_trunc('month', m.occurred_at), 'Mon YYYY') AS month, to_char(date_trunc('month', m.occurred_at), 'YYYY-MM') AS key, date_trunc('month', m.occurred_at) AS m0, ".self::VALUE.' AS value')
            ->groupByRaw('1, 2, 3')->orderBy('m0')->get();
    }

    public function byCategory()
    {
        return $this->base()->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->selectRaw("COALESCE(c.name, 'No category') AS category, ".self::VALUE.' AS value')->groupByRaw('1')->orderByDesc('value')->limit(15)->get();
    }

    /** Who recorded the losses (adjustments and count shortages are posted by a person). */
    public function byPerson()
    {
        return $this->base()->selectRaw('m.actor_name AS person, COUNT(*) AS lines, '.self::VALUE.' AS value')->groupBy('m.actor_name')->orderByDesc('value')->limit(15)->get();
    }

    /** Products lost three times or more in the period: worth a closer look (where they are kept, who handles them). */
    public function repeated()
    {
        return $this->base()->selectRaw('p.id, p.sku, p.name, COUNT(*) AS times, '.self::VALUE.' AS value')->groupBy('p.id', 'p.sku', 'p.name')
            ->havingRaw('COUNT(*) >= 3')->orderByDesc('times')->limit(20)->get();
    }

    public function byReason()
    {
        return $this->base()->selectRaw(self::REASON.' AS reason, COUNT(*) AS lines, '.self::VALUE.' AS value')->groupByRaw('1')->orderByDesc('value')->get();
    }

    public function byProduct()
    {
        return $this->base()->selectRaw('p.id, p.sku, p.name, -SUM(m.qty_base) AS qty, '.self::VALUE.' AS value')
            ->groupBy('p.id', 'p.sku', 'p.name')->orderByDesc('value')->limit(25)->get();
    }
}
