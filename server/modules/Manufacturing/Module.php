<?php

namespace Modules\Manufacturing;

use App\Modules\Module as BaseModule;
use Modules\Manufacturing\Domain\ManufacturingDemoLife;
use Modules\Manufacturing\Domain\ManufacturingDemoRange;
use Modules\Manufacturing\Models\Bom;
use Modules\Manufacturing\Models\WorkCentre;
use Modules\Manufacturing\Models\WorkOrder;
use Modules\Manufacturing\Office\Rules\BomRules;
use Modules\Manufacturing\Office\Rules\ProductionPlanningRules;
use Modules\Manufacturing\Office\Rules\WorkCentreRules;
use Modules\Manufacturing\Office\Rules\WorkOrderRules;

/** Manufacturing's pages, search, archiving and synced documents (work orders, bills of materials, planning, work centres). */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Production planning (MRP)', 'group' => 'Manufacturing', 'sort' => 3, 'order' => 47, 'icon' => 'o-calculator', 'path' => '/office/manufacturing/planning', 'admin' => '/admin/production-planning', 'class' => ProductionPlanningRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Bills of materials', 'group' => 'Manufacturing', 'sort' => 2, 'order' => 81, 'icon' => 'o-rectangle-stack', 'path' => '/office/manufacturing/boms', 'admin' => '/admin/boms', 'class' => BomRules::class, 'badge' => false, 'create' => true, 'model' => 'bill of materials'],
            ['label' => 'Work centres', 'group' => 'Manufacturing', 'sort' => 5, 'order' => 179, 'icon' => 'o-cog-6-tooth', 'path' => '/office/manufacturing/centres', 'admin' => '/admin/work-centres', 'class' => WorkCentreRules::class, 'badge' => false, 'create' => false, 'model' => 'work centre'],
            ['label' => 'Work orders', 'group' => 'Manufacturing', 'sort' => 1, 'order' => 180, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/manufacturing/orders', 'admin' => '/admin/work-orders', 'class' => WorkOrderRules::class, 'badge' => false, 'create' => false, 'model' => 'work order'],
        ];
    }

    public function search(): array
    {
        $none = fn () => [];
        $status = fn ($r) => ['Status' => $r->status];

        return [
            ['bills of materials', Bom::class, BomRules::class, 'code', ['code'], [], 'boms', [true, true], false, $none],
            ['work orders', WorkOrder::class, WorkOrderRules::class, 'number', ['number'], [], 'work-orders', [true, false], true, $status],
        ];
    }

    public function syncChildren(): array
    {
        return [
            Bom::class => ['lines', 'bom_lines'],
            WorkOrder::class => ['materials', 'work_order_materials'],
        ];
    }

    public function archiveTypes(): array
    {
        return [WorkCentre::class => ['work centre', 'work_centre', 'manufacturing.setup', 'replaced', false]];
    }

    public function demoLives(): array
    {
        return [ManufacturingDemoLife::class];
    }

    public function demoRanges(): array
    {
        return [ManufacturingDemoRange::class];
    }
}
