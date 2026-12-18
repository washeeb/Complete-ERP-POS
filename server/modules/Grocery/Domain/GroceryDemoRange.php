<?php

namespace Modules\Grocery\Domain;

use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Industry;
use App\Modules\Hooks\DemoRange;

/**
 * The sales demo's supermarket range: fresh produce, meat and fish sold by weight from the scale (with PLU codes), dairy
 * and bread in batches with short expiry, and packaged goods with barcodes.
 */
final class GroceryDemoRange implements DemoRange
{
    public function module(): string
    {
        return 'grocery';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        $weighed = [ // name, category, price per kg, cost per kg, PLU, stock (kg per branch)
            ['Tomatoes (fresh)', 'Fruit and vegetables', '18.00', '11.00', '101', 80],
            ['Onions (red)', 'Fruit and vegetables', '14.00', '8.50', '102', 120],
            ['Pepper (kpakpo shito)', 'Fruit and vegetables', '30.00', '18.00', '103', 20],
            ['Garden Eggs', 'Fruit and vegetables', '16.00', '9.00', '104', 40],
            ['Yam (pona)', 'Fruit and vegetables', '12.00', '7.00', '105', 150],
            ['Plantain (ripe)', 'Fruit and vegetables', '10.00', '6.00', '106', 120],
            ['Pineapple (sugarloaf)', 'Fruit and vegetables', '9.00', '5.00', '107', 60],
            ['Watermelon', 'Fruit and vegetables', '6.00', '3.50', '108', 100],
            ['Oranges', 'Fruit and vegetables', '8.00', '4.50', '109', 100],
            ['Chicken Thighs (frozen)', 'Meat and fish', '55.00', '42.00', '201', 60],
            ['Beef (boneless)', 'Meat and fish', '95.00', '74.00', '202', 40],
            ['Goat Meat', 'Meat and fish', '110.00', '86.00', '203', 25],
            ['Tilapia (fresh)', 'Meat and fish', '60.00', '45.00', '204', 40],
            ['Smoked Herrings', 'Meat and fish', '70.00', '50.00', '205', 20],
        ];
        $packed = [ // name, category, price, cost, stock, batches (short-life goods)
            ['Fresh Milk 1L (Fan)', 'Dairy and chilled', '28.00', '21.00', 60, true],
            ['FanYogo Strawberry 450ml', 'Dairy and chilled', '12.00', '8.50', 120, true],
            ['Eggs (crate of 30)', 'Dairy and chilled', '75.00', '60.00', 40, true],
            ['Butter 250g (Anchor)', 'Dairy and chilled', '45.00', '35.00', 40, true],
            ['Sliced Bread (Butterfield)', 'Bakery', '22.00', '15.00', 60, true],
            ['Tea Bread (large)', 'Bakery', '15.00', '9.00', 50, true],
            ['Royal Aroma Perfumed Rice 5kg', 'Grocery', '145.00', '118.00', 40, false],
            ['Frytol Vegetable Oil 1L', 'Grocery', '38.00', '30.00', 60, false],
            ['Gino Tomato Paste 70g', 'Grocery', '3.50', '2.40', 200, false],
            ['Milo 400g', 'Grocery', '52.00', '42.00', 50, false],
            ['Ideal Milk Evaporated 160g', 'Grocery', '9.50', '7.10', 200, false],
            ['Corn Flakes 500g (Kellogg\'s)', 'Grocery', '65.00', '50.00', 40, false],
            ['Coca-Cola 500ml', 'Drinks', '9.00', '6.50', 200, false],
            ['Voltic Mineral Water 1.5L', 'Drinks', '7.50', '5.20', 200, false],
            ['Kalyppo Mango 250ml', 'Drinks', '4.00', '2.80', 200, false],
            ['Omo Detergent 900g', 'Household', '32.00', '25.00', 60, false],
            ['Toilet Roll Rose (10 pack)', 'Household', '38.00', '29.00', 60, false],
            ['Shopping Bag (large)', 'Household', '2.00', '0.80', 500, false],
        ];

        return [
            ...array_map(fn ($r) => [$r[0], $r[1], $r[2], $r[3], ['unit' => 'KG', 'plu' => $r[4], 'stock' => $r[5], 'barcode' => false,
                'tax' => in_array($r[1], ['Fruit and vegetables', 'Meat and fish'], true) ? 'EXEMPT' : 'STD']], $weighed),
            ...array_map(fn ($r) => [$r[0], $r[1], $r[2], $r[3], array_filter(['stock' => $r[4], 'track_batches' => $r[5],
                'tax' => in_array($r[1], ['Bakery', 'Dairy and chilled'], true) ? 'EXEMPT' : 'STD'])], $packed),
        ];
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        return '';
    }
}
