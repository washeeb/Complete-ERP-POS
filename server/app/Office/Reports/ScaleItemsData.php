<?php

namespace App\Office\Reports;

use App\Support\Erp;
use App\Support\IndustryContext;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;

/**
 * The figures and filters of ScaleItems (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's ScaleItems both use this one copy.
 */
trait ScaleItemsData
{
    public function prefixes(): string
    {
        return (string) app(Settings::class)->get('grocery.scale_prefixes', Erp::user()->tenant_id);
    }

    /** Products with a scale code, of the chosen industry (or shared), with their retail price per base unit. */
    public function items()
    {
        $industry = IndustryContext::selected();

        return DB::table('products as p')->join('uoms as u', 'u.id', '=', 'p.base_uom_id')
            ->leftJoin('product_uoms as pu', fn ($j) => $j->on('pu.product_id', '=', 'p.id')->where('pu.is_base', true))
            ->leftJoin('prices as pr', fn ($j) => $j->on('pr.product_uom_id', '=', 'pu.id')->where('pr.min_qty', 1)->whereNull('pr.starts_at')
                ->whereIn('pr.price_list_id', DB::table('price_lists')->where('tenant_id', Erp::user()->tenant_id)->where('code', 'RETAIL')->select('id')))
            ->where('p.tenant_id', Erp::user()->tenant_id)->whereNotNull('p.plu')->where('p.is_active', true)
            ->when($industry, fn ($q) => $q->where(fn ($q) => $q->where('p.industry_id', $industry)->orWhereNull('p.industry_id')))
            ->orderBy('p.plu')->get(['p.plu', 'p.sku', 'p.name', 'u.code as unit', 'pr.amount_minor']);
    }
}
