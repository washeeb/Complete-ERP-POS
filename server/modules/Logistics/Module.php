<?php

namespace Modules\Logistics;

use App\Modules\Module as BaseModule;
use Modules\Logistics\Domain\CustomerMessages;
use Modules\Logistics\Domain\HomeDelivery;
use Modules\Logistics\Domain\RiderParts\DeliveryFailed;
use Modules\Logistics\Domain\RiderParts\GoodsDelivered;
use Modules\Logistics\Domain\RiderParts\RunStarted;
use Modules\Logistics\Domain\RiderPhone;
use Modules\Logistics\Models\DeliveryZone;
use Modules\Logistics\Office\Rules\DeliveryJobRules;
use Modules\Logistics\Office\Rules\DeliveryRunRules;
use Modules\Logistics\Office\Rules\DeliveryZoneRules;
use Modules\Logistics\Office\Rules\DispatchRules;

/** Logistics & Delivery: zones, deliveries, riders' runs, proof of delivery and the cash riders bring back. */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Deliveries', 'group' => 'Logistics', 'sort' => 2, 'order' => 183, 'icon' => 'o-map-pin', 'path' => '/office/logistics/deliveries', 'admin' => '/admin/logistics-deliveries', 'class' => DeliveryJobRules::class, 'badge' => false, 'create' => false, 'model' => 'delivery'],
            ['label' => 'Delivery zones', 'group' => 'Logistics', 'sort' => 4, 'order' => 184, 'icon' => 'o-map', 'path' => '/office/logistics/zones', 'admin' => '/admin/logistics-zones', 'class' => DeliveryZoneRules::class, 'badge' => false, 'create' => false, 'model' => 'delivery zone'],
            ['label' => 'Dispatch', 'group' => 'Logistics', 'sort' => 1, 'order' => 185, 'icon' => 'o-truck', 'path' => '/office/logistics/dispatch', 'admin' => '/admin/logistics-dispatch', 'class' => DispatchRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Runs', 'group' => 'Logistics', 'sort' => 3, 'order' => 186, 'icon' => 'o-clipboard-document-check', 'path' => '/office/logistics/runs', 'admin' => '/admin/logistics-runs', 'class' => DeliveryRunRules::class, 'badge' => false, 'create' => false, 'model' => 'delivery run'],
        ];
    }

    public function deviceKinds(): array
    {
        return ['rider' => RiderPhone::class];
    }

    public function tillEvents(): array
    {
        return ['rider_start' => RunStarted::class, 'rider_deliver' => GoodsDelivered::class, 'rider_fail' => DeliveryFailed::class];
    }

    public function shopDelivery(): ?string
    {
        return HomeDelivery::class;
    }

    public function relays(): array
    {
        return ['Delivery messages' => CustomerMessages::class];
    }

    public function archiveTypes(): array
    {
        return [DeliveryZone::class => ['zone', 'delivery_zone', 'logistics.setup', 'replaced', true]];
    }
}
