<?php

namespace App\Office\Rules;

use App\Models\StockCostRunLine;
use App\Support\Erp;
use App\Support\Words;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Who may open and use EstimatedCosts's screens, and which records they see (moved from the classic class, part 3). */
class EstimatedCostsRules
{
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('stock.cost.manage') || Erp::canAnywhere('stock.cost.approve');
    }

    public static function baseQuery(): Builder
    {
        return StockCostRunLine::query()->join('stock_cost_runs as r', 'r.id', '=', 'stock_cost_run_lines.stock_cost_run_id')
            ->where('r.status', 'posted')->whereNull('r.reverses_id')->where('stock_cost_run_lines.kind', 'estimate');
    }

    /** The first delivery after the run, per base unit. */
    public static function withRealCost(Builder $query): Builder
    {
        $real = DB::table('goods_receipt_lines as g')->join('goods_receipts as gr', 'gr.id', '=', 'g.goods_receipt_id')
            ->whereColumn('g.product_id', 'stock_cost_run_lines.product_id')->where('gr.status', 'posted')->whereColumn('gr.posted_at', '>', 'r.posted_at')
            ->where('g.qty', '>', 0)->orderBy('gr.posted_at')->limit(1)->selectRaw('g.net_minor / (g.qty * COALESCE(NULLIF(g.factor, 0), 1))');

        return $query->select('stock_cost_run_lines.*')->selectRaw('stock_cost_run_lines.price_minor AS price')->selectSub($real, 'real_cost');
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
    /** The line under the title: how many products still carry an estimate, and how far off the estimates were so far. */
    public static function summary(): string
    {
        $row = DB::query()->fromSub(self::withRealCost(self::baseQuery())->toBase(), 'x')
            ->selectRaw('COUNT(*) AS n, COUNT(real_cost) AS d, AVG(CASE WHEN real_cost > 0 THEN price / real_cost END) AS f')->first();
        $real = $row->d ? ' Real factor so far: '.number_format((float) $row->f, 2).' on '.Words::count($row->d, 'product').'.' : ' No deliveries yet to compare with.';

        return Words::count($row->n, 'product').' '.Words::verb($row->n, 'carries', 'carry').' an estimated cost until a delivery replaces it.'.$real;
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::$shouldRegisterNavigation;
    }

    /** The classic framework's default. */
    public static function getNavigationBadge(): ?string
    {
        return null;
    }
}
