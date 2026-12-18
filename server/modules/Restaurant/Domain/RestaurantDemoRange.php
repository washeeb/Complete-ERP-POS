<?php

namespace Modules\Restaurant\Domain;

use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Industry;
use App\Modules\Hooks\DemoRange;
use Modules\Restaurant\Models\DiningTable;
use Modules\Restaurant\Models\KitchenStation;
use Modules\Restaurant\Models\ModifierGroup;

/**
 * The sales demo's restaurant: kitchen, grill and bar stations, a floor of tables, menu choices, ingredients in stock,
 * and dishes whose recipes take the ingredients off stock as they sell.
 */
final class RestaurantDemoRange implements DemoRange
{
    public function module(): string
    {
        return 'restaurant';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        $setup = app(RestaurantSetup::class);
        foreach (Branch::where('industry_id', $industry->id)->get() as $branch) {
            foreach ([['KITCHEN', 'Kitchen'], ['GRILL', 'Grill'], ['BAR', 'Bar']] as [$code, $name]) {
                $setup->saveStation($actor, new KitchenStation, ['branch_id' => $branch->id, 'code' => $code, 'name' => $name, 'auto_print' => true]);
            }
            foreach (range(1, 14) as $i) { // indoor, garden and a VIP room
                $area = $i <= 8 ? 'Indoor' : ($i <= 12 ? 'Garden' : 'VIP');
                $setup->saveTable($actor, new DiningTable, ['branch_id' => $branch->id, 'code' => 'T'.$i, 'area' => $area, 'seats' => $i > 12 ? 8 : ($i % 3 ? 4 : 2),
                    'pos_x' => (($i - 1) % 4) * 25 + 5, 'pos_y' => intdiv($i - 1, 4) * 25 + 5]);
            }
        }
        $group = fn (string $name, int $min, int $max, array $options) => $setup->saveModifierGroup($actor, new ModifierGroup, ['name' => $name, 'industry_id' => $industry->id,
            'min_choices' => $min, 'max_choices' => $max, 'options' => array_map(fn ($o) => ['name' => $o], $options)])->id;
        $spice = $group('Spice level', 1, 1, ['Mild', 'Medium', 'Hot']);
        $side = $group('Choose your side', 1, 1, ['Jollof rice', 'Plain rice', 'Banku', 'Kenkey', 'Yam chips', 'Fried plantain']);
        $extras = $group('Extras', 0, 3, ['Extra shito', 'Boiled egg', 'Extra salad', 'No onions']);

        $ingredients = [ // name, unit, cost, stock
            ['Rice (perfumed)', 'KG', '24.00', 80], ['Chicken (whole, dressed)', 'KG', '45.00', 60], ['Tilapia (fresh)', 'KG', '45.00', 40],
            ['Beef (boneless)', 'KG', '74.00', 30], ['Goat Meat', 'KG', '86.00', 20], ['Tomatoes', 'KG', '11.00', 40], ['Onions', 'KG', '8.50', 40],
            ['Vegetable Oil', 'L', '30.00', 60], ['Plantain', 'KG', '6.00', 60], ['Yam', 'KG', '7.00', 60], ['Corn Dough', 'KG', '9.00', 50],
            ['Cassava', 'KG', '4.00', 50], ['Black-eyed Beans', 'KG', '16.00', 30], ['Gari', 'KG', '10.00', 25], ['Groundnut Paste', 'KG', '30.00', 15],
            ['Eggs', 'PC', '2.00', 300],
        ];
        $rows = array_map(fn ($r) => [$r[0], 'Kitchen stock', '', $r[2], ['unit' => $r[1], 'stock' => $r[3], 'barcode' => false, 'tax' => 'EXEMPT']], $ingredients);

        $dish = fn (string $name, string $cat, string $price, string $station, array $recipe, array $groups = []) => [$name, $cat, $price, '0.00',
            array_filter(['track_stock' => false, 'station' => $station, 'recipe' => $recipe, 'modifier_group_ids' => $groups])];
        array_push($rows,
            $dish('Jollof Rice with Chicken', 'Rice dishes', '85.00', 'KITCHEN', [['Rice (perfumed)', '0.25'], ['Chicken (whole, dressed)', '0.30'], ['Tomatoes', '0.10'], ['Onions', '0.05'], ['Vegetable Oil', '0.05']], [$spice, $extras]),
            $dish('Fried Rice with Chicken', 'Rice dishes', '85.00', 'KITCHEN', [['Rice (perfumed)', '0.25'], ['Chicken (whole, dressed)', '0.30'], ['Eggs', '1'], ['Vegetable Oil', '0.05']], [$spice, $extras]),
            $dish('Waakye Special', 'Rice dishes', '60.00', 'KITCHEN', [['Rice (perfumed)', '0.15'], ['Black-eyed Beans', '0.10'], ['Eggs', '1'], ['Gari', '0.05'], ['Vegetable Oil', '0.03']], [$spice, $extras]),
            $dish('Groundnut Soup with Rice Balls', 'Soups', '95.00', 'KITCHEN', [['Rice (perfumed)', '0.20'], ['Chicken (whole, dressed)', '0.30'], ['Groundnut Paste', '0.10'], ['Tomatoes', '0.05']], [$spice]),
            $dish('Fufu with Goat Light Soup', 'Soups', '110.00', 'KITCHEN', [['Cassava', '0.40'], ['Plantain', '0.25'], ['Goat Meat', '0.30'], ['Tomatoes', '0.10'], ['Onions', '0.05']], [$spice]),
            $dish('Banku with Grilled Tilapia', 'From the grill', '120.00', 'GRILL', [['Corn Dough', '0.40'], ['Tilapia (fresh)', '0.60'], ['Tomatoes', '0.10'], ['Onions', '0.05']], [$spice, $extras]),
            $dish('Grilled Chicken (quarter)', 'From the grill', '70.00', 'GRILL', [['Chicken (whole, dressed)', '0.35'], ['Vegetable Oil', '0.02']], [$spice, $side]),
            $dish('Beef Khebab', 'From the grill', '25.00', 'GRILL', [['Beef (boneless)', '0.10'], ['Onions', '0.02']], [$spice]),
            $dish('Red Red with Plantain', 'Local favourites', '55.00', 'KITCHEN', [['Black-eyed Beans', '0.20'], ['Plantain', '0.30'], ['Vegetable Oil', '0.05']], [$extras]),
            $dish('Kelewele', 'Local favourites', '30.00', 'KITCHEN', [['Plantain', '0.30'], ['Vegetable Oil', '0.05']], [$spice]),
            $dish('Fried Yam with Shito', 'Local favourites', '40.00', 'KITCHEN', [['Yam', '0.40'], ['Vegetable Oil', '0.05']], [$extras]),
            $dish('Sobolo (house-made)', 'Drinks', '20.00', 'BAR', []),
            $dish('Fresh Pineapple Juice', 'Drinks', '25.00', 'BAR', []),
        );
        foreach ([['Coca-Cola 500ml', '12.00', '6.50', 120], ['Club Beer 625ml', '20.00', '12.00', 120], ['Malta Guinness 330ml', '15.00', '7.40', 120],
            ['Voltic Water 750ml', '8.00', '3.50', 150], ['Guinness Foreign Extra 330ml', '22.00', '13.00', 80]] as [$name, $price, $cost, $qty]) {
            $rows[] = [$name, 'Drinks', $price, $cost, ['station' => 'BAR', 'stock' => $qty]];
        }

        return $rows;
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        return '3 stations and 14 tables a branch, 3 menu choices';
    }
}
