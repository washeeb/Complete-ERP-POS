<?php

namespace App\Office\Rules;

use App\Domain\Modules\ModuleService;
use App\Support\Erp;
use Illuminate\Support\Facades\DB;

/** Who may open and use GroceryMarkdowns's screens, and which records they see (moved from the classic class, part 3). */
class GroceryMarkdownsRules extends BatchesExpiryRules
{
    /** The industry whose menu this page sits in (Industries → Pharmacy → Near-expiry markdowns extends it). */
    protected static string $module = 'grocery';

    /** Only for people who can see a branch that runs the module (a pharmacist at a pharmacy branch does not get the Grocery link). */
    public static function canAccess(): bool
    {
        if (! (Erp::canAnywhere('grocery.markdowns') || Erp::canAnywhere('stock.view')) || ! ModuleService::enabledAnywhere(static::$module)) {
            return false;
        }
        $ids = Erp::branchIds('stock.view');

        return DB::table('branch_modules')->where('module_key', static::$module)->where('status', 'enabled')
            ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))->exists();
    }
}
