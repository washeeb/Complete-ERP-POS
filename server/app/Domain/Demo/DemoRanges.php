<?php

namespace App\Domain\Demo;

use App\Domain\Catalog\CatalogService;
use App\Domain\Inventory\InventoryService;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Industry;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\ProductUom;
use App\Models\TaxGroup;
use App\Models\Uom;
use App\Modules\Hooks\DemoRange;
use App\Modules\ModuleParts;

/**
 * Sales demo, part 2: each business's product range (from its module's DemoRange, or the general trade range for an
 * industry whose module brings none), with prices, units, barcodes and opening stock in every branch.
 */
final class DemoRanges
{
    /** Product fields a range may set as they are. */
    private const FIELDS = ['description', 'track_batches', 'track_serials', 'warranty_months', 'station', 'drug_schedule', 'generic_name', 'strength',
        'dosage_form', 'active_ingredients', 'service_minutes', 'commission_bp', 'plu', 'is_container', 'deposit_per_unit', 'location', 'dosage', 'daily_use',
        'nhis_price_minor', 'modifier_group_ids', 'track_stock', 'pack', 'licence_keys'];

    private int $barcode = 0;

    private ?DemoStock $stock = null;

    public function __construct(private readonly CatalogService $catalog, private readonly InventoryService $inventory) {}

    /** The opening-stock helper the ranges used (its serial numbers carry on in later deliveries). */
    public function stock(Actor $actor): DemoStock
    {
        return $this->stock ??= new DemoStock($actor, $this->inventory);
    }

    /** @return array<string, DemoRange> module key => range */
    public static function all(): array
    {
        $ranges = ['retail_wholesale' => new GeneralRange];
        foreach (ModuleParts::get()->demoRanges() as $class) {
            $range = app($class);
            $ranges[$range->module()] = $range;
        }

        return $ranges;
    }

    /**
     * @param  list<Branch>  $branches  the industry's branches
     * @return string what was added
     */
    public function build(Actor $actor, Industry $industry, array $branches, DemoRange $range): string
    {
        $this->stock ??= new DemoStock($actor, $this->inventory);
        $retail = PriceList::where('code', 'RETAIL')->firstOrFail();
        $wholesale = PriceList::where('code', 'WHOLESALE')->first();
        $categories = [];
        $count = 0;
        foreach ($range->products($actor, $industry) as $row) {
            [$name, $categoryName, $price, $cost] = $row;
            $o = $row[4] ?? [];
            $categories[$categoryName] ??= $this->catalog->saveSimple($actor, new Category, ['name' => $categoryName, 'is_active' => true, 'industry_id' => $industry->id]);
            $unit = Uom::where('code', $o['unit'] ?? 'PC')->firstOrFail();
            $tracks = $o['track_stock'] ?? true;
            $prices = $price === '' ? [] : [['price_list_id' => $retail->id, 'uom_id' => $unit->id, 'min_qty' => '1', 'amount' => $price]]; // '' = not sold (an ingredient)
            if (isset($o['wholesale']) && $wholesale) {
                $prices[] = ['price_list_id' => $wholesale->id, 'uom_id' => $unit->id, 'min_qty' => '1', 'amount' => $o['wholesale']];
            }
            $units = [];
            if (isset($o['carton'])) {
                $ctn = Uom::where('code', 'CTN')->firstOrFail();
                $units[] = ['uom_id' => $ctn->id, 'factor' => (string) $o['carton'][0]];
                $prices[] = ['price_list_id' => $retail->id, 'uom_id' => $ctn->id, 'min_qty' => '1', 'amount' => $o['carton'][1]];
                if ($wholesale) {
                    $prices[] = ['price_list_id' => $wholesale->id, 'uom_id' => $ctn->id, 'min_qty' => '1', 'amount' => $o['carton'][2] ?? $o['carton'][1]];
                }
            }
            $data = array_intersect_key($o, array_flip(self::FIELDS)) + [
                'name' => $name, 'category_id' => $categories[$categoryName]->id, 'industry_id' => $industry->id, 'base_uom_id' => $unit->id,
                'tax_group_id' => TaxGroup::where('code', $o['tax'] ?? 'STD')->value('id'), 'track_stock' => $tracks, 'is_active' => true,
                'units' => $units, 'prices' => $prices,
            ];
            if ($tracks && ($o['barcode'] ?? true) !== false) {
                $data['base_barcodes'] = [$this->nextBarcode()];
            }
            if (isset($o['recipe'])) {
                $data['recipe'] = array_map(fn ($r) => ['product_uom_id' => $this->baseUnit($r[0], $industry)->id, 'qty' => (string) $r[1]], $o['recipe']);
            }
            $product = $this->catalog->saveProduct($actor, new Product, $data, 'Sales demo');
            $this->stock->open($product, $branches, (int) ($o['stock'] ?? 30), $cost);
            $count++;
        }

        $extras = $range->extras($actor, $industry, $branches, $this->stock);

        return $count.' products'.($extras !== '' ? ", {$extras}" : '');
    }

    private function baseUnit(string $ingredient, Industry $industry): ProductUom
    {
        $product = Product::where('industry_id', $industry->id)->where('name', mb_strtoupper($ingredient))->first()
            ?? Product::where('industry_id', $industry->id)->whereRaw('upper(name) = ?', [mb_strtoupper($ingredient)])->first()
            ?? throw new DomainException("Demo recipe: no ingredient called {$ingredient}.");

        return $product->units()->where('is_base', true)->firstOrFail();
    }

    /** EAN-13 in the 20–29 range, kept for a shop's own codes: never clashes with a real product's barcode. */
    private function nextBarcode(): string
    {
        $this->barcode++;
        $digits = '20'.str_pad((string) (1000000000 + $this->barcode * 37), 10, '0', STR_PAD_LEFT);
        $sum = 0;
        foreach (str_split($digits) as $i => $d) {
            $sum += (int) $d * ($i % 2 ? 3 : 1);
        }

        return $digits.((10 - $sum % 10) % 10);
    }
}
