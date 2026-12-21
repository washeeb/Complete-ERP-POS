<?php

/*
 * The sales demo (owner 2026-12-17): one group company with every industry, each in at least two branches, and every
 * paid feature, built by `php artisan erp:demo-build`. Only on a database set aside for the demo (ERP_DEMO=true);
 * a client's installation never has it. Change the names here and build again with --fresh.
 */
return [
    'enabled' => (bool) env('ERP_DEMO', false),

    // Show the people and the password on the sign-in page: null = only on the presenter's own computer.
    'show_sign_ins' => env('ERP_DEMO_SHOW_SIGN_INS'),

    // The only addresses the demo may call: the AI assistant's providers, the licence server and this computer.
    'allow_hosts' => array_filter(explode(',', (string) (env('ERP_DEMO_ALLOW_HOSTS') ?: 'api.anthropic.com,api.openai.com,localhost,127.0.0.1,::1'))),

    // The licence key file of a hosted demo, used by the nightly rebuild.
    'licence_file' => env('ERP_DEMO_LICENCE_FILE'),

    // Opens a copy full of made-up data only. The default is for the presenter's own computer: anyone can read it in the
    // program's source, so a demo on the internet must have its own (DemoBuilder refuses otherwise).
    'password' => env('ERP_DEMO_PASSWORD') ?: 'Demo-ZionEX-2026',

    'own_password' => (bool) env('ERP_DEMO_PASSWORD'),

    'company' => 'ZionEX Demo Group',
    'head_office' => ['code' => 'HQ', 'name' => 'Head Office', 'town' => 'Accra', 'address' => 'Ring Road Central, Accra', 'phone' => '0302 000 100'],

    // One business per industry (its code starts its SKUs: PHARM-000001). Add-ons run inside an industry's branches.
    // Two people share each branch's first till: 'staff' in the morning, 'relief' from two o'clock.
    // Where 'van' is set a rep (PIN 28xx) sells from that branch's van along a route on Tuesdays and Fridays.
    // Where 'rider' is set they (PIN 29xx) bring orders home; a business with logistics and no rider sends an outside courier.
    // Where 'straight' is set they work straight days instead, one day on and one off: 'agreed' = a 10-hour day their salary
    // covers, 'overtime' = paid for the time beyond the company's 8 hours.
    'industries' => [
        'pharmacy' => ['name' => 'Demo Pharmacy', 'code' => 'PHARM', 'addons' => ['storefront', 'logistics'], 'manager' => 'Esi Boateng', 'till_role' => 'pharmacist',
            'branches' => [
                ['code' => 'PHOSU', 'name' => 'Demo Pharmacy Osu', 'town' => 'Accra', 'address' => 'Oxford Street, Osu', 'tills' => 2, 'staff' => 'Kojo Asante', 'relief' => 'Lydia Amponsah',
                    'rider' => ['name' => 'Godwin Aryee', 'vehicle' => 'Red motorbike', 'kind' => 'motorbike', 'reg' => 'M-24-GR 1180']],
                ['code' => 'PHADUM', 'name' => 'Demo Pharmacy Adum', 'town' => 'Kumasi', 'address' => 'Prempeh II Street, Adum', 'tills' => 1, 'staff' => 'Akosua Owusu', 'relief' => 'Samuel Ofori'],
            ]],
        'restaurant' => ['name' => 'Demo Restaurant', 'code' => 'RESTO', 'addons' => [], 'manager' => 'Kwabena Darko', 'till_role' => 'waiter',
            'branches' => [
                ['code' => 'RSLEG', 'name' => 'Demo Restaurant East Legon', 'town' => 'Accra', 'address' => 'Lagos Avenue, East Legon', 'tills' => 2, 'staff' => 'Abena Frimpong', 'relief' => 'Priscilla Aidoo'],
                ['code' => 'RSAHO', 'name' => 'Demo Restaurant Ahodwo', 'town' => 'Kumasi', 'address' => 'Ahodwo Roundabout', 'tills' => 2, 'staff' => 'Yaw Mensah', 'relief' => 'Daniel Kusi', 'straight' => 'overtime'],
            ]],
        'grocery' => ['name' => 'Demo Grocery', 'code' => 'GROCER', 'addons' => ['storefront', 'logistics'], 'manager' => 'Adwoa Sarpong', 'till_role' => 'teller',
            'branches' => [
                ['code' => 'GRSPX', 'name' => 'Demo Grocery Spintex', 'town' => 'Accra', 'address' => 'Spintex Road', 'tills' => 3, 'staff' => 'Efua Quaye', 'relief' => 'Grace Nkansah',
                    'rider' => ['name' => 'Rashid Iddrisu', 'vehicle' => 'Green motorbike', 'kind' => 'motorbike', 'reg' => 'M-25-GR 2291']],
                ['code' => 'GRTKD', 'name' => 'Demo Grocery Takoradi', 'town' => 'Takoradi', 'address' => 'Market Circle', 'tills' => 2, 'staff' => 'Kofi Annan-Baidoo', 'relief' => 'Isaac Blay'],
            ]],
        'fashion' => ['name' => 'Demo Fashion', 'code' => 'FASHN', 'addons' => ['storefront', 'logistics'], 'manager' => 'Nana Ama Ofori', 'till_role' => 'teller',
            'branches' => [
                ['code' => 'FAMALL', 'name' => 'Demo Fashion Accra Mall', 'town' => 'Accra', 'address' => 'Accra Mall, Spintex Road', 'tills' => 1, 'staff' => 'Selasi Agbeko', 'relief' => 'Beatrice Ocran', 'straight' => 'agreed'],
                ['code' => 'FAKCM', 'name' => 'Demo Fashion Kumasi City Mall', 'town' => 'Kumasi', 'address' => 'Kumasi City Mall, Asokwa', 'tills' => 1, 'staff' => 'Afia Badu', 'relief' => 'Michael Antwi'],
            ]],
        'electronics' => ['name' => 'Demo Electronics', 'code' => 'ELECTR', 'addons' => ['storefront', 'logistics'], 'manager' => 'Yaw Owusu-Ansah', 'till_role' => 'teller',
            'branches' => [
                ['code' => 'ELCIR', 'name' => 'Demo Electronics Circle', 'town' => 'Accra', 'address' => 'Kwame Nkrumah Circle', 'tills' => 1, 'staff' => 'Kwame Addo', 'relief' => 'Vida Serwaa',
                    'rider' => ['name' => 'Desmond Okine', 'vehicle' => 'Blue motorbike', 'kind' => 'motorbike', 'reg' => 'M-24-GR 3307']],
                ['code' => 'ELTML', 'name' => 'Demo Electronics Tamale', 'town' => 'Tamale', 'address' => 'Bolgatanga Road', 'tills' => 1, 'staff' => 'Fuseini Abdulai', 'relief' => 'Rahinatu Issah', 'straight' => 'agreed'],
            ]],
        'retail_wholesale' => ['name' => 'Demo Retail & Wholesale', 'code' => 'TRADE', 'addons' => ['distribution', 'logistics'], 'manager' => 'Kofi Agyeman', 'till_role' => 'teller',
            'branches' => [
                ['code' => 'RWMAK', 'name' => 'Demo Wholesale Makola', 'town' => 'Accra', 'address' => 'Makola Market', 'tills' => 2, 'staff' => 'Mercy Tetteh', 'relief' => 'Emmanuel Larbi',
                    'van' => ['rep' => 'Prince Ablorh', 'route' => 'Accra Central', 'reg' => 'GN 1024-25'],
                    'rider' => ['name' => 'Bright Agyei', 'vehicle' => 'Cargo tricycle', 'kind' => 'tricycle', 'reg' => 'M-25-GN 4415']],
                ['code' => 'RWKEJ', 'name' => 'Demo Wholesale Kejetia', 'town' => 'Kumasi', 'address' => 'Kejetia Market', 'tills' => 1, 'staff' => 'Kwaku Bonsu', 'relief' => 'Hannah Opoku'],
                ['code' => 'RWTEM', 'name' => 'Demo Retail Tema', 'town' => 'Tema', 'address' => 'Community 1, Tema', 'tills' => 1, 'staff' => 'Gifty Ankrah', 'relief' => 'Richard Mahama'],
            ]],
        'manufacturing' => ['name' => 'Demo Manufacturing', 'code' => 'MFG', 'addons' => ['distribution'], 'manager' => 'Ekow Mensah', 'till_role' => 'teller',
            'branches' => [
                ['code' => 'MFTEM', 'name' => 'Demo Foods Factory Tema', 'town' => 'Tema', 'address' => 'Heavy Industrial Area, Tema', 'tills' => 1, 'staff' => 'Comfort Nyarko', 'relief' => 'Doris Armah',
                    'van' => ['rep' => 'Ebenezer Teiko', 'route' => 'Tema and Spintex', 'reg' => 'GT 2048-24']],
                ['code' => 'MFKAN', 'name' => 'Demo Bakery Kaneshie', 'town' => 'Accra', 'address' => 'Kaneshie Market Road', 'tills' => 1, 'staff' => 'Joseph Quartey', 'relief' => 'Stephen Ayitey'],
            ]],
        'services' => ['name' => 'Demo Services', 'code' => 'SPA', 'addons' => [], 'manager' => 'Dzifa Kpodo', 'till_role' => 'service_staff',
            'branches' => [
                ['code' => 'SVAIR', 'name' => 'Demo Spa Airport Residential', 'town' => 'Accra', 'address' => 'Airport Residential Area', 'tills' => 1, 'staff' => 'Naa Adjeley Lamptey', 'relief' => 'Matilda Koomson'],
                ['code' => 'SVCAN', 'name' => 'Demo Salon Cantonments', 'town' => 'Accra', 'address' => 'Cantonments Road', 'tills' => 1, 'staff' => 'Eyram Dogbe', 'relief' => 'Sheila Amegashie'],
            ]],
    ],

    // Company-wide people (sign in to the back office with the password above).
    'people' => [
        'owner' => ['name' => 'Ama Mensah', 'username' => 'owner'],
        'accountant' => ['name' => 'Kwesi Appiah', 'username' => 'accountant', 'role' => 'accountant'],
        'hr' => ['name' => 'Abena Osei', 'username' => 'hr', 'role' => 'hr_manager'],
    ],

    // Paid options switched on by the demo licence, besides every industry module.
    'features' => ['finance', 'hr', 'remote_access', 'integrations', 'crm', 'projects', 'service', 'iot', 'offsite_backup', 'trade_portal', 'clock_devices'],
];
