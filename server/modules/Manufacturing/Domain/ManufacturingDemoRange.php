<?php

namespace Modules\Manufacturing\Domain;

use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Branch;
use App\Models\Industry;
use App\Models\Product;
use App\Modules\Hooks\DemoRange;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\WorkCentre;

/**
 * The sales demo's food factory and bakery: raw materials and packaging in stock, finished goods, work centres with an
 * hourly cost, and active bills of materials with their steps, so work orders cost production at actual cost.
 */
final class ManufacturingDemoRange implements DemoRange
{
    public function module(): string
    {
        return 'manufacturing';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        $raw = fn (string $name, string $unit, string $cost, int $stock) => [$name, 'Raw materials and packaging', '', $cost,
            ['unit' => $unit, 'stock' => $stock, 'track_batches' => in_array($unit, ['KG', 'L'], true), 'barcode' => false, 'tax' => 'EXEMPT']];
        $made = fn (string $name, string $cat, string $price, string $wholesale, string $cost, int $stock) => [$name, $cat, $price, $cost, // materials, labour and overhead
            ['wholesale' => $wholesale, 'stock' => $stock * 3, 'track_batches' => true, 'tax' => 'EXEMPT']];

        return [
            $raw('Wheat Flour', 'KG', '9.50', 2000), $raw('Sugar', 'KG', '15.00', 800), $raw('Baking Yeast', 'KG', '60.00', 50),
            $raw('Margarine', 'KG', '38.00', 200), $raw('Salt', 'KG', '3.00', 100), $raw('Eggs (raw)', 'PC', '2.00', 3000),
            $raw('Pineapple (whole)', 'KG', '4.50', 1500), $raw('Treated Water', 'L', '0.02', 50000),
            $raw('Bread Bag (printed)', 'PC', '0.25', 20000), $raw('PET Bottle 500ml with Cap', 'PC', '0.90', 20000),
            $raw('Sachet Film (roll for 1,000)', 'PC', '45.00', 300), $raw('Juice Label', 'PC', '0.08', 30000),
            $made('Sliced Bread 800g', 'Bakery', '22.00', '18.00', '9.60', 200), $made('Sugar Bread (large)', 'Bakery', '18.00', '15.00', '9.80', 200),
            $made('Meat Pie', 'Bakery', '12.00', '9.50', '5.20', 150), $made('Pineapple Juice 500ml', 'Drinks', '15.00', '11.00', '6.40', 600),
            $made('Sachet Water (bag of 30)', 'Drinks', '9.00', '7.00', '3.80', 800),
        ];
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        $boms = app(BomService::class);
        $unit = fn (string $name) => Product::where('industry_id', $industry->id)->whereRaw('upper(name) = ?', [mb_strtoupper($name)])->firstOrFail()
            ->units()->where('is_base', true)->firstOrFail()->id;
        $product = fn (string $name) => Product::where('industry_id', $industry->id)->whereRaw('upper(name) = ?', [mb_strtoupper($name)])->value('id');
        $centres = [];
        foreach (Branch::where('industry_id', $industry->id)->get() as $i => $branch) {
            foreach ($i === 0 ? [['MIX', 'Mixing'], ['FILL', 'Bottling line'], ['SACHET', 'Sachet machine']] : [['OVEN', 'Ovens'], ['PACK', 'Packing']] as [$code, $name]) {
                $centres[$code] = $boms->saveWorkCentre($actor, new WorkCentre, ['branch_id' => $branch->id, 'code' => $code, 'name' => $name,
                    'hourly_rate' => $code === 'OVEN' ? '85.00' : '60.00', 'hours_per_day' => '8'])->id;
            }
        }
        $step = fn (string $centre, string $name, int $run, int $setup = 10) => ['work_centre_id' => $centres[$centre], 'name' => $name, 'run_minutes' => $run,
            'setup_minutes' => $setup, 'backflush' => true];
        // product, batch size, [material, qty], steps
        foreach ([
            ['Sliced Bread 800g', '100', [['Wheat Flour', '50'], ['Sugar', '4'], ['Baking Yeast', '0.8'], ['Margarine', '3'], ['Salt', '1'], ['Bread Bag (printed)', '100']],
                [$step('OVEN', 'Mix, prove and bake', 180), $step('PACK', 'Slice and bag', 60)]],
            ['Sugar Bread (large)', '100', [['Wheat Flour', '45'], ['Sugar', '9'], ['Baking Yeast', '0.7'], ['Margarine', '4'], ['Bread Bag (printed)', '100']],
                [$step('OVEN', 'Mix, prove and bake', 170), $step('PACK', 'Bag', 40)]],
            ['Meat Pie', '200', [['Wheat Flour', '20'], ['Margarine', '8'], ['Eggs (raw)', '40'], ['Salt', '0.5']], [$step('OVEN', 'Fill and bake', 120)]],
            ['Pineapple Juice 500ml', '500', [['Pineapple (whole)', '400'], ['Sugar', '10'], ['Treated Water', '60'], ['PET Bottle 500ml with Cap', '500'], ['Juice Label', '500']],
                [$step('MIX', 'Press and blend', 90), $step('FILL', 'Fill, cap and label', 120, 20)]],
            ['Sachet Water (bag of 30)', '100', [['Treated Water', '1500'], ['Sachet Film (roll for 1,000)', '3']], [$step('SACHET', 'Fill and seal', 60)]],
        ] as [$made, $batch, $materials, $steps]) {
            $bom = $boms->save($actor, new Bom, ['product_id' => $product($made), 'output_qty' => $batch, 'qc_required' => str_contains($made, 'Juice'),
                'lines' => array_map(fn ($m) => ['product_uom_id' => $unit($m[0]), 'qty' => $m[1]], $materials), 'operations' => $steps]);
            $boms->activate($actor, $bom);
        }

        return '5 work centres and 5 bills of materials';
    }
}
