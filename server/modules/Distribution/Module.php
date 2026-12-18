<?php

namespace Modules\Distribution;

use App\Modules\Module as BaseModule;
use Modules\Distribution\Domain\DistributionDemoLife;
use Modules\Distribution\Domain\TillParts\OrderTaken;
use Modules\Distribution\Domain\TillParts\VanToday;
use Modules\Distribution\Domain\TillParts\VisitMade;
use Modules\Distribution\Models\SalesRoute;
use Modules\Distribution\Models\VanSettlement;
use Modules\Distribution\Office\Rules\DistributionReportRules;
use Modules\Distribution\Office\Rules\RepTargetRules;
use Modules\Distribution\Office\Rules\SalesRouteRules;
use Modules\Distribution\Office\Rules\VanRules;
use Modules\Distribution\Office\Rules\VanSettlementRules;
use Modules\Distribution\Office\Rules\VisitRules;

/** Sales & Distribution: vans, routes, visits, settlements, rep targets; the van's day on the till and its offline visits and orders. */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Rep performance', 'group' => 'Distribution', 'sort' => 6, 'order' => 20, 'icon' => 'o-presentation-chart-bar', 'path' => '/office/distribution/performance', 'admin' => '/admin/rep-performance', 'class' => DistributionReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Rep targets', 'group' => 'Distribution', 'sort' => 5, 'order' => 137, 'icon' => 'o-flag', 'path' => '/office/distribution/targets', 'admin' => '/admin/rep-targets', 'class' => RepTargetRules::class, 'badge' => false, 'create' => false, 'model' => 'rep target'],
            ['label' => 'Routes', 'group' => 'Distribution', 'sort' => 3, 'order' => 145, 'icon' => 'o-map', 'path' => '/office/distribution/routes', 'admin' => '/admin/routes', 'class' => SalesRouteRules::class, 'badge' => false, 'create' => false, 'model' => 'route'],
            ['label' => 'Van settlements', 'group' => 'Distribution', 'sort' => 2, 'order' => 174, 'icon' => 'o-clipboard-document-check', 'path' => '/office/distribution/settlements', 'admin' => '/admin/van-settlements', 'class' => VanSettlementRules::class, 'badge' => false, 'create' => false, 'model' => 'van settlement'],
            ['label' => 'Vans', 'group' => 'Distribution', 'sort' => 1, 'order' => 175, 'icon' => 'o-truck', 'path' => '/office/distribution/vans', 'admin' => '/admin/vans', 'class' => VanRules::class, 'badge' => false, 'create' => false, 'model' => 'van'],
            ['label' => 'Visits', 'group' => 'Distribution', 'sort' => 4, 'order' => 176, 'icon' => 'o-map-pin', 'path' => '/office/distribution/visits', 'admin' => '/admin/visits', 'class' => VisitRules::class, 'badge' => false, 'create' => false, 'model' => 'visit'],
        ];
    }

    public function demoLives(): array
    {
        return [DistributionDemoLife::class];
    }

    public function search(): array
    {
        $none = fn () => [];

        return [
            ['van settlements', VanSettlement::class, VanSettlementRules::class, 'number', ['number'], [], 'van-settlements', [true, false], false, $none],
        ];
    }

    public function syncChildren(): array
    {
        return [
            VanSettlement::class => ['lines', 'van_settlement_lines'],
            SalesRoute::class => ['stops', 'route_stops'],
        ];
    }

    public function archiveTypes(): array
    {
        return [SalesRoute::class => ['route', 'route', 'distribution.routes', 'replaced', false]];
    }

    public function tillEvents(): array
    {
        return ['visit' => VisitMade::class, 'order' => OrderTaken::class];
    }

    public function tillStart(): array
    {
        return ['van' => VanToday::class];
    }
}
