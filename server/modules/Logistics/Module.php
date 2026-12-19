<?php

namespace Modules\Logistics;

use App\Modules\Module as BaseModule;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Logistics\Console\VehiclePapersCommand;
use Modules\Logistics\Domain\CustomerMessages;
use Modules\Logistics\Domain\HomeDelivery;
use Modules\Logistics\Domain\LogisticsDemoLife;
use Modules\Logistics\Domain\OnARun;
use Modules\Logistics\Domain\RiderParts\DeliveryFailed;
use Modules\Logistics\Domain\RiderParts\FuelAdded;
use Modules\Logistics\Domain\RiderParts\GoodsDelivered;
use Modules\Logistics\Domain\RiderParts\RunStarted;
use Modules\Logistics\Domain\RiderPhone;
use Modules\Logistics\Models\DeliveryCourier;
use Modules\Logistics\Models\DeliveryVehicle;
use Modules\Logistics\Models\DeliveryZone;
use Modules\Logistics\Office\Rules\DeliveryCourierRules;
use Modules\Logistics\Office\Rules\DeliveryJobRules;
use Modules\Logistics\Office\Rules\DeliveryRunRules;
use Modules\Logistics\Office\Rules\DeliveryVehicleRules;
use Modules\Logistics\Office\Rules\DeliveryZoneRules;
use Modules\Logistics\Office\Rules\DispatchRules;

/** Logistics & Delivery: zones, deliveries, riders' runs, proof of delivery and the cash riders bring back. */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Couriers', 'group' => 'Logistics', 'sort' => 6, 'order' => 183, 'icon' => 'o-building-storefront', 'path' => '/office/logistics/couriers', 'admin' => '/admin/logistics-couriers', 'class' => DeliveryCourierRules::class, 'badge' => false, 'create' => false, 'model' => 'courier'],
            ['label' => 'Deliveries', 'group' => 'Logistics', 'sort' => 2, 'order' => 184, 'icon' => 'o-map-pin', 'path' => '/office/logistics/deliveries', 'admin' => '/admin/logistics-deliveries', 'class' => DeliveryJobRules::class, 'badge' => false, 'create' => false, 'model' => 'delivery'],
            ['label' => 'Delivery zones', 'group' => 'Logistics', 'sort' => 4, 'order' => 185, 'icon' => 'o-map', 'path' => '/office/logistics/zones', 'admin' => '/admin/logistics-zones', 'class' => DeliveryZoneRules::class, 'badge' => false, 'create' => false, 'model' => 'delivery zone'],
            ['label' => 'Dispatch', 'group' => 'Logistics', 'sort' => 1, 'order' => 186, 'icon' => 'o-truck', 'path' => '/office/logistics/dispatch', 'admin' => '/admin/logistics-dispatch', 'class' => DispatchRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Runs', 'group' => 'Logistics', 'sort' => 3, 'order' => 187, 'icon' => 'o-clipboard-document-check', 'path' => '/office/logistics/runs', 'admin' => '/admin/logistics-runs', 'class' => DeliveryRunRules::class, 'badge' => false, 'create' => false, 'model' => 'delivery run'],
            ['label' => 'Vehicles', 'group' => 'Logistics', 'sort' => 5, 'order' => 188, 'icon' => 'o-truck', 'path' => '/office/logistics/vehicles', 'admin' => '/admin/logistics-vehicles', 'class' => DeliveryVehicleRules::class, 'badge' => false, 'create' => false, 'model' => 'vehicle'],
        ];
    }

    public function demoLives(): array
    {
        return [LogisticsDemoLife::class];
    }

    public function deviceKinds(): array
    {
        return ['rider' => RiderPhone::class];
    }

    public function tillEvents(): array
    {
        return ['rider_start' => RunStarted::class, 'rider_deliver' => GoodsDelivered::class, 'rider_fail' => DeliveryFailed::class, 'rider_fuel' => FuelAdded::class];
    }

    public function shopDelivery(): ?string
    {
        return HomeDelivery::class;
    }

    public function relays(): array
    {
        return ['Delivery messages' => CustomerMessages::class];
    }

    public function commands(): array
    {
        return [VehiclePapersCommand::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('erp:vehicle-papers')->dailyAt('06:20')->withoutOverlapping(30);
    }

    public function archiveTypes(): array
    {
        return [DeliveryVehicle::class => ['vehicle', 'delivery_vehicle', 'logistics.setup', 'none', true, OnARun::class],
            DeliveryCourier::class => ['courier', 'delivery_courier', 'logistics.setup', 'none', true, OnARun::class],
            DeliveryZone::class => ['zone', 'delivery_zone', 'logistics.setup', 'replaced', true]];
    }
}
