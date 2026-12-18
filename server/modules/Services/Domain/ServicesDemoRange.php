<?php

namespace Modules\Services\Domain;

use App\Domain\Catalog\CatalogService;
use App\Domain\Demo\DemoStock;
use App\Domain\Support\Actor;
use App\Models\Category;
use App\Models\Industry;
use App\Models\PriceList;
use App\Models\Product;
use App\Models\TaxGroup;
use App\Models\Uom;
use App\Modules\Hooks\DemoRange;
use Modules\Services\Models\MembershipPlan;

/**
 * The sales demo's spa and salon: treatments with their length and the stylist's commission, hair and skin products for
 * sale, prepaid packs of sessions and monthly memberships.
 */
final class ServicesDemoRange implements DemoRange
{
    public function module(): string
    {
        return 'services';
    }

    public function products(Actor $actor, Industry $industry): array
    {
        $service = fn (string $name, string $cat, string $price, int $minutes, int $commissionPct) => [$name, $cat, $price, '0.00',
            ['track_stock' => false, 'service_minutes' => $minutes, 'commission_bp' => $commissionPct * 100]];

        return [
            $service('Swedish Massage (60 min)', 'Spa', '350.00', 60, 15),
            $service('Deep Tissue Massage (90 min)', 'Spa', '480.00', 90, 15),
            $service('Hot Stone Massage', 'Spa', '420.00', 75, 15),
            $service('Classic Facial', 'Spa', '250.00', 45, 12),
            $service('Body Scrub and Wrap', 'Spa', '380.00', 60, 12),
            $service('Manicure', 'Nails', '120.00', 40, 20),
            $service('Pedicure', 'Nails', '150.00', 50, 20),
            $service('Gel Polish (hands)', 'Nails', '180.00', 45, 20),
            $service('Box Braids (medium)', 'Hair', '450.00', 300, 25),
            $service('Cornrows', 'Hair', '150.00', 90, 25),
            $service('Wash and Set', 'Hair', '120.00', 60, 20),
            $service('Relaxer Treatment', 'Hair', '220.00', 90, 20),
            $service('Wig Installation', 'Hair', '300.00', 90, 25),
            $service('Men\'s Haircut and Shave', 'Barbering', '80.00', 40, 30),
            ['Shea Butter (unrefined) 250g', 'Retail products', '65.00', '30.00', ['stock' => 30]],
            ['Argan Oil Hair Serum 100ml', 'Retail products', '140.00', '75.00', ['stock' => 20]],
            ['Black Soap (Alata Samina)', 'Retail products', '35.00', '15.00', ['stock' => 40]],
            ['Moisturising Shampoo 400ml', 'Retail products', '95.00', '50.00', ['stock' => 25]],
            ['Leave-in Conditioner 250ml', 'Retail products', '85.00', '45.00', ['stock' => 25]],
            ['Braiding Hair (Expression, pack)', 'Retail products', '45.00', '25.00', ['stock' => 100]],
        ];
    }

    public function extras(Actor $actor, Industry $industry, array $branches, DemoStock $stock): string
    {
        $catalog = app(CatalogService::class);
        $id = fn (string $name) => Product::where('industry_id', $industry->id)->whereRaw('upper(name) = ?', [mb_strtoupper($name)])->value('id');
        $category = $catalog->saveSimple($actor, new Category, ['name' => 'Packs and memberships', 'is_active' => true, 'industry_id' => $industry->id]);
        $list = PriceList::where('is_default', true)->firstOrFail();
        $unit = Uom::where('code', 'PC')->firstOrFail();
        $tax = TaxGroup::where('code', 'STD')->value('id');
        $product = fn (string $name, string $price, ?array $pack) => $catalog->saveProduct($actor, new Product, array_filter(['name' => $name, 'category_id' => $category->id,
            'industry_id' => $industry->id, 'base_uom_id' => $unit->id, 'tax_group_id' => $tax, 'track_stock' => false, 'is_active' => true, 'pack' => $pack,
            'prices' => [['price_list_id' => $list->id, 'uom_id' => $unit->id, 'min_qty' => '1', 'amount' => $price]]], fn ($v) => $v !== null), 'Sales demo');

        $product('5 Swedish Massages (pack)', '1500.00', ['items' => [['product_ids' => [$id('Swedish Massage (60 min)')], 'sessions' => 5]], 'valid_days' => 120]);
        $product('Bridal Glow Package', '1200.00', ['items' => [['product_ids' => [$id('Classic Facial')], 'sessions' => 2],
            ['product_ids' => [$id('Manicure'), $id('Pedicure')], 'sessions' => 2], ['product_ids' => [$id('Body Scrub and Wrap')], 'sessions' => 1]], 'valid_days' => 60]);
        $memberships = app(MembershipService::class);
        foreach ([['Wellness Monthly', '600.00', [['product_ids' => [$id('Swedish Massage (60 min)'), $id('Deep Tissue Massage (90 min)')], 'sessions' => 2]]],
            ['Nails Club', '250.00', [['product_ids' => [$id('Manicure'), $id('Pedicure')], 'sessions' => 2]]]] as [$name, $price, $items]) {
            $memberships->savePlan($actor, new MembershipPlan, ['name' => $name, 'interval_months' => 1, 'price' => $price, 'items' => $items,
                'product_id' => $product("{$name} membership", $price, null)->id]);
        }

        return '2 prepaid packs and 2 monthly memberships';
    }
}
