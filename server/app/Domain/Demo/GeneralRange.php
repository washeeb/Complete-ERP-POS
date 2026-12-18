<?php

namespace App\Domain\Demo;

use App\Domain\Support\Actor;
use App\Models\Industry;
use App\Modules\Hooks\DemoRange;

/**
 * The general trade range: everyday goods sold by the piece and by the carton, with wholesale prices. Used by Retail &
 * Wholesale, whose module brings no range of its own yet (its features are in Core).
 */
final class GeneralRange implements DemoRange
{
    public function module(): string
    {
        return 'retail_wholesale';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        // name, category, retail price, cost, [carton: pieces, retail carton price, wholesale carton price], wholesale piece price, stock
        $rows = [
            ['Royal Aroma Perfumed Rice 5kg', 'Rice and grains', '145.00', '118.00', [4, '560.00', '520.00'], '135.00', 60],
            ['Royal Aroma Perfumed Rice 25kg', 'Rice and grains', '650.00', '560.00', null, '615.00', 25],
            ['Gino Tomato Paste 70g', 'Cooking', '3.50', '2.40', [50, '165.00', '150.00'], '3.10', 400],
            ['Gino Tomato Mix 400g', 'Cooking', '14.00', '10.50', [24, '320.00', '300.00'], '12.80', 120],
            ['Frytol Vegetable Oil 1L', 'Cooking', '38.00', '30.00', [12, '440.00', '420.00'], '35.50', 150],
            ['Frytol Vegetable Oil 5L', 'Cooking', '175.00', '146.00', [4, '680.00', '650.00'], '165.00', 40],
            ['Maggi Cubes (100)', 'Cooking', '42.00', '33.00', [24, '980.00', '940.00'], '39.50', 80],
            ['Onga Seasoning 8g (50)', 'Cooking', '30.00', '23.00', [20, '580.00', '550.00'], '28.00', 90],
            ['Sugar 1kg', 'Rice and grains', '22.00', '17.00', [10, '210.00', '200.00'], '20.50', 200],
            ['Golden Penny Spaghetti 500g', 'Rice and grains', '12.00', '8.80', [20, '230.00', '215.00'], '11.00', 300],
            ['Indomie Noodles Chicken 70g', 'Rice and grains', '4.50', '3.20', [40, '170.00', '160.00'], '4.10', 600],
            ['Ideal Milk Evaporated 160g', 'Dairy and drinks', '9.50', '7.10', [48, '440.00', '420.00'], '8.90', 400],
            ['Peak Milk Powder 400g', 'Dairy and drinks', '58.00', '47.00', [12, '680.00', '650.00'], '55.00', 90],
            ['Milo 400g', 'Dairy and drinks', '52.00', '42.00', [12, '610.00', '585.00'], '49.50', 100],
            ['Nescafe Classic 50g', 'Dairy and drinks', '36.00', '28.00', [24, '840.00', '800.00'], '34.00', 70],
            ['Lipton Yellow Label Tea (100)', 'Dairy and drinks', '48.00', '38.00', [12, '560.00', '540.00'], '45.50', 60],
            ['Coca-Cola 500ml', 'Dairy and drinks', '9.00', '6.50', [12, '102.00', '96.00'], '8.20', 500],
            ['Fanta Orange 500ml', 'Dairy and drinks', '9.00', '6.50', [12, '102.00', '96.00'], '8.20', 400],
            ['Voltic Mineral Water 1.5L', 'Dairy and drinks', '7.50', '5.20', [12, '85.00', '80.00'], '6.90', 500],
            ['Malta Guinness 330ml', 'Dairy and drinks', '10.00', '7.40', [24, '230.00', '220.00'], '9.40', 300],
            ['Club Beer 625ml', 'Beer and spirits', '16.00', '12.00', [12, '186.00', '178.00'], '15.00', 240],
            ['Star Lager 625ml', 'Beer and spirits', '16.00', '12.00', [12, '186.00', '178.00'], '15.00', 200],
            ['Alomo Bitters 750ml', 'Beer and spirits', '45.00', '35.00', [12, '520.00', '500.00'], '42.50', 60],
            ['Key Soap Bar', 'Household', '6.50', '4.60', [36, '225.00', '212.00'], '6.00', 300],
            ['Omo Detergent 900g', 'Household', '32.00', '25.00', [12, '370.00', '355.00'], '30.00', 120],
            ['Sunlight Washing Powder 1kg', 'Household', '29.00', '22.50', [12, '335.00', '320.00'], '27.00', 120],
            ['Madar Liquid Soap 1L', 'Household', '25.00', '18.50', [12, '290.00', '275.00'], '23.50', 80],
            ['Toilet Roll Rose (10 pack)', 'Household', '38.00', '29.00', [6, '220.00', '210.00'], '35.50', 120],
            ['Morning Fresh Dishwash 450ml', 'Household', '27.00', '20.50', [12, '315.00', '300.00'], '25.50', 80],
            ['Pepsodent Toothpaste 140g', 'Personal care', '18.00', '13.00', [24, '420.00', '400.00'], '16.80', 150],
            ['Geisha Bathing Soap 150g', 'Personal care', '8.00', '5.60', [48, '370.00', '350.00'], '7.40', 300],
            ['Nivea Body Lotion 400ml', 'Personal care', '75.00', '58.00', [12, '870.00', '840.00'], '71.00', 40],
            ['Always Pads (8)', 'Personal care', '16.00', '11.80', [24, '370.00', '355.00'], '15.00', 150],
            ['Pampers Baby Dry Size 4 (34)', 'Baby', '155.00', '128.00', [4, '600.00', '580.00'], '148.00', 40],
            ['Cerelac Wheat 400g', 'Baby', '62.00', '50.00', [12, '730.00', '700.00'], '59.00', 50],
            ['Exercise Book 80 leaves', 'School and office', '4.00', '2.60', [100, '370.00', '340.00'], '3.60', 800],
            ['Bic Pen Blue (50)', 'School and office', '45.00', '34.00', [20, '880.00', '850.00'], '42.00', 40],
            ['Tiger Rechargeable Lantern', 'Hardware', '120.00', '88.00', [10, '1150.00', '1100.00'], '112.00', 30],
            ['Binatone Table Fan 16"', 'Hardware', '420.00', '330.00', null, '395.00', 12],
            ['Plastic Chair (Qualiplast)', 'Hardware', '85.00', '62.00', [10, '820.00', '790.00'], '80.00', 60],
        ];

        return array_map(function ($r) {
            $exempt = in_array($r[1], ['Rice and grains', 'Baby'], true);

            return [$r[0], $r[1], $r[2], $exempt ? $r[3] : number_format((float) $r[3] * 0.88, 2, '.', ''), // costs above carry their tax; stock is kept without it
                array_filter(['carton' => $r[4], 'wholesale' => $r[5], 'stock' => $r[6], 'tax' => $exempt ? 'EXEMPT' : 'STD'])];
        }, $rows);
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        return '';
    }
}
