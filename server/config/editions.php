<?php

/*
 * The products built from this one codebase (owner decisions 2026-12-06: docs/decisions/2026-12-06-zionex-product-line.md
 * and docs/decisions/2026-12-06-editions-2a.md). An edition is the core plus one industry; add-ons can join any
 * edition. `php artisan release:build --edition=pharmacy --addons=storefront` leaves every other module's code out of
 * the copy; the copy's signed release manifest names its edition, and a licence without that industry is refused.
 * Every table still ships, empty, so moving to the Suite is a new key and an update, never a data move.
 */
return [
    // key => name and the industry module it is built around (null: every module, the Suite).
    'editions' => [
        'suite' => ['name' => 'ZionEX Suite', 'industry' => null],
        'pharmacy' => ['name' => 'ZionEX Pharmacy', 'industry' => 'pharmacy'],
        'restaurant' => ['name' => 'ZionEX Restaurant', 'industry' => 'restaurant'],
        'grocery' => ['name' => 'ZionEX Grocery', 'industry' => 'grocery'],
        'fashion' => ['name' => 'ZionEX Fashion', 'industry' => 'fashion'],
        'electronics' => ['name' => 'ZionEX Electronics', 'industry' => 'electronics'],
        'retail_wholesale' => ['name' => 'ZionEX Retail & Wholesale', 'industry' => 'retail_wholesale'],
        'services' => ['name' => 'ZionEX Services', 'industry' => 'services'],
    ],

    // Modules any edition may add (each on its licence): online storefront, sales & distribution, logistics, manufacturing.
    'addons' => ['storefront', 'distribution', 'logistics', 'manufacturing'],

    // Every module's name, for messages about modules a copy does not contain (their module.json is not in it).
    'module_names' => [
        'pharmacy' => 'Pharmacy', 'restaurant' => 'Restaurant', 'grocery' => 'Grocery', 'fashion' => 'Fashion',
        'electronics' => 'Electronics', 'retail_wholesale' => 'Retail & Wholesale', 'services' => 'Services',
        'storefront' => 'Online Storefront', 'distribution' => 'Sales & Distribution', 'logistics' => 'Logistics',
        'manufacturing' => 'Manufacturing',
    ],
];
