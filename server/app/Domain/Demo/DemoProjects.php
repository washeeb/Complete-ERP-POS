<?php

namespace App\Domain\Demo;

use App\Domain\Projects\Projects;
use App\Domain\Projects\Timesheets;
use App\Models\Branch;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectTask;
use App\Models\TimeEntry;
use App\Models\User;
use App\Modules\Hooks\DemoLife;
use Carbon\CarbonImmutable;
use stdClass;

/**
 * Projects of the sales demo: a fixed-price installation billed by milestones, a computer lab billed by time and
 * materials, and the group's own new branch. Time is logged each week and approved by the owner.
 */
final class DemoProjects implements DemoLife
{
    public function __construct(private readonly Projects $projects, private readonly Timesheets $time) {}

    public function open(DemoScene $scene): void
    {
        if (! Projects::enabled()) {
            return;
        }
        if ($scene->has('electronics')) {
            $manager = $scene->manager('electronics');
            $this->projects->saveRate($scene->owner, User::findOrFail($manager->id), 4500, 15000);
            $branch = $scene->branches('electronics')[0];
            $service = $scene->product('electronics', 'Installation and Setup (per hour)');
            $named = fn (string $name) => Customer::where('name', mb_strtoupper($name))->firstOrFail();
            $this->fixedPrice($scene, $branch, $named('Airport Hills Estate'), $service);
            $this->byTheHour($scene, $branch, $named('Tema Community School'), $service);
        }
        if ($scene->has('retail_wholesale')) {
            $this->newBranch($scene, $scene->branches('retail_wholesale')[0]);
        }
    }

    private function fixedPrice(DemoScene $scene, Branch $branch, Customer $customer, Product $service): void
    {
        $manager = $scene->manager('electronics');
        $milestone = fn (stdClass $s, int $i) => $scene->collect($customer, $branch, $this->projects->invoiceMilestone($scene->accountant, $s->milestones[$i]->fresh()), 18);
        $scene->story($scene->ago(110, 9), [
            [0, 9, function (stdClass $s) use ($scene, $manager, $branch, $customer, $service) {
                $s->project = $this->projects->save($manager, new Project, ['name' => 'CCTV and network for 24 houses', 'customer_id' => $customer->id, 'branch_id' => $branch->id,
                    'billing' => 'milestones', 'contract_minor' => 6800000, 'budget_cost_minor' => 4100000, 'service_product_id' => $service->id, 'status' => 'active',
                    'starts_on' => CarbonImmutable::now()->toDateString(), 'ends_on' => CarbonImmutable::now()->addDays(130)->toDateString()]);
                foreach ([['Survey and cabling', 2000000, 30], ['Cameras and recorders', 3000000, 75], ['Handover and training', 1800000, 130]] as [$name, $amount, $due]) {
                    $s->milestones[] = $this->projects->saveMilestone($manager, $s->project, new ProjectMilestone, ['name' => $name, 'amount_minor' => $amount,
                        'due_on' => CarbonImmutable::now()->addDays($due)->toDateString()]);
                }
                foreach ([['Site survey', 'done'], ['Lay cables, phase 1', 'done'], ['Mount cameras', 'doing'], ['Train the estate security', 'todo']] as $i => [$name, $status]) {
                    $this->projects->saveTask($manager, $s->project, new ProjectTask, ['name' => $name, 'status' => $status, 'estimate_hours' => 16, 'sort' => $i,
                        'due_on' => CarbonImmutable::now()->addDays(20 + $i * 30)->toDateString()]);
                }
                $this->weeks($scene, $s->project, 15);
                $scene->tally('projects');
            }],
            [6, 10, fn (stdClass $s) => $this->materials($scene, $s->project, $branch, [['HDMI Cable 2m', 6], ['Surge Protector 4-way', 8]])],
            [32, 16, fn (stdClass $s) => $milestone($s, 0)],
            [48, 10, fn (stdClass $s) => $this->materials($scene, $s->project, $branch, [['32GB Memory Card', 12], ['USB-C Fast Charger 25W', 8]])],
            [78, 16, fn (stdClass $s) => $milestone($s, 1)],
        ]);
    }

    private function byTheHour(DemoScene $scene, Branch $branch, Customer $customer, Product $service): void
    {
        $manager = $scene->manager('electronics');
        $scene->story($scene->ago(44, 9), [
            [0, 9, function (stdClass $s) use ($scene, $manager, $branch, $customer, $service) {
                $s->project = $this->projects->save($manager, new Project, ['name' => 'School computer lab', 'customer_id' => $customer->id, 'branch_id' => $branch->id, 'billing' => 'time',
                    'hourly_rate_minor' => 15000, 'materials_markup_bp' => 1500, 'budget_cost_minor' => 900000, 'service_product_id' => $service->id, 'status' => 'active',
                    'starts_on' => CarbonImmutable::now()->toDateString(), 'ends_on' => CarbonImmutable::now()->addDays(60)->toDateString()]);
                $this->projects->saveTask($manager, $s->project, new ProjectTask, ['name' => 'Set up the machines', 'status' => 'doing', 'estimate_hours' => 30]);
                $this->weeks($scene, $s->project, 6);
                $scene->tally('projects');
            }],
            [3, 10, fn (stdClass $s) => $this->materials($scene, $s->project, $branch, [['Surge Protector 4-way', 4], ['HDMI Cable 2m', 5]])],
            [22, 16, fn (stdClass $s) => $scene->collect($customer, $branch, $this->projects->invoiceTime($scene->accountant, $s->project->fresh()), 14)],
        ]);
    }

    private function newBranch(DemoScene $scene, Branch $branch): void
    {
        $manager = $scene->manager('retail_wholesale');
        $scene->story($scene->ago(25, 9), [
            [0, 9, function (stdClass $s) use ($scene, $manager, $branch) {
                $s->project = $this->projects->save($manager, new Project, ['name' => 'Open a branch in Cape Coast', 'branch_id' => $branch->id, 'billing' => 'internal', 'budget_cost_minor' => 8500000,
                    'status' => 'active', 'starts_on' => CarbonImmutable::now()->toDateString(), 'ends_on' => CarbonImmutable::now()->addDays(90)->toDateString()]);
                foreach ([['Sign the lease', 'done', 5], ['Shelving and counters', 'doing', 32], ['Hire and train staff', 'todo', 55], ['Opening stock', 'todo', 70]] as $i => [$name, $status, $due]) {
                    $this->projects->saveTask($manager, $s->project, new ProjectTask, ['name' => $name, 'status' => $status, 'estimate_hours' => 12, 'sort' => $i,
                        'due_on' => CarbonImmutable::now()->addDays($due)->toDateString()]);
                }
                $this->weeks($scene, $s->project, 3);
                $scene->tally('projects');
            }],
        ]);
    }

    /** @param list<array{0: string, 1: int}> $items */
    private function materials(DemoScene $scene, Project $project, Branch $branch, array $items): void
    {
        $store = $scene->store($branch);
        $lines = [];
        foreach ($items as [$name, $qty]) {
            $p = $scene->product('electronics', $name);
            $qty = min($qty, (int) $scene->onHand($store, $p->id));
            if ($qty > 0) {
                $lines[] = ['product_uom_id' => $p->units->firstWhere('is_base', true)->id, 'qty' => (string) $qty];
            }
        }
        if ($lines) {
            $this->projects->issue($scene->manager('electronics'), $project->fresh(), $store, $lines);
        }
    }

    /** The project manager's hours each week, sent on Friday and approved the next Monday; the last week waits for approval. */
    private function weeks(DemoScene $scene, Project $project, int $weeks): void
    {
        $manager = $scene->manager(array_key_first(array_filter($scene->businesses, fn ($b) => $b['manager']->id === $project->manager_id)));
        $monday = CarbonImmutable::now()->startOfWeek();
        for ($w = 1; $w <= $weeks; $w++) {
            $week = $monday->addWeeks($w);
            foreach ([1, 3] as $k => $day) {
                $scene->on($week->addDays($day)->setTime(17, 0), fn () => $this->time->log($manager, new TimeEntry, ['project_id' => $project->id, 'work_date' => CarbonImmutable::now()->toDateString(),
                    'hours' => $scene->dice->between(4, 12) / 2, 'note' => $k ? 'On site' : 'Planning and calls']));
            }
            $scene->on($week->addDays(4)->setTime(17, 30 + (int) ($project->billing === 'time')), function () use ($manager, $week) {
                if (TimeEntry::where('user_id', $manager->id)->where('status', 'draft')->whereBetween('work_date', [$week->toDateString(), $week->addDays(6)->toDateString()])->exists()) {
                    $this->time->submitWeek($manager, $week->toDateString());
                }
            });
            $scene->on($week->addDays(7)->setTime(8, 30), fn () => $this->time->approve($scene->owner,
                TimeEntry::where('user_id', $manager->id)->where('status', 'submitted')->where('work_date', '<', $week->addDays(7)->toDateString())->get()));
        }
    }
}
