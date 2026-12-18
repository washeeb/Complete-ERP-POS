<?php

namespace Modules\Fashion\Domain;

use App\Domain\Demo\DemoCounter;
use App\Domain\Demo\DemoScene;
use App\Models\Branch;
use App\Modules\Hooks\DemoLife;
use App\Support\Settings;
use Carbon\CarbonImmutable;
use stdClass;

/** The demo's tailoring: garments left for an alteration every other day, sewn, and paid for at the till when collected. */
final class FashionDemoLife implements DemoLife
{
    private const WORK = [['Slim Chino Trousers', 'Shorten by 3 cm', 3500], ['Ankara Wrap Dress', 'Take in at the waist', 6000], ['Linen Kaftan', 'Shorten the sleeves', 4500],
        ['School uniform, own', 'Let out the seams', 3000], ['Wedding gown, own', 'Fit and hem', 18000]];

    public function __construct(private readonly AlterationService $alterations, private readonly Settings $settings) {}

    public function open(DemoScene $scene): void
    {
        if (! $scene->has('fashion')) {
            return;
        }
        $this->settings->set($scene->owner, 'fashion.alteration_sku', $scene->product('fashion', 'Alteration')->sku, 'Sales demo');
        foreach ($scene->branches('fashion') as $i => $branch) {
            $scene->every(2, 13, fn (CarbonImmutable $when, int $n) => $this->alteration($scene, $branch, $when, $n + $i), 1 + $i);
        }
    }

    private function alteration(DemoScene $scene, Branch $branch, CarbonImmutable $when, int $n): void
    {
        [$garment, $work, $charge] = self::WORK[$n % count(self::WORK)];
        $manager = $scene->manager('fashion');
        $scene->story($when, [
            [0, 13, function (stdClass $s) use ($scene, $branch, $manager, $garment, $work, $charge, $when) {
                $s->job = $this->alterations->open($manager, ['branch_id' => $branch->id, 'customer_id' => $scene->customer('fashion')->id, 'garment' => $garment, 'work' => $work,
                    'charge_minor' => $charge, 'due_on' => $when->addDays(4)->toDateString()]);
                $scene->tally('alterations');
            }],
            [1, 9, fn (stdClass $s) => $this->alterations->setStatus($manager, $s->job, 'in_progress', $n % 2 ? 'Master Kwaku' : 'Auntie Dede')],
            [3, 16, fn (stdClass $s) => $this->alterations->setStatus($manager, $s->job, 'ready')],
            [4, 9, fn (stdClass $s) => $scene->atTill($branch, fn (DemoCounter $till) => $till->sell(
                [DemoCounter::item($scene->product('fashion', 'Alteration'), price: $charge, line: ['alteration_id' => $s->job->id])], ['customer_id' => $s->job->customer_id], $scene->dice->rand()), 12)],
        ]);
    }
}
