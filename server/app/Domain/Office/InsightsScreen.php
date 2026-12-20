<?php

namespace App\Domain\Office;

use App\Domain\Analytics\CashFlowForecaster;
use App\Domain\Analytics\CustomerInsights;
use App\Domain\Analytics\DemandForecaster;
use App\Domain\Analytics\LossPrevention;
use App\Domain\Analytics\PricingAdvisor;
use App\Domain\Analytics\StockHealth;
use App\Models\Sale;
use App\Models\Tenant;
use App\Models\User;
use App\Office\Rules\InsightsRules;
use App\Support\Erp;
use App\Support\Ui\Fields;
use App\Support\Ui\FinanceUi;
use App\Support\Words;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Insights in the new back office (release 7 of the rewrite): the built-in analytics of the current page — demand
 * forecast and reorder, stock health, customers, pricing, cash flow and loss prevention — with the same tabs (cash,
 * customers and pricing need company-wide access; loss prevention its own permission) and the same warehouse choice.
 * Each tab comes back as report tables (ReportTables), so the export matches the screen.
 */
final class InsightsScreen
{
    public function __construct(private readonly User $user) {}

    public static function canView(): bool
    {
        return InsightsRules::canAccess();
    }

    /** @return array<string, string> the tabs this person may open */
    public static function tabs(): array
    {
        $tabs = InsightsRules::TABS;
        if (! Erp::canAnywhere('insights.loss_prevention')) {
            unset($tabs['loss']);
        }
        if (Erp::branchIds('insights.view') !== null) { // company-wide money and customer figures need a company-wide grant
            unset($tabs['cash'], $tabs['customers'], $tabs['pricing']);
        }

        return $tabs;
    }

    private function m(int|float|null $minor): string
    {
        return FinanceUi::money((int) round((float) $minor));
    }

    private function q(float|int|string|null $v): string
    {
        return Fields::qty((string) $v);
    }

    private static function bad(string $text, bool $bad, bool $strong = false): array
    {
        return ['t' => $text, 'tone' => $bad ? 'bad' : null, 'strong' => $strong];
    }

    private static function product(?string $id, string $name, bool $bad = false): array|string
    {
        $to = $id !== null && ProductsScreen::canView() ? "/office/products/{$id}" : null;

        return $bad ? ['t' => $name, 'tone' => 'bad', 'to' => $to] : ReportDetail::link($name, $to);
    }

    private static function customer(string $id, string $name): array|string
    {
        return ReportDetail::link($name, CustomersScreen::canView() ? "/office/customers/{$id}" : null);
    }

    /** What is behind one line: a customer segment, a week of the cash forecast or a cashier. Only on the tabs this person has. */
    public function detail(mixed $detail): ?array
    {
        $what = ReportDetail::parse($detail, ['segment', 'week', 'cashier']);
        if ($what === null) {
            return null;
        }
        $tab = ['segment' => 'customers', 'week' => 'cash', 'cashier' => 'loss'][$what[0]];
        abort_unless(isset(self::tabs()[$tab]), 403, 'You cannot see this part of Insights.');

        return match ($what[0]) {
            'segment' => $this->segmentDetail($what[1]),
            'week' => $this->weekDetail($what[1]),
            default => $this->cashierDetail($what[1]),
        };
    }

    private function segmentDetail(string $segment): ?array
    {
        if (! isset(CustomerInsights::SEGMENTS[$segment])) {
            return null;
        }
        $all = app(CustomerInsights::class)->rfm($this->user->tenant_id);
        $in = array_values(array_filter($all, fn ($c) => $c['segment'] === $segment));
        $spent = array_sum(array_column($in, 'spend_minor'));
        $n = count($in);

        return ReportDetail::make(CustomerInsights::SEGMENTS[$segment], 'Last 12 months', [
            ['label' => 'Customers', 'value' => number_format($n), 'hint' => 'of '.number_format(count($all)).' who bought'],
            ['label' => 'Spent', 'value' => $this->m($spent), 'hint' => round(100 * $spent / max(1, array_sum(array_column($all, 'spend_minor'))), 1).' % of all customer sales'],
            ['label' => 'Average each', 'value' => $this->m($n ? $spent / $n : 0)],
        ], [ReportTables::table('Customers', ['Customer', 'Code', 'Last bought', '#Days since', '#Purchases', '#Spent'], ReportTables::rows($in, fn ($c) => [
            self::customer($c['customer_id'], $c['name']), $c['code'], CarbonImmutable::parse($c['last'])->format('j M Y'), (string) $c['days'], (string) $c['orders'], $this->m($c['spend_minor'])]),
            $n ? ['Total', '', '', '', (string) array_sum(array_column($in, 'orders')), $this->m($spent)] : [], empty: 'No customer is in this group now.')]);
    }

    private function weekDetail(string $week): ?array
    {
        $cash = app(CashFlowForecaster::class);
        $weeks = $cash->forecast($this->user->tenant_id)['weeks'];
        $at = array_search($week, array_column($weeks, 'week'), true);
        if ($at === false) {
            return null;
        }
        $w = $weeks[$at];
        $due = $cash->due($this->user->tenant_id, $week);
        $to = fn (int $i) => isset($weeks[$i]) ? ['detail' => "week:{$weeks[$i]['week']}", 'label' => 'Week of '.CarbonImmutable::parse($weeks[$i]['week'])->format('j M')] : null;
        $seeCustomers = CustomersScreen::canView();
        $seeSuppliers = SuppliersScreen::canView();
        $list = fn (string $title, string $head, array $items, callable $link, string $empty) => ReportTables::table($title, [$head, 'Due', '#Amount'], ReportTables::rows($items, fn ($i) => [
            $link($i), $i['late'] ? ['t' => CarbonImmutable::parse($i['due'])->format('j M Y').' — overdue', 'tone' => 'bad'] : CarbonImmutable::parse($i['due'])->format('j M Y'), $this->m($i['amount'])]),
            $items ? ['Total', '', $this->m(array_sum(array_column($items, 'amount')))] : [], empty: $empty);
        $start = CarbonImmutable::parse($week);

        return ReportDetail::make('Week of '.$start->format('j F Y'), $start->format('j M').' to '.$start->addDays(6)->format('j M Y'), [
            ['label' => 'Start', 'value' => $this->m($w['opening_minor'])],
            ['label' => 'Money in', 'value' => $this->m($w['till_minor'] + $w['customers_minor']), 'hint' => $this->m($w['till_minor']).' at the tills, '.$this->m($w['customers_minor']).' from customers'],
            ['label' => 'Money out', 'value' => $this->m($w['suppliers_minor'] + $w['payroll_minor'] + $w['expenses_minor']),
                'hint' => $this->m($w['suppliers_minor']).' to suppliers, '.$this->m($w['payroll_minor']).' payroll, '.$this->m($w['expenses_minor']).' expenses'],
            ['label' => 'End', 'value' => $this->m($w['closing_minor']), 'tone' => $w['closing_minor'] < 0 ? 'bad' : null],
        ], [
            $seeCustomers ? $list('From customers', 'Customer', $due['customers'], fn ($i) => self::customer($i['id'], $i['name']), 'No customer is due to pay this week.') : null,
            $seeSuppliers ? $list('To suppliers', 'Supplier', $due['suppliers'], fn ($i) => ReportDetail::link($i['name'], "/office/suppliers/{$i['id']}"), 'No supplier is due to be paid this week.') : null,
        ], $to($at - 1), $to($at + 1), [], $seeCustomers && $seeSuppliers ? null : 'The names show to people who may see customers and suppliers.');
    }

    /** One cashier, over the same 30 days and branches as the table: the refunds, discounts, drawers and voids behind the score. */
    private function cashierDetail(string $id): ?array
    {
        $tz = Tenant::find($this->user->tenant_id)?->timezone ?: 'UTC';
        [$from, $to] = self::lossDays();
        $branches = Erp::branchIds('insights.loss_prevention');
        $row = Str::isUuid($id) ? collect(app(LossPrevention::class)->cashiers($this->user->tenant_id, $from, $to, $branches))->firstWhere('user_id', $id) : null;
        if ($row === null) {
            return null;
        }
        $in = fn ($q, string $col, string $branch = 'branch_id') => $q->where($col, '>=', $from->utc())->where($col, '<', $to->utc())->when($branches !== null, fn ($w) => $w->whereIn($branch, $branches));
        $at = fn ($t) => CarbonImmutable::parse($t, 'UTC')->setTimezone($tz)->format('j M Y, H:i');
        $see = SalesScreen::canView();
        $sale = fn ($s) => ReportDetail::link($s->receipt_no, $see ? "/office/sales/{$s->id}" : null);
        $sales = fn () => $in(Sale::query()->where('status', 'posted')->where('cashier_id', $id), 'occurred_at');
        $refunds = $sales()->where('kind', 'return')->orderByDesc('occurred_at')->get();
        $discounts = $sales()->whereRaw("kind IS DISTINCT FROM 'return'")->where('discount_minor', '>', 0)->orderByDesc('discount_minor')->limit(50)->get();
        $shifts = $in(DB::table('shifts')->where('tenant_id', $this->user->tenant_id)->where('status', 'closed')->where('closed_by', $id)->where('over_short_minor', '<>', 0), 'closed_at')
            ->orderByDesc('closed_at')->get(['id', 'closed_at', 'expected_cash_minor', 'counted_cash_minor', 'over_short_minor', 'close_note']);
        $opens = $in(DB::table('till_drawer_events')->where('tenant_id', $this->user->tenant_id)->where('kind', 'no_sale')->where('user_id', $id), 'occurred_at')
            ->orderByDesc('occurred_at')->get(['occurred_at', 'reason', 'approved_by_name']);
        $voids = $in(DB::table('dining_order_items as i')->join('dining_orders as o', 'o.id', '=', 'i.dining_order_id')->where('o.tenant_id', $this->user->tenant_id)->where('i.status', 'void')
            ->where('i.voided_by_name', $row['name']), 'i.added_at', 'o.branch_id')->orderByDesc('i.added_at')->get(['o.number', 'i.added_at', 'i.name', 'i.void_reason']);
        $days = http_build_query(['teller' => $id, 'from' => $from->toDateString(), 'to' => $to->subDay()->toDateString()]);

        return ReportDetail::make($row['name'], 'Last 30 days', [
            ['label' => 'Risk', 'value' => (string) ($row['risk'] ?? '—'), 'hint' => $row['risk'] === null ? 'Too few receipts to compare' : ($row['flags'] ? implode(', ', $row['flags']) : 'Nothing unusual'),
                'tone' => ($row['risk'] ?? 0) >= 50 ? 'bad' : null],
            ['label' => 'Takings', 'value' => $this->m($row['takings_minor']), 'hint' => Words::count($row['receipts'], 'receipt')],
            ['label' => 'Refunds', 'value' => $this->m($row['refund_value_minor']), 'hint' => Words::count($row['refunds'], 'refund').", {$row['no_receipt_refunds']} without a receipt"],
            ['label' => 'Discounts', 'value' => $this->m($row['discount_minor'])],
        ], [
            ReportTables::table('Refunds', ['When', 'Receipt', 'Original sale', '#Amount'], ReportTables::rows($refunds, fn ($s) => [$at($s->getRawOriginal('occurred_at')), $sale($s),
                $s->original_sale_id ? 'Given' : ['t' => 'No receipt', 'tone' => 'bad'], $this->m(-$s->total_minor)]), empty: 'No refunds.'),
            ReportTables::table('Biggest discounts', ['When', 'Receipt', '#Sale', '#Discount'], ReportTables::rows($discounts, fn ($s) => [$at($s->getRawOriginal('occurred_at')), $sale($s), $this->m($s->total_minor),
                $this->m($s->discount_minor)]), hint: 'The 50 biggest.', empty: 'No discounts.'),
            ReportTables::table('Drawers that did not balance at close', ['Closed', '#Expected', '#Counted', '#Over / short', 'Note'], ReportTables::rows($shifts, fn ($s) => [
                ReportDetail::link($at($s->closed_at), ShiftsScreen::canView() ? "/office/shifts/{$s->id}" : null), $this->m($s->expected_cash_minor), $this->m($s->counted_cash_minor),
                self::bad($this->m($s->over_short_minor), $s->over_short_minor < 0), $s->close_note ?? '']), empty: 'Every drawer balanced.'),
            ReportTables::table('Drawer opened without a sale', ['When', 'Why', 'Approved by'], ReportTables::rows($opens, fn ($e) => [$at($e->occurred_at), $e->reason ?? '—', $e->approved_by_name ?? '—']), empty: 'Never.'),
            $voids->isEmpty() ? null : ReportTables::table('Kitchen voids', ['When', 'Bill', 'Item', 'Why'], ReportTables::rows($voids, fn ($v) => [$at($v->added_at), $v->number, $v->name, $v->void_reason ?? '—'])),
        ], null, null, [$see ? ['label' => 'All sales by this cashier', 'to' => "/office/sales?{$days}"] : null], 'A reason to look at the receipts and CCTV, not proof.');
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} the 30 days loss prevention looks at */
    private static function lossDays(): array
    {
        $today = CarbonImmutable::now()->startOfDay();

        return [$today->subDays(30), $today->addDay()];
    }

    /** @param  array<string, mixed>  $p  tab, warehouse */
    public function show(array $p): array
    {
        $tabs = self::tabs();
        $tab = isset($tabs[$p['tab'] ?? '']) ? $p['tab'] : (string) array_key_first($tabs);
        $warehouses = Fields::warehouses('insights.view');
        $warehouse = isset($warehouses[$p['warehouse'] ?? '']) ? (string) $p['warehouse'] : (string) array_key_first($warehouses);
        $tenant = $this->user->tenant_id;
        $scope = $warehouse !== '' ? [$warehouse] : [];

        $tables = match ($tab) {
            'stock' => $this->stock($tenant, $scope, array_keys($warehouses)),
            'customers' => $this->customers($tenant),
            'pricing' => $this->pricing($tenant, $scope),
            'cash' => $this->cash($tenant),
            'loss' => $this->loss($tenant),
            default => $this->forecast($warehouse),
        };

        return ['tab' => $tab, 'tabs' => PurchaseOrdersScreen::choices($tabs), 'title' => InsightsRules::TABS[$tab] ?? '', 'warehouse' => $warehouse,
            'warehouses' => PurchaseOrdersScreen::choices($warehouses), 'by_warehouse' => in_array($tab, ['forecast', 'stock', 'pricing'], true), 'tables' => $tables];
    }

    private function forecast(string $warehouse): array
    {
        $rows = $warehouse !== '' ? app(DemandForecaster::class)->forWarehouse($warehouse) : [];

        return [ReportTables::table('Demand forecast and reorder', ['SKU', 'Product', '#Sold a day', '#Next 7 days', '#Next 28 days', '#Trend', '#On hand', '#On order', '#Days of cover', 'Runs out about', '#Suggested order', '#Suggested min / max'],
            ReportTables::rows($rows, fn ($f) => [$f['sku'], self::product($f['product_id'], $f['name']), (string) $f['avg_daily'], (string) $f['forecast_7'], (string) $f['forecast_28'],
                $f['trend_pct'] === null ? '—' : sprintf('%+d %%', $f['trend_pct']), $this->q($f['on_hand']), $this->q($f['on_order']), (string) ($f['days_cover'] ?? '—'),
                $f['stockout_on'] ?? '—', ['t' => $f['suggested_order'] ? (string) $f['suggested_order'] : '', 'strong' => true], "{$f['suggested_min']} / {$f['suggested_max']}"]),
            hint: 'From the last 12 weeks of till sales: recent level, weekday pattern, paydays (25th–3rd) and public holidays. Suggested order covers the supplier\'s lead time plus a week, with safety stock. Shortest cover first.',
            empty: 'No sales in the last 12 weeks at this warehouse.')];
    }

    private function stock(string $tenant, array $scope, array $all): array
    {
        $health = app(StockHealth::class);
        $h = $scope ? $health->report($tenant, $scope) : ['dead' => [], 'overstock' => [], 'expiry' => []];

        return [
            ReportTables::table('May expire unsold', ['Product', 'Batch', 'Expires', '#Days left', '#On hand', '#At risk', '#Value at cost', '#Suggested markdown'],
                ReportTables::rows($h['expiry'], fn ($e) => [self::product($e['product_id'], $e['name']), $e['batch_no'], $e['expires_on'], (string) $e['days_left'], $this->q($e['on_hand']), (string) $e['at_risk'],
                    $this->m($e['value_minor']), "{$e['markdown_pct']} %"]),
                hint: 'Batches that will not sell before their expiry at the current rate (earliest expiry sold first). Mark down, or move to a branch that sells faster.',
                empty: 'Nothing at risk in the next 90 days.'),
            ReportTables::table('Dead stock', ['SKU', 'Product', '#On hand', '#Value at cost', 'Last sold'],
                ReportTables::rows($h['dead'], fn ($d) => [$d['sku'], self::product($d['product_id'], $d['name']), $this->q($d['on_hand']), $this->m($d['value_minor']), $d['last_sold'] ?? 'Never here']),
                hint: 'In stock but not sold for 90 days or more.', empty: 'No dead stock.'),
            ReportTables::table('Overstock', ['SKU', 'Product', '#On hand', '#Days of stock', '#Excess', '#Excess value'],
                ReportTables::rows($h['overstock'], fn ($o) => [$o['sku'], self::product($o['product_id'], $o['name']), $this->q($o['on_hand']), (string) $o['days_cover'], (string) $o['excess'], $this->m($o['excess_value_minor'])]),
                hint: 'More than 120 days of stock at the current rate; the excess is what is above two months.', empty: 'No overstock.'),
            ReportTables::table('Transfers between branches', ['Product', 'From', 'To', '#Quantity', '#Days of cover where needed'],
                ReportTables::rows($all ? $health->report($tenant, $all)['transfers'] : [], fn ($t) => [self::product($t['product_id'], $t['name']), $t['from'], $t['to'], (string) $t['qty'], (string) $t['to_days_cover']]),
                hint: 'Stock sitting at one warehouse (over 60 days of cover) that another is about to run out of (under a week). Create the transfer under Stock → Transfers.',
                empty: 'No transfers suggested.'),
        ];
    }

    private function customers(string $tenant): array
    {
        $c = app(CustomerInsights::class);

        return [
            ReportTables::table('Segments (last 12 months)', ['Segment', '#Customers', '#Spent'],
                ReportTables::rows($c->segments($tenant), fn ($s) => [$s['segment'], (string) $s['customers'], $this->m($s['spend_minor'])],
                    fn ($s, $key) => $s['customers'] ? "segment:{$key}" : null),
                hint: 'By how recently, how often and how much each customer bought (till sales with a customer, and invoices).', empty: 'No customer sales yet.'),
            ReportTables::table('Regulars who have not been back', ['Customer', 'Code', 'Last visit', '#Usual gap (days)', '#Days since', '#Visits', '#Spent'],
                ReportTables::rows(array_slice($c->churnRisk($tenant), 0, 50), fn ($r) => [self::customer($r['customer_id'], $r['name']), $r['code'], $r['last'], (string) $r['usual_gap_days'], (string) $r['days_since'],
                    (string) $r['visits'], $this->m($r['spend_minor'])]),
                hint: 'Customers with 3 or more visits whose time since the last is more than twice their usual gap (and over 30 days). A call or SMS offer may bring them back.',
                empty: 'No regular customer is overdue.'),
            ReportTables::table('Bought together (last 90 days)', ['Product', 'With', '#Receipts with both', '#Confidence', '#Lift'],
                ReportTables::rows($c->baskets($tenant), fn ($b) => [self::product($b['a_id'], $b['a']), self::product($b['b_id'], $b['b']), (string) $b['together'], "{$b['confidence_pct']} %", (string) $b['lift']]),
                hint: 'Pairs on the same receipt. Lift above 1 means they go together more than chance: place them side by side or bundle them.', empty: 'Not enough receipts yet.'),
        ];
    }

    private function pricing(string $tenant, array $scope): array
    {
        $p = app(PricingAdvisor::class);

        return [
            ReportTables::table('Low margins', ['SKU', 'Product', '#Price', '#Average cost', '#Margin', '#Price for target margin'],
                ReportTables::rows($p->margins($tenant), fn ($m) => [$m['sku'], self::product($m['product_id'], $m['name'].($m['below_cost'] ? ' — below cost' : ''), $m['below_cost']), $this->m($m['price_minor']),
                    $this->m($m['cost_minor']), "{$m['margin_pct']} %", $this->m($m['price_for_target_minor'])]),
                hint: 'Default price list, price before tax against average cost. Change prices under Stock → Price lists.', empty: 'Every priced product meets the margin target.'),
            ReportTables::table('Markdown suggestions', ['SKU', 'Product', '#On hand', 'Why', '#Suggested markdown'],
                ReportTables::rows($scope ? $p->markdowns($tenant, $scope) : [], fn ($m) => [$m['sku'], self::product($m['product_id'], $m['name']), $this->q($m['on_hand']), $m['reason'], "{$m['markdown_pct']} %"]),
                hint: 'Slow movers and dead stock at this warehouse. Near-expiry stock is under Stock health.', empty: 'No slow movers.'),
            ReportTables::table('Promotion results (last 180 days)', ['Promotion', 'From', 'To', '#Before (a day)', '#During (a day)', '#Uplift', '#Extra units', '#Discount given'],
                ReportTables::rows($p->promotionUplift($tenant), fn ($r) => [$r['promotion'], $r['from'], $r['to'], (string) $r['before_daily'], (string) $r['during_daily'],
                    $r['uplift_pct'] === null ? '—' : "{$r['uplift_pct']} %", (string) $r['extra_units'], $this->m($r['discount_minor'])]),
                hint: 'Units sold a day during each promotion against the 28 days before, and the discount given.', empty: 'No product promotions in the last 180 days.'),
        ];
    }

    private function cash(string $tenant): array
    {
        $f = app(CashFlowForecaster::class)->forecast($tenant);

        return [ReportTables::table('Cash-flow forecast (8 weeks)', ['Week of', '#Start', '#Till takings', '#From customers', '#To suppliers', '#Payroll', '#Expenses', '#End'],
            ReportTables::rows($f['weeks'], fn ($w) => [$w['week'], $this->m($w['opening_minor']), $this->m($w['till_minor']), $this->m($w['customers_minor']), $this->m($w['suppliers_minor']),
                $this->m($w['payroll_minor']), $this->m($w['expenses_minor']), self::bad($this->m($w['closing_minor']), $w['closing_minor'] < 0, true)],
                fn ($w) => "week:{$w['week']}"),
            hint: 'Money now, plus till takings at the recent weekly average and customer invoices by due date, less supplier bills by due date, payroll at month end (last run) and expense claims at their recent average. Overdue items fall in the first week. A planning guide, not a promise.')];
    }

    private function loss(string $tenant): array
    {
        [$from, $to] = self::lossDays();
        $rows = app(LossPrevention::class)->cashiers($tenant, $from, $to, Erp::branchIds('insights.loss_prevention'));

        return [ReportTables::table('Loss prevention (last 30 days)', ['Cashier', '#Receipts', '#Takings', '#Refunds', '#Refund value', '#No-receipt refunds', '#Discounts', '#Shifts (short)',
            '#Over / short total', '#Voids', '#No-sale opens', '#Risk', 'Why'],
            ReportTables::rows($rows, fn ($r) => [$r['name'], (string) $r['receipts'], $this->m($r['takings_minor']), (string) $r['refunds'], $this->m($r['refund_value_minor']),
                (string) $r['no_receipt_refunds'], $this->m($r['discount_minor']), "{$r['shifts']} ({$r['short_shifts']})", $this->m($r['over_short_minor']), (string) $r['voids'],
                (string) $r['no_sales'], self::bad((string) ($r['risk'] ?? '—'), ($r['risk'] ?? 0) >= 50, true), implode(', ', $r['flags'])], fn ($r) => "cashier:{$r['user_id']}"),
            hint: 'Each cashier compared with the others: refunds, refunds without a receipt, discounts, drawer over / short at close, kitchen voids, drawer opened without a sale. The risk score (0–100) says how unusual the pattern is — a reason to look at receipts and CCTV, not proof. Cashiers with fewer than 20 receipts are not scored.',
            empty: 'No till sales in the last 30 days.')];
    }

    /** The tab as Exporter sheets, and the filters for the PDF header and the audit log. */
    public function sheets(array $p): array
    {
        $d = $this->show($p);
        $filters = ["View: {$d['title']}"];
        if ($d['by_warehouse']) {
            $filters[] = 'Warehouse: '.(collect($d['warehouses'])->firstWhere('id', $d['warehouse'])['label'] ?? '—');
        }

        return ['title' => "Insights — {$d['title']}", 'sheets' => ReportTables::sheets($d['tables'], $d['title']), 'filters' => $filters];
    }
}
