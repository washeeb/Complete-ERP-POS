<?php

namespace Modules\Services;

use App\Modules\Module as BaseModule;
use App\Office\Rules\CommissionReportRules;
use App\Office\Rules\StaffCalendarRules;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Services\Console\AppointmentRemindersCommand;
use Modules\Services\Console\BillMembershipsCommand;
use Modules\Services\Domain\ServiceSales;
use Modules\Services\Domain\ServicesDemoLife;
use Modules\Services\Domain\ServicesDemoRange;
use Modules\Services\Domain\TillParts\LicenceKeysOnReceipt;
use Modules\Services\Domain\TillParts\PackField;
use Modules\Services\Domain\TillParts\ServicesCatalog;
use Modules\Services\Models\Membership;
use Modules\Services\Models\MembershipPlan;
use Modules\Services\Office\Rules\AppointmentRules;
use Modules\Services\Office\Rules\LicenceKeyRules;
use Modules\Services\Office\Rules\MembershipPlanRules;
use Modules\Services\Office\Rules\MembershipRules;
use Modules\Services\Office\Rules\ServicePassRules;

/**
 * Services: appointments, prepaid passes and packs, memberships, licence keys. Commissions are shared (HR), because a
 * van's rep earns them too; this module adds their menu item.
 */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Commissions', 'group' => 'Services', 'sort' => 6, 'order' => 11, 'icon' => 'o-banknotes', 'path' => '/office/services/commissions', 'admin' => '/admin/commissions', 'class' => CommissionReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Staff calendar', 'group' => 'Services', 'sort' => 1, 'order' => 60, 'icon' => 'o-table-cells', 'path' => '/office/services/calendar', 'admin' => '/admin/staff-calendar', 'class' => StaffCalendarRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Appointments', 'group' => 'Services', 'sort' => 2, 'order' => 77, 'icon' => 'o-calendar-days', 'path' => '/office/services/appointments', 'admin' => '/admin/appointments', 'class' => AppointmentRules::class, 'badge' => false, 'create' => false, 'model' => 'appointment'],
            ['label' => 'Licence keys', 'group' => 'Services', 'sort' => 7, 'order' => 113, 'icon' => 'o-key', 'path' => '/office/services/keys', 'admin' => '/admin/licence-keys', 'class' => LicenceKeyRules::class, 'badge' => false, 'create' => false, 'model' => 'licence key'],
            ['label' => 'Membership plans', 'group' => 'Services', 'sort' => 5, 'order' => 116, 'icon' => 'o-identification', 'path' => '/office/services/plans', 'admin' => '/admin/membership-plans', 'class' => MembershipPlanRules::class, 'badge' => false, 'create' => false, 'model' => 'membership plan'],
            ['label' => 'Memberships', 'group' => 'Services', 'sort' => 4, 'order' => 117, 'icon' => 'o-user-group', 'path' => '/office/services/memberships', 'admin' => '/admin/memberships', 'class' => MembershipRules::class, 'badge' => false, 'create' => false, 'model' => 'membership'],
            ['label' => 'Prepaid passes', 'group' => 'Services', 'sort' => 3, 'order' => 149, 'icon' => 'o-ticket', 'path' => '/office/services/passes', 'admin' => '/admin/service-passes', 'class' => ServicePassRules::class, 'badge' => false, 'create' => false, 'model' => 'service pass'],
        ];
    }

    public function archiveTypes(): array
    {
        return [MembershipPlan::class => ['membership plan', 'membership_plan', 'services.memberships', 'kept', false]];
    }

    public function saleLines(): array
    {
        return [ServiceSales::class];
    }

    public function saleSteps(): array
    {
        return [ServiceSales::class];
    }

    public function returnSteps(): array
    {
        return [ServiceSales::class];
    }

    public function tillCatalog(): array
    {
        return ['services' => ServicesCatalog::class];
    }

    public function receipt(): array
    {
        return ['licence_keys' => LicenceKeysOnReceipt::class];
    }

    public function productFields(): array
    {
        return ['pack' => PackField::class];
    }

    public function mergeMoves(): array
    {
        return ['customer' => [[Membership::class, 'customer_id', 'membership']]];
    }

    public function commands(): array
    {
        return [AppointmentRemindersCommand::class, BillMembershipsCommand::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('erp:appointment-reminders')->everyFiveMinutes()->withoutOverlapping(10);
        $schedule->command('erp:bill-memberships')->dailyAt('01:30')->withoutOverlapping(60); // head office only
    }

    public function demoLives(): array
    {
        return [ServicesDemoLife::class];
    }

    public function demoRanges(): array
    {
        return [ServicesDemoRange::class];
    }
}
