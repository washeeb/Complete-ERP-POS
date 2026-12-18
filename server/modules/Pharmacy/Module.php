<?php

namespace Modules\Pharmacy;

use App\Modules\Module as BaseModule;
use Illuminate\Console\Scheduling\Schedule;
use Modules\Pharmacy\Console\PharmacySignoffsCommand;
use Modules\Pharmacy\Console\RefillRemindersCommand;
use Modules\Pharmacy\Domain\NhisTender;
use Modules\Pharmacy\Domain\OnlinePrescriptions;
use Modules\Pharmacy\Domain\PharmacyDemo;
use Modules\Pharmacy\Domain\PharmacyDemoLife;
use Modules\Pharmacy\Domain\PharmacyDemoRange;
use Modules\Pharmacy\Domain\PharmacySales;
use Modules\Pharmacy\Domain\TillParts\HealthCheckChoices;
use Modules\Pharmacy\Domain\TillParts\IngredientsField;
use Modules\Pharmacy\Domain\TillParts\PatientFields;
use Modules\Pharmacy\Domain\TillParts\PatientRecordMerge;
use Modules\Pharmacy\Domain\TillParts\PatientRecordPart;
use Modules\Pharmacy\Domain\TillParts\PharmacyCatalog;
use Modules\Pharmacy\Domain\TillParts\SignoffCheck;
use Modules\Pharmacy\Models\Prescription;
use Modules\Pharmacy\Models\RefillReminder;
use Modules\Pharmacy\Office\Reports\PharmacyMarkdowns;
use Modules\Pharmacy\Office\Rules\ControlledDrugRegisterRules;
use Modules\Pharmacy\Office\Rules\DrugInteractionRules;
use Modules\Pharmacy\Office\Rules\HealthReadingsRules;
use Modules\Pharmacy\Office\Rules\MedicineSignoffsRules;
use Modules\Pharmacy\Office\Rules\NhisClaimRules;
use Modules\Pharmacy\Office\Rules\PharmacyMarkdownsRules;
use Modules\Pharmacy\Office\Rules\PrescriptionRules;
use Modules\Pharmacy\Office\Rules\RefillReminderRules;

/**
 * Pharmacy: prescription-only and controlled medicines (patient, prescription, pharmacist's approval), drug interactions,
 * NHIS at the till and its claims, health checks at the counter, refill reminders, medicine sales to sign off, the
 * controlled-drug register and near-expiry markdowns. Shared and staying shared: near-expiry markdowns themselves
 * (Grocery uses them too), batches and expiry, the medicine fields on a product (schedule, NHIS price, dosage) and the
 * pharmacy settings.
 */
final class Module extends BaseModule
{
    public function menu(): array
    {
        return [
            ['label' => 'Controlled-drug register', 'group' => 'Pharmacy', 'sort' => 3, 'order' => 14, 'icon' => 'o-lock-closed', 'path' => '/office/controlled-drug-register', 'admin' => '/admin/controlled-drug-register', 'class' => ControlledDrugRegisterRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Health checks', 'group' => 'Pharmacy', 'sort' => 30, 'order' => 26, 'icon' => 'o-heart', 'path' => '/office/health-checks', 'admin' => '/admin/health-checks', 'class' => HealthReadingsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Sales to sign off', 'group' => 'Pharmacy', 'sort' => 4, 'order' => 37, 'icon' => 'o-clipboard-document-check', 'path' => '/office/medicine-signoffs', 'admin' => '/admin/medicine-signoffs', 'class' => MedicineSignoffsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Near-expiry markdowns', 'group' => 'Pharmacy', 'sort' => 5, 'order' => 43, 'icon' => 'o-receipt-percent', 'path' => '/office/pharmacy/markdowns', 'admin' => '/admin/pharmacy/markdowns', 'class' => PharmacyMarkdownsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Drug interactions', 'group' => 'Pharmacy', 'sort' => 2, 'order' => 97, 'icon' => 'o-exclamation-triangle', 'path' => '/office/drug-interactions', 'admin' => '/admin/drug-interactions', 'class' => DrugInteractionRules::class, 'badge' => false, 'create' => false, 'model' => 'interaction'],
            ['label' => 'NHIS claims', 'group' => 'Pharmacy', 'sort' => 4, 'order' => 123, 'icon' => 'o-shield-check', 'path' => '/office/nhis-claims', 'admin' => '/admin/nhis-claims', 'class' => NhisClaimRules::class, 'badge' => false, 'create' => false, 'model' => 'NHIS claim'],
            ['label' => 'Prescriptions', 'group' => 'Pharmacy', 'sort' => 1, 'order' => 126, 'icon' => 'o-clipboard-document-list', 'path' => '/office/prescriptions', 'admin' => '/admin/prescriptions', 'class' => PrescriptionRules::class, 'badge' => false, 'create' => false, 'model' => 'prescription'],
            ['label' => 'Refill reminders', 'group' => 'Pharmacy', 'sort' => 5, 'order' => 135, 'icon' => 'o-bell-alert', 'path' => '/office/refill-reminders', 'admin' => '/admin/refill-reminders', 'class' => RefillReminderRules::class, 'badge' => false, 'create' => false, 'model' => 'refill reminder'],
        ];
    }

    public function search(): array
    {
        return [
            ['prescriptions', Prescription::class, PrescriptionRules::class, 'number', ['number', 'reference', 'customer.name'], ['customer'], 'prescriptions', [true, false], true,
                fn ($r) => ['Patient' => $r->customer?->name, 'Prescriber' => $r->prescriber_name]],
        ];
    }

    public function saleLines(): array
    {
        return [PharmacySales::class];
    }

    public function onlineOrderChecks(): array
    {
        return [OnlinePrescriptions::class];
    }

    public function saleRules(): array
    {
        return [PharmacySales::class];
    }

    public function tenderChecks(): array
    {
        return ['nhis' => NhisTender::class];
    }

    public function tillCatalog(): array
    {
        return ['pharmacy' => PharmacyCatalog::class];
    }

    public function tillCustomers(): array
    {
        return [PatientFields::class];
    }

    public function dayCloseChecks(): array
    {
        return [SignoffCheck::class];
    }

    public function productFields(): array
    {
        return ['active_ingredients' => IngredientsField::class];
    }

    public function productChoices(): array
    {
        return ['readings' => HealthCheckChoices::class];
    }

    public function customerParts(): array
    {
        return ['patient' => PatientRecordPart::class];
    }

    public function mergeMoves(): array
    {
        return ['customer' => [[RefillReminder::class, 'customer_id', 'refill reminder']]];
    }

    public function mergeSteps(): array
    {
        return ['customer' => [PatientRecordMerge::class]];
    }

    public function markdownPages(): array
    {
        return ['pharmacy' => [PharmacyMarkdowns::class, PharmacyMarkdownsRules::class]];
    }

    public function demoParts(): array
    {
        return [PharmacyDemo::class];
    }

    public function demoLives(): array
    {
        return [PharmacyDemoLife::class];
    }

    public function demoRanges(): array
    {
        return [PharmacyDemoRange::class];
    }

    public function commands(): array
    {
        return [PharmacySignoffsCommand::class, RefillRemindersCommand::class];
    }

    public function schedule(Schedule $schedule): void
    {
        $schedule->command('erp:refill-reminders')->everyFifteenMinutes()->withoutOverlapping(30); // customers' medicines running out (head office)
        $schedule->command('erp:pharmacy-signoffs')->dailyAt('19:00')->withoutOverlapping(30); // medicine sales without a pharmacist: reminder or summary
    }
}
