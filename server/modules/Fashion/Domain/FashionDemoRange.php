<?php

namespace Modules\Fashion\Domain;

use App\Domain\Catalog\CatalogService;
use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Category;
use App\Models\Industry;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Modules\Hooks\DemoRange;
use Modules\Fashion\Models\Style;

/**
 * The sales demo's fashion range: styles in a grid of sizes and colours (each size and colour its own product with its
 * own barcode and stock, more of the middle sizes), a new-season collection, and accessories.
 */
final class FashionDemoRange implements DemoRange
{
    public function module(): string
    {
        return 'fashion';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        return [
            ['Leather Belt', 'Accessories', '180.00', '95.00', ['stock' => 15]],
            ['Kente Stole (graduation)', 'Accessories', '250.00', '140.00', ['stock' => 20]],
            ['Beaded Necklace (Krobo)', 'Accessories', '120.00', '55.00', ['stock' => 25]],
            ['Canvas Tote Bag', 'Accessories', '95.00', '45.00', ['stock' => 30]],
            ['Aviator Sunglasses', 'Accessories', '220.00', '110.00', ['stock' => 12]],
            ['Alteration', 'Services', '', '0.00', ['track_stock' => false]], // priced by the job
            ['Gift Wrapping', 'Services', '15.00', '0.00', ['track_stock' => false]],
        ];
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        $styles = app(StyleService::class);
        $catalog = app(CatalogService::class);
        $tax = TaxGroup::where('code', 'STD')->value('id');
        $categories = [];
        $made = 0;
        // name, category, season, collection, price, cost, sizes, colours
        foreach ([
            ['Kente Print Shirt', 'Men', 'SS27', 'Heritage', '320.00', '160.00', ['S', 'M', 'L', 'XL'], ['Gold', 'Green']],
            ['Slim Chino Trousers', 'Men', 'SS27', 'Essentials', '280.00', '140.00', ['30', '32', '34', '36'], ['Khaki', 'Navy', 'Black']],
            ['Linen Kaftan', 'Men', 'SS27', 'Heritage', '450.00', '230.00', ['M', 'L', 'XL'], ['White', 'Sky Blue']],
            ['Ankara Wrap Dress', 'Women', 'SS27', 'Heritage', '380.00', '190.00', ['8', '10', '12', '14', '16'], ['Blue Print', 'Red Print']],
            ['Office Pencil Skirt', 'Women', 'SS27', 'Essentials', '240.00', '115.00', ['8', '10', '12', '14'], ['Black', 'Grey']],
            ['Silk Blouse', 'Women', 'SS27', 'Essentials', '290.00', '140.00', ['S', 'M', 'L'], ['Ivory', 'Emerald', 'Blush']],
            ['Kids Ankara Set', 'Children', 'SS27', 'Heritage', '180.00', '85.00', ['2-3Y', '4-5Y', '6-7Y'], ['Orange Print', 'Purple Print']],
            ['Leather Sandals', 'Shoes', 'SS27', 'Essentials', '350.00', '175.00', ['40', '41', '42', '43', '44'], ['Brown', 'Black']],
            ['Block Heel Pumps', 'Shoes', 'SS27', 'Essentials', '420.00', '210.00', ['37', '38', '39', '40', '41'], ['Nude', 'Black']],
        ] as [$name, $cat, $season, $collection, $price, $cost, $sizes, $colours]) {
            $categories[$cat] ??= Category::where('industry_id', $industry->id)->whereRaw('upper(name) = ?', [mb_strtoupper($cat)])->first()
                ?? $catalog->saveSimple($actor, new Category, ['name' => $cat, 'is_active' => true, 'industry_id' => $industry->id]);
            $style = $styles->save($actor, new Style, ['name' => $name, 'industry_id' => $industry->id, 'tax_group_id' => $tax, 'category_id' => $categories[$cat]->id,
                'season' => $season, 'collection' => $collection, 'sizes' => $sizes, 'colours' => $colours, 'price' => $price]);
            $made += $styles->generate($actor, $style);
            foreach (Product::where('style_id', $style->id)->get() as $variant) {
                $middle = abs(array_search($variant->size, $sizes, true) - (count($sizes) - 1) / 2) < 1; // the sizes that sell most
                $stock->open($variant, $branches, $middle ? 6 : 3, $cost);
            }
        }

        return "9 styles in {$made} sizes and colours";
    }
}
