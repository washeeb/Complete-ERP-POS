<?php

namespace Modules\Electronics\Domain;

use App\Domain\Demo\DemoCounter;
use App\Domain\Demo\DemoScene;
use App\Models\Branch;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Electronics\Models\RepairJob;
use stdClass;

/** The demo's repair bench: phones in every few days, repaired with parts and labour, paid for at the till when collected; warranty repairs go free. */
final class ElectronicsDemoLife implements DemoLife
{
    private const JOBS = [['iPhone 11', 'Cracked screen', 'Phone Screen (replacement part)'], ['Samsung A14', 'Battery drains in an hour', 'Phone Battery (replacement part)'],
        ['Tecno Camon 20', 'Screen flickers', 'Phone Screen (replacement part)'], ['Infinix Note 30', 'Does not charge', 'Phone Battery (replacement part)'], ['HP laptop', 'Slow, needs cleaning', null]];

    public function __construct(private readonly RepairService $repairs) {}

    public function open(DemoScene $scene): void
    {
        foreach ($scene->branches('electronics') as $i => $branch) {
            $scene->every(3, 11, fn (CarbonImmutable $when, int $n) => $this->repair($scene, $branch, $when, $n), 1 + $i);
            $scene->every(30, 12, fn (CarbonImmutable $when) => $this->warranty($scene, $branch, $when), 20 + $i * 7);
        }
    }

    private function repair(DemoScene $scene, Branch $branch, CarbonImmutable $when, int $n): void
    {
        [$device, $fault, $part] = self::JOBS[$n % count(self::JOBS)];
        $manager = $scene->manager('electronics');
        $needs = fn () => array_values(array_filter([$part ? $scene->product('electronics', $part) : null, $scene->product('electronics', 'Repair Labour')]));
        $scene->story($when, [
            [0, 11, function (stdClass $s) use ($scene, $branch, $manager, $device, $fault, $when) {
                $s->job = $this->repairs->open($manager, ['branch_id' => $branch->id, 'customer_id' => $scene->customer('electronics')->id, 'device' => $device, 'fault' => $fault,
                    'accessories' => 'Case', 'estimate_minor' => 36000, 'promised_on' => $when->addDays(4)->toDateString()]);
                $scene->tally('repairs');
            }],
            [1, 9, function (stdClass $s) use ($manager, $n) {
                $this->repairs->setStatus($manager, $s->job, 'diagnosing', 'Opened and tested');
                $this->repairs->setStatus($manager, $s->job, $n % 4 === 1 ? 'waiting_parts' : 'repairing', $n % 4 === 1 ? 'Part ordered' : null);
            }],
            [2, 16, function (stdClass $s) use ($manager, $needs) {
                if ($s->job->status === 'waiting_parts') {
                    $this->repairs->setStatus($manager, $s->job, 'repairing', 'Part arrived');
                }
                $s->job = $this->repairs->setLines($manager, $s->job, array_map(fn ($p) => ['product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => '1'], $needs()));
                $this->repairs->setStatus($manager, $s->job, 'ready', 'Tested, works');
            }],
            [4, 9, fn (stdClass $s) => $n % 11 === 6 || $scene->atTill($branch, fn (DemoCounter $till) => // one in eleven is never fetched
                $till->sell(array_map(fn ($p) => DemoCounter::item($p, line: ['repair_job_id' => $s->job->id]), $needs()), ['customer_id' => $s->job->customer_id], $scene->dice->rand()), 12)],
        ]);
    }

    /** Something sold here comes back under warranty: its serial number shows it, and the repair is free. */
    private function warranty(DemoScene $scene, Branch $branch, CarbonImmutable $when): void
    {
        $manager = $scene->manager('electronics');
        $sold = DB::table('serial_numbers as n')->join('sales as s', 's.id', '=', 'n.sale_id')->where('s.branch_id', $branch->id)->where('n.status', 'sold')
            ->where('n.warranty_until', '>', $when->toDateString())->whereNotExists(fn ($q) => $q->from('repair_jobs as r')->whereColumn('r.serial_number_id', 'n.id'))
            ->orderBy('s.occurred_at')->value('n.serial');
        if (! $sold) {
            return;
        }
        $scene->story($when, [
            [0, 12, function (stdClass $s) use ($scene, $branch, $manager, $sold) {
                $s->job = $this->repairs->open($manager, ['branch_id' => $branch->id, 'customer_id' => $scene->customer('electronics')->id, 'serial' => $sold, 'fault' => 'Switches itself off']);
                $this->repairs->setStatus($manager, $s->job, 'repairing', 'Loose connector');
                $scene->tally('warranty repairs');
            }],
            [3, 10, fn (stdClass $s) => $this->repairs->setStatus($manager, $s->job, 'ready', 'Connector replaced')],
            [5, 13, fn (stdClass $s) => $this->repairs->handOver($manager, RepairJob::findOrFail($s->job->id), $scene->store($branch))],
        ]);
    }
}
