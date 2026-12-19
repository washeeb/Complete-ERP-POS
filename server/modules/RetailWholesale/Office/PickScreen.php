<?php

namespace Modules\RetailWholesale\Office;

use App\Domain\Modules\ModuleService;
use App\Domain\Office\CustomersScreen;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\CustomerOrderLine;
use App\Models\Delivery;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Erp;
use App\Support\Money;
use App\Support\Qty;
use App\Support\Ui\Fields;
use Illuminate\Database\Eloquent\Builder;
use Modules\RetailWholesale\Domain\PickService;
use Modules\RetailWholesale\Models\PickList;
use Modules\RetailWholesale\Models\PickListLine;

/** What Wholesale's picking and back-order pages show: only the stores where the person may deliver and wholesale is on. */
final class PickScreen
{
    public const PER_PAGE = [10, 25, 50, 100];

    public const TONE = ['picking' => 'warning', 'packing' => 'informative', 'done' => 'success', 'cancelled' => 'subtle'];

    public function __construct(private readonly User $user) {}

    public static function canView(): bool
    {
        return Erp::canAnywhere('sales.deliver') && ModuleService::enabledAnywhere('retail_wholesale');
    }

    /** @return array<string, string> warehouse id => "HQ · Main store" */
    public static function stores(): array
    {
        $modules = app(ModuleService::class);
        $branches = Warehouse::sellable()->whereIn('id', array_keys(Fields::warehouses('sales.deliver')))->pluck('branch_id', 'id'); // not vans or quarantine: nobody picks there

        return array_filter(Fields::warehouses('sales.deliver'), fn ($label, $id) => isset($branches[$id]) && $modules->isEnabled($branches[$id], 'retail_wholesale'), ARRAY_FILTER_USE_BOTH);
    }

    public static function lists(): Builder
    {
        return PickList::query()->whereIn('warehouse_id', array_keys(self::stores()));
    }

    /** The picking page: orders waiting in the chosen store, and its pick lists. */
    public function page(array $p): array
    {
        $stores = self::stores();
        $store = isset($stores[$p['store'] ?? '']) ? $p['store'] : $this->busiest(array_keys($stores));
        $show = in_array($p['show'] ?? '', ['open', 'done', 'cancelled', 'all'], true) ? $p['show'] : 'open';
        $per = in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));
        $q = self::lists()->when($store, fn ($q) => $q->where('warehouse_id', $store))
            ->when($show !== 'all', fn ($q) => $q->whereIn('status', $show === 'open' ? PickList::OPEN : [$show]));
        $total = (clone $q)->count();
        $lists = $q->withCount('lines')->orderByDesc('created_at')->orderByDesc('id')->forPage($page, $per)->get();

        return ['stores' => self::options($stores), 'store' => $store, 'show' => $show, 'total' => $total, 'page' => $page, 'per' => $per,
            'waiting' => $store ? $this->waiting(Warehouse::findOrFail($store)) : [],
            'lists' => $lists->map(fn (PickList $l) => ['id' => $l->id, 'number' => $l->number, 'status' => $l->status, 'status_label' => PickList::STATUSES[$l->status],
                'tone' => self::TONE[$l->status], 'orders' => $l->lines()->distinct()->count('customer_order_id'), 'lines' => (int) $l->lines_count,
                'packages' => count($l->packages ?? []), 'created_by' => $l->created_by_name, 'created_at' => $l->created_at?->toIso8601String(),
                'done_at' => $l->done_at?->toIso8601String()])->all()];
    }

    /** Where to begin when no store was chosen: the first with an open list or an order waiting, else the first. @param list<string> $ids */
    private function busiest(array $ids): ?string
    {
        $busy = PickList::whereIn('warehouse_id', $ids)->whereIn('status', PickList::OPEN)->distinct()->pluck('warehouse_id')
            ->merge(CustomerOrder::whereIn('warehouse_id', $ids)->whereIn('status', ['confirmed', 'partially_delivered'])->distinct()->pluck('warehouse_id'))->all();

        return collect($ids)->first(fn ($id) => in_array($id, $busy, true)) ?? ($ids[0] ?? null);
    }

    /** Orders that can be picked in this store, oldest first, with how much of each is in stock now. */
    private function waiting(Warehouse $store): array
    {
        $orders = CustomerOrder::where('warehouse_id', $store->id)->whereIn('status', ['confirmed', 'partially_delivered'])
            ->whereNotIn('id', PickListLine::whereIn('pick_list_id', PickList::whereIn('status', PickList::OPEN)->select('id'))->select('customer_order_id'))
            ->with(['lines', 'customer' => fn ($q) => $q->withoutGlobalScopes(['industry'])])->orderBy('confirmed_at')->orderBy('number')->limit(200)->get();
        $free = app(PickService::class)->free($store, $orders->flatMap->lines->pluck('product_id')->unique()->values()->all());
        $left = array_map(fn ($places) => array_sum(array_map(fn ($x) => max(0, $x['base']), $places)), $free); // base thousandths free per product

        return $orders->map(function (CustomerOrder $o) use (&$left) {
            $open = $o->lines->filter(fn (CustomerOrderLine $l) => $l->openMilli() > 0);
            $covered = 0;
            foreach ($open as $l) {
                $need = Qty::toBaseMilli($l->openMilli(), Qty::factorMicro((string) $l->factor));
                $have = $left[$l->product_id] ?? 0;
                $covered += $have >= $need ? 2 : ($have > 0 ? 1 : 0);
                $left[$l->product_id] = max(0, $have - $need); // earlier orders come first
            }

            return ['id' => $o->id, 'order' => $o->number, 'customer' => $o->customer?->name, 'since' => $o->confirmed_at?->toIso8601String(),
                'lines' => $open->count(), 'backorder' => $o->status === 'partially_delivered', 'value' => (int) round($open->sum(fn ($l) => $l->total_minor * $l->openMilli() / max(1, Qty::toMilli((string) $l->qty))), 0),
                'currency' => $o->currency_code, 'exponent' => Money::exponent($o->currency_code), 'stock' => $open->isEmpty() ? 'none' : ($covered === 2 * $open->count() ? 'all' : ($covered > 0 ? 'some' : 'none'))];
        })->filter(fn ($r) => $r['lines'] > 0)->values()->all();
    }

    /** One pick list: the walk, the orders it serves with their packages, and what may be done now. */
    public function show(PickList $list): array
    {
        $list->load(['lines.bin', 'warehouse']);
        $orders = CustomerOrder::whereIn('id', $list->lines->pluck('customer_order_id')->unique())->with(['customer' => fn ($q) => $q->withoutGlobalScopes(['industry'])])->get()->keyBy('id');
        $can = Erp::can('sales.deliver', $list->warehouse);
        $open = in_array($list->status, PickList::OPEN, true);

        return ['id' => $list->id, 'number' => $list->number, 'status' => $list->status, 'status_label' => PickList::STATUSES[$list->status], 'tone' => self::TONE[$list->status],
            'store' => "{$list->warehouse->code} · {$list->warehouse->name}", 'uses_bins' => (bool) $list->warehouse->use_bins, 'note' => $list->note,
            'created_by' => $list->created_by_name, 'created_at' => $list->created_at?->toIso8601String(), 'picked_by' => $list->picked_by_name,
            'picked_at' => $list->picked_at?->toIso8601String(), 'done_by' => $list->done_by_name, 'done_at' => $list->done_at?->toIso8601String(),
            'cancel_reason' => $list->cancel_reason, 'kinds' => self::options(PickList::KINDS),
            'deliveries' => collect($list->deliveries ?? [])->map(fn ($n) => ['number' => $n, 'open' => ($d = Delivery::where('number', $n)->first())
                ? "/office/customer-orders/{$d->customer_order_id}" : null])->all(),
            'lines' => $list->lines->map(fn ($l) => ['id' => $l->id, 'bin' => $l->bin?->code, 'sku' => $l->sku, 'name' => $l->name, 'unit' => $l->uom_code,
                'qty' => Fields::qty($l->qty), 'picked' => $l->picked_qty === null ? null : Fields::qty($l->picked_qty),
                'order' => $orders[$l->customer_order_id]?->number, 'customer' => $orders[$l->customer_order_id]?->customer?->name])->values()->all(),
            'orders' => $list->lines->groupBy('customer_order_id')->map(fn ($ls, $id) => ['id' => $id, 'order' => $orders[$id]?->number,
                'customer' => $orders[$id]?->customer?->name, 'open' => "/office/customer-orders/{$id}",
                'lines' => $ls->groupBy('customer_order_line_id')->map(fn ($g, $lineId) => ['id' => $lineId, 'item' => "{$g[0]->sku} · {$g[0]->name}", 'unit' => $g[0]->uom_code,
                    'picked' => Fields::qty(Qty::format($g->sum(fn ($l) => $l->pickedMilli())))])->values()->all()])->values()->all(),
            'packages' => array_map(fn ($p) => ['no' => $p['no'], 'kind' => $p['kind'], 'order_id' => $p['order_id'], 'weight' => $p['weight'] === null ? '' : Fields::qty($p['weight']),
                'lines' => array_map(fn ($q) => Fields::qty($q), $p['lines'])], $list->packages ?? []),
            'actions' => ['pick' => $can && $list->status === 'picking', 'pack' => $can && $list->status === 'packing', 'dispatch' => $can && $list->status === 'packing',
                'cancel' => $can && $open, 'print' => route('print.pick-list', $list->id, false),
                'labels' => $list->packages ? route('print.pick-labels', $list->id, false) : null]];
    }

    /** Back-orders: what partly delivered orders are still waiting for, and whether the store has it now. */
    public function backorders(array $p): array
    {
        $stores = self::stores();
        $store = isset($stores[$p['store'] ?? '']) ? $p['store'] : null;
        $per = in_array((int) ($p['per'] ?? 0), self::PER_PAGE, true) ? (int) $p['per'] : 25;
        $page = max(1, (int) ($p['page'] ?? 1));
        $lines = CustomerOrderLine::query()->join('customer_orders', 'customer_orders.id', '=', 'customer_order_lines.customer_order_id')
            ->where('customer_orders.status', 'partially_delivered')->whereIn('customer_orders.warehouse_id', $store ? [$store] : array_keys($stores))
            ->whereRaw('customer_order_lines.qty > customer_order_lines.delivered_qty + customer_order_lines.closed_qty')
            ->when(filled($p['q'] ?? null), function ($q) use ($p) {
                $like = '%'.addcslashes(mb_substr(trim((string) $p['q']), 0, 60), '%_\\').'%';
                $q->where(fn ($w) => $w->where('customer_order_lines.name', 'ilike', $like)->orWhere('customer_order_lines.sku', 'ilike', $like)
                    ->orWhere('customer_orders.number', 'ilike', $like)
                    ->orWhereIn('customer_orders.customer_id', Customer::withoutGlobalScopes(['industry'])->where('name', 'ilike', $like)->select('id')));
            });
        $total = (clone $lines)->count();
        $rows = $lines->orderBy('customer_orders.confirmed_at')->orderBy('customer_orders.number')->orderBy('customer_order_lines.line_no')
            ->forPage($page, $per)->get(['customer_order_lines.*', 'customer_orders.number as order_number', 'customer_orders.warehouse_id', 'customer_orders.customer_id', 'customer_orders.confirmed_at']);
        $free = [];
        foreach ($rows->groupBy('warehouse_id') as $wid => $g) {
            foreach (app(PickService::class)->free(Warehouse::findOrFail($wid), $g->pluck('product_id')->unique()->values()->all()) as $pid => $places) {
                $free["{$wid}|{$pid}"] = array_sum(array_map(fn ($x) => max(0, $x['base']), $places));
            }
        }
        $customers = Customer::withoutGlobalScopes(['industry'])->whereIn('id', $rows->pluck('customer_id')->unique())->pluck('name', 'id');
        $since = Delivery::whereIn('customer_order_id', $rows->pluck('customer_order_id')->unique())->groupBy('customer_order_id')
            ->selectRaw('customer_order_id, MAX(delivered_at) AS at')->pluck('at', 'customer_order_id');
        $customerLink = CustomersScreen::canView();

        return ['stores' => self::options($stores), 'store' => $store, 'total' => $total, 'page' => $page, 'per' => $per,
            'rows' => $rows->map(function (CustomerOrderLine $l) use ($free, $customers, $since, $customerLink) {
                $factor = Qty::factorMicro((string) $l->factor);
                $have = intdiv(($free["{$l->warehouse_id}|{$l->product_id}"] ?? 0) * 1_000_000, max(1, $factor)); // in thousandths of the line unit
                $have = intdiv($have, Qty::SCALE) * Qty::SCALE; // whole units

                return ['id' => $l->id, 'order_id' => $l->customer_order_id, 'order' => $l->order_number, 'customer' => $customers[$l->customer_id] ?? null,
                    'customer_open' => $customerLink ? "/office/customers/{$l->customer_id}" : null,
                    'item' => "{$l->sku} · {$l->name}", 'unit' => $l->uom_code, 'ordered' => Fields::qty($l->qty), 'delivered' => Fields::qty($l->delivered_qty),
                    'waiting' => Fields::qty(Qty::format($l->openMilli())), 'since' => ($since[$l->customer_order_id] ?? null) ? date(DATE_ATOM, strtotime($since[$l->customer_order_id])) : null,
                    'in_stock' => Fields::qty(Qty::format(min($have, 999_999_999))), 'can_go' => $have >= $l->openMilli() ? 'all' : ($have > 0 ? 'some' : 'none')];
            })->all()];
    }

    /** @return list<array{id: string, label: string}> */
    private static function options(array $map): array
    {
        return array_map(fn ($id, $label) => ['id' => (string) $id, 'label' => $label], array_keys($map), $map);
    }
}
