<?php

namespace App\Office;

use App\Filament\Pages\AccessReviewPage;
use App\Filament\Pages\AccountingExportPage;
use App\Filament\Pages\AgedPayables;
use App\Filament\Pages\AgedReceivables;
use App\Filament\Pages\Backups;
use App\Filament\Pages\BatchesExpiry;
use App\Filament\Pages\BrandingPage;
use App\Filament\Pages\Budgets;
use App\Filament\Pages\CashDesk;
use App\Filament\Pages\CashSetup;
use App\Filament\Pages\CloseDay;
use App\Filament\Pages\CommissionReport;
use App\Filament\Pages\CompanyWideAccess;
use App\Filament\Pages\ConsignmentToPay;
use App\Filament\Pages\ControlledDrugRegister;
use App\Filament\Pages\Copilot;
use App\Filament\Pages\CrmFollowUps;
use App\Filament\Pages\CrmPipeline;
use App\Filament\Pages\CustomerScreen;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\DistributionReport;
use App\Filament\Pages\EstimatedCosts;
use App\Filament\Pages\ExpiryReturns;
use App\Filament\Pages\FinancialReports;
use App\Filament\Pages\GoLive;
use App\Filament\Pages\GroceryMarkdowns;
use App\Filament\Pages\HealthReadingsPage;
use App\Filament\Pages\ImportData;
use App\Filament\Pages\IncomeControl;
use App\Filament\Pages\Insights;
use App\Filament\Pages\IntegrationsPage;
use App\Filament\Pages\IotAlarms;
use App\Filament\Pages\IotClouds;
use App\Filament\Pages\ItActivity;
use App\Filament\Pages\LicensePage;
use App\Filament\Pages\ManageModules;
use App\Filament\Pages\ManageSettings;
use App\Filament\Pages\MedicineSignoffs;
use App\Filament\Pages\MessagingSetup;
use App\Filament\Pages\MyDay;
use App\Filament\Pages\MyHr;
use App\Filament\Pages\MyTime;
use App\Filament\Pages\OwnerTodayPage;
use App\Filament\Pages\PharmacyMarkdowns;
use App\Filament\Pages\PossibleDuplicates;
use App\Filament\Pages\PriceListExport;
use App\Filament\Pages\PricesToReview;
use App\Filament\Pages\ProductionPlanning;
use App\Filament\Pages\ProjectRates;
use App\Filament\Pages\ReorderSuggestions;
use App\Filament\Pages\ReportBuilder;
use App\Filament\Pages\RestaurantReport;
use App\Filament\Pages\ReturnsReport;
use App\Filament\Pages\ScaleItems;
use App\Filament\Pages\ServiceLevels;
use App\Filament\Pages\SetupWizard;
use App\Filament\Pages\SharedProductsPage;
use App\Filament\Pages\ShrinkReport;
use App\Filament\Pages\SlowStock;
use App\Filament\Pages\SpendAnalyticsPage;
use App\Filament\Pages\StaffCalendar;
use App\Filament\Pages\StaffCards;
use App\Filament\Pages\StyleReport;
use App\Filament\Pages\SuggestedLevels;
use App\Filament\Pages\SystemHealthPage;
use App\Filament\Pages\TemperatureLog;
use App\Filament\Pages\TillFavourites;
use App\Filament\Pages\TillRequests;
use App\Filament\Pages\TimeApprovals;
use App\Filament\Pages\Timesheets;
use App\Filament\Pages\WithholdingTaxReturn;
use App\Filament\Resources\AccessRequests\AccessRequestResource;
use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\AiAlerts\AiAlertResource;
use App\Filament\Resources\AiRequests\AiRequestResource;
use App\Filament\Resources\Alterations\AlterationResource;
use App\Filament\Resources\ApiClients\ApiClientResource;
use App\Filament\Resources\Appointments\AppointmentResource;
use App\Filament\Resources\AuditEvents\AuditEventResource;
use App\Filament\Resources\BankAccounts\BankAccountResource;
use App\Filament\Resources\Bins\BinResource;
use App\Filament\Resources\Boms\BomResource;
use App\Filament\Resources\Branches\BranchResource;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\Categories\CategoryResource;
use App\Filament\Resources\Computers\ComputerResource;
use App\Filament\Resources\CrmCampaigns\CrmCampaignResource;
use App\Filament\Resources\CrmDeals\CrmDealResource;
use App\Filament\Resources\CrmLeads\CrmLeadResource;
use App\Filament\Resources\CrmStages\CrmStageResource;
use App\Filament\Resources\CustomerOrders\CustomerOrderResource;
use App\Filament\Resources\CustomerPayments\CustomerPaymentResource;
use App\Filament\Resources\Customers\CustomerResource;
use App\Filament\Resources\Devices\DeviceResource;
use App\Filament\Resources\DiningOrders\DiningOrderResource;
use App\Filament\Resources\DiningTables\DiningTableResource;
use App\Filament\Resources\DirectPurchases\DirectPurchaseResource;
use App\Filament\Resources\DrugInteractions\DrugInteractionResource;
use App\Filament\Resources\EmployeeLoans\EmployeeLoanResource;
use App\Filament\Resources\Employees\EmployeeResource;
use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Filament\Resources\FiscalPeriods\FiscalPeriodResource;
use App\Filament\Resources\FiscalSubmissions\FiscalSubmissionResource;
use App\Filament\Resources\FixedAssets\FixedAssetResource;
use App\Filament\Resources\GoodsReceipts\GoodsReceiptResource;
use App\Filament\Resources\Industries\IndustryResource;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Filament\Resources\IotSensors\IotSensorResource;
use App\Filament\Resources\JournalEntries\JournalEntryResource;
use App\Filament\Resources\KitchenStations\KitchenStationResource;
use App\Filament\Resources\LandedCosts\LandedCostResource;
use App\Filament\Resources\LeaveRequests\LeaveRequestResource;
use App\Filament\Resources\LegalEntities\LegalEntityResource;
use App\Filament\Resources\LicenceKeys\LicenceKeyResource;
use App\Filament\Resources\MaintenanceAssets\MaintenanceAssetResource;
use App\Filament\Resources\MaintenanceOrders\MaintenanceOrderResource;
use App\Filament\Resources\MembershipPlans\MembershipPlanResource;
use App\Filament\Resources\Memberships\MembershipResource;
use App\Filament\Resources\Messages\MessageResource;
use App\Filament\Resources\MessageTemplates\MessageTemplateResource;
use App\Filament\Resources\ModifierGroups\ModifierGroupResource;
use App\Filament\Resources\MomoCharges\MomoChargeResource;
use App\Filament\Resources\MoneyTransfers\MoneyTransferResource;
use App\Filament\Resources\NhisClaims\NhisClaimResource;
use App\Filament\Resources\OfficeReturns\OfficeReturnResource;
use App\Filament\Resources\PayrollRuns\PayrollRunResource;
use App\Filament\Resources\Prescriptions\PrescriptionResource;
use App\Filament\Resources\PriceLists\PriceListResource;
use App\Filament\Resources\PricingRules\PricingRuleResource;
use App\Filament\Resources\Products\ProductResource;
use App\Filament\Resources\Projects\ProjectResource;
use App\Filament\Resources\Promotions\PromotionResource;
use App\Filament\Resources\PurchaseAgreements\PurchaseAgreementResource;
use App\Filament\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Resources\PurchaseRequests\PurchaseRequestResource;
use App\Filament\Resources\RefillReminders\RefillReminderResource;
use App\Filament\Resources\ReorderRules\ReorderRuleResource;
use App\Filament\Resources\RepairJobs\RepairJobResource;
use App\Filament\Resources\RepTargets\RepTargetResource;
use App\Filament\Resources\Reservations\ReservationResource;
use App\Filament\Resources\ReviewItems\ReviewItemResource;
use App\Filament\Resources\Rfqs\RfqResource;
use App\Filament\Resources\Roles\RoleResource;
use App\Filament\Resources\Sales\SaleResource;
use App\Filament\Resources\SalesChannels\SalesChannelResource;
use App\Filament\Resources\SalesOrders\SalesOrderResource;
use App\Filament\Resources\SalesRoutes\SalesRouteResource;
use App\Filament\Resources\SavedReports\SavedReportResource;
use App\Filament\Resources\SerialNumbers\SerialNumberResource;
use App\Filament\Resources\ServicePasses\ServicePassResource;
use App\Filament\Resources\Shifts\ShiftResource;
use App\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use App\Filament\Resources\StockCostRuns\StockCostRunResource;
use App\Filament\Resources\StockCounts\StockCountResource;
use App\Filament\Resources\StockLevels\StockLevelResource;
use App\Filament\Resources\StockMovements\StockMovementResource;
use App\Filament\Resources\StockRequests\StockRequestResource;
use App\Filament\Resources\StockTransfers\StockTransferResource;
use App\Filament\Resources\StoredValues\StoredValueResource;
use App\Filament\Resources\Styles\StyleResource;
use App\Filament\Resources\SupplierBills\SupplierBillResource;
use App\Filament\Resources\SupplierInvoices\SupplierInvoiceResource;
use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use App\Filament\Resources\SupplierReturns\SupplierReturnResource;
use App\Filament\Resources\Suppliers\SupplierResource;
use App\Filament\Resources\SupportAccessGrants\SupportAccessGrantResource;
use App\Filament\Resources\SupportReports\SupportReportResource;
use App\Filament\Resources\SyncPeers\SyncPeerResource;
use App\Filament\Resources\TaxGroups\TaxGroupResource;
use App\Filament\Resources\TaxRates\TaxRateResource;
use App\Filament\Resources\Tickets\TicketResource;
use App\Filament\Resources\TillDrawerEvents\TillDrawerEventResource;
use App\Filament\Resources\Uoms\UomResource;
use App\Filament\Resources\Users\UserResource;
use App\Filament\Resources\Vans\VanResource;
use App\Filament\Resources\VanSettlements\VanSettlementResource;
use App\Filament\Resources\Visits\VisitResource;
use App\Filament\Resources\Waybills\WaybillResource;
use App\Filament\Resources\WhatsappOrders\WhatsappOrderResource;
use App\Filament\Resources\WorkCentres\WorkCentreResource;
use App\Filament\Resources\WorkOrders\WorkOrderResource;
use App\Filament\Support\ServiceUi;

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
            ['label' => 'Who can do what', 'group' => 'People & access', 'sort' => 3, 'order' => 0, 'icon' => 'o-shield-exclamation', 'path' => '/office/who-can-do-what', 'admin' => '/admin/access-review', 'class' => AccessReviewPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Export to QuickBooks / Xero / Sage', 'group' => 'Finance', 'sort' => 90, 'order' => 1, 'icon' => 'o-arrow-up-on-square-stack', 'path' => '/office/accounting-export', 'admin' => '/admin/accounting-export', 'class' => AccountingExportPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Aged payables', 'group' => 'Finance', 'sort' => 12, 'order' => 2, 'icon' => 'o-clock', 'path' => '/office/aged-payables', 'admin' => '/admin/aged-payables', 'class' => AgedPayables::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Aged receivables', 'group' => 'Sales', 'sort' => 4, 'order' => 3, 'icon' => 'o-clock', 'path' => '/office/aged-receivables', 'admin' => '/admin/aged-receivables', 'class' => AgedReceivables::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Backups', 'group' => 'System', 'sort' => 6, 'order' => 4, 'icon' => 'o-circle-stack', 'path' => '/office/backups', 'admin' => '/admin/backups', 'class' => Backups::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Batches & expiry', 'group' => 'Stock', 'sort' => 6, 'order' => 5, 'icon' => 'o-calendar', 'path' => '/office/batches', 'admin' => '/admin/batches-expiry', 'class' => BatchesExpiry::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Branding', 'group' => 'Company', 'sort' => null, 'order' => 6, 'icon' => 'o-swatch', 'path' => '/office/branding', 'admin' => '/admin/branding', 'class' => BrandingPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Budgets', 'group' => 'Finance', 'sort' => 3, 'order' => 7, 'icon' => 'o-calculator', 'path' => '/office/budgets', 'admin' => '/admin/budgets', 'class' => Budgets::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Cash desk', 'group' => 'Cash', 'sort' => 1, 'order' => 8, 'icon' => 'o-banknotes', 'path' => '/office/cash-desk', 'admin' => '/admin/cash-desk', 'class' => CashDesk::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Shifts and vaults', 'group' => 'Cash', 'sort' => 3, 'order' => 9, 'icon' => 'o-cog-6-tooth', 'path' => '/office/cash-setup', 'admin' => '/admin/cash-setup', 'class' => CashSetup::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Close the day', 'group' => 'Cash', 'sort' => 0, 'order' => 10, 'icon' => 'o-check-badge', 'path' => '/office/close-day', 'admin' => '/admin/cash/close-day', 'class' => CloseDay::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Commissions', 'group' => 'Services', 'sort' => 6, 'order' => 11, 'icon' => 'o-banknotes', 'path' => '/office/services/commissions', 'admin' => '/admin/commissions', 'class' => CommissionReport::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Company-wide access', 'group' => 'People & access', 'sort' => 30, 'order' => 12, 'icon' => 'o-globe-alt', 'path' => '/office/company-wide-access', 'admin' => '/admin/company-wide-access', 'class' => CompanyWideAccess::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Consignment to pay', 'group' => 'Purchasing', 'sort' => 4, 'order' => 13, 'icon' => 'o-hand-raised', 'path' => '/office/consignment-to-pay', 'admin' => '/admin/consignment-to-pay', 'class' => ConsignmentToPay::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Controlled-drug register', 'group' => 'Pharmacy', 'sort' => 3, 'order' => 14, 'icon' => 'o-lock-closed', 'path' => '/office/controlled-drug-register', 'admin' => '/admin/controlled-drug-register', 'class' => ControlledDrugRegister::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Ask your business', 'group' => 'Insights', 'sort' => 0, 'order' => 15, 'icon' => 'o-chat-bubble-left-right', 'path' => '/office/ask', 'admin' => '/admin/copilot', 'class' => Copilot::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Follow-ups', 'group' => 'CRM', 'sort' => 4, 'order' => 16, 'icon' => 'o-bell-alert', 'path' => '/office/crm/follow-ups', 'admin' => '/admin/crm-follow-ups', 'class' => CrmFollowUps::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Pipeline', 'group' => 'CRM', 'sort' => 1, 'order' => 17, 'icon' => 'o-view-columns', 'path' => '/office/crm/pipeline', 'admin' => '/admin/crm-pipeline', 'class' => CrmPipeline::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Customer screen', 'group' => 'Sales', 'sort' => 5, 'order' => 18, 'icon' => 'o-tv', 'path' => '/office/customer-screen', 'admin' => '/admin/customer-screen', 'class' => CustomerScreen::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Dashboard', 'group' => '', 'sort' => -2, 'order' => 19, 'icon' => 'home', 'path' => '/office/', 'admin' => '/admin', 'class' => Dashboard::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Rep performance', 'group' => 'Distribution', 'sort' => 6, 'order' => 20, 'icon' => 'o-presentation-chart-bar', 'path' => '/office/distribution/performance', 'admin' => '/admin/rep-performance', 'class' => DistributionReport::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Estimated costs', 'group' => 'Stock', 'sort' => 61, 'order' => 21, 'icon' => 'o-scale', 'path' => '/office/estimated-costs', 'admin' => '/admin/estimated-costs', 'class' => EstimatedCosts::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Expiry & returns', 'group' => 'Stock', 'sort' => 7, 'order' => 22, 'icon' => 'o-archive-box-x-mark', 'path' => '/office/expiry', 'admin' => '/admin/expiry-returns', 'class' => ExpiryReturns::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Reports', 'group' => 'Finance', 'sort' => 1, 'order' => 23, 'icon' => 'o-presentation-chart-line', 'path' => '/office/financial-reports', 'admin' => '/admin/financial-reports', 'class' => FinancialReports::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Go-live', 'group' => 'System', 'sort' => 2, 'order' => 24, 'icon' => 'o-rocket-launch', 'path' => '/office/go-live', 'admin' => '/admin/go-live', 'class' => GoLive::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Markdowns', 'group' => 'Grocery', 'sort' => 1, 'order' => 25, 'icon' => 'o-receipt-percent', 'path' => '/office/grocery/markdowns', 'admin' => '/admin/grocery/markdowns', 'class' => GroceryMarkdowns::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Health checks', 'group' => 'Pharmacy', 'sort' => 30, 'order' => 26, 'icon' => 'o-heart', 'path' => '/office/health-checks', 'admin' => '/admin/health-checks', 'class' => HealthReadingsPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Import data (CSV / Excel)', 'group' => 'System', 'sort' => 3, 'order' => 27, 'icon' => 'o-arrow-up-tray', 'path' => '/office/import', 'admin' => '/admin/import-data', 'class' => ImportData::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Income control', 'group' => 'Cash', 'sort' => 2, 'order' => 28, 'icon' => 'o-scale', 'path' => '/office/income-control', 'admin' => '/admin/income-control', 'class' => IncomeControl::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Insights', 'group' => 'Insights', 'sort' => 1, 'order' => 29, 'icon' => 'o-light-bulb', 'path' => '/office/insights', 'admin' => '/admin/insights', 'class' => Insights::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Integrations', 'group' => 'System', 'sort' => 5, 'order' => 30, 'icon' => 'o-puzzle-piece', 'path' => '/office/integrations', 'admin' => '/admin/integrations', 'class' => IntegrationsPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Alarms', 'group' => 'Sensors', 'sort' => 2, 'order' => 31, 'icon' => 'o-bell-alert', 'path' => '/office/sensors/alarms', 'admin' => '/admin/iot-alarms', 'class' => IotAlarms::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Sensor clouds', 'group' => 'Sensors', 'sort' => 4, 'order' => 32, 'icon' => 'o-cloud', 'path' => '/office/sensors/clouds', 'admin' => '/admin/iot-clouds', 'class' => IotClouds::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'IT and support activity', 'group' => 'People & access', 'sort' => 4, 'order' => 33, 'icon' => 'o-eye', 'path' => '/office/it-activity', 'admin' => '/admin/it-activity', 'class' => ItActivity::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Licence', 'group' => 'System', 'sort' => 90, 'order' => 34, 'icon' => 'o-key', 'path' => '/office/licence', 'admin' => '/admin/licence', 'class' => LicensePage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Modules', 'group' => 'System', 'sort' => 2, 'order' => 35, 'icon' => 'o-puzzle-piece', 'path' => '/office/modules', 'admin' => '/admin/manage-modules', 'class' => ManageModules::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Settings', 'group' => 'System', 'sort' => 3, 'order' => 36, 'icon' => 'o-cog-6-tooth', 'path' => '/office/settings', 'admin' => '/admin/manage-settings', 'class' => ManageSettings::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Sales to sign off', 'group' => 'Pharmacy', 'sort' => 4, 'order' => 37, 'icon' => 'o-clipboard-document-check', 'path' => '/office/medicine-signoffs', 'admin' => '/admin/medicine-signoffs', 'class' => MedicineSignoffs::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Messaging', 'group' => 'System', 'sort' => 4, 'order' => 38, 'icon' => 'o-chat-bubble-bottom-center-text', 'path' => '/office/messaging', 'admin' => '/admin/messaging', 'class' => MessagingSetup::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'My day', 'group' => 'Stock', 'sort' => 0, 'order' => 39, 'icon' => 'o-sun', 'path' => '/office/my-day', 'admin' => '/admin/stock/my-day', 'class' => MyDay::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'My leave & payslips', 'group' => 'HR & payroll', 'sort' => 9, 'order' => 40, 'icon' => 'o-user-circle', 'path' => '/office/my-hr', 'admin' => '/admin/my-hr', 'class' => MyHr::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'My time', 'group' => 'Projects', 'sort' => 2, 'order' => 41, 'icon' => 'o-clock', 'path' => '/office/my-time', 'admin' => '/admin/my-time', 'class' => MyTime::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Today', 'group' => '', 'sort' => -10, 'order' => 42, 'icon' => 'o-device-phone-mobile', 'path' => '/office/today', 'admin' => '/admin/today', 'class' => OwnerTodayPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Near-expiry markdowns', 'group' => 'Pharmacy', 'sort' => 5, 'order' => 43, 'icon' => 'o-receipt-percent', 'path' => '/office/pharmacy/markdowns', 'admin' => '/admin/pharmacy/markdowns', 'class' => PharmacyMarkdowns::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Possible duplicates', 'group' => 'System', 'sort' => 4, 'order' => 44, 'icon' => 'o-document-duplicate', 'path' => '/office/duplicates', 'admin' => '/admin/duplicates', 'class' => PossibleDuplicates::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Price list', 'group' => 'Pricing & tax', 'sort' => 2, 'order' => 45, 'icon' => 'o-list-bullet', 'path' => '/office/price-list', 'admin' => '/admin/price-list', 'class' => PriceListExport::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Prices to review', 'group' => 'Pricing & tax', 'sort' => 3, 'order' => 46, 'icon' => 'o-scale', 'path' => '/office/prices-to-review', 'admin' => '/admin/prices-to-review', 'class' => PricesToReview::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Production planning (MRP)', 'group' => 'Manufacturing', 'sort' => 3, 'order' => 47, 'icon' => 'o-calculator', 'path' => '/office/manufacturing/planning', 'admin' => '/admin/production-planning', 'class' => ProductionPlanning::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Hourly rates', 'group' => 'Projects', 'sort' => 5, 'order' => 48, 'icon' => 'o-currency-dollar', 'path' => '/office/project-rates', 'admin' => '/admin/project-rates', 'class' => ProjectRates::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'What to order', 'group' => 'Purchasing', 'sort' => 5, 'order' => 49, 'icon' => 'o-light-bulb', 'path' => '/office/what-to-order', 'admin' => '/admin/reorder-suggestions', 'class' => ReorderSuggestions::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Report builder', 'group' => 'Reports', 'sort' => 1, 'order' => 50, 'icon' => 'o-presentation-chart-line', 'path' => '/office/report-builder', 'admin' => '/admin/report-builder', 'class' => ReportBuilder::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Tips & voids', 'group' => 'Restaurant', 'sort' => 5, 'order' => 51, 'icon' => 'o-chart-bar', 'path' => '/office/restaurant/tips-voids', 'admin' => '/admin/restaurant-report', 'class' => RestaurantReport::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Returns', 'group' => 'Sales', 'sort' => 40, 'order' => 52, 'icon' => 'o-receipt-refund', 'path' => '/office/returns', 'admin' => '/admin/returns', 'class' => ReturnsReport::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Scale items', 'group' => 'Grocery', 'sort' => 2, 'order' => 53, 'icon' => 'o-scale', 'path' => '/office/scale-items', 'admin' => '/admin/grocery/scale-items', 'class' => ScaleItems::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Deadlines', 'group' => 'Service desk', 'sort' => 3, 'order' => 54, 'icon' => 'o-clock', 'path' => '/office/service-levels', 'admin' => '/admin/service-levels', 'class' => ServiceLevels::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Set up your company', 'group' => '', 'sort' => null, 'order' => 55, 'icon' => 'o-sparkles', 'path' => '/office/setup-wizard', 'admin' => '/admin/setup-wizard', 'class' => SetupWizard::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Shared products', 'group' => 'Catalog', 'sort' => 12, 'order' => 56, 'icon' => 'o-arrows-right-left', 'path' => '/office/shared-products', 'admin' => '/admin/shared-products', 'class' => SharedProductsPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Shrink', 'group' => 'Stock', 'sort' => 7, 'order' => 57, 'icon' => 'o-arrow-trending-down', 'path' => '/office/shrink', 'admin' => '/admin/shrink-report', 'class' => ShrinkReport::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Slow & dead stock', 'group' => 'Stock', 'sort' => 8, 'order' => 58, 'icon' => 'o-archive-box', 'path' => '/office/slow-stock', 'admin' => '/admin/stock/slow-stock', 'class' => SlowStock::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Spend analytics', 'group' => 'Purchasing', 'sort' => 9, 'order' => 59, 'icon' => 'o-chart-pie', 'path' => '/office/spend-analytics', 'admin' => '/admin/spend-analytics', 'class' => SpendAnalyticsPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Staff calendar', 'group' => 'Services', 'sort' => 1, 'order' => 60, 'icon' => 'o-table-cells', 'path' => '/office/services/calendar', 'admin' => '/admin/staff-calendar', 'class' => StaffCalendar::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Staff cards', 'group' => 'People & access', 'sort' => 5, 'order' => 61, 'icon' => 'o-identification', 'path' => '/office/staff-cards', 'admin' => '/admin/staff-cards', 'class' => StaffCards::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Sell-through & consignment', 'group' => 'Fashion', 'sort' => 3, 'order' => 62, 'icon' => 'o-chart-pie', 'path' => '/office/fashion/sell-through', 'admin' => '/admin/fashion-report', 'class' => StyleReport::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Suggested levels', 'group' => 'Purchasing', 'sort' => 6, 'order' => 63, 'icon' => 'o-sparkles', 'path' => '/office/suggested-levels', 'admin' => '/admin/suggested-levels', 'class' => SuggestedLevels::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Health', 'group' => 'System', 'sort' => 5, 'order' => 64, 'icon' => 'o-heart', 'path' => '/office/system-health', 'admin' => '/admin/health', 'class' => SystemHealthPage::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Temperature log', 'group' => 'Sensors', 'sort' => 3, 'order' => 65, 'icon' => 'o-document-chart-bar', 'path' => '/office/sensors/log', 'admin' => '/admin/temperature-log', 'class' => TemperatureLog::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Till favourites', 'group' => 'Sales', 'sort' => 4, 'order' => 66, 'icon' => 'o-squares-2x2', 'path' => '/office/till-favourites', 'admin' => '/admin/till-favourites', 'class' => TillFavourites::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Till requests', 'group' => 'Sales', 'sort' => 3, 'order' => 67, 'icon' => 'o-hand-raised', 'path' => '/office/till-requests', 'admin' => '/admin/till-requests', 'class' => TillRequests::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Time to approve', 'group' => 'Projects', 'sort' => 3, 'order' => 68, 'icon' => 'o-check-badge', 'path' => '/office/time-approvals', 'admin' => '/admin/time-approvals', 'class' => TimeApprovals::class, 'badge' => true, 'create' => false, 'model' => null],
            ['label' => 'Timesheets', 'group' => 'HR & payroll', 'sort' => 2, 'order' => 69, 'icon' => 'o-clock', 'path' => '/office/timesheets', 'admin' => '/admin/timesheets', 'class' => Timesheets::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Withholding tax', 'group' => 'Finance', 'sort' => 13, 'order' => 70, 'icon' => 'o-receipt-percent', 'path' => '/office/withholding-tax', 'admin' => '/admin/withholding-tax-return', 'class' => WithholdingTaxReturn::class, 'badge' => false, 'create' => false, 'model' => null],
            ['label' => 'Access requests', 'group' => 'People & access', 'sort' => 2, 'order' => 71, 'icon' => 'o-hand-raised', 'path' => '/office/access-requests', 'admin' => '/admin/access-requests', 'class' => AccessRequestResource::class, 'badge' => true, 'create' => false, 'model' => 'access request'],
            ['label' => 'Chart of accounts', 'group' => 'Finance', 'sort' => 5, 'order' => 72, 'icon' => 'o-list-bullet', 'path' => '/office/accounts', 'admin' => '/admin/accounts', 'class' => AccountResource::class, 'badge' => false, 'create' => false, 'model' => 'account'],
            ['label' => 'Alerts', 'group' => 'Insights', 'sort' => 2, 'order' => 73, 'icon' => 'o-bell-alert', 'path' => '/office/alerts', 'admin' => '/admin/alerts', 'class' => AiAlertResource::class, 'badge' => true, 'create' => false, 'model' => 'alert'],
            ['label' => 'AI usage log', 'group' => 'Insights', 'sort' => 9, 'order' => 74, 'icon' => 'o-cpu-chip', 'path' => '/office/ai-usage', 'admin' => '/admin/ai-usage', 'class' => AiRequestResource::class, 'badge' => false, 'create' => false, 'model' => 'AI request'],
            ['label' => 'Alterations', 'group' => 'Fashion', 'sort' => 2, 'order' => 75, 'icon' => 'o-scissors', 'path' => '/office/fashion/alterations', 'admin' => '/admin/alterations', 'class' => AlterationResource::class, 'badge' => false, 'create' => false, 'model' => 'alteration'],
            ['label' => 'API clients', 'group' => 'System', 'sort' => 8, 'order' => 76, 'icon' => 'o-key', 'path' => '/office/api-clients', 'admin' => '/admin/api-clients', 'class' => ApiClientResource::class, 'badge' => false, 'create' => false, 'model' => 'API client'],
            ['label' => 'Appointments', 'group' => 'Services', 'sort' => 2, 'order' => 77, 'icon' => 'o-calendar-days', 'path' => '/office/services/appointments', 'admin' => '/admin/appointments', 'class' => AppointmentResource::class, 'badge' => false, 'create' => false, 'model' => 'appointment'],
            ['label' => 'Audit log', 'group' => 'System', 'sort' => 9, 'order' => 78, 'icon' => 'o-finger-print', 'path' => '/office/audit-log', 'admin' => '/admin/audit-events', 'class' => AuditEventResource::class, 'badge' => false, 'create' => false, 'model' => 'audit event'],
            ['label' => 'Bank & cash', 'group' => 'Finance', 'sort' => 6, 'order' => 79, 'icon' => 'o-building-library', 'path' => '/office/bank-accounts', 'admin' => '/admin/bank-accounts', 'class' => BankAccountResource::class, 'badge' => false, 'create' => false, 'model' => 'bank or cash account'],
            ['label' => 'Bins', 'group' => 'Stock', 'sort' => 5, 'order' => 80, 'icon' => 'o-squares-2x2', 'path' => '/office/bins', 'admin' => '/admin/bins', 'class' => BinResource::class, 'badge' => false, 'create' => false, 'model' => 'bin'],
            ['label' => 'Bills of materials', 'group' => 'Manufacturing', 'sort' => 2, 'order' => 81, 'icon' => 'o-rectangle-stack', 'path' => '/office/manufacturing/boms', 'admin' => '/admin/boms', 'class' => BomResource::class, 'badge' => false, 'create' => true, 'model' => 'bill of materials'],
            ['label' => 'Branches', 'group' => 'Company', 'sort' => 1, 'order' => 82, 'icon' => 'o-building-storefront', 'path' => '/office/branches', 'admin' => '/admin/branches', 'class' => BranchResource::class, 'badge' => false, 'create' => true, 'model' => 'branch'],
            ['label' => 'Brands', 'group' => 'Catalog', 'sort' => 3, 'order' => 83, 'icon' => 'o-tag', 'path' => '/office/brands', 'admin' => '/admin/brands', 'class' => BrandResource::class, 'badge' => false, 'create' => false, 'model' => 'brand'],
            ['label' => 'Categories', 'group' => 'Catalog', 'sort' => 2, 'order' => 84, 'icon' => 'o-folder', 'path' => '/office/categories', 'admin' => '/admin/categories', 'class' => CategoryResource::class, 'badge' => false, 'create' => false, 'model' => 'category'],
            ['label' => 'Computers', 'group' => 'System', 'sort' => 6, 'order' => 85, 'icon' => 'o-computer-desktop', 'path' => '/office/computers', 'admin' => '/admin/computers', 'class' => ComputerResource::class, 'badge' => false, 'create' => false, 'model' => 'computer'],
            ['label' => 'Campaigns', 'group' => 'CRM', 'sort' => 5, 'order' => 86, 'icon' => 'o-megaphone', 'path' => '/office/crm/campaigns', 'admin' => '/admin/crm-campaigns', 'class' => CrmCampaignResource::class, 'badge' => false, 'create' => true, 'model' => 'campaign'],
            ['label' => 'Deals', 'group' => 'CRM', 'sort' => 3, 'order' => 87, 'icon' => 'o-briefcase', 'path' => '/office/crm/deals', 'admin' => '/admin/crm-deals', 'class' => CrmDealResource::class, 'badge' => false, 'create' => true, 'model' => 'deal'],
            ['label' => 'Leads', 'group' => 'CRM', 'sort' => 2, 'order' => 88, 'icon' => 'o-user-plus', 'path' => '/office/crm/leads', 'admin' => '/admin/crm-leads', 'class' => CrmLeadResource::class, 'badge' => false, 'create' => true, 'model' => 'lead'],
            ['label' => 'Pipeline stages', 'group' => 'CRM', 'sort' => 6, 'order' => 89, 'icon' => 'o-adjustments-horizontal', 'path' => '/office/crm/stages', 'admin' => '/admin/crm-stages', 'class' => CrmStageResource::class, 'badge' => false, 'create' => false, 'model' => 'stage'],
            ['label' => 'Quotes & orders', 'group' => 'Sales', 'sort' => 1, 'order' => 90, 'icon' => 'o-document-currency-dollar', 'path' => '/office/customer-orders', 'admin' => '/admin/customer-orders', 'class' => CustomerOrderResource::class, 'badge' => true, 'create' => true, 'model' => 'quotation'],
            ['label' => 'Payments received', 'group' => 'Sales', 'sort' => 3, 'order' => 91, 'icon' => 'o-banknotes', 'path' => '/office/customer-payments', 'admin' => '/admin/customer-payments', 'class' => CustomerPaymentResource::class, 'badge' => false, 'create' => false, 'model' => 'customer payment'],
            ['label' => 'Customers', 'group' => 'Sales', 'sort' => 0, 'order' => 92, 'icon' => 'o-user-group', 'path' => '/office/customers', 'admin' => '/admin/customers', 'class' => CustomerResource::class, 'badge' => false, 'create' => true, 'model' => 'customer'],
            ['label' => 'Devices', 'group' => 'System', 'sort' => 1, 'order' => 93, 'icon' => 'o-computer-desktop', 'path' => '/office/devices', 'admin' => '/admin/devices', 'class' => DeviceResource::class, 'badge' => false, 'create' => true, 'model' => 'device'],
            ['label' => 'Bills', 'group' => 'Restaurant', 'sort' => 1, 'order' => 94, 'icon' => 'o-clipboard-document-list', 'path' => '/office/restaurant/bills', 'admin' => '/admin/dining-orders', 'class' => DiningOrderResource::class, 'badge' => false, 'create' => false, 'model' => 'bill'],
            ['label' => 'Floor plan', 'group' => 'Restaurant', 'sort' => 2, 'order' => 95, 'icon' => 'o-squares-2x2', 'path' => '/office/restaurant/tables', 'admin' => '/admin/dining-tables', 'class' => DiningTableResource::class, 'badge' => false, 'create' => false, 'model' => 'table'],
            ['label' => 'Direct purchases', 'group' => 'Purchasing', 'sort' => 3, 'order' => 96, 'icon' => 'o-document-check', 'path' => '/office/direct-purchases', 'admin' => '/admin/direct-purchases', 'class' => DirectPurchaseResource::class, 'badge' => false, 'create' => true, 'model' => 'direct purchase'],
            ['label' => 'Drug interactions', 'group' => 'Pharmacy', 'sort' => 2, 'order' => 97, 'icon' => 'o-exclamation-triangle', 'path' => '/office/drug-interactions', 'admin' => '/admin/drug-interactions', 'class' => DrugInteractionResource::class, 'badge' => false, 'create' => false, 'model' => 'interaction'],
            ['label' => 'Loans & advances', 'group' => 'HR & payroll', 'sort' => 5, 'order' => 98, 'icon' => 'o-hand-raised', 'path' => '/office/loans', 'admin' => '/admin/employee-loans', 'class' => EmployeeLoanResource::class, 'badge' => false, 'create' => false, 'model' => 'employee loan'],
            ['label' => 'Employees', 'group' => 'HR & payroll', 'sort' => 1, 'order' => 99, 'icon' => 'o-identification', 'path' => '/office/employees', 'admin' => '/admin/employees', 'class' => EmployeeResource::class, 'badge' => false, 'create' => true, 'model' => 'employee'],
            ['label' => 'Expense claims', 'group' => 'Finance', 'sort' => 8, 'order' => 100, 'icon' => 'o-receipt-percent', 'path' => '/office/expense-claims', 'admin' => '/admin/expense-claims', 'class' => ExpenseClaimResource::class, 'badge' => true, 'create' => true, 'model' => 'expense claim'],
            ['label' => 'Month-end', 'group' => 'Finance', 'sort' => 4, 'order' => 101, 'icon' => 'o-calendar-days', 'path' => '/office/month-end', 'admin' => '/admin/fiscal-periods', 'class' => FiscalPeriodResource::class, 'badge' => false, 'create' => false, 'model' => 'month'],
            ['label' => 'GRA E-VAT', 'group' => 'Finance', 'sort' => 91, 'order' => 102, 'icon' => 'o-building-library', 'path' => '/office/gra-evat', 'admin' => '/admin/gra-evat', 'class' => FiscalSubmissionResource::class, 'badge' => false, 'create' => false, 'model' => 'GRA E-VAT report'],
            ['label' => 'Fixed assets', 'group' => 'Finance', 'sort' => 9, 'order' => 103, 'icon' => 'o-computer-desktop', 'path' => '/office/fixed-assets', 'admin' => '/admin/fixed-assets', 'class' => FixedAssetResource::class, 'badge' => false, 'create' => true, 'model' => 'fixed asset'],
            ['label' => 'Goods received', 'group' => 'Purchasing', 'sort' => 2, 'order' => 104, 'icon' => 'o-inbox-arrow-down', 'path' => '/office/goods-received', 'admin' => '/admin/goods-receipts', 'class' => GoodsReceiptResource::class, 'badge' => true, 'create' => false, 'model' => 'goods received note'],
            ['label' => 'Industries', 'group' => 'Company', 'sort' => 2, 'order' => 105, 'icon' => 'o-squares-2x2', 'path' => '/office/industries', 'admin' => '/admin/industries', 'class' => IndustryResource::class, 'badge' => false, 'create' => false, 'model' => 'industry'],
            ['label' => 'Invoices', 'group' => 'Sales', 'sort' => 2, 'order' => 106, 'icon' => 'o-document-text', 'path' => '/office/invoices', 'admin' => '/admin/invoices', 'class' => InvoiceResource::class, 'badge' => false, 'create' => false, 'model' => 'invoice'],
            ['label' => 'Sensors', 'group' => 'Sensors', 'sort' => 1, 'order' => 107, 'icon' => 'o-signal', 'path' => '/office/sensors', 'admin' => '/admin/sensors', 'class' => IotSensorResource::class, 'badge' => true, 'create' => true, 'model' => 'sensor'],
            ['label' => 'Journals', 'group' => 'Finance', 'sort' => 2, 'order' => 108, 'icon' => 'o-book-open', 'path' => '/office/journals', 'admin' => '/admin/journal-entries', 'class' => JournalEntryResource::class, 'badge' => false, 'create' => false, 'model' => 'journal'],
            ['label' => 'Kitchen stations', 'group' => 'Restaurant', 'sort' => 3, 'order' => 109, 'icon' => 'o-fire', 'path' => '/office/restaurant/stations', 'admin' => '/admin/kitchen-stations', 'class' => KitchenStationResource::class, 'badge' => false, 'create' => false, 'model' => 'kitchen station'],
            ['label' => 'Landed costs', 'group' => 'Purchasing', 'sort' => 6, 'order' => 110, 'icon' => 'o-truck', 'path' => '/office/landed-costs', 'admin' => '/admin/landed-costs', 'class' => LandedCostResource::class, 'badge' => false, 'create' => false, 'model' => 'landed cost'],
            ['label' => 'Leave', 'group' => 'HR & payroll', 'sort' => 3, 'order' => 111, 'icon' => 'o-sun', 'path' => '/office/leave', 'admin' => '/admin/leave-requests', 'class' => LeaveRequestResource::class, 'badge' => true, 'create' => false, 'model' => 'leave request'],
            ['label' => 'Legal entities', 'group' => 'Company', 'sort' => 3, 'order' => 112, 'icon' => 'o-building-library', 'path' => '/office/legal-entities', 'admin' => '/admin/legal-entities', 'class' => LegalEntityResource::class, 'badge' => false, 'create' => false, 'model' => 'legal entity'],
            ['label' => 'Licence keys', 'group' => 'Services', 'sort' => 7, 'order' => 113, 'icon' => 'o-key', 'path' => '/office/services/keys', 'admin' => '/admin/licence-keys', 'class' => LicenceKeyResource::class, 'badge' => false, 'create' => false, 'model' => 'licence key'],
            ['label' => 'Equipment', 'group' => 'Maintenance', 'sort' => 1, 'order' => 114, 'icon' => 'o-cog-6-tooth', 'path' => '/office/maintenance/equipment', 'admin' => '/admin/equipment', 'class' => MaintenanceAssetResource::class, 'badge' => false, 'create' => true, 'model' => 'equipment'],
            ['label' => 'Work orders', 'group' => 'Maintenance', 'sort' => 2, 'order' => 115, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/maintenance/orders', 'admin' => '/admin/maintenance-orders', 'class' => MaintenanceOrderResource::class, 'badge' => true, 'create' => true, 'model' => 'work order'],
            ['label' => 'Membership plans', 'group' => 'Services', 'sort' => 5, 'order' => 116, 'icon' => 'o-identification', 'path' => '/office/services/plans', 'admin' => '/admin/membership-plans', 'class' => MembershipPlanResource::class, 'badge' => false, 'create' => false, 'model' => 'membership plan'],
            ['label' => 'Memberships', 'group' => 'Services', 'sort' => 4, 'order' => 117, 'icon' => 'o-user-group', 'path' => '/office/services/memberships', 'admin' => '/admin/memberships', 'class' => MembershipResource::class, 'badge' => false, 'create' => false, 'model' => 'membership'],
            ['label' => 'Templates', 'group' => 'Messages', 'sort' => 2, 'order' => 118, 'icon' => 'o-pencil-square', 'path' => '/office/message-templates', 'admin' => '/admin/message-templates', 'class' => MessageTemplateResource::class, 'badge' => false, 'create' => false, 'model' => 'message template'],
            ['label' => 'Message log', 'group' => 'Messages', 'sort' => 1, 'order' => 119, 'icon' => 'o-inbox-stack', 'path' => '/office/message-log', 'admin' => '/admin/message-log', 'class' => MessageResource::class, 'badge' => false, 'create' => false, 'model' => 'message'],
            ['label' => 'Modifiers', 'group' => 'Restaurant', 'sort' => 4, 'order' => 120, 'icon' => 'o-adjustments-horizontal', 'path' => '/office/restaurant/modifiers', 'admin' => '/admin/modifier-groups', 'class' => ModifierGroupResource::class, 'badge' => false, 'create' => false, 'model' => 'modifier group'],
            ['label' => 'Mobile money', 'group' => 'System', 'sort' => 5, 'order' => 121, 'icon' => 'o-device-phone-mobile', 'path' => '/office/mobile-money', 'admin' => '/admin/momo-charges', 'class' => MomoChargeResource::class, 'badge' => false, 'create' => false, 'model' => 'mobile money request'],
            ['label' => 'Money moved', 'group' => 'Finance', 'sort' => 7, 'order' => 122, 'icon' => 'o-arrows-right-left', 'path' => '/office/money-moved', 'admin' => '/admin/money-transfers', 'class' => MoneyTransferResource::class, 'badge' => false, 'create' => false, 'model' => 'money transfer'],
            ['label' => 'NHIS claims', 'group' => 'Pharmacy', 'sort' => 4, 'order' => 123, 'icon' => 'o-shield-check', 'path' => '/office/nhis-claims', 'admin' => '/admin/nhis-claims', 'class' => NhisClaimResource::class, 'badge' => false, 'create' => false, 'model' => 'NHIS claim'],
            ['label' => 'Back-office returns', 'group' => 'Sales', 'sort' => 41, 'order' => 124, 'icon' => 'o-arrow-uturn-left', 'path' => '/office/office-returns', 'admin' => '/admin/office-returns', 'class' => OfficeReturnResource::class, 'badge' => false, 'create' => false, 'model' => 'back-office return'],
            ['label' => 'Payroll', 'group' => 'HR & payroll', 'sort' => 4, 'order' => 125, 'icon' => 'o-banknotes', 'path' => '/office/payroll', 'admin' => '/admin/payroll-runs', 'class' => PayrollRunResource::class, 'badge' => false, 'create' => false, 'model' => 'payroll'],
            ['label' => 'Prescriptions', 'group' => 'Pharmacy', 'sort' => 1, 'order' => 126, 'icon' => 'o-clipboard-document-list', 'path' => '/office/prescriptions', 'admin' => '/admin/prescriptions', 'class' => PrescriptionResource::class, 'badge' => false, 'create' => false, 'model' => 'prescription'],
            ['label' => 'Price Lists', 'group' => 'Pricing & tax', 'sort' => 1, 'order' => 127, 'icon' => 'o-currency-dollar', 'path' => '/office/price-lists', 'admin' => '/admin/price-lists', 'class' => PriceListResource::class, 'badge' => false, 'create' => false, 'model' => 'price list'],
            ['label' => 'Pricing rules', 'group' => 'Pricing & tax', 'sort' => 2, 'order' => 128, 'icon' => 'o-calculator', 'path' => '/office/pricing-rules', 'admin' => '/admin/pricing-rules', 'class' => PricingRuleResource::class, 'badge' => false, 'create' => false, 'model' => 'pricing rule'],
            ['label' => 'Products', 'group' => 'Catalog', 'sort' => 1, 'order' => 129, 'icon' => 'o-cube', 'path' => '/office/products', 'admin' => '/admin/products', 'class' => ProductResource::class, 'badge' => false, 'create' => true, 'model' => 'product'],
            ['label' => 'Projects', 'group' => 'Projects', 'sort' => 1, 'order' => 130, 'icon' => 'o-briefcase', 'path' => '/office/projects', 'admin' => '/admin/projects', 'class' => ProjectResource::class, 'badge' => false, 'create' => true, 'model' => 'project'],
            ['label' => 'Promotions', 'group' => 'Pricing & tax', 'sort' => 3, 'order' => 131, 'icon' => 'o-tag', 'path' => '/office/promotions', 'admin' => '/admin/promotions', 'class' => PromotionResource::class, 'badge' => false, 'create' => true, 'model' => 'promotion'],
            ['label' => 'Contracts and blanket orders', 'group' => 'Purchasing', 'sort' => 3, 'order' => 132, 'icon' => 'o-document-check', 'path' => '/office/agreements', 'admin' => '/admin/purchase-agreements', 'class' => PurchaseAgreementResource::class, 'badge' => false, 'create' => true, 'model' => 'agreement'],
            ['label' => 'Purchase orders', 'group' => 'Purchasing', 'sort' => 1, 'order' => 133, 'icon' => 'o-clipboard-document-list', 'path' => '/office/purchase-orders', 'admin' => '/admin/purchase-orders', 'class' => PurchaseOrderResource::class, 'badge' => true, 'create' => true, 'model' => 'purchase order'],
            ['label' => 'Purchase requests', 'group' => 'Purchasing', 'sort' => 1, 'order' => 134, 'icon' => 'o-clipboard-document-list', 'path' => '/office/purchase-requests', 'admin' => '/admin/purchase-requests', 'class' => PurchaseRequestResource::class, 'badge' => false, 'create' => true, 'model' => 'purchase request'],
            ['label' => 'Refill reminders', 'group' => 'Pharmacy', 'sort' => 5, 'order' => 135, 'icon' => 'o-bell-alert', 'path' => '/office/refill-reminders', 'admin' => '/admin/refill-reminders', 'class' => RefillReminderResource::class, 'badge' => false, 'create' => false, 'model' => 'refill reminder'],
            ['label' => 'Reorder levels', 'group' => 'Purchasing', 'sort' => 4, 'order' => 136, 'icon' => 'o-arrow-trending-up', 'path' => '/office/reorder-levels', 'admin' => '/admin/reorder-rules', 'class' => ReorderRuleResource::class, 'badge' => false, 'create' => false, 'model' => 'reorder rule'],
            ['label' => 'Rep targets', 'group' => 'Distribution', 'sort' => 5, 'order' => 137, 'icon' => 'o-flag', 'path' => '/office/distribution/targets', 'admin' => '/admin/rep-targets', 'class' => RepTargetResource::class, 'badge' => false, 'create' => false, 'model' => 'rep target'],
            ['label' => 'Repairs', 'group' => 'Electronics', 'sort' => 1, 'order' => 138, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/electronics/repairs', 'admin' => '/admin/repair-jobs', 'class' => RepairJobResource::class, 'badge' => false, 'create' => false, 'model' => 'repair job'],
            ['label' => 'Bookings', 'group' => 'Restaurant', 'sort' => 0, 'order' => 139, 'icon' => 'o-calendar-days', 'path' => '/office/restaurant/bookings', 'admin' => '/admin/reservations', 'class' => ReservationResource::class, 'badge' => false, 'create' => false, 'model' => 'booking'],
            ['label' => 'Review queue', 'group' => 'Sales', 'sort' => 3, 'order' => 140, 'icon' => 'o-exclamation-triangle', 'path' => '/office/review-queue', 'admin' => '/admin/review-items', 'class' => ReviewItemResource::class, 'badge' => true, 'create' => false, 'model' => 'review item'],
            ['label' => 'Requests for quotation', 'group' => 'Purchasing', 'sort' => 2, 'order' => 141, 'icon' => 'o-scale', 'path' => '/office/rfqs', 'admin' => '/admin/rfqs', 'class' => RfqResource::class, 'badge' => false, 'create' => true, 'model' => 'request for quotation'],
            ['label' => 'Roles', 'group' => 'People & access', 'sort' => 2, 'order' => 142, 'icon' => 'o-shield-check', 'path' => '/office/roles', 'admin' => '/admin/roles', 'class' => RoleResource::class, 'badge' => false, 'create' => true, 'model' => 'role'],
            ['label' => 'Channels', 'group' => 'Online', 'sort' => 2, 'order' => 143, 'icon' => 'o-globe-alt', 'path' => '/office/online/channels', 'admin' => '/admin/sales-channels', 'class' => SalesChannelResource::class, 'badge' => false, 'create' => true, 'model' => 'sales channel'],
            ['label' => 'Online orders', 'group' => 'Online', 'sort' => 1, 'order' => 144, 'icon' => 'o-shopping-bag', 'path' => '/office/online/orders', 'admin' => '/admin/sales-orders', 'class' => SalesOrderResource::class, 'badge' => true, 'create' => false, 'model' => 'online order'],
            ['label' => 'Routes', 'group' => 'Distribution', 'sort' => 3, 'order' => 145, 'icon' => 'o-map', 'path' => '/office/distribution/routes', 'admin' => '/admin/routes', 'class' => SalesRouteResource::class, 'badge' => false, 'create' => false, 'model' => 'route'],
            ['label' => 'Till sales', 'group' => 'Sales', 'sort' => 1, 'order' => 146, 'icon' => 'o-shopping-cart', 'path' => '/office/sales', 'admin' => '/admin/sales', 'class' => SaleResource::class, 'badge' => false, 'create' => false, 'model' => 'sale'],
            ['label' => 'Saved reports', 'group' => 'Reports', 'sort' => 2, 'order' => 147, 'icon' => 'o-bookmark', 'path' => '/office/saved-reports', 'admin' => '/admin/saved-reports', 'class' => SavedReportResource::class, 'badge' => false, 'create' => false, 'model' => 'saved report'],
            ['label' => 'Serial numbers', 'group' => 'Electronics', 'sort' => 2, 'order' => 148, 'icon' => 'o-qr-code', 'path' => '/office/electronics/serials', 'admin' => '/admin/serial-numbers', 'class' => SerialNumberResource::class, 'badge' => false, 'create' => false, 'model' => 'serial number'],
            ['label' => 'Prepaid passes', 'group' => 'Services', 'sort' => 3, 'order' => 149, 'icon' => 'o-ticket', 'path' => '/office/services/passes', 'admin' => '/admin/service-passes', 'class' => ServicePassResource::class, 'badge' => false, 'create' => false, 'model' => 'service pass'],
            ['label' => 'Till shifts', 'group' => 'Sales', 'sort' => 2, 'order' => 150, 'icon' => 'o-clock', 'path' => '/office/shifts', 'admin' => '/admin/shifts', 'class' => ShiftResource::class, 'badge' => false, 'create' => false, 'model' => 'shift'],
            ['label' => 'Stock adjustments', 'group' => 'Stock', 'sort' => 3, 'order' => 151, 'icon' => 'o-adjustments-vertical', 'path' => '/office/adjustments', 'admin' => '/admin/stock-adjustments', 'class' => StockAdjustmentResource::class, 'badge' => false, 'create' => true, 'model' => 'stock adjustment'],
            ['label' => 'Cost runs', 'group' => 'Stock', 'sort' => 60, 'order' => 152, 'icon' => 'o-calculator', 'path' => '/office/cost-runs', 'admin' => '/admin/stock-cost-runs', 'class' => StockCostRunResource::class, 'badge' => false, 'create' => true, 'model' => 'cost run'],
            ['label' => 'Stock counts', 'group' => 'Stock', 'sort' => 4, 'order' => 153, 'icon' => 'o-clipboard-document-check', 'path' => '/office/counts', 'admin' => '/admin/stock-counts', 'class' => StockCountResource::class, 'badge' => true, 'create' => false, 'model' => 'stock count'],
            ['label' => 'Stock on hand', 'group' => 'Stock', 'sort' => 1, 'order' => 154, 'icon' => 'o-archive-box', 'path' => '/office/stock', 'admin' => '/admin/stock-levels', 'class' => StockLevelResource::class, 'badge' => false, 'create' => false, 'model' => 'stock level'],
            ['label' => 'Stock ledger', 'group' => 'Stock', 'sort' => 2, 'order' => 155, 'icon' => 'o-arrows-right-left', 'path' => '/office/stock/movements', 'admin' => '/admin/stock-movements', 'class' => StockMovementResource::class, 'badge' => false, 'create' => false, 'model' => 'stock movement'],
            ['label' => 'Stock requests', 'group' => 'Stock', 'sort' => 4, 'order' => 156, 'icon' => 'o-hand-raised', 'path' => '/office/requests', 'admin' => '/admin/stock-requests', 'class' => StockRequestResource::class, 'badge' => true, 'create' => true, 'model' => 'stock request'],
            ['label' => 'Transfers', 'group' => 'Stock', 'sort' => 3, 'order' => 157, 'icon' => 'o-arrows-right-left', 'path' => '/office/transfers', 'admin' => '/admin/stock-transfers', 'class' => StockTransferResource::class, 'badge' => true, 'create' => true, 'model' => 'stock transfer'],
            ['label' => 'Gift cards & credit', 'group' => 'Sales', 'sort' => 5, 'order' => 158, 'icon' => 'o-gift', 'path' => '/office/gift-cards', 'admin' => '/admin/stored-values', 'class' => StoredValueResource::class, 'badge' => false, 'create' => false, 'model' => 'gift card'],
            ['label' => 'Styles', 'group' => 'Fashion', 'sort' => 1, 'order' => 159, 'icon' => 'o-swatch', 'path' => '/office/fashion/styles', 'admin' => '/admin/styles', 'class' => StyleResource::class, 'badge' => false, 'create' => false, 'model' => 'style'],
            ['label' => 'Supplier bills', 'group' => 'Finance', 'sort' => 10, 'order' => 160, 'icon' => 'o-document-text', 'path' => '/office/supplier-bills', 'admin' => '/admin/supplier-bills', 'class' => SupplierBillResource::class, 'badge' => true, 'create' => true, 'model' => 'supplier bill'],
            ['label' => 'Invoices from suppliers', 'group' => 'Purchasing', 'sort' => 7, 'order' => 161, 'icon' => 'o-inbox-stack', 'path' => '/office/supplier-invoices', 'admin' => '/admin/supplier-invoices', 'class' => SupplierInvoiceResource::class, 'badge' => true, 'create' => false, 'model' => 'invoice from a supplier'],
            ['label' => 'Supplier payments', 'group' => 'Finance', 'sort' => 11, 'order' => 162, 'icon' => 'o-banknotes', 'path' => '/office/supplier-payments', 'admin' => '/admin/supplier-payments', 'class' => SupplierPaymentResource::class, 'badge' => false, 'create' => false, 'model' => 'supplier payment'],
            ['label' => 'Returns to suppliers', 'group' => 'Stock', 'sort' => 8, 'order' => 163, 'icon' => 'o-truck', 'path' => '/office/supplier-returns', 'admin' => '/admin/supplier-returns', 'class' => SupplierReturnResource::class, 'badge' => false, 'create' => false, 'model' => 'supplier return'],
            ['label' => 'Suppliers', 'group' => 'Purchasing', 'sort' => 3, 'order' => 164, 'icon' => 'o-truck', 'path' => '/office/suppliers', 'admin' => '/admin/suppliers', 'class' => SupplierResource::class, 'badge' => false, 'create' => true, 'model' => 'supplier'],
            ['label' => 'Support access', 'group' => 'System', 'sort' => 8, 'order' => 165, 'icon' => 'o-lifebuoy', 'path' => '/office/support-access', 'admin' => '/admin/support-access-grants', 'class' => SupportAccessGrantResource::class, 'badge' => false, 'create' => false, 'model' => 'support access grant'],
            ['label' => 'Problem reports', 'group' => 'System', 'sort' => 7, 'order' => 166, 'icon' => 'o-lifebuoy', 'path' => '/office/problem-reports', 'admin' => '/admin/problem-reports', 'class' => SupportReportResource::class, 'badge' => true, 'create' => false, 'model' => 'problem report'],
            ['label' => 'Sync Center', 'group' => 'System', 'sort' => 4, 'order' => 167, 'icon' => 'o-arrow-path-rounded-square', 'path' => '/office/sync-center', 'admin' => '/admin/sync-peers', 'class' => SyncPeerResource::class, 'badge' => false, 'create' => false, 'model' => 'sync peer'],
            ['label' => 'Tax groups', 'group' => 'Pricing & tax', 'sort' => 2, 'order' => 168, 'icon' => 'o-calculator', 'path' => '/office/tax-groups', 'admin' => '/admin/tax-groups', 'class' => TaxGroupResource::class, 'badge' => true, 'create' => false, 'model' => 'tax group'],
            ['label' => 'Tax Rates', 'group' => 'Pricing & tax', 'sort' => 3, 'order' => 169, 'icon' => 'o-receipt-percent', 'path' => '/office/tax-rates', 'admin' => '/admin/tax-rates', 'class' => TaxRateResource::class, 'badge' => false, 'create' => false, 'model' => 'tax rate'],
            ['label' => fn () => ServiceUi::can('helpdesk.view') ? 'Tickets' : 'My requests', 'group' => 'Service desk', 'sort' => 1, 'order' => 170, 'icon' => 'o-lifebuoy', 'path' => '/office/tickets', 'admin' => '/admin/tickets', 'class' => TicketResource::class, 'badge' => true, 'create' => true, 'model' => 'ticket'],
            ['label' => 'Till drawer', 'group' => 'Sales', 'sort' => 3, 'order' => 171, 'icon' => 'o-inbox-arrow-down', 'path' => '/office/drawer', 'admin' => '/admin/till-drawer-events', 'class' => TillDrawerEventResource::class, 'badge' => false, 'create' => false, 'model' => 'till drawer event'],
            ['label' => 'Units of measure', 'group' => 'Catalog', 'sort' => 4, 'order' => 172, 'icon' => 'o-scale', 'path' => '/office/units', 'admin' => '/admin/uoms', 'class' => UomResource::class, 'badge' => false, 'create' => false, 'model' => 'uom'],
            ['label' => 'Users', 'group' => 'People & access', 'sort' => 1, 'order' => 173, 'icon' => 'o-users', 'path' => '/office/users', 'admin' => '/admin/users', 'class' => UserResource::class, 'badge' => false, 'create' => true, 'model' => 'user'],
            ['label' => 'Van settlements', 'group' => 'Distribution', 'sort' => 2, 'order' => 174, 'icon' => 'o-clipboard-document-check', 'path' => '/office/distribution/settlements', 'admin' => '/admin/van-settlements', 'class' => VanSettlementResource::class, 'badge' => false, 'create' => false, 'model' => 'van settlement'],
            ['label' => 'Vans', 'group' => 'Distribution', 'sort' => 1, 'order' => 175, 'icon' => 'o-truck', 'path' => '/office/distribution/vans', 'admin' => '/admin/vans', 'class' => VanResource::class, 'badge' => false, 'create' => false, 'model' => 'van'],
            ['label' => 'Visits', 'group' => 'Distribution', 'sort' => 4, 'order' => 176, 'icon' => 'o-map-pin', 'path' => '/office/distribution/visits', 'admin' => '/admin/visits', 'class' => VisitResource::class, 'badge' => false, 'create' => false, 'model' => 'visit'],
            ['label' => 'Waybills', 'group' => 'Stock', 'sort' => 9, 'order' => 177, 'icon' => 'o-truck', 'path' => '/office/waybills', 'admin' => '/admin/waybills', 'class' => WaybillResource::class, 'badge' => false, 'create' => true, 'model' => 'waybill'],
            ['label' => 'WhatsApp orders', 'group' => 'Online', 'sort' => 2, 'order' => 178, 'icon' => 'o-chat-bubble-left-right', 'path' => '/office/online/whatsapp', 'admin' => '/admin/whatsapp-orders', 'class' => WhatsappOrderResource::class, 'badge' => true, 'create' => false, 'model' => 'WhatsApp order'],
            ['label' => 'Work centres', 'group' => 'Manufacturing', 'sort' => 5, 'order' => 179, 'icon' => 'o-cog-6-tooth', 'path' => '/office/manufacturing/centres', 'admin' => '/admin/work-centres', 'class' => WorkCentreResource::class, 'badge' => false, 'create' => false, 'model' => 'work centre'],
            ['label' => 'Work orders', 'group' => 'Manufacturing', 'sort' => 1, 'order' => 180, 'icon' => 'o-wrench-screwdriver', 'path' => '/office/manufacturing/orders', 'admin' => '/admin/work-orders', 'class' => WorkOrderResource::class, 'badge' => false, 'create' => false, 'model' => 'work order'],
        ];
    }
}
