<?php

namespace Modules\RetailWholesale\Domain;

use App\Domain\Modules\ModuleService;
use App\Domain\Sales\DeliveryService;
use App\Domain\Support\AccessDenied;
use App\Domain\Support\Actor;
use App\Domain\Support\DocumentNumbers;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\CustomerOrder;
use App\Models\Warehouse;
use App\Security\Authorizer;
use App\Support\Qty;
use Illuminate\Support\Facades\DB;
use Modules\RetailWholesale\Models\PickList;
use Modules\RetailWholesale\Models\PickListLine;

/**
 * Pick lists (Retail & Wholesale part 2, 2026-12-18). Several confirmed orders are gathered in one walk through the store,
 * bin by bin in pick order (storage before receiving, as deliveries take stock); what cannot be found now stays on the order
 * as a back-order. Stock on an open pick list is held for it, so two lists never promise the same cartons. Each order is
 * then delivered the usual way (core DeliveryService: stock out of the bins picked from, invoice raised).
 */
final class PickService
{
    public function __construct(
        private readonly Recorder $recorder,
        private readonly Authorizer $authz,
        private readonly DocumentNumbers $numbers,
        private readonly ModuleService $modules,
        private readonly DeliveryService $deliveries,
    ) {}

    /** @param  list<string>  $orderIds */
    public function create(Actor $actor, Warehouse $warehouse, array $orderIds, ?string $note = null): PickList
    {
        $this->require($actor, $warehouse);
        $orderIds = array_values(array_unique(array_filter($orderIds)));
        if ($orderIds === []) {
            throw new DomainException('Choose the orders to pick.');
        }
        if (count($orderIds) > 50) {
            throw new DomainException('Pick at most 50 orders at a time.');
        }

        return $this->recorder->transaction(function () use ($actor, $warehouse, $orderIds, $note) {
            $orders = CustomerOrder::whereIn('id', $orderIds)->orderBy('id')->lockForUpdate()->get()
                ->sortBy(fn (CustomerOrder $o) => [$o->confirmed_at?->getTimestamp() ?? PHP_INT_MAX, $o->number])->values(); // first come, first served
            if ($orders->count() !== count($orderIds)) {
                throw new DomainException('One of those orders is no longer there. Refresh the page.');
            }
            foreach ($orders as $o) {
                if ($o->warehouse_id !== $warehouse->id) {
                    throw new DomainException("{$o->number} is sent from another store.");
                }
                if (! $o->isDeliverable()) {
                    throw new DomainException("{$o->number} cannot be picked (".(CustomerOrder::STATUSES[$o->status] ?? $o->status).').');
                }
            }
            if ($busy = self::onOpenList($orders->pluck('id')->all())) {
                throw new DomainException("{$busy} is already on an open pick list.");
            }

            $lines = $orders->flatMap(fn (CustomerOrder $o) => $o->lines()->get()->filter(fn ($l) => $l->openMilli() > 0));
            $productIds = $lines->pluck('product_id')->unique()->sort()->values()->all();
            // One pick list at a time per product in this store, in product order (as the stock ledger locks).
            DB::table('stock_levels')->where('warehouse_id', $warehouse->id)->whereIn('product_id', $productIds)->orderBy('product_id')->lockForUpdate()->get();
            $free = $this->free($warehouse, $productIds);

            $rows = [];
            foreach ($lines as $l) {
                $need = $l->openMilli();
                $step = $need % Qty::SCALE === 0 ? Qty::SCALE : 1; // whole cartons for a whole-carton line
                $factor = Qty::factorMicro((string) $l->factor);
                foreach ($free[$l->product_id] ?? [] as $i => $place) {
                    if ($need <= 0) {
                        break;
                    }
                    $fits = intdiv(intdiv(max(0, $place['base']) * 1_000_000, $factor), $step) * $step; // in thousandths of the line unit
                    if (($take = min($need, $fits)) <= 0) {
                        continue;
                    }
                    $free[$l->product_id][$i]['base'] -= Qty::toBaseMilli($take, $factor);
                    $need -= $take;
                    $rows[] = ['line' => $l, 'bin' => $place['bin'], 'qty' => $take, 'walk' => $place['walk']];
                }
            }
            if ($rows === []) {
                throw new DomainException('Nothing on these orders is in stock to pick now. They stay as back-orders.');
            }
            usort($rows, fn ($a, $b) => [$a['walk'], $a['line']->name] <=> [$b['walk'], $b['line']->name]);

            $list = new PickList;
            $list->forceFill(['tenant_id' => $warehouse->tenant_id, 'number' => $this->numbers->next($warehouse->tenant_id, 'pick_list'), 'branch_id' => $warehouse->branch_id,
                'warehouse_id' => $warehouse->id, 'status' => 'picking', 'created_by' => $actor->id, 'created_by_name' => $actor->name, 'packages' => [], 'deliveries' => [],
                'note' => filled($note) ? mb_substr(trim($note), 0, 255) : null])->save();
            foreach ($rows as $i => $r) {
                $l = $r['line'];
                PickListLine::create(['pick_list_id' => $list->id, 'line_no' => $i + 1, 'customer_order_id' => $l->customer_order_id, 'customer_order_line_id' => $l->id,
                    'product_id' => $l->product_id, 'product_uom_id' => $l->product_uom_id, 'bin_id' => $r['bin'], 'sku' => $l->sku, 'name' => $l->name,
                    'uom_code' => $l->uom_code, 'factor' => $l->factor, 'qty' => Qty::format($r['qty'])]);
            }

            return $this->recorder->save($actor, $list->load('lines'), 'pick_list.created', $orders->pluck('number')->implode(', '), $warehouse->branch_id);
        });
    }

    /** Picking done: what was found on each line (0 when nothing). What was not found stays on its order. */
    public function picked(Actor $actor, PickList $list, array $found): PickList
    {
        $this->require($actor, $list->warehouse);

        return $this->recorder->transaction(function () use ($actor, $list, $found) {
            $list = $this->locked($list, ['picking']);
            $any = false;
            foreach ($list->lines as $l) {
                $q = Qty::toMilli((string) ($found[$l->id] ?? $l->qty));
                if ($q < 0 || $q > Qty::toMilli((string) $l->qty)) {
                    throw new DomainException("{$l->name}: enter between 0 and ".Qty::format(Qty::toMilli((string) $l->qty))." {$l->uom_code}.");
                }
                $l->picked_qty = Qty::format($q);
                $l->save();
                $any = $any || $q > 0;
            }
            if (! $any) {
                throw new DomainException('Nothing was found. Cancel the pick list instead.');
            }
            $list->forceFill(['status' => 'packing', 'picked_by_name' => $actor->name, 'picked_at' => now()]);

            return $this->recorder->save($actor, $list->load('lines'), 'pick_list.picked', branchId: $list->branch_id);
        });
    }

    /**
     * The cartons, pallets, bags and crates, each for one order, with what is in it.
     *
     * @param  list<array{kind: string, order_id: string, weight?: ?string, lines: array<string, string>}>  $packages  lines: order line id => qty
     */
    public function pack(Actor $actor, PickList $list, array $packages): PickList
    {
        $this->require($actor, $list->warehouse);

        return $this->recorder->transaction(function () use ($actor, $list, $packages) {
            $list = $this->locked($list, ['packing']);
            $picked = $this->pickedByOrderLine($list);
            $orderOf = $list->lines->pluck('customer_order_id', 'customer_order_line_id')->all();
            $packed = [];
            $out = [];
            $count = [];
            foreach (array_values($packages) as $p) {
                $kind = (string) ($p['kind'] ?? '');
                $order = (string) ($p['order_id'] ?? '');
                if (! isset(PickList::KINDS[$kind])) {
                    throw new DomainException('Choose carton, pallet, bag or crate.');
                }
                if (! in_array($order, $orderOf, true)) {
                    throw new DomainException('A package is for an order that is not on this pick list.');
                }
                $weight = filled($p['weight'] ?? null) ? Qty::format(Qty::toMilli((string) $p['weight'])) : null;
                $contents = [];
                foreach ((array) ($p['lines'] ?? []) as $lineId => $qty) {
                    $q = filled($qty) ? Qty::toMilli((string) $qty) : 0;
                    if ($q === 0) {
                        continue;
                    }
                    if ($q < 0 || ($orderOf[$lineId] ?? null) !== $order) {
                        throw new DomainException('A package holds goods that are not for its order.');
                    }
                    $packed[$lineId] = ($packed[$lineId] ?? 0) + $q;
                    $contents[$lineId] = Qty::format($q);
                }
                if ($contents === []) {
                    throw new DomainException('Say what is in each package, or remove the empty one.');
                }
                $count[$order] = ($count[$order] ?? 0) + 1;
                $out[] = ['no' => $count[$order], 'kind' => $kind, 'order_id' => $order, 'weight' => $weight, 'lines' => $contents];
            }
            foreach ($packed as $lineId => $q) {
                if ($q > ($picked[$lineId] ?? 0)) {
                    $name = $list->lines->firstWhere('customer_order_line_id', $lineId)?->name;
                    throw new DomainException("{$name}: more is packed than was picked (".Qty::format($picked[$lineId] ?? 0).').');
                }
            }
            $list->packages = $out;

            return $this->recorder->save($actor, $list, 'pick_list.packed', count($out).' package'.(count($out) === 1 ? '' : 's'), $list->branch_id);
        });
    }

    /**
     * Deliver every order on the list: what was picked, out of the bins it was picked from, each with its own delivery note
     * and invoice. An order with packages must have everything picked in them. An order cancelled meanwhile is left out.
     *
     * @return array{list: PickList, deliveries: list<string>, skipped: list<string>}
     */
    public function dispatch(Actor $actor, PickList $list, array $info = []): array
    {
        $this->require($actor, $list->warehouse);

        return $this->recorder->transaction(function () use ($actor, $list, $info) {
            $list = $this->locked($list, ['packing']);
            $picked = $this->pickedByOrderLine($list);
            $packed = [];
            $packages = [];
            foreach ($list->packages ?? [] as $p) {
                $packages[$p['order_id']][] = $p;
                foreach ($p['lines'] as $lineId => $q) {
                    $packed[$lineId] = ($packed[$lineId] ?? 0) + Qty::toMilli((string) $q);
                }
            }
            $done = [];
            $skipped = [];
            foreach ($list->lines->groupBy('customer_order_id') as $orderId => $lines) {
                $order = CustomerOrder::findOrFail($orderId);
                $qtys = [];
                $bins = [];
                foreach ($lines as $l) {
                    if (($q = $l->pickedMilli()) <= 0) {
                        continue;
                    }
                    $lineId = $l->customer_order_line_id;
                    $qtys[$lineId] = Qty::format(Qty::toMilli($qtys[$lineId] ?? '0') + $q);
                    if ($l->bin_id) {
                        $bins[$lineId][$l->bin_id] = ($bins[$lineId][$l->bin_id] ?? 0) + $q;
                    }
                }
                if ($qtys === []) {
                    continue; // nothing found for it: it all stays a back-order
                }
                if (! $order->isDeliverable()) {
                    $skipped[] = "{$order->number} (".mb_strtolower(CustomerOrder::STATUSES[$order->status] ?? $order->status).')';

                    continue;
                }
                if (isset($packages[$orderId])) {
                    foreach (array_keys($qtys) as $lineId) {
                        if (($packed[$lineId] ?? 0) !== ($picked[$lineId] ?? 0)) {
                            $name = $lines->firstWhere('customer_order_line_id', $lineId)->name;
                            throw new DomainException("{$order->number}, {$name}: ".Qty::format($picked[$lineId] ?? 0).' picked but '.Qty::format($packed[$lineId] ?? 0).' packed. Pack everything picked, or nothing for this order.');
                        }
                    }
                }
                $r = $this->deliveries->deliver($actor, $order, $qtys, ['bins' => $bins, 'delivered_to' => $info['delivered_to'] ?? null, 'vehicle' => $info['vehicle'] ?? null,
                    'note' => trim("Pick list {$list->number}. ".self::packageSummary($packages[$orderId] ?? []))]);
                $done[] = $r['delivery']->number;
            }
            if ($done === []) {
                throw new DomainException('None of these orders can be delivered now. Cancel the pick list to put the goods back.');
            }
            $list->forceFill(['status' => 'done', 'done_by_name' => $actor->name, 'done_at' => now(), 'deliveries' => $done]);
            $this->recorder->save($actor, $list, 'pick_list.done', implode(', ', $done), $list->branch_id);

            return ['list' => $list, 'deliveries' => $done, 'skipped' => $skipped];
        });
    }

    /** Stop before anything is delivered: the goods go back on the shelves and every order keeps waiting for them. */
    public function cancel(Actor $actor, PickList $list, string $reason): PickList
    {
        $this->require($actor, $list->warehouse);
        if (trim($reason) === '') {
            throw new DomainException('Give a reason.');
        }

        return $this->recorder->transaction(function () use ($actor, $list, $reason) {
            $list = $this->locked($list, PickList::OPEN);
            $list->forceFill(['status' => 'cancelled', 'cancel_reason' => mb_substr(trim($reason), 0, 255)]);

            return $this->recorder->save($actor, $list, 'pick_list.cancelled', $reason, $list->branch_id);
        });
    }

    /** "2 cartons, 1 pallet" */
    public static function packageSummary(array $packages): string
    {
        $n = array_count_values(array_column($packages, 'kind'));

        return implode(', ', array_map(fn ($k, $c) => $c.' '.mb_strtolower(PickList::KINDS[$k] ?? $k).($c === 1 ? '' : 's'), array_keys($n), $n));
    }

    /** The first of these orders already on an open pick list, by number; null when none is. */
    public static function onOpenList(array $orderIds): ?string
    {
        return CustomerOrder::whereIn('id', PickListLine::whereIn('customer_order_id', $orderIds)
            ->whereIn('pick_list_id', PickList::whereIn('status', PickList::OPEN)->select('id'))->select('customer_order_id'))->orderBy('number')->value('number');
    }

    /**
     * Where each product can be taken from, in walking order, less what open pick lists already hold there.
     *
     * @return array<string, list<array{bin: ?string, base: int, walk: array}>> product id => places (base thousandths)
     */
    public function free(Warehouse $warehouse, array $productIds): array
    {
        $held = [];
        $open = PickListLine::query()->join('pick_lists', 'pick_lists.id', '=', 'pick_list_lines.pick_list_id')
            ->where('pick_lists.warehouse_id', $warehouse->id)->whereIn('pick_lists.status', PickList::OPEN)->whereIn('pick_list_lines.product_id', $productIds)
            ->get(['pick_list_lines.product_id', 'pick_list_lines.bin_id', 'pick_list_lines.qty', 'pick_list_lines.picked_qty', 'pick_list_lines.factor']);
        foreach ($open as $l) {
            $k = $l->product_id.'|'.($l->bin_id ?? '');
            $held[$k] = ($held[$k] ?? 0) + Qty::toBaseMilli($l->pickedMilli(), Qty::factorMicro((string) $l->factor));
        }
        $out = [];
        if ($warehouse->use_bins) {
            $rows = DB::table('stock_bin_levels')->join('bins', 'bins.id', '=', 'stock_bin_levels.bin_id')
                ->where('stock_bin_levels.warehouse_id', $warehouse->id)->whereIn('stock_bin_levels.product_id', $productIds)->where('stock_bin_levels.on_hand', '>', 0)
                ->orderByRaw("CASE bins.kind WHEN 'receiving' THEN 1 ELSE 0 END")->orderBy('bins.pick_order')->orderBy('bins.code')
                ->get(['stock_bin_levels.product_id', 'stock_bin_levels.bin_id', 'stock_bin_levels.on_hand', 'bins.kind', 'bins.pick_order', 'bins.code']);
            foreach ($rows as $r) {
                $out[$r->product_id][] = ['bin' => $r->bin_id, 'base' => Qty::toMilli((string) $r->on_hand) - ($held[$r->product_id.'|'.$r->bin_id] ?? 0),
                    'walk' => [$r->kind === 'receiving' ? 1 : 0, (int) $r->pick_order, $r->code]];
            }
        } else {
            foreach (DB::table('stock_levels')->where('warehouse_id', $warehouse->id)->whereIn('product_id', $productIds)->get(['product_id', 'on_hand']) as $r) {
                $out[$r->product_id][] = ['bin' => null, 'base' => Qty::toMilli((string) $r->on_hand) - ($held[$r->product_id.'|'] ?? 0), 'walk' => [0, 0, '']];
            }
        }

        return $out;
    }

    /** @return array<string, int> order line id => thousandths picked */
    private function pickedByOrderLine(PickList $list): array
    {
        $out = [];
        foreach ($list->lines as $l) {
            $out[$l->customer_order_line_id] = ($out[$l->customer_order_line_id] ?? 0) + $l->pickedMilli();
        }

        return $out;
    }

    private function locked(PickList $list, array $statuses): PickList
    {
        $list = PickList::lockForUpdate()->findOrFail($list->id);
        if (! in_array($list->status, $statuses, true)) {
            throw new DomainException("{$list->number} is ".mb_strtolower(PickList::STATUSES[$list->status] ?? $list->status).' now. Refresh the page.');
        }

        return $list->load('lines');
    }

    private function require(Actor $actor, Warehouse $warehouse): void
    {
        if (! $actor->user || ! $this->authz->allows($actor->user, 'sales.deliver', $warehouse)) {
            throw new AccessDenied;
        }
        if (! $this->modules->isEnabled($warehouse->branch_id, 'retail_wholesale')) {
            throw new DomainException("Retail & Wholesale is not switched on for {$warehouse->name}'s branch.");
        }
    }
}
