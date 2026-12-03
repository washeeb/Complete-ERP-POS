<?php

namespace App\Office\Reports;

use App\Models\Warehouse;
use App\Support\Erp;
use Illuminate\Support\Facades\DB;

/**
 * The figures and filters of GroceryMarkdowns (moved from the classic page, classic removal part 3): the classic page and the new
 * back office's GroceryMarkdowns both use this one copy. Its $markdownsOnly (true: without the full batch list) is declared on each
 * class, because a trait may not change a property its class inherits.
 */
trait GroceryMarkdownsData
{
    /** The industry whose menu this page sits in (Industries → Pharmacy → Near-expiry markdowns extends it). */
    protected static string $module = 'grocery';

    /** Warehouses of the branches that run the module (and the person may see). */
    public function warehouses(): array
    {
        $ids = Erp::branchIds('stock.view');
        $branches = DB::table('branch_modules')->where('module_key', static::$module)->where('status', 'enabled')->pluck('branch_id');

        return Warehouse::whereIn('branch_id', $branches)->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))->orderBy('code')->get()
            ->mapWithKeys(fn ($w) => [$w->id => "{$w->code} · {$w->name}"])->all();
    }
}
