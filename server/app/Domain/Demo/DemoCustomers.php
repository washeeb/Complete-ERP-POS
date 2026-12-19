<?php

namespace App\Domain\Demo;

use App\Domain\Customers\CustomerService;
use App\Domain\Sales\CustomerOrderService;
use App\Domain\Sales\DeliveryService;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\CustomerOrder;
use App\Models\PriceList;
use App\Models\Product;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * The customers of the sales demo: regulars in every business, and trade accounts with a credit limit who order, get
 * their goods with an invoice and pay when it falls due. One account pays late, so there is something overdue to show.
 */
final class DemoCustomers implements DemoLife
{
    private const PEOPLE = ['Ama Serwaa', 'Kofi Boakye', 'Akua Donkor', 'Yaw Amoako', 'Efua Mensima', 'Kwame Osei', 'Adjoa Nyame', 'Kojo Tawiah', 'Abena Pokua', 'Nii Armah',
        'Maame Esi', 'Kwabena Asare', 'Zainab Mohammed', 'Edem Kpodo', 'Araba Quansah', 'Issah Yakubu'];

    /** [name, contact, limit in GH₵, days to pay, also its group] */
    private const ACCOUNTS = [
        'retail_wholesale' => [['Adabraka Corner Shops', 'Linda Osei', 30000, 30], ['Kasoa Mini Mart', 'Peter Ansah', 25000, 14], ['Madina Provision Stores', 'Hajia Memuna', 40000, 14],
            ['Teshie Bukateria Supplies', 'Rose Lartey', 20000, 14], ['Aburi Hills Guest House', 'Frank Adu', 15000, 30]],
        'manufacturing' => [['Dansoman School Canteens', 'Patience Addy', 25000, 14], ['Tema Port Cafeteria', 'George Nartey', 30000, 14], ['Sakumono Supermarket', 'Anita Dadzie', 35000, 30],
            ['Labadi Beach Kiosks', 'Solomon Okai', 12000, 14]],
        'electronics' => [['Volta Catering Company', 'Richmond Kumah', 120000, 30], ['Airport Hills Estate', 'Sandra Baffoe', 90000, 30], ['Tema Community School', 'Headteacher', 60000, 30]],
        'pharmacy' => [['Osu Community Clinic', 'Nurse in charge', 20000, 30]],
        'restaurant' => [['Ridge Law Chambers', 'Office manager', 10000, 14]],
        'services' => [['Cantonments Yoga Club', 'Nana Yaa', 8000, 14]],
    ];

    public function __construct(private readonly CustomerService $customers, private readonly CustomerOrderService $orders, private readonly DeliveryService $deliveries) {}

    public function open(DemoScene $scene): void
    {
        $wholesale = PriceList::where('code', 'WHOLESALE')->value('id');
        $b = 0;
        foreach ($scene->businesses as $module => $business) {
            $b++;
            $n = 0;
            $accounts = [];
            foreach (self::ACCOUNTS[$module] ?? [] as [$name, $contact, $limit, $days]) {
                $accounts[] = $this->customers->save($scene->owner, new Customer, ['type' => 'business', 'name' => $name, 'contact_name' => $contact, 'phone' => sprintf('02001%02d%03d', $b, 500 + ++$n),
                    'email' => strtolower(str_replace(' ', '.', $name)).'@example.invalid', 'home_branch_id' => $business['branches'][$n % count($business['branches'])]->id, 'address' => 'Accra',
                    'price_list_id' => in_array($module, ['retail_wholesale', 'manufacturing'], true) ? $wholesale : null, 'credit_limit_minor' => $limit * 100, 'payment_terms_days' => $days,
                    'tags' => ['Trade account'], 'consents' => ['sms' => true, 'email' => true]]);
            }
            $regulars = [];
            foreach (self::PEOPLE as $i => $name) {
                if (($i + $b) % 8 === 0) {
                    continue; // each business its own regulars
                }
                $regulars[] = $this->customers->save($scene->owner, new Customer, ['type' => 'individual', 'name' => $name, 'phone' => sprintf('02001%02d%03d', $b, $i + 1),
                    'home_branch_id' => $business['branches'][$i % count($business['branches'])]->id, 'tags' => $i % 4 === 0 ? ['VIP'] : [], 'consents' => ['sms' => $i % 5 !== 0, 'whatsapp' => $i % 3 === 0]]);
            }
            $scene->customers[$module] = $regulars;
            $scene->accounts[$module] = $accounts;
            if (! in_array($module, ['retail_wholesale', 'manufacturing'], true)) {
                continue;
            }
            foreach ($business['branches'] as $i => $branch) {
                // Two trade orders a week at each branch: ordered in the morning, delivered the next day, paid when due.
                $scene->weekly([2, 4], 10, fn (CarbonImmutable $when, int $k) => $this->order($scene, $module, $branch, $accounts[($k * 2 + $i) % count($accounts)], $when, $k));
                $scene->on($scene->ago($i + 1, 14), fn () => $this->quote($scene, $module, $branch, $accounts[($i + 3) % count($accounts)])); // waiting for the customer's yes
            }
        }
        $scene->tally('customers', Customer::withoutGlobalScopes()->count());
    }

    private function order(DemoScene $scene, string $module, Branch $branch, Customer $customer, CarbonImmutable $when, int $k): void
    {
        $late = $customer->id === $scene->accounts[$module][0]->id && $when->diffInDays($scene->until) < 70;
        $scene->story($when, [
            [0, 10, function (stdClass $s) use ($scene, $module, $branch, $customer) {
                $s->order = $this->orders->confirm($scene->manager($module), $this->quote($scene, $module, $branch, $customer), 'Regular customer, goes with the next van');
                $scene->tally('trade orders');
            }],
            [1, 8, function (stdClass $s) use ($scene, $module, $branch, $customer, $when, $late, $k) {
                if ($s->order->status === 'on_hold') { // over the limit or overdue: it waits for the manager; given up after a week
                    if ($when->diffInDays($scene->until) > 8) {
                        $scene->on($when->addDays(7)->setTime(9, 0), fn () => $this->orders->cancel($scene->manager($module), $s->order->fresh(), 'Customer did not settle the overdue invoice'));
                    }

                    return;
                }
                ['invoice' => $invoice] = $this->deliveries->deliver($scene->manager($module), $s->order);
                if (! $late) {
                    $scene->collect($customer, $branch, $invoice, max(2, $customer->payment_terms_days - 4 + $k % 7));
                }
            }],
        ]);
    }

    /** Three to five lines the store has plenty of, at the customer's own prices. */
    private function quote(DemoScene $scene, string $module, Branch $branch, Customer $customer): CustomerOrder
    {
        $store = $scene->store($branch);
        $lines = array_map(fn (Product $p) => ['product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => (string) ($scene->dice->between(2, 6) * 2)],
            $scene->plenty($module, $store, $scene->dice->between(3, 5), 16, 'WHOLESALE'));

        return $this->orders->saveQuotation($scene->manager($module), new CustomerOrder, ['customer_id' => $customer->id, 'warehouse_id' => $store->id, 'lines' => $lines,
            'customer_ref' => 'PO-'.$scene->dice->between(1000, 9999)]);
    }
}
