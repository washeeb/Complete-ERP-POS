<?php

namespace Modules\Restaurant\Office\Reports;

use App\Support\Erp;
use Illuminate\Support\Facades\DB;

/**
 * The figures and filters of RestaurantReport (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's RestaurantReport both use this one copy.
 */
trait RestaurantReportData
{
    public string $from = '';

    public string $to = '';

    private function branches(): ?array
    {
        return Erp::branchIds('restaurant.manage');
    }

    public function tips()
    {
        return DB::table('sales as s')->leftJoin('users as u', 'u.id', '=', 's.tip_user_id')
            ->where('s.tip_minor', '>', 0)->where('s.status', 'posted')->whereBetween('s.occurred_at', [$this->from.' 00:00:00', $this->to.' 23:59:59.999999'])
            ->when($this->branches() !== null, fn ($q) => $q->whereIn('s.branch_id', $this->branches()))
            ->groupBy('u.name')->orderBy('u.name')->selectRaw('u.name, COUNT(*) AS bills, SUM(s.tip_minor) AS tips')->get();
    }

    public function voids()
    {
        return DB::table('dining_order_items as i')->join('dining_orders as o', 'o.id', '=', 'i.dining_order_id')
            ->where('i.status', 'void')->whereBetween('i.added_at', [$this->from.' 00:00:00', $this->to.' 23:59:59.999999'])
            ->when($this->branches() !== null, fn ($q) => $q->whereIn('o.branch_id', $this->branches()))
            ->orderByDesc('i.added_at')->limit(500)
            ->get(['o.number', 'i.added_at', 'i.name', 'i.qty', 'i.fired_at', 'i.void_reason', 'i.voided_by_name', 'i.added_by_name']);
    }
}
