<?php

namespace Modules\Fashion;

use App\Modules\Module as BaseModule;
use Modules\Fashion\Domain\AlterationSales;
use Modules\Fashion\Domain\FashionDemoLife;
use Modules\Fashion\Domain\FashionDemoRange;
use Modules\Fashion\Domain\TillParts\FashionCatalog;
use Modules\Fashion\Models\Style;
use Modules\Fashion\Office\Rules\AlterationRules;
use Modules\Fashion\Office\Rules\StyleReportRules;
use Modules\Fashion\Office\Rules\StyleRules;

/** Fashion: styles (size × colour), alterations paid at the till, sell-through. Consignment stock is shared (Purchasing). */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Sell-through & consignment', 'group' => 'Fashion', 'sort' => 3, 'order' => 62, 'icon' => 'o-chart-pie', 'path' => '/office/fashion/sell-through', 'admin' => '/admin/fashion-report', 'class' => StyleReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Alterations', 'group' => 'Fashion', 'sort' => 2, 'order' => 75, 'icon' => 'o-scissors', 'path' => '/office/fashion/alterations', 'admin' => '/admin/alterations', 'class' => AlterationRules::class, 'badge' => false, 'create' => false, 'model' => 'alteration'],
            ['label' => 'Styles', 'group' => 'Fashion', 'sort' => 1, 'order' => 159, 'icon' => 'o-swatch', 'path' => '/office/fashion/styles', 'admin' => '/admin/styles', 'class' => StyleRules::class, 'badge' => false, 'create' => false, 'model' => 'style'],
        ];
    }

    public function search(): array
    {
        $none = fn () => [];

        return [
            ['styles', Style::class, StyleRules::class, 'name', ['name'], [], 'styles', [true, false], false, $none],
        ];
    }

    public function archiveTypes(): array
    {
        return [Style::class => ['style', 'style', 'pricing.manage', 'kept', false]];
    }

    public function saleLines(): array
    {
        return [AlterationSales::class];
    }

    public function saleSteps(): array
    {
        return [AlterationSales::class];
    }

    public function tillCatalog(): array
    {
        return ['fashion' => FashionCatalog::class];
    }

    public function mergeMoves(): array
    {
        return [
            'category' => [[Style::class, 'category_id', 'style']],
            'brand' => [[Style::class, 'brand_id', 'style']],
        ];
    }

    public function demoLives(): array
    {
        return [FashionDemoLife::class];
    }

    public function demoRanges(): array
    {
        return [FashionDemoRange::class];
    }
}
