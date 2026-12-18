<?php

namespace Modules\Restaurant;

use App\Modules\Module as BaseModule;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Restaurant\Console\ReservationRemindersCommand;
use Modules\Restaurant\Domain\DeliveryOrders;
use Modules\Restaurant\Domain\DiningSales;
use Modules\Restaurant\Domain\RestaurantDemoLife;
use Modules\Restaurant\Domain\RestaurantDemoRange;
use Modules\Restaurant\Domain\TillParts\DiningChannel;
use Modules\Restaurant\Domain\TillParts\KitchenStationChoices;
use Modules\Restaurant\Domain\TillParts\ModifierGroupChoices;
use Modules\Restaurant\Domain\TillParts\ModifierGroupsField;
use Modules\Restaurant\Domain\TillParts\OrderNumberOnReceipt;
use Modules\Restaurant\Domain\TillParts\RestaurantCatalog;
use Modules\Restaurant\Domain\TillParts\ServiceCharge;
use Modules\Restaurant\Domain\TillParts\TableArchiveGuard;
use Modules\Restaurant\Models\DiningOrder;
use Modules\Restaurant\Models\DiningTable;
use Modules\Restaurant\Models\KitchenStation;
use Modules\Restaurant\Models\ModifierGroup;
use Modules\Restaurant\Models\Reservation;
use Modules\Restaurant\Office\Rules\DiningOrderRules;
use Modules\Restaurant\Office\Rules\DiningTableRules;
use Modules\Restaurant\Office\Rules\KitchenStationRules;
use Modules\Restaurant\Office\Rules\ModifierGroupRules;
use Modules\Restaurant\Office\Rules\ReservationRules;
use Modules\Restaurant\Office\Rules\RestaurantReportRules;

/**
 * Restaurant: bills shared by tills and waiter tablets, the floor plan, kitchen screens and stations, modifiers, the
 * service charge and tips, bookings with deposits, delivery-app orders and kitchen waste. Recipes (ingredients used up
 * by a dish) are part of the shared catalogue, and booking messages go through the shared SMS relay, because
 * Services' appointments use it too.
 */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Tips & voids', 'group' => 'Restaurant', 'sort' => 5, 'order' => 51, 'icon' => 'o-chart-bar', 'path' => '/office/restaurant/tips-voids', 'admin' => '/admin/restaurant-report', 'class' => RestaurantReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Bills', 'group' => 'Restaurant', 'sort' => 1, 'order' => 94, 'icon' => 'o-clipboard-document-list', 'path' => '/office/restaurant/bills', 'admin' => '/admin/dining-orders', 'class' => DiningOrderRules::class, 'badge' => false, 'create' => false, 'model' => 'bill'],
            ['label' => 'Floor plan', 'group' => 'Restaurant', 'sort' => 2, 'order' => 95, 'icon' => 'o-squares-2x2', 'path' => '/office/restaurant/tables', 'admin' => '/admin/dining-tables', 'class' => DiningTableRules::class, 'badge' => false, 'create' => false, 'model' => 'table'],
            ['label' => 'Kitchen stations', 'group' => 'Restaurant', 'sort' => 3, 'order' => 109, 'icon' => 'o-fire', 'path' => '/office/restaurant/stations', 'admin' => '/admin/kitchen-stations', 'class' => KitchenStationRules::class, 'badge' => false, 'create' => false, 'model' => 'kitchen station'],
            ['label' => 'Modifiers', 'group' => 'Restaurant', 'sort' => 4, 'order' => 120, 'icon' => 'o-adjustments-horizontal', 'path' => '/office/restaurant/modifiers', 'admin' => '/admin/modifier-groups', 'class' => ModifierGroupRules::class, 'badge' => false, 'create' => false, 'model' => 'modifier group'],
            ['label' => 'Bookings', 'group' => 'Restaurant', 'sort' => 0, 'order' => 139, 'icon' => 'o-calendar-days', 'path' => '/office/restaurant/bookings', 'admin' => '/admin/reservations', 'class' => ReservationRules::class, 'badge' => false, 'create' => false, 'model' => 'booking'],
        ];
    }

    public function search(): array
    {
        $none = fn () => [];

        return [
            ['bills', DiningOrder::class, DiningOrderRules::class, 'number', ['number'], [], 'dining-orders', [true, false], false, $none],
            ['bookings', Reservation::class, ReservationRules::class, 'number', ['number'], [], 'reservations', [false, false], false, $none],
        ];
    }

    public function syncChildren(): array
    {
        return [
            ModifierGroup::class => ['options', 'modifier_options'],
            DiningOrder::class => ['items', 'dining_order_items'],
        ];
    }

    public function archiveTypes(): array
    {
        return [
            DiningTable::class => ['table', 'dining_table', 'restaurant.manage', 'replaced', true, TableArchiveGuard::class],
            KitchenStation::class => ['kitchen station', 'kitchen_station', 'restaurant.manage', 'replaced', true],
            ModifierGroup::class => ['choice group', 'modifier_group', 'restaurant.manage', 'kept', false],
        ];
    }

    public function saleSteps(): array
    {
        return [DiningSales::class];
    }

    public function tenderUses(): array
    {
        return ['deposit' => DiningSales::class];
    }

    public function serviceCharge(): ?string
    {
        return ServiceCharge::class;
    }

    public function tillChannels(): array
    {
        return [DiningChannel::class];
    }

    public function channelIntakes(): array
    {
        return ['delivery' => DeliveryOrders::class];
    }

    public function tillCatalog(): array
    {
        return ['restaurant' => RestaurantCatalog::class];
    }

    public function receipt(): array
    {
        return ['order_number' => OrderNumberOnReceipt::class];
    }

    public function productFields(): array
    {
        return ['modifier_group_ids' => ModifierGroupsField::class];
    }

    public function productChoices(): array
    {
        return ['stations' => KitchenStationChoices::class, 'modifier_groups' => ModifierGroupChoices::class];
    }

    public function commands(): array
    {
        return [ReservationRemindersCommand::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('erp:reservation-reminders')->everyFiveMinutes()->withoutOverlapping(10);
    }

    public function demoLives(): array
    {
        return [RestaurantDemoLife::class];
    }

    public function demoRanges(): array
    {
        return [RestaurantDemoRange::class];
    }
}
