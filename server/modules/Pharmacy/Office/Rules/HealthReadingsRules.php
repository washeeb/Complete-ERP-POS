<?php

namespace Modules\Pharmacy\Office\Rules;

use App\Domain\Catalog\CatalogService;
use App\Domain\Modules\ModuleService;
use App\Models\Industry;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\Uom;
use App\Support\Erp;
use Illuminate\Support\Facades\DB;

/** Who may open and use HealthReadingsPage's screens, and which records they see (moved from the classic class, part 3). */
class HealthReadingsRules
{
    /** Only for people of a pharmacy: a branch manager holds the same right in every business, and a grocery's must not read patients' results. */
    public static function canAccess(): bool
    {
        return Erp::canAnywhere('pharmacy.patients') && self::branchIds() !== [];
    }

    /** @return list<string> the pharmacy branches whose patients this person may see */
    public static function branchIds(): array
    {
        if (! ModuleService::enabledAnywhere('pharmacy')) {
            return [];
        }
        $ids = Erp::branchIds('pharmacy.patients');

        return DB::table('branch_modules')->where('tenant_id', Erp::user()?->tenant_id)->where('module_key', 'pharmacy')->where('status', ModuleService::ENABLED)
            ->when($ids !== null, fn ($q) => $q->whereIn('branch_id', $ids))->pluck('branch_id')->all();
    }

    public static function addService($actor, array $data): Product
    {
        $list = PriceList::where('is_default', true)->firstOrFail();
        $uom = Uom::firstOrCreate(['code' => 'SVC'], ['name' => 'Service', 'decimals' => 0]);
        $product = app(CatalogService::class)->saveProduct($actor, new Product, ['name' => $data['name'], 'industry_id' => Industry::where('module_key', 'pharmacy')->value('id'), 'base_uom_id' => $uom->id, 'tax_group_id' => $data['tax_group_id'], 'track_stock' => false, 'is_active' => true,
            'reading_kind' => ($data['reading_kind'] ?? null) ?: null, 'prices' => [['price_list_id' => $list->id, 'uom_id' => $uom->id, 'min_qty' => '1', 'amount' => (string) $data['price']]]]);

        return $product;
    }

    protected static bool $shouldRegisterNavigation = true;

    /** The classic framework's default. */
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
