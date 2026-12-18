<?php

namespace Modules\Restaurant\Domain;

use App\Domain\Demo\DemoBuilder;
use App\Domain\Demo\DemoCounter;
use App\Domain\Demo\DemoScene;
use App\Models\Branch;
use App\Models\Product;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Modules\Restaurant\Models\DiningTable;
use Modules\Restaurant\Models\Reservation;

/** The demo's dining room: tables booked the day before, seated, served and paid from the bill; a few never come, and the weekend ahead is filling up. */
final class RestaurantDemoLife implements DemoLife
{
    private const GUESTS = ['Mr and Mrs Adjei', 'Korkor Lamptey', 'Ridge Law Chambers', 'Selorm Agbenyega', 'Birthday, Naana', 'Pastor Yeboah', 'Delali and friends', 'Hajia Salma'];

    public function __construct(private readonly ReservationService $reservations, private readonly DiningService $dining) {}

    public function open(DemoScene $scene): void
    {
        foreach ($scene->branches('restaurant') as $i => $branch) {
            $tables = DiningTable::where('branch_id', $branch->id)->where('is_active', true)->orderBy('code')->get()->all();
            $scene->every(1, 17, function (CarbonImmutable $when, int $n) use ($scene, $branch, $tables, $i) {
                foreach ([12, 17] as $k => $hour) {
                    $this->booking($scene, $branch, $tables[($n * 2 + $k + $i) % count($tables)], $when->addDay()->setTime($hour, 30), $n * 2 + $k + $i);
                }
            });
            $scene->on($scene->ago(0, 9), function () use ($scene, $branch, $tables) { // the days ahead
                for ($d = 2; $d <= 5; $d++) {
                    foreach ([13, 19, 20] as $k => $hour) {
                        $this->book($scene, $branch, $tables[($d * 3 + $k) % count($tables)], CarbonImmutable::now()->addDays($d)->setTime($hour, 0), $d * 3 + $k);
                    }
                }
            });
        }
    }

    private function book(DemoScene $scene, Branch $branch, DiningTable $table, CarbonImmutable $at, int $n): Reservation
    {
        $scene->tally('table bookings');

        return $this->reservations->save($scene->manager('restaurant'), new Reservation, ['branch_id' => $branch->id, 'guest_name' => self::GUESTS[$n % count(self::GUESTS)],
            'phone' => sprintf('0200180%03d', $n % 1000), 'party_size' => max(2, (int) $table->seats - $n % 2), 'starts_at' => $at->toDateTimeString(), 'dining_table_id' => $table->id,
            'note' => $n % 5 === 0 ? 'Birthday, bring a candle' : null]);
    }

    private function booking(DemoScene $scene, Branch $branch, DiningTable $table, CarbonImmutable $at, int $n): void
    {
        $booking = $this->book($scene, $branch, $table, $at, $n);
        if ($n % 11 === 4) {
            $scene->on($at->addHours(3), fn () => $this->reservations->noShow($scene->manager('restaurant'), $booking->fresh()));

            return;
        }
        $scene->on($at->startOfDay()->addHours(7), fn () => $scene->atTill($branch, function (DemoCounter $till) use ($scene, $booking, $n) {
            $items = [];
            foreach ($this->dishes($scene, $till, min(4, $booking->party_size)) as $dish) {
                $items[] = DemoCounter::item($dish, $scene->dice->between(1, 2), line: ['dining_item_id' => (string) Str::uuid7()]);
            }
            if ($items === []) {
                return;
            }
            $bill = $this->reservations->seat($till->device, $till->user, $booking->fresh());
            $this->dining->addItems($till->device, $till->user, $bill, array_map(fn ($it) => ['id' => $it['line']['dining_item_id'], 'product_id' => $it['product']->id,
                'product_uom_id' => $it['uom'], 'qty' => (string) $it['qty']], $items));
            if ($n % 9 === 2) { // sent back or ordered twice: taken off the bill with the manager's PIN
                $extra = (string) Str::uuid7();
                $this->dining->addItems($till->device, $till->user, $bill->fresh(), [['id' => $extra, 'product_id' => $items[0]['product']->id, 'product_uom_id' => $items[0]['uom'], 'qty' => '1']]);
                $this->dining->void($till->device, $till->user, $bill->fresh(), [$extra], $n % 2 ? 'Ordered twice by mistake' : 'Sent back: too cold',
                    ['username' => $scene->manager('restaurant')->user->username, 'pin' => DemoBuilder::managerPin('restaurant')]);
                $scene->tally('items voided');
            }
            $tip = [0, 1000, 0, 2000, 500][$n % 5];
            $till->sell($items, ['dining_order_id' => $bill->id] + ($tip ? ['tip_minor' => $tip] : []), $scene->dice->rand());
        }, $at->hour));
    }

    /** @return list<Product> dishes and drinks that need no choices */
    private function dishes(DemoScene $scene, DemoCounter $till, int $want): array
    {
        $all = Product::with('units', 'taxGroup.rates')->where('industry_id', $scene->businesses['restaurant']['industry']->id)->where('is_active', true)->whereNotNull('station')
            ->orderBy('sku')->get()->filter(fn (Product $p) => ($p->modifier_group_ids ?? []) === [] && (! $p->track_stock || $scene->onHand($till->warehouse, $p->id) >= 4))->values();
        $picked = [];
        for ($i = 0; $i < $want && $all->isNotEmpty(); $i++) {
            $p = $all[(int) ($scene->dice->rand() * count($all))];
            $picked[$p->id] = $p;
        }

        return array_values($picked);
    }
}
