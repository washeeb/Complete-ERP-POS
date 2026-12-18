<?php

namespace App\Modules\Hooks;

use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Industry;

/**
 * An industry's product range for the sales demo (`erp:demo-build`, owner 2026-12-17; Module::demoRanges()), never on a
 * live system. The demo builds the products from products() through the catalogue, gives each branch opening stock,
 * then calls extras() for what only the module knows (recipes, styles, bills of materials, packages).
 */
interface DemoRange
{
    /** The industry module whose businesses get this range (e.g. pharmacy). */
    public function module(): string;

    /**
     * The products, each [name, category, price, cost, options]: price and cost in GHS as decimal strings (price '' for
     * something not sold, such as an ingredient); options may
     * hold unit (a unit code), tax (STD or EXEMPT), stock (per branch), wholesale (price), carton ([factor, price]),
     * recipe ([[ingredient name, qty], …]), barcode (false for none) and product fields (track_batches, track_serials,
     * warranty_months, station, drug_schedule, service_minutes…). May first add what the products point at (kitchen
     * stations, modifier groups).
     *
     * @return list<array{0: string, 1: string, 2: string, 3: string, 4?: array<string, mixed>}>
     */
    public function products(Actor $actor, Industry $industry): array;

    /** After the products and their opening stock: the module's own records. Says what it added. */
    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string;
}
