<?php

namespace Modules\RetailWholesale\Http;

use App\Http\Controllers\PrintController;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Support\Ui\Fields;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Modules\RetailWholesale\Models\PickList;

/** Wholesale's printouts: the pick sheet (in walking order, with a box for what was found) and the package labels. */
class PickPrintController extends PrintController
{
    public function sheet(Request $request, string $id): View
    {
        $list = PickList::with(['lines.bin', 'warehouse'])->findOrFail($id);
        $this->allow($request, ['sales.deliver'], $list->branch_id, $list->tenant_id);
        $orders = CustomerOrder::whereIn('id', $list->lines->pluck('customer_order_id')->unique())->pluck('number', 'id');
        $bins = (bool) $list->warehouse->use_bins;

        return view('print.stock-document', ['company' => $this->company($list->branch_id), 'title' => 'Pick list', 'number' => $list->number,
            'date' => $list->created_at->format('j M Y H:i'), 'status' => PickList::STATUSES[$list->status],
            'boxes' => [['Store', [$list->warehouse->name, $orders->count().' order'.($orders->count() === 1 ? '' : 's').': '.$orders->sort()->implode(', ')]],
                ['Made by', array_filter([$list->created_by_name, $list->note])]],
            'columns' => array_values(array_filter([['#', false], $bins ? ['Bin', false] : null, ['Item', false], ['Take', true], ['Order', false], ['Found', true]])),
            'rows' => $list->lines->map(fn ($l) => array_values(array_filter([$l->line_no, $bins ? '<strong>'.e($l->bin?->code ?? '—').'</strong>' : null,
                e($l->name).'<br><span class="small muted">'.e($l->sku).'</span>', e(Fields::qty((string) $l->qty, $l->uom_code)), e($orders[$l->customer_order_id] ?? ''),
                $l->picked_qty === null ? '______' : e(Fields::qty((string) $l->picked_qty))], fn ($x) => $x !== null)))->all(),
            'note' => 'Write what you found in each line. What is not found stays on its order as a back-order.',
            'signatures' => [['Picked by', $list->picked_by_name ?? ''], ['Checked by', '']]]);
    }

    public function labels(Request $request, string $id): View
    {
        $list = PickList::with('lines')->findOrFail($id);
        $this->allow($request, ['sales.deliver'], $list->branch_id, $list->tenant_id);
        $orders = CustomerOrder::whereIn('id', $list->lines->pluck('customer_order_id')->unique())->get()->keyBy('id');
        $customers = Customer::withoutGlobalScopes(['industry'])->whereIn('id', $orders->pluck('customer_id'))->get()->keyBy('id');
        $items = $list->lines->keyBy('customer_order_line_id');
        $of = array_count_values(array_column($list->packages ?? [], 'order_id'));

        return view('print.package-labels', ['company' => $this->company($list->branch_id), 'list' => $list,
            'labels' => array_map(function ($p) use ($orders, $customers, $items, $of) {
                $order = $orders[$p['order_id']] ?? null;
                $customer = $order ? $customers[$order->customer_id] ?? null : null;

                return ['kind' => PickList::KINDS[$p['kind']] ?? $p['kind'], 'no' => $p['no'], 'of' => $of[$p['order_id']] ?? 1, 'order' => $order?->number,
                    'ref' => $order?->customer_ref, 'customer' => $customer?->name, 'address' => $customer?->address, 'phone' => $customer?->phone,
                    'weight' => $p['weight'] === null ? null : Fields::qty($p['weight'], 'kg'),
                    'contents' => collect($p['lines'])->map(fn ($q, $lineId) => Fields::qty($q, $items[$lineId]?->uom_code).' '.($items[$lineId]?->name ?? ''))->values()->all()];
            }, $list->packages ?? [])]);
    }
}
