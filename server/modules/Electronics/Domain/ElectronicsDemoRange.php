<?php

namespace Modules\Electronics\Domain;

use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Industry;
use App\Modules\Hooks\DemoRange;

/** The sales demo's electronics range: phones, laptops and TVs by serial number with a warranty, and accessories. */
final class ElectronicsDemoRange implements DemoRange
{
    public function module(): string
    {
        return 'electronics';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        $serial = [ // name, category, price, cost with its tax (taken off below), warranty months, stock per branch
            ['Samsung Galaxy A15 128GB', 'Phones', '2450.00', '1980.00', 12, 8],
            ['Samsung Galaxy S24 256GB', 'Phones', '12500.00', '10400.00', 12, 3],
            ['Tecno Spark 20 128GB', 'Phones', '1650.00', '1320.00', 12, 10],
            ['Infinix Hot 40i 128GB', 'Phones', '1450.00', '1150.00', 12, 10],
            ['iPhone 15 128GB', 'Phones', '13800.00', '11900.00', 12, 3],
            ['itel A70 64GB', 'Phones', '900.00', '700.00', 6, 12],
            ['HP 250 G10 Core i5 Laptop', 'Computers', '7800.00', '6450.00', 12, 4],
            ['Lenovo IdeaPad 3 Core i3', 'Computers', '5900.00', '4800.00', 12, 4],
            ['Apple MacBook Air M2', 'Computers', '16500.00', '14200.00', 12, 2],
            ['Samsung Galaxy Tab A9', 'Computers', '2900.00', '2300.00', 12, 5],
            ['TCL 43" Smart TV', 'TV and audio', '4200.00', '3400.00', 24, 4],
            ['Samsung 55" Crystal UHD TV', 'TV and audio', '9800.00', '8100.00', 24, 2],
            ['Nasco 32" LED TV', 'TV and audio', '2100.00', '1650.00', 12, 5],
            ['JBL Charge 5 Speaker', 'TV and audio', '2300.00', '1800.00', 12, 4],
            ['Hisense 2.5HP Split Air Conditioner', 'Appliances', '8900.00', '7300.00', 24, 3],
            ['Midea 150L Chest Freezer', 'Appliances', '4600.00', '3700.00', 24, 3],
        ];
        $plain = [ // name, category, price, cost, stock
            ['USB-C Fast Charger 25W', 'Accessories', '120.00', '65.00', 40],
            ['Lightning Cable 1m', 'Accessories', '80.00', '35.00', 40],
            ['Oraimo Power Bank 20000mAh', 'Accessories', '320.00', '220.00', 20],
            ['Oraimo FreePods Earbuds', 'Accessories', '350.00', '240.00', 20],
            ['Tempered Glass Screen Guard', 'Accessories', '40.00', '8.00', 100],
            ['Phone Case (silicone)', 'Accessories', '60.00', '18.00', 80],
            ['32GB Memory Card', 'Accessories', '90.00', '55.00', 40],
            ['HDMI Cable 2m', 'Accessories', '70.00', '30.00', 30],
            ['Surge Protector 4-way', 'Accessories', '150.00', '95.00', 25],
            ['Phone Screen (replacement part)', 'Repairs', '280.00', '160.00', 30],
            ['Phone Battery (replacement part)', 'Repairs', '140.00', '75.00', 30],
            ['Repair Labour', 'Repairs', '80.00', '0.00', 0],
            ['Installation and Setup (per hour)', 'Services', '150.00', '0.00', 0],
            ['Extended Warranty (1 year)', 'Services', '350.00', '0.00', 0],
        ];

        return [
            ...array_map(fn ($r) => [$r[0], $r[1], $r[2], number_format((float) $r[3] * 0.86, 2, '.', ''), ['track_serials' => true, 'warranty_months' => $r[4], 'stock' => $r[5]]], $serial),
            ...array_map(fn ($r) => [$r[0], $r[1], $r[2], $r[3], $r[4] > 0 ? ['stock' => $r[4]] : ['track_stock' => false]], $plain),
        ];
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        return '';
    }
}
