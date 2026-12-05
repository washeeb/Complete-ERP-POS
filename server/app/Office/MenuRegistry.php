<?php

namespace App\Office;

use App\Office\Rules\AccessRequestRules;
use App\Office\Rules\AccessReviewRules;
use App\Office\Rules\AccountingExportRules;
use App\Office\Rules\AccountRules;
use App\Office\Rules\AgedPayablesRules;
use App\Office\Rules\AgedReceivablesRules;
use App\Office\Rules\AiAlertRules;
use App\Office\Rules\AiRequestRules;
use App\Office\Rules\AlterationRules;
use App\Office\Rules\ApiClientRules;
use App\Office\Rules\AppointmentRules;
use App\Office\Rules\AuditEventRules;
use App\Office\Rules\BackupsRules;
use App\Office\Rules\BankAccountRules;
use App\Office\Rules\BatchesExpiryRules;
use App\Office\Rules\BinRules;
use App\Office\Rules\BomRules;
use App\Office\Rules\BranchRules;
use App\Office\Rules\BrandingRules;
use App\Office\Rules\BrandRules;
use App\Office\Rules\BudgetsRules;
use App\Office\Rules\CashDeskRules;
use App\Office\Rules\CashSetupRules;
use App\Office\Rules\CategoryRules;
use App\Office\Rules\CloseDayRules;
use App\Office\Rules\CommissionReportRules;
use App\Office\Rules\CompanyWideAccessRules;
use App\Office\Rules\ComputerRules;
use App\Office\Rules\ConsignmentToPayRules;
use App\Office\Rules\ControlledDrugRegisterRules;
use App\Office\Rules\CopilotRules;
use App\Office\Rules\CrmCampaignRules;
use App\Office\Rules\CrmDealRules;
use App\Office\Rules\CrmFollowUpsRules;
use App\Office\Rules\CrmLeadRules;
use App\Office\Rules\CrmPipelineRules;
use App\Office\Rules\CrmStageRules;
use App\Office\Rules\CustomerOrderRules;
use App\Office\Rules\CustomerPaymentRules;
use App\Office\Rules\CustomerRules;
use App\Office\Rules\CustomerScreenRules;
use App\Office\Rules\DashboardRules;
use App\Office\Rules\DeviceRules;
use App\Office\Rules\DiningOrderRules;
use App\Office\Rules\DiningTableRules;
use App\Office\Rules\DirectPurchaseRules;
use App\Office\Rules\DistributionReportRules;
use App\Office\Rules\DrugInteractionRules;
use App\Office\Rules\EmployeeLoanRules;
use App\Office\Rules\EmployeeRules;
use App\Office\Rules\EntryFindingRules;
use App\Office\Rules\EstimatedCostsRules;
use App\Office\Rules\ExpenseClaimRules;
use App\Office\Rules\ExpiryReturnsRules;
use App\Office\Rules\FinancialReportsRules;
use App\Office\Rules\FiscalPeriodRules;
use App\Office\Rules\FiscalSubmissionRules;
use App\Office\Rules\FixedAssetRules;
use App\Office\Rules\GoLiveRules;
use App\Office\Rules\GoodsReceiptRules;
use App\Office\Rules\GroceryMarkdownsRules;
use App\Office\Rules\HealthReadingsRules;
use App\Office\Rules\ImportDataRules;
use App\Office\Rules\IncomeControlRules;
use App\Office\Rules\IndustryRules;
use App\Office\Rules\InsightsRules;
use App\Office\Rules\IntegrationsRules;
use App\Office\Rules\InvoiceRules;
use App\Office\Rules\IotAlarmsRules;
use App\Office\Rules\IotCloudsRules;
use App\Office\Rules\IotSensorRules;
use App\Office\Rules\ItActivityRules;
use App\Office\Rules\JournalEntryRules;
use App\Office\Rules\KitchenStationRules;
use App\Office\Rules\LandedCostRules;
use App\Office\Rules\LeaveRequestRules;
use App\Office\Rules\LegalEntityRules;
use App\Office\Rules\LicenceKeyRules;
use App\Office\Rules\LicenseRules;
use App\Office\Rules\MaintenanceAssetRules;
use App\Office\Rules\MaintenanceOrderRules;
use App\Office\Rules\ManageModulesRules;
use App\Office\Rules\ManageSettingsRules;
use App\Office\Rules\MedicineSignoffsRules;
use App\Office\Rules\MembershipPlanRules;
use App\Office\Rules\MembershipRules;
use App\Office\Rules\MessageRules;
use App\Office\Rules\MessageTemplateRules;
use App\Office\Rules\MessagingSetupRules;
use App\Office\Rules\ModifierGroupRules;
use App\Office\Rules\MomoChargeRules;
use App\Office\Rules\MoneyTransferRules;
use App\Office\Rules\MyDayRules;
use App\Office\Rules\MyHrRules;
use App\Office\Rules\MyTimeRules;
use App\Office\Rules\NhisClaimRules;
use App\Office\Rules\OfficeReturnRules;
use App\Office\Rules\OwnerTodayRules;
use App\Office\Rules\PayrollRunRules;
use App\Office\Rules\PharmacyMarkdownsRules;
use App\Office\Rules\PossibleDuplicatesRules;
use App\Office\Rules\PrescriptionRules;
use App\Office\Rules\PriceListExportRules;
use App\Office\Rules\PriceListRules;
use App\Office\Rules\PricesToReviewRules;
use App\Office\Rules\PricingRuleRules;
use App\Office\Rules\ProductionPlanningRules;
use App\Office\Rules\ProductRules;
use App\Office\Rules\ProjectRatesRules;
use App\Office\Rules\ProjectRules;
use App\Office\Rules\PromotionRules;
use App\Office\Rules\PurchaseAgreementRules;
use App\Office\Rules\PurchaseOrderRules;
use App\Office\Rules\PurchaseRequestRules;
use App\Office\Rules\RefillReminderRules;
use App\Office\Rules\ReorderRuleRules;
use App\Office\Rules\ReorderSuggestionsRules;
use App\Office\Rules\RepairJobRules;
use App\Office\Rules\ReportBuilderRules;
use App\Office\Rules\RepTargetRules;
use App\Office\Rules\ReservationRules;
use App\Office\Rules\RestaurantReportRules;
use App\Office\Rules\ReturnsReportRules;
use App\Office\Rules\ReviewItemRules;
use App\Office\Rules\RfqRules;
use App\Office\Rules\RoleRules;
use App\Office\Rules\SaleRules;
use App\Office\Rules\SalesChannelRules;
use App\Office\Rules\SalesOrderRules;
use App\Office\Rules\SalesRouteRules;
use App\Office\Rules\SavedReportRules;
use App\Office\Rules\ScaleItemsRules;
use App\Office\Rules\SerialNumberRules;
use App\Office\Rules\ServiceLevelsRules;
use App\Office\Rules\ServicePassRules;
use App\Office\Rules\SetupWizardRules;
use App\Office\Rules\SharedProductsRules;
use App\Office\Rules\ShiftRules;
use App\Office\Rules\ShrinkReportRules;
use App\Office\Rules\SlowStockRules;
use App\Office\Rules\SpendAnalyticsRules;
use App\Office\Rules\StaffCalendarRules;
use App\Office\Rules\StaffCardsRules;
use App\Office\Rules\StockAdjustmentRules;
use App\Office\Rules\StockCostRunRules;
use App\Office\Rules\StockCountRules;
use App\Office\Rules\StockLevelRules;
use App\Office\Rules\StockMovementRules;
use App\Office\Rules\StockRequestRules;
use App\Office\Rules\StockTransferRules;
use App\Office\Rules\StoredValueRules;
use App\Office\Rules\StyleReportRules;
use App\Office\Rules\StyleRules;
use App\Office\Rules\SuggestedLevelsRules;
use App\Office\Rules\SupplierBillRules;
use App\Office\Rules\SupplierInvoiceRules;
use App\Office\Rules\SupplierPaymentRules;
use App\Office\Rules\SupplierReturnRules;
use App\Office\Rules\SupplierRules;
use App\Office\Rules\SupportAccessGrantRules;
use App\Office\Rules\SupportConsoleRules;
use App\Office\Rules\SupportReportRules;
use App\Office\Rules\SyncPeerRules;
use App\Office\Rules\SystemHealthRules;
use App\Office\Rules\TaxGroupRules;
use App\Office\Rules\TaxRateRules;
use App\Office\Rules\TemperatureLogRules;
use App\Office\Rules\TicketRules;
use App\Office\Rules\TillDrawerEventRules;
use App\Office\Rules\TillFavouritesRules;
use App\Office\Rules\TillRequestsRules;
use App\Office\Rules\TimeApprovalsRules;
use App\Office\Rules\TimesheetsRules;
use App\Office\Rules\UomRules;
use App\Office\Rules\UserRules;
use App\Office\Rules\VanRules;
use App\Office\Rules\VanSettlementRules;
use App\Office\Rules\VisitRules;
use App\Office\Rules\WaybillRules;
use App\Office\Rules\WhatsappOrderRules;
use App\Office\Rules\WithholdingTaxReturnRules;
use App\Office\Rules\WorkCentreRules;
use App\Office\Rules\WorkOrderRules;
use App\Support\Ui\ServiceUi;

/**
 * The new back office's own menu (classic removal, part 1, owner 2026-12-02): every page, its tab section, order,
 * icon and address, without asking the classic panel's navigation. Generated once from the classic registrations;
 * edit it by hand from now on. Who may see each page is still asked of its classic class (`class`), until part 3
 * moves those rules into the new back office.
 */
final class MenuRegistry
{
    /** @return list<array{label: string|\Closure(): string, group: string, sort: ?int, order: int, icon: ?string, path: string, admin: string, class: class-string, badge: bool, create: bool, model: ?string}> */
    public static function items(): array
    {
        return [
            ['label' => 'Who can do what', 'group' => 'People & access', 'sort' => 3, 'order' => 0, 'icon' => 'o-shield-exclamation', 'path' => '/office/who-can-do-what', 'admin' => '/admin/access-review', 'class' => AccessReviewRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Export to QuickBooks / Xero / Sage', 'group' => 'Finance', 'sort' => 90, 'order' => 1, 'icon' => 'o-arrow-up-on-square-stack', 'path' => '/office/accounting-export', 'admin' => '/admin/accounting-export', 'class' => AccountingExportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Aged payables', 'group' => 'Finance', 'sort' => 12, 'order' => 2, 'icon' => 'o-clock', 'path' => '/office/aged-payables', 'admin' => '/admin/aged-payables', 'class' => AgedPayablesRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Aged receivables', 'group' => 'Sales', 'sort' => 4, 'order' => 3, 'icon' => 'o-clock', 'path' => '/office/aged-receivables', 'admin' => '/admin/aged-receivables', 'class' => AgedReceivablesRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Backups', 'group' => 'System', 'sort' => 6, 'order' => 4, 'icon' => 'o-circle-stack', 'path' => '/office/backups', 'admin' => '/admin/backups', 'class' => BackupsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Batches & expiry', 'group' => 'Stock', 'sort' => 6, 'order' => 5, 'icon' => 'o-calendar', 'path' => '/office/batches', 'admin' => '/admin/batches-expiry', 'class' => BatchesExpiryRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Branding', 'group' => 'Company', 'sort' => null, 'order' => 6, 'icon' => 'o-swatch', 'path' => '/office/branding', 'admin' => '/admin/branding', 'class' => BrandingRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Budgets', 'group' => 'Finance', 'sort' => 3, 'order' => 7, 'icon' => 'o-calculator', 'path' => '/office/budgets', 'admin' => '/admin/budgets', 'class' => BudgetsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Cash desk', 'group' => 'Cash', 'sort' => 1, 'order' => 8, 'icon' => 'o-banknotes', 'path' => '/office/cash-desk', 'admin' => '/admin/cash-desk', 'class' => CashDeskRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Shifts and vaults', 'group' => 'Cash', 'sort' => 3, 'order' => 9, 'icon' => 'o-cog-6-tooth', 'path' => '/office/cash-setup', 'admin' => '/admin/cash-setup', 'class' => CashSetupRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Close the day', 'group' => 'Cash', 'sort' => 0, 'order' => 10, 'icon' => 'o-check-badge', 'path' => '/office/close-day', 'admin' => '/admin/cash/close-day', 'class' => CloseDayRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Commissions', 'group' => 'Services', 'sort' => 6, 'order' => 11, 'icon' => 'o-banknotes', 'path' => '/office/services/commissions', 'admin' => '/admin/commissions', 'class' => CommissionReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Company-wide access', 'group' => 'People & access', 'sort' => 30, 'order' => 12, 'icon' => 'o-globe-alt', 'path' => '/office/company-wide-access', 'admin' => '/admin/company-wide-access', 'class' => CompanyWideAccessRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Consignment to pay', 'group' => 'Purchasing', 'sort' => 4, 'order' => 13, 'icon' => 'o-hand-raised', 'path' => '/office/consignment-to-pay', 'admin' => '/admin/consignment-to-pay', 'class' => ConsignmentToPayRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Controlled-drug register', 'group' => 'Pharmacy', 'sort' => 3, 'order' => 14, 'icon' => 'o-lock-closed', 'path' => '/office/controlled-drug-register', 'admin' => '/admin/controlled-drug-register', 'class' => ControlledDrugRegisterRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Ask your business', 'group' => 'Insights', 'sort' => 0, 'order' => 15, 'icon' => 'o-chat-bubble-left-right', 'path' => '/office/ask', 'admin' => '/admin/copilot', 'class' => CopilotRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Follow-ups', 'group' => 'CRM', 'sort' => 4, 'order' => 16, 'icon' => 'o-bell-alert', 'path' => '/office/crm/follow-ups', 'admin' => '/admin/crm-follow-ups', 'class' => CrmFollowUpsRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Pipeline', 'group' => 'CRM', 'sort' => 1, 'order' => 17, 'icon' => 'o-view-columns', 'path' => '/office/crm/pipeline', 'admin' => '/admin/crm-pipeline', 'class' => CrmPipelineRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Customer screen', 'group' => 'Sales', 'sort' => 5, 'order' => 18, 'icon' => 'o-tv', 'path' => '/office/customer-screen', 'admin' => '/admin/customer-screen', 'class' => CustomerScreenRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Dashboard', 'group' => '', 'sort' => -2, 'order' => 19, 'icon' => 'home', 'path' => '/office/', 'admin' => '/admin', 'class' => DashboardRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Rep performance', 'group' => 'Distribution', 'sort' => 6, 'order' => 20, 'icon' => 'o-presentation-chart-bar', 'path' => '/office/distribution/performance', 'admin' => '/admin/rep-performance', 'class' => DistributionReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Estimated costs', 'group' => 'Stock', 'sort' => 61, 'order' => 21, 'icon' => 'o-scale', 'path' => '/office/estimated-costs', 'admin' => '/admin/estimated-costs', 'class' => EstimatedCostsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Expiry & returns', 'group' => 'Stock', 'sort' => 7, 'order' => 22, 'icon' => 'o-archive-box-x-mark', 'path' => '/office/expiry', 'admin' => '/admin/expiry-returns', 'class' => ExpiryReturnsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Reports', 'group' => 'Finance', 'sort' => 1, 'order' => 23, 'icon' => 'o-presentation-chart-line', 'path' => '/office/financial-reports', 'admin' => '/admin/financial-reports', 'class' => FinancialReportsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Go-live', 'group' => 'System', 'sort' => 2, 'order' => 24, 'icon' => 'o-rocket-launch', 'path' => '/office/go-live', 'admin' => '/admin/go-live', 'class' => GoLiveRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Markdowns', 'group' => 'Grocery', 'sort' => 1, 'order' => 25, 'icon' => 'o-receipt-percent', 'path' => '/office/grocery/markdowns', 'admin' => '/admin/grocery/markdowns', 'class' => GroceryMarkdownsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Health checks', 'group' => 'Pharmacy', 'sort' => 30, 'order' => 26, 'icon' => 'o-heart', 'path' => '/office/health-checks', 'admin' => '/admin/health-checks', 'class' => HealthReadingsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Import data (CSV / Excel)', 'group' => 'System', 'sort' => 3, 'order' => 27, 'icon' => 'o-arrow-up-tray', 'path' => '/office/import', 'admin' => '/admin/import-data', 'class' => ImportDataRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Income control', 'group' => 'Cash', 'sort' => 2, 'order' => 28, 'icon' => 'o-scale', 'path' => '/office/income-control', 'admin' => '/admin/income-control', 'class' => IncomeControlRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Insights', 'group' => 'Insights', 'sort' => 1, 'order' => 29, 'icon' => 'o-light-bulb', 'path' => '/office/insights', 'admin' => '/admin/insights', 'class' => InsightsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Integrations', 'group' => 'System', 'sort' => 5, 'order' => 30, 'icon' => 'o-puzzle-piece', 'path' => '/office/integrations', 'admin' => '/admin/integrations', 'class' => IntegrationsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Alarms', 'group' => 'Sensors', 'sort' => 2, 'order' => 31, 'icon' => 'o-bell-alert', 'path' => '/office/sensors/alarms', 'admin' => '/admin/iot-alarms', 'class' => IotAlarmsRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Sensor clouds', 'group' => 'Sensors', 'sort' => 4, 'order' => 32, 'icon' => 'o-cloud', 'path' => '/office/sensors/clouds', 'admin' => '/admin/iot-clouds', 'class' => IotCloudsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'IT and support activity', 'group' => 'People & access', 'sort' => 4, 'order' => 33, 'icon' => 'o-eye', 'path' => '/office/it-activity', 'admin' => '/admin/it-activity', 'class' => ItActivityRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Licence', 'group' => 'System', 'sort' => 90, 'order' => 34, 'icon' => 'o-key', 'path' => '/office/licence', 'admin' => '/admin/licence', 'class' => LicenseRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Modules', 'group' => 'System', 'sort' => 2, 'order' => 35, 'icon' => 'o-puzzle-piece', 'path' => '/office/modules', 'admin' => '/admin/manage-modules', 'class' => ManageModulesRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Settings', 'group' => 'System', 'sort' => 3, 'order' => 36, 'icon' => 'o-cog-6-tooth', 'path' => '/office/settings', 'admin' => '/admin/manage-settings', 'class' => ManageSettingsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Sales to sign off', 'group' => 'Pharmacy', 'sort' => 4, 'order' => 37, 'icon' => 'o-clipboard-document-check', 'path' => '/office/medicine-signoffs', 'admin' => '/admin/medicine-signoffs', 'class' => MedicineSignoffsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Messaging', 'group' => 'System', 'sort' => 4, 'order' => 38, 'icon' => 'o-chat-bubble-bottom-center-text', 'path' => '/office/messaging', 'admin' => '/admin/messaging', 'class' => MessagingSetupRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'My day', 'group' => 'Stock', 'sort' => 0, 'order' => 39, 'icon' => 'o-sun', 'path' => '/office/my-day', 'admin' => '/admin/stock/my-day', 'class' => MyDayRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'My leave & payslips', 'group' => 'HR & payroll', 'sort' => 9, 'order' => 40, 'icon' => 'o-user-circle', 'path' => '/office/my-hr', 'admin' => '/admin/my-hr', 'class' => MyHrRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'My time', 'group' => 'Projects', 'sort' => 2, 'order' => 41, 'icon' => 'o-clock', 'path' => '/office/my-time', 'admin' => '/admin/my-time', 'class' => MyTimeRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Today', 'group' => '', 'sort' => -10, 'order' => 42, 'icon' => 'o-device-phone-mobile', 'path' => '/office/today', 'admin' => '/admin/today', 'class' => OwnerTodayRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Near-expiry markdowns', 'group' => 'Pharmacy', 'sort' => 5, 'order' => 43, 'icon' => 'o-receipt-percent', 'path' => '/office/pharmacy/markdowns', 'admin' => '/admin/pharmacy/markdowns', 'class' => PharmacyMarkdownsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Possible duplicates', 'group' => 'System', 'sort' => 4, 'order' => 44, 'icon' => 'o-document-duplicate', 'path' => '/office/duplicates', 'admin' => '/admin/duplicates', 'class' => PossibleDuplicatesRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Price list', 'group' => 'Pricing & tax', 'sort' => 2, 'order' => 45, 'icon' => 'o-list-bullet', 'path' => '/office/price-list', 'admin' => '/admin/price-list', 'class' => PriceListExportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Prices to review', 'group' => 'Pricing & tax', 'sort' => 3, 'order' => 46, 'icon' => 'o-scale', 'path' => '/office/prices-to-review', 'admin' => '/admin/prices-to-review', 'class' => PricesToReviewRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Production planning (MRP)', 'group' => 'Manufacturing', 'sort' => 3, 'order' => 47, 'icon' => 'o-calculator', 'path' => '/office/manufacturing/planning', 'admin' => '/admin/production-planning', 'class' => ProductionPlanningRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Hourly rates', 'group' => 'Projects', 'sort' => 5, 'order' => 48, 'icon' => 'o-currency-dollar', 'path' => '/office/project-rates', 'admin' => '/admin/project-rates', 'class' => ProjectRatesRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'What to order', 'group' => 'Purchasing', 'sort' => 5, 'order' => 49, 'icon' => 'o-light-bulb', 'path' => '/office/what-to-order', 'admin' => '/admin/reorder-suggestions', 'class' => ReorderSuggestionsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Report builder', 'group' => 'Reports', 'sort' => 1, 'order' => 50, 'icon' => 'o-presentation-chart-line', 'path' => '/office/report-builder', 'admin' => '/admin/report-builder', 'class' => ReportBuilderRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Tips & voids', 'group' => 'Restaurant', 'sort' => 5, 'order' => 51, 'icon' => 'o-chart-bar', 'path' => '/office/restaurant/tips-voids', 'admin' => '/admin/restaurant-report', 'class' => RestaurantReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Returns', 'group' => 'Sales', 'sort' => 40, 'order' => 52, 'icon' => 'o-receipt-refund', 'path' => '/office/returns', 'admin' => '/admin/returns', 'class' => ReturnsReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Scale items', 'group' => 'Grocery', 'sort' => 2, 'order' => 53, 'icon' => 'o-scale', 'path' => '/office/scale-items', 'admin' => '/admin/grocery/scale-items', 'class' => ScaleItemsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Deadlines', 'group' => 'Service desk', 'sort' => 3, 'order' => 54, 'icon' => 'o-clock', 'path' => '/office/service-levels', 'admin' => '/admin/service-levels', 'class' => ServiceLevelsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Set up your company', 'group' => '', 'sort' => null, 'order' => 55, 'icon' => 'o-sparkles', 'path' => '/office/setup-wizard', 'admin' => '/admin/setup-wizard', 'class' => SetupWizardRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Shared products', 'group' => 'Catalog', 'sort' => 12, 'order' => 56, 'icon' => 'o-arrows-right-left', 'path' => '/office/shared-products', 'admin' => '/admin/shared-products', 'class' => SharedProductsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Shrink', 'group' => 'Stock', 'sort' => 7, 'order' => 57, 'icon' => 'o-arrow-trending-down', 'path' => '/office/shrink', 'admin' => '/admin/shrink-report', 'class' => ShrinkReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Slow & dead stock', 'group' => 'Stock', 'sort' => 8, 'order' => 58, 'icon' => 'o-archive-box', 'path' => '/office/slow-stock', 'admin' => '/admin/stock/slow-stock', 'class' => SlowStockRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Spend analytics', 'group' => 'Purchasing', 'sort' => 9, 'order' => 59, 'icon' => 'o-chart-pie', 'path' => '/office/spend-analytics', 'admin' => '/admin/spend-analytics', 'class' => SpendAnalyticsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Staff calendar', 'group' => 'Services', 'sort' => 1, 'order' => 60, 'icon' => 'o-table-cells', 'path' => '/office/services/calendar', 'admin' => '/admin/staff-calendar', 'class' => StaffCalendarRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Staff cards', 'group' => 'People & access', 'sort' => 5, 'order' => 61, 'icon' => 'o-identification', 'path' => '/office/staff-cards', 'admin' => '/admin/staff-cards', 'class' => StaffCardsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Sell-through & consignment', 'group' => 'Fashion', 'sort' => 3, 'order' => 62, 'icon' => 'o-chart-pie', 'path' => '/office/fashion/sell-through', 'admin' => '/admin/fashion-report', 'class' => StyleReportRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Suggested levels', 'group' => 'Purchasing', 'sort' => 6, 'order' => 63, 'icon' => 'o-sparkles', 'path' => '/office/suggested-levels', 'admin' => '/admin/suggested-levels', 'class' => SuggestedLevelsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Health', 'group' => 'System', 'sort' => 5, 'order' => 64, 'icon' => 'o-heart', 'path' => '/office/system-health', 'admin' => '/admin/health', 'class' => SystemHealthRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Temperature log', 'group' => 'Sensors', 'sort' => 3, 'order' => 65, 'icon' => 'o-document-chart-bar', 'path' => '/office/sensors/log', 'admin' => '/admin/temperature-log', 'class' => TemperatureLogRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Till favourites', 'group' => 'Sales', 'sort' => 4, 'order' => 66, 'icon' => 'o-squares-2x2', 'path' => '/office/till-favourites', 'admin' => '/admin/till-favourites', 'class' => TillFavouritesRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Till requests', 'group' => 'Sales', 'sort' => 3, 'order' => 67, 'icon' => 'o-hand-raised', 'path' => '/office/till-requests', 'admin' => '/admin/till-requests', 'class' => TillRequestsRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Time to approve', 'group' => 'Projects', 'sort' => 3, 'order' => 68, 'icon' => 'o-check-badge', 'path' => '/office/time-approvals', 'admin' => '/admin/time-approvals', 'class' => TimeApprovalsRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Timesheets', 'group' => 'HR & payroll', 'sort' => 2, 'order' => 69, 'icon' => 'o-clock', 'path' => '/office/timesheets', 'admin' => '/admin/timesheets', 'class' => TimesheetsRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Withholding tax', 'group' => 'Finance', 'sort' => 13, 'order' => 70, 'icon' => 'o-receipt-percent', 'path' => '/office/withholding-tax', 'admin' => '/admin/withholding-tax-return', 'class' => WithholdingTaxReturnRules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Access requests', 'group' => 'People & access', 'sort' => 2, 'order' => 71, 'icon' => 'o-hand-raised', 'path' => '/office/access-requests', 'admin' => '/admin/access-requests', 'class' => AccessRequestRules::class, 'badge' => true, 'create' => false, 'model' => 'access request'],
            ['label' => 'Chart of accounts', 'group' => 'Finance', 'sort' => 5, 'order' => 72, 'icon' => 'o-list-bullet', 'path' => '/office/accounts', 'admin' => '/admin/accounts', 'class' => AccountRules::class, 'badge' => false, 'create' => false, 'model' => 'account'],
            ['label' => 'Alerts', 'group' => 'Insights', 'sort' => 2, 'order' => 73, 'icon' => 'o-bell-alert', 'path' => '/office/alerts', 'admin' => '/admin/alerts', 'class' => AiAlertRules::class, 'badge' => true, 'create' => false, 'model' => 'alert'],
            ['label' => 'AI usage log', 'group' => 'Insights', 'sort' => 9, 'order' => 74, 'icon' => 'o-cpu-chip', 'path' => '/office/ai-usage', 'admin' => '/admin/ai-usage', 'class' => AiRequestRules::class, 'badge' => false, 'create' => false, 'model' => 'AI request'],
            ['label' => 'Alterations', 'group' => 'Fashion', 'sort' => 2, 'order' => 75, 'icon' => 'o-scissors', 'path' => '/office/fashion/alterations', 'admin' => '/admin/alterations', 'class' => AlterationRules::class, 'badge' => false, 'create' => false, 'model' => 'alteration'],
            ['label' => 'API clients', 'group' => 'System', 'sort' => 8, 'order' => 76, 'icon' => 'o-key', 'path' => '/office/api-clients', 'admin' => '/admin/api-clients', 'class' => ApiClientRules::class, 'badge' => false, 'create' => false, 'model' => 'API client'],
            ['label' => 'Appointments', 'group' => 'Services', 'sort' => 2, 'order' => 77, 'icon' => 'o-calendar-days', 'path' => '/office/services/appointments', 'admin' => '/admin/appointments', 'class' => AppointmentRules::class, 'badge' => false, 'create' => false, 'model' => 'appointment'],
            ['label' => 'Audit log', 'group' => 'System', 'sort' => 9, 'order' => 78, 'icon' => 'o-finger-print', 'path' => '/office/audit-log', 'admin' => '/admin/audit-events', 'class' => AuditEventRules::class, 'badge' => false, 'create' => false, 'model' => 'audit event'],
            ['label' => 'Bank & cash', 'group' => 'Finance', 'sort' => 6, 'order' => 79, 'icon' => 'o-building-library', 'path' => '/office/bank-accounts', 'admin' => '/admin/bank-accounts', 'class' => BankAccountRules::class, 'badge' => false, 'create' => false, 'model' => 'bank or cash account'],
            ['label' => 'Bins', 'group' => 'Stock', 'sort' => 5, 'order' => 80, 'icon' => 'o-squares-2x2', 'path' => '/office/bins', 'admin' => '/admin/bins', 'class' => BinRules::class, 'badge' => false, 'create' => false, 'model' => 'bin'],
            ['label' => 'Bills of materials', 'group' => 'Manufacturing', 'sort' => 2, 'order' => 81, 'icon' => 'o-rectangle-stack', 'path' => '/office/manufacturing/boms', 'admin' => '/admin/boms', 'class' => BomRules::class, 'badge' => false, 'create' => true, 'model' => 'bill of materials'],
            ['label' => 'Branches', 'group' => 'Company', 'sort' => 1, 'order' => 82, 'icon' => 'o-building-storefront', 'path' => '/office/branches', 'admin' => '/admin/branches', 'class' => BranchRules::class, 'badge' => false, 'create' => true, 'model' => 'branch'],
            ['label' => 'Brands', 'group' => 'Catalog', 'sort' => 3, 'order' => 83, 'icon' => 'o-tag', 'path' => '/office/brands', 'admin' => '/admin/brands', 'class' => BrandRules::class, 'badge' => false, 'create' => false, 'model' => 'brand'],
            ['label' => 'Categories', 'group' => 'Catalog', 'sort' => 2, 'order' => 84, 'icon' => 'o-folder', 'path' => '/office/categories', 'admin' => '/admin/categories', 'class' => CategoryRules::class, 'badge' => false, 'create' => false, 'model' => 'category'],
            ['label' => 'Computers', 'group' => 'System', 'sort' => 6, 'order' => 85, 'icon' => 'o-computer-desktop', 'path' => '/office/computers', 'admin' => '/admin/computers', 'class' => ComputerRules::class, 'badge' => false, 'create' => false, 'model' => 'computer'],
            ['label' => 'Campaigns', 'group' => 'CRM', 'sort' => 5, 'order' => 86, 'icon' => 'o-megaphone', 'path' => '/office/crm/campaigns', 'admin' => '/admin/crm-campaigns', 'class' => CrmCampaignRules::class, 'badge' => false, 'create' => true, 'model' => 'campaign'],
            ['label' => 'Deals', 'group' => 'CRM', 'sort' => 3, 'order' => 87, 'icon' => 'o-briefcase', 'path' => '/office/crm/deals', 'admin' => '/admin/crm-deals', 'class' => CrmDealRules::class, 'badge' => false, 'create' => true, 'model' => 'deal'],
            ['label' => 'Leads', 'group' => 'CRM', 'sort' => 2, 'order' => 88, 'icon' => 'o-user-plus', 'path' => '/office/crm/leads', 'admin' => '/admin/crm-leads', 'class' => CrmLeadRules::class, 'badge' => false, 'create' => true, 'model' => 'lead'],
            ['label' => 'Pipeline stages', 'group' => 'CRM', 'sort' => 6, 'order' => 89, 'icon' => 'o-adjustments-horizontal', 'path' => '/office/crm/stages', 'admin' => '/admin/crm-stages', 'class' => CrmStageRules::class, 'badge' => false, 'create' => false, 'model' => 'stage'],
            ['label' => 'Quotes & orders', 'group' => 'Sales', 'sort' => 1, 'order' => 90, 'icon' => 'o-document-currency-dollar', 'path' => '/office/customer-orders', 'admin' => '/admin/customer-orders', 'class' => CustomerOrderRules::class, 'badge' => true, 'create' => true, 'model' => 'quotation'],
            ['label' => 'Payments received', 'group' => 'Sales', 'sort' => 3, 'order' => 91, 'icon' => 'o-banknotes', 'path' => '/office/customer-payments', 'admin' => '/admin/customer-payments', 'class' => CustomerPaymentRules::class, 'badge' => false, 'create' => false, 'model' => 'customer payment'],
            ['label' => 'Customers', 'group' => 'Sales', 'sort' => 0, 'order' => 92, 'icon' => 'o-user-group', 'path' => '/office/customers', 'admin' => '/admin/customers', 'class' => CustomerRules::class, 'badge' => false, 'create' => true, 'model' => 'customer'],
            ['label' => 'Devices', 'group' => 'System', 'sort' => 1, 'order' => 93, 'icon' => 'o-computer-desktop', 'path' => '/office/devices', 'admin' => '/admin/devices', 'class' => DeviceRules::class, 'badge' => false, 'create' => true, 'model' => 'device'],
            ['label' => 'Bills', 'group' => 'Restaurant', 'sort' => 1, 'order' => 94, 'icon' => 'o-clipboard-document-list', 'path' => '/office/restaurant/bills', 'admin' => '/admin/dining-orders', 'class' => DiningOrderRules::class, 'badge' => false, 'create' => false, 'model' => 'bill'],
            ['label' => 'Floor plan', 'group' => 'Restaurant', 'sort' => 2, 'order' => 95, 'icon' => 'o-squares-2x2', 'path' => '/office/restaurant/tables', 'admin' => '/admin/dining-tables', 'class' => DiningTableRules::class, 'badge' => false, 'create' => false, 'model' => 'table'],
            ['label' => 'Direct purchases', 'group' => 'Purchasing', 'sort' => 3, 'order' => 96, 'icon' => 'o-document-check', 'path' => '/office/direct-purchases', 'admin' => '/admin/direct-purchases', 'class' => DirectPurchaseRules::class, 'badge' => false, 'create' => true, 'model' => 'direct purchase'],
            ['label' => 'Drug interactions', 'group' => 'Pharmacy', 'sort' => 2, 'order' => 97, 'icon' => 'o-exclamation-triangle', 'path' => '/office/drug-interactions', 'admin' => '/admin/drug-interactions', 'class' => DrugInteractionRules::class, 'badge' => false, 'create' => false, 'model' => 'interaction'],
            ['label' => 'Loans & advances', 'group' => 'HR & payroll', 'sort' => 5, 'order' => 98, 'icon' => 'o-hand-raised', 'path' => '/office/loans', 'admin' => '/admin/employee-loans', 'class' => EmployeeLoanRules::class, 'badge' => false, 'create' => false, 'model' => 'employee loan'],
            ['label' => 'Employees', 'group' => 'HR & payroll', 'sort' => 1, 'order' => 99, 'icon' => 'o-identification', 'path' => '/office/employees', 'admin' => '/admin/employees', 'class' => EmployeeRules::class, 'badge' => false, 'create' => true, 'model' => 'employee'],
            ['label' => 'Expense claims', 'group' => 'Finance', 'sort' => 8, 'order' => 100, 'icon' => 'o-receipt-percent', 'path' => '/office/expense-claims', 'admin' => '/admin/expense-claims', 'class' => ExpenseClaimRules::class, 'badge' => true, 'create' => true, 'model' => 'expense claim'],
            ['label' => 'Month-end', 'group' => 'Finance', 'sort' => 4, 'order' => 101, 'icon' => 'o-calendar-days', 'path' => '/office/month-end', 'admin' => '/admin/fiscal-periods', 'class' => FiscalPeriodRules::class, 'badge' => false, 'create' => false, 'model' => 'month'],
            ['label' => 'GRA E-VAT', 'group' => 'Finance', 'sort' => 91, 'order' => 102, 'icon' => 'o-building-library', 'path' => '/office/gra-evat', 'admin' => '/admin/gra-evat', 'class' => FiscalSubmissionRules::class, 'badge' => false, 'create' => false, 'model' => 'GRA E-VAT report'],
            ['label' => 'Fixed assets', 'group' => 'Finance', 'sort' => 9, 'order' => 103, 'icon' => 'o-computer-desktop', 'path' => '/office/fixed-assets', 'admin' => '/admin/fixed-assets', 'class' => FixedAssetRules::class, 'badge' => false, 'create' => true, 'model' => 'fixed asset'],
            ['label' => 'Goods received', 'group' => 'Purchasing', 'sort' => 2, 'order' => 104, 'icon' => 'o-inbox-arrow-down', 'path' => '/office/goods-received', 'admin' => '/admin/goods-receipts', 'class' => GoodsReceiptRules::class, 'badge' => true, 'create' => false, 'model' => 'goods received note'],
            ['label' => 'Industries', 'group' => 'Company', 'sort' => 2, 'order' => 105, 'icon' => 'o-squares-2x2', 'path' => '/office/industries', 'admin' => '/admin/industries', 'class' => IndustryRules::class, 'badge' => false, 'create' => false, 'model' => 'industry'],
            ['label' => 'Invoices', 'group' => 'Sales', 'sort' => 2, 'order' => 106, 'icon' => 'o-document-text', 'path' => '/office/invoices', 'admin' => '/admin/invoices', 'class' => InvoiceRules::class, 'badge' => false, 'create' => false, 'model' => 'invoice'],
            ['label' => 'Sensors', 'group' => 'Sensors', 'sort' => 1, 'order' => 107, 'icon' => 'o-signal', 'path' => '/office/sensors', 'admin' => '/admin/sensors', 'class' => IotSensorRules::class, 'badge' => true, 'create' => true, 'model' => 'sensor'],
            ['label' => 'Journals', 'group' => 'Finance', 'sort' => 2, 'order' => 108, 'icon' => 'o-book-open', 'path' => '/office/journals', 'admin' => '/admin/journal-entries', 'class' => JournalEntryRules::class, 'badge' => false, 'create' => false, 'model' => 'journal'],
            ['label' => 'Kitchen stations', 'group' => 'Restaurant', 'sort' => 3, 'order' => 109, 'icon' => 'o-fire', 'path' => '/office/restaurant/stations', 'admin' => '/admin/kitchen-stations', 'class' => KitchenStationRules::class, 'badge' => false, 'create' => false, 'model' => 'kitchen station'],
            ['label' => 'Landed costs', 'group' => 'Purchasing', 'sort' => 6, 'order' => 110, 'icon' => 'o-truck', 'path' => '/office/landed-costs', 'admin' => '/admin/landed-costs', 'class' => LandedCostRules::class, 'badge' => false, 'create' => false, 'model' => 'landed cost'],
            ['label' => 'Leave', 'group' => 'HR & payroll', 'sort' => 3, 'order' => 111, 'icon' => 'o-sun', 'path' => '/office/leave', 'admin' => '/admin/leave-requests', 'class' => LeaveRequestRules::class, 'badge' => true, 'create' => false, 'model' => 'leave request'],
            ['label' => 'Legal entities', 'group' => 'Company', 'sort' => 3, 'order' => 112, 'icon' => 'o-building-library', 'path' => '/office/legal-entities', 'admin' => '/admin/legal-entities', 'class' => LegalEntityRules::class, 'badge' => false, 'create' => false, 'model' => 'legal entity'],
            ['label' => 'Licence keys', 'group' => 'Services', 'sort' => 7, 'order' => 113, 'icon' => 'o-key', 'path' => '/office/services/keys', 'admin' => '/admin/licence-keys', 'class' => LicenceKeyRules::class, 'badge' => false, 'create' => false, 'model' => 'licence key'],
            ['label' => 'Equipment', 'group' => 'Maintenance', 'sort' => 1, 'order' => 114, 'icon' => 'o-cog-6-tooth', 'path' => '/office/maintenance/equipment', 'admin' => '/admin/equipment', 'class' => MaintenanceAssetRules::class, 'badge' => false, 'create' => true, 'model' => 'equipment'],
            ['label' => 'Work orders', 'group' => 'Maintenance', 'sort' => 2, 'order' => 115, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/maintenance/orders', 'admin' => '/admin/maintenance-orders', 'class' => MaintenanceOrderRules::class, 'badge' => true, 'create' => true, 'model' => 'work order'],
            ['label' => 'Membership plans', 'group' => 'Services', 'sort' => 5, 'order' => 116, 'icon' => 'o-identification', 'path' => '/office/services/plans', 'admin' => '/admin/membership-plans', 'class' => MembershipPlanRules::class, 'badge' => false, 'create' => false, 'model' => 'membership plan'],
            ['label' => 'Memberships', 'group' => 'Services', 'sort' => 4, 'order' => 117, 'icon' => 'o-user-group', 'path' => '/office/services/memberships', 'admin' => '/admin/memberships', 'class' => MembershipRules::class, 'badge' => false, 'create' => false, 'model' => 'membership'],
            ['label' => 'Templates', 'group' => 'Messages', 'sort' => 2, 'order' => 118, 'icon' => 'o-pencil-square', 'path' => '/office/message-templates', 'admin' => '/admin/message-templates', 'class' => MessageTemplateRules::class, 'badge' => false, 'create' => false, 'model' => 'message template'],
            ['label' => 'Message log', 'group' => 'Messages', 'sort' => 1, 'order' => 119, 'icon' => 'o-inbox-stack', 'path' => '/office/message-log', 'admin' => '/admin/message-log', 'class' => MessageRules::class, 'badge' => false, 'create' => false, 'model' => 'message'],
            ['label' => 'Modifiers', 'group' => 'Restaurant', 'sort' => 4, 'order' => 120, 'icon' => 'o-adjustments-horizontal', 'path' => '/office/restaurant/modifiers', 'admin' => '/admin/modifier-groups', 'class' => ModifierGroupRules::class, 'badge' => false, 'create' => false, 'model' => 'modifier group'],
            ['label' => 'Mobile money', 'group' => 'System', 'sort' => 5, 'order' => 121, 'icon' => 'o-device-phone-mobile', 'path' => '/office/mobile-money', 'admin' => '/admin/momo-charges', 'class' => MomoChargeRules::class, 'badge' => false, 'create' => false, 'model' => 'mobile money request'],
            ['label' => 'Money moved', 'group' => 'Finance', 'sort' => 7, 'order' => 122, 'icon' => 'o-arrows-right-left', 'path' => '/office/money-moved', 'admin' => '/admin/money-transfers', 'class' => MoneyTransferRules::class, 'badge' => false, 'create' => false, 'model' => 'money transfer'],
            ['label' => 'NHIS claims', 'group' => 'Pharmacy', 'sort' => 4, 'order' => 123, 'icon' => 'o-shield-check', 'path' => '/office/nhis-claims', 'admin' => '/admin/nhis-claims', 'class' => NhisClaimRules::class, 'badge' => false, 'create' => false, 'model' => 'NHIS claim'],
            ['label' => 'Back-office returns', 'group' => 'Sales', 'sort' => 41, 'order' => 124, 'icon' => 'o-arrow-uturn-left', 'path' => '/office/office-returns', 'admin' => '/admin/office-returns', 'class' => OfficeReturnRules::class, 'badge' => false, 'create' => false, 'model' => 'back-office return'],
            ['label' => 'Payroll', 'group' => 'HR & payroll', 'sort' => 4, 'order' => 125, 'icon' => 'o-banknotes', 'path' => '/office/payroll', 'admin' => '/admin/payroll-runs', 'class' => PayrollRunRules::class, 'badge' => false, 'create' => false, 'model' => 'payroll'],
            ['label' => 'Prescriptions', 'group' => 'Pharmacy', 'sort' => 1, 'order' => 126, 'icon' => 'o-clipboard-document-list', 'path' => '/office/prescriptions', 'admin' => '/admin/prescriptions', 'class' => PrescriptionRules::class, 'badge' => false, 'create' => false, 'model' => 'prescription'],
            ['label' => 'Price Lists', 'group' => 'Pricing & tax', 'sort' => 1, 'order' => 127, 'icon' => 'o-currency-dollar', 'path' => '/office/price-lists', 'admin' => '/admin/price-lists', 'class' => PriceListRules::class, 'badge' => false, 'create' => false, 'model' => 'price list'],
            ['label' => 'Pricing rules', 'group' => 'Pricing & tax', 'sort' => 2, 'order' => 128, 'icon' => 'o-calculator', 'path' => '/office/pricing-rules', 'admin' => '/admin/pricing-rules', 'class' => PricingRuleRules::class, 'badge' => false, 'create' => false, 'model' => 'pricing rule'],
            ['label' => 'Products', 'group' => 'Catalog', 'sort' => 1, 'order' => 129, 'icon' => 'o-cube', 'path' => '/office/products', 'admin' => '/admin/products', 'class' => ProductRules::class, 'badge' => false, 'create' => true, 'model' => 'product'],
            ['label' => 'Projects', 'group' => 'Projects', 'sort' => 1, 'order' => 130, 'icon' => 'o-briefcase', 'path' => '/office/projects', 'admin' => '/admin/projects', 'class' => ProjectRules::class, 'badge' => false, 'create' => true, 'model' => 'project'],
            ['label' => 'Promotions', 'group' => 'Pricing & tax', 'sort' => 3, 'order' => 131, 'icon' => 'o-tag', 'path' => '/office/promotions', 'admin' => '/admin/promotions', 'class' => PromotionRules::class, 'badge' => false, 'create' => true, 'model' => 'promotion'],
            ['label' => 'Contracts and blanket orders', 'group' => 'Purchasing', 'sort' => 3, 'order' => 132, 'icon' => 'o-document-check', 'path' => '/office/agreements', 'admin' => '/admin/purchase-agreements', 'class' => PurchaseAgreementRules::class, 'badge' => false, 'create' => true, 'model' => 'agreement'],
            ['label' => 'Purchase orders', 'group' => 'Purchasing', 'sort' => 1, 'order' => 133, 'icon' => 'o-clipboard-document-list', 'path' => '/office/purchase-orders', 'admin' => '/admin/purchase-orders', 'class' => PurchaseOrderRules::class, 'badge' => true, 'create' => true, 'model' => 'purchase order'],
            ['label' => 'Purchase requests', 'group' => 'Purchasing', 'sort' => 1, 'order' => 134, 'icon' => 'o-clipboard-document-list', 'path' => '/office/purchase-requests', 'admin' => '/admin/purchase-requests', 'class' => PurchaseRequestRules::class, 'badge' => false, 'create' => true, 'model' => 'purchase request'],
            ['label' => 'Refill reminders', 'group' => 'Pharmacy', 'sort' => 5, 'order' => 135, 'icon' => 'o-bell-alert', 'path' => '/office/refill-reminders', 'admin' => '/admin/refill-reminders', 'class' => RefillReminderRules::class, 'badge' => false, 'create' => false, 'model' => 'refill reminder'],
            ['label' => 'Reorder levels', 'group' => 'Purchasing', 'sort' => 4, 'order' => 136, 'icon' => 'o-arrow-trending-up', 'path' => '/office/reorder-levels', 'admin' => '/admin/reorder-rules', 'class' => ReorderRuleRules::class, 'badge' => false, 'create' => false, 'model' => 'reorder rule'],
            ['label' => 'Rep targets', 'group' => 'Distribution', 'sort' => 5, 'order' => 137, 'icon' => 'o-flag', 'path' => '/office/distribution/targets', 'admin' => '/admin/rep-targets', 'class' => RepTargetRules::class, 'badge' => false, 'create' => false, 'model' => 'rep target'],
            ['label' => 'Repairs', 'group' => 'Electronics', 'sort' => 1, 'order' => 138, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/electronics/repairs', 'admin' => '/admin/repair-jobs', 'class' => RepairJobRules::class, 'badge' => false, 'create' => false, 'model' => 'repair job'],
            ['label' => 'Bookings', 'group' => 'Restaurant', 'sort' => 0, 'order' => 139, 'icon' => 'o-calendar-days', 'path' => '/office/restaurant/bookings', 'admin' => '/admin/reservations', 'class' => ReservationRules::class, 'badge' => false, 'create' => false, 'model' => 'booking'],
            ['label' => 'Review queue', 'group' => 'Sales', 'sort' => 3, 'order' => 140, 'icon' => 'o-exclamation-triangle', 'path' => '/office/review-queue', 'admin' => '/admin/review-items', 'class' => ReviewItemRules::class, 'badge' => true, 'create' => false, 'model' => 'review item'],
            ['label' => 'Requests for quotation', 'group' => 'Purchasing', 'sort' => 2, 'order' => 141, 'icon' => 'o-scale', 'path' => '/office/rfqs', 'admin' => '/admin/rfqs', 'class' => RfqRules::class, 'badge' => false, 'create' => true, 'model' => 'request for quotation'],
            ['label' => 'Roles', 'group' => 'People & access', 'sort' => 2, 'order' => 142, 'icon' => 'o-shield-check', 'path' => '/office/roles', 'admin' => '/admin/roles', 'class' => RoleRules::class, 'badge' => false, 'create' => true, 'model' => 'role'],
            ['label' => 'Channels', 'group' => 'Online', 'sort' => 2, 'order' => 143, 'icon' => 'o-globe-alt', 'path' => '/office/online/channels', 'admin' => '/admin/sales-channels', 'class' => SalesChannelRules::class, 'badge' => false, 'create' => true, 'model' => 'sales channel'],
            ['label' => 'Online orders', 'group' => 'Online', 'sort' => 1, 'order' => 144, 'icon' => 'o-shopping-bag', 'path' => '/office/online/orders', 'admin' => '/admin/sales-orders', 'class' => SalesOrderRules::class, 'badge' => true, 'create' => false, 'model' => 'online order'],
            ['label' => 'Routes', 'group' => 'Distribution', 'sort' => 3, 'order' => 145, 'icon' => 'o-map', 'path' => '/office/distribution/routes', 'admin' => '/admin/routes', 'class' => SalesRouteRules::class, 'badge' => false, 'create' => false, 'model' => 'route'],
            ['label' => 'Till sales', 'group' => 'Sales', 'sort' => 1, 'order' => 146, 'icon' => 'o-shopping-cart', 'path' => '/office/sales', 'admin' => '/admin/sales', 'class' => SaleRules::class, 'badge' => false, 'create' => false, 'model' => 'sale'],
            ['label' => 'Saved reports', 'group' => 'Reports', 'sort' => 2, 'order' => 147, 'icon' => 'o-bookmark', 'path' => '/office/saved-reports', 'admin' => '/admin/saved-reports', 'class' => SavedReportRules::class, 'badge' => false, 'create' => false, 'model' => 'saved report'],
            ['label' => 'Serial numbers', 'group' => 'Electronics', 'sort' => 2, 'order' => 148, 'icon' => 'o-qr-code', 'path' => '/office/electronics/serials', 'admin' => '/admin/serial-numbers', 'class' => SerialNumberRules::class, 'badge' => false, 'create' => false, 'model' => 'serial number'],
            ['label' => 'Prepaid passes', 'group' => 'Services', 'sort' => 3, 'order' => 149, 'icon' => 'o-ticket', 'path' => '/office/services/passes', 'admin' => '/admin/service-passes', 'class' => ServicePassRules::class, 'badge' => false, 'create' => false, 'model' => 'service pass'],
            ['label' => 'Till shifts', 'group' => 'Sales', 'sort' => 2, 'order' => 150, 'icon' => 'o-clock', 'path' => '/office/shifts', 'admin' => '/admin/shifts', 'class' => ShiftRules::class, 'badge' => false, 'create' => false, 'model' => 'shift'],
            ['label' => 'Stock adjustments', 'group' => 'Stock', 'sort' => 3, 'order' => 151, 'icon' => 'o-adjustments-vertical', 'path' => '/office/adjustments', 'admin' => '/admin/stock-adjustments', 'class' => StockAdjustmentRules::class, 'badge' => false, 'create' => true, 'model' => 'stock adjustment'],
            ['label' => 'Cost runs', 'group' => 'Stock', 'sort' => 60, 'order' => 152, 'icon' => 'o-calculator', 'path' => '/office/cost-runs', 'admin' => '/admin/stock-cost-runs', 'class' => StockCostRunRules::class, 'badge' => false, 'create' => true, 'model' => 'cost run'],
            ['label' => 'Stock counts', 'group' => 'Stock', 'sort' => 4, 'order' => 153, 'icon' => 'o-clipboard-document-check', 'path' => '/office/counts', 'admin' => '/admin/stock-counts', 'class' => StockCountRules::class, 'badge' => true, 'create' => false, 'model' => 'stock count'],
            ['label' => 'Stock on hand', 'group' => 'Stock', 'sort' => 1, 'order' => 154, 'icon' => 'o-archive-box', 'path' => '/office/stock', 'admin' => '/admin/stock-levels', 'class' => StockLevelRules::class, 'badge' => false, 'create' => false, 'model' => 'stock level'],
            ['label' => 'Stock ledger', 'group' => 'Stock', 'sort' => 2, 'order' => 155, 'icon' => 'o-arrows-right-left', 'path' => '/office/stock/movements', 'admin' => '/admin/stock-movements', 'class' => StockMovementRules::class, 'badge' => false, 'create' => false, 'model' => 'stock movement'],
            ['label' => 'Stock requests', 'group' => 'Stock', 'sort' => 4, 'order' => 156, 'icon' => 'o-hand-raised', 'path' => '/office/requests', 'admin' => '/admin/stock-requests', 'class' => StockRequestRules::class, 'badge' => true, 'create' => true, 'model' => 'stock request'],
            ['label' => 'Transfers', 'group' => 'Stock', 'sort' => 3, 'order' => 157, 'icon' => 'o-arrows-right-left', 'path' => '/office/transfers', 'admin' => '/admin/stock-transfers', 'class' => StockTransferRules::class, 'badge' => true, 'create' => true, 'model' => 'stock transfer'],
            ['label' => 'Gift cards & credit', 'group' => 'Sales', 'sort' => 5, 'order' => 158, 'icon' => 'o-gift', 'path' => '/office/gift-cards', 'admin' => '/admin/stored-values', 'class' => StoredValueRules::class, 'badge' => false, 'create' => false, 'model' => 'gift card'],
            ['label' => 'Styles', 'group' => 'Fashion', 'sort' => 1, 'order' => 159, 'icon' => 'o-swatch', 'path' => '/office/fashion/styles', 'admin' => '/admin/styles', 'class' => StyleRules::class, 'badge' => false, 'create' => false, 'model' => 'style'],
            ['label' => 'Supplier bills', 'group' => 'Finance', 'sort' => 10, 'order' => 160, 'icon' => 'o-document-text', 'path' => '/office/supplier-bills', 'admin' => '/admin/supplier-bills', 'class' => SupplierBillRules::class, 'badge' => true, 'create' => true, 'model' => 'supplier bill'],
            ['label' => 'Invoices from suppliers', 'group' => 'Purchasing', 'sort' => 7, 'order' => 161, 'icon' => 'o-inbox-stack', 'path' => '/office/supplier-invoices', 'admin' => '/admin/supplier-invoices', 'class' => SupplierInvoiceRules::class, 'badge' => true, 'create' => false, 'model' => 'invoice from a supplier'],
            ['label' => 'Supplier payments', 'group' => 'Finance', 'sort' => 11, 'order' => 162, 'icon' => 'o-banknotes', 'path' => '/office/supplier-payments', 'admin' => '/admin/supplier-payments', 'class' => SupplierPaymentRules::class, 'badge' => false, 'create' => false, 'model' => 'supplier payment'],
            ['label' => 'Returns to suppliers', 'group' => 'Stock', 'sort' => 8, 'order' => 163, 'icon' => 'o-truck', 'path' => '/office/supplier-returns', 'admin' => '/admin/supplier-returns', 'class' => SupplierReturnRules::class, 'badge' => false, 'create' => false, 'model' => 'supplier return'],
            ['label' => 'Suppliers', 'group' => 'Purchasing', 'sort' => 3, 'order' => 164, 'icon' => 'o-truck', 'path' => '/office/suppliers', 'admin' => '/admin/suppliers', 'class' => SupplierRules::class, 'badge' => false, 'create' => true, 'model' => 'supplier'],
            ['label' => 'Support access', 'group' => 'System', 'sort' => 8, 'order' => 165, 'icon' => 'o-lifebuoy', 'path' => '/office/support-access', 'admin' => '/admin/support-access-grants', 'class' => SupportAccessGrantRules::class, 'badge' => false, 'create' => false, 'model' => 'support access grant'],
            ['label' => 'Problem reports', 'group' => 'System', 'sort' => 7, 'order' => 166, 'icon' => 'o-lifebuoy', 'path' => '/office/problem-reports', 'admin' => '/admin/problem-reports', 'class' => SupportReportRules::class, 'badge' => true, 'create' => false, 'model' => 'problem report'],
            ['label' => 'Sync Center', 'group' => 'System', 'sort' => 4, 'order' => 167, 'icon' => 'o-arrow-path-rounded-square', 'path' => '/office/sync-center', 'admin' => '/admin/sync-peers', 'class' => SyncPeerRules::class, 'badge' => false, 'create' => false, 'model' => 'sync peer'],
            ['label' => 'Tax groups', 'group' => 'Pricing & tax', 'sort' => 2, 'order' => 168, 'icon' => 'o-calculator', 'path' => '/office/tax-groups', 'admin' => '/admin/tax-groups', 'class' => TaxGroupRules::class, 'badge' => true, 'create' => false, 'model' => 'tax group'],
            ['label' => 'Tax Rates', 'group' => 'Pricing & tax', 'sort' => 3, 'order' => 169, 'icon' => 'o-receipt-percent', 'path' => '/office/tax-rates', 'admin' => '/admin/tax-rates', 'class' => TaxRateRules::class, 'badge' => false, 'create' => false, 'model' => 'tax rate'],
            ['label' => fn () => ServiceUi::can('helpdesk.view') ? 'Tickets' : 'My requests', 'group' => 'Service desk', 'sort' => 1, 'order' => 170, 'icon' => 'o-lifebuoy', 'path' => '/office/tickets', 'admin' => '/admin/tickets', 'class' => TicketRules::class, 'badge' => true, 'create' => true, 'model' => 'ticket'],
            ['label' => 'Till drawer', 'group' => 'Sales', 'sort' => 3, 'order' => 171, 'icon' => 'o-inbox-arrow-down', 'path' => '/office/drawer', 'admin' => '/admin/till-drawer-events', 'class' => TillDrawerEventRules::class, 'badge' => false, 'create' => false, 'model' => 'till drawer event'],
            ['label' => 'Units of measure', 'group' => 'Catalog', 'sort' => 4, 'order' => 172, 'icon' => 'o-scale', 'path' => '/office/units', 'admin' => '/admin/uoms', 'class' => UomRules::class, 'badge' => false, 'create' => false, 'model' => 'uom'],
            ['label' => 'Users', 'group' => 'People & access', 'sort' => 1, 'order' => 173, 'icon' => 'o-users', 'path' => '/office/users', 'admin' => '/admin/users', 'class' => UserRules::class, 'badge' => false, 'create' => true, 'model' => 'user'],
            ['label' => 'Van settlements', 'group' => 'Distribution', 'sort' => 2, 'order' => 174, 'icon' => 'o-clipboard-document-check', 'path' => '/office/distribution/settlements', 'admin' => '/admin/van-settlements', 'class' => VanSettlementRules::class, 'badge' => false, 'create' => false, 'model' => 'van settlement'],
            ['label' => 'Vans', 'group' => 'Distribution', 'sort' => 1, 'order' => 175, 'icon' => 'o-truck', 'path' => '/office/distribution/vans', 'admin' => '/admin/vans', 'class' => VanRules::class, 'badge' => false, 'create' => false, 'model' => 'van'],
            ['label' => 'Visits', 'group' => 'Distribution', 'sort' => 4, 'order' => 176, 'icon' => 'o-map-pin', 'path' => '/office/distribution/visits', 'admin' => '/admin/visits', 'class' => VisitRules::class, 'badge' => false, 'create' => false, 'model' => 'visit'],
            ['label' => 'Waybills', 'group' => 'Stock', 'sort' => 9, 'order' => 177, 'icon' => 'o-truck', 'path' => '/office/waybills', 'admin' => '/admin/waybills', 'class' => WaybillRules::class, 'badge' => false, 'create' => true, 'model' => 'waybill'],
            ['label' => 'WhatsApp orders', 'group' => 'Online', 'sort' => 2, 'order' => 178, 'icon' => 'o-chat-bubble-left-right', 'path' => '/office/online/whatsapp', 'admin' => '/admin/whatsapp-orders', 'class' => WhatsappOrderRules::class, 'badge' => true, 'create' => false, 'model' => 'WhatsApp order'],
            ['label' => 'Work centres', 'group' => 'Manufacturing', 'sort' => 5, 'order' => 179, 'icon' => 'o-cog-6-tooth', 'path' => '/office/manufacturing/centres', 'admin' => '/admin/work-centres', 'class' => WorkCentreRules::class, 'badge' => false, 'create' => false, 'model' => 'work centre'],
            ['label' => 'Work orders', 'group' => 'Manufacturing', 'sort' => 1, 'order' => 180, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/manufacturing/orders', 'admin' => '/admin/work-orders', 'class' => WorkOrderRules::class, 'badge' => false, 'create' => false, 'model' => 'work order'],
            ['label' => 'Support console', 'group' => 'System', 'sort' => 9, 'order' => 181, 'icon' => 'o-lifebuoy', 'path' => '/office/support-console', 'admin' => '/admin/support-console', 'class' => SupportConsoleRules::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Check entries', 'group' => 'Insights', 'sort' => 3, 'order' => 182, 'icon' => 'o-shield-check', 'path' => '/office/entry-checks', 'admin' => '/admin/entry-checks', 'class' => EntryFindingRules::class, 'badge' => true, 'create' => false, 'model' => 'finding'],
        ];
    }
}
