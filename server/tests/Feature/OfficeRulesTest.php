<?php

use App\Filament\Pages\AccessReviewPage;
use App\Filament\Pages\AccountingExportPage;
use App\Filament\Pages\AgedPayables;
use App\Filament\Pages\AgedReceivables;
use App\Filament\Pages\Backups;
use App\Filament\Pages\BankReconciliation;
use App\Filament\Pages\BatchesExpiry;
use App\Filament\Pages\BrandingPage;
use App\Filament\Pages\Budgets;
use App\Filament\Pages\CashDesk;
use App\Filament\Pages\CashSetup;
use App\Filament\Pages\CloseDay;
use App\Filament\Pages\CommissionReport;
use App\Filament\Pages\CompanyWideAccess;
use App\Filament\Pages\ConfirmItsYou;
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
use App\Filament\Pages\PayrollProfilePage;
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
use App\Filament\Resources\AssetClasses\AssetClassResource;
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
use App\Filament\Resources\Departments\DepartmentResource;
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
use App\Filament\Vendor\Pages\SupportConsole;
use App\Filament\Widgets\Panels\MyApprovals;
use App\Filament\Widgets\Panels\PharmacyPanel;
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
use App\Office\Rules\AssetClassRules;
use App\Office\Rules\AuditEventRules;
use App\Office\Rules\BackupsRules;
use App\Office\Rules\BankAccountRules;
use App\Office\Rules\BankReconciliationRules;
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
use App\Office\Rules\ConfirmItsYouRules;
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
use App\Office\Rules\DepartmentRules;
use App\Office\Rules\DeviceRules;
use App\Office\Rules\DiningOrderRules;
use App\Office\Rules\DiningTableRules;
use App\Office\Rules\DirectPurchaseRules;
use App\Office\Rules\DistributionReportRules;
use App\Office\Rules\DrugInteractionRules;
use App\Office\Rules\EmployeeLoanRules;
use App\Office\Rules\EmployeeRules;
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
use App\Office\Rules\MyApprovalsRules;
use App\Office\Rules\MyDayRules;
use App\Office\Rules\MyHrRules;
use App\Office\Rules\MyTimeRules;
use App\Office\Rules\NhisClaimRules;
use App\Office\Rules\OfficeReturnRules;
use App\Office\Rules\OwnerTodayRules;
use App\Office\Rules\PayrollProfileRules;
use App\Office\Rules\PayrollRunRules;
use App\Office\Rules\PharmacyMarkdownsRules;
use App\Office\Rules\PharmacyPanelRules;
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
use App\Security\ScopeType;
use App\Support\RequestMemo;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\Builder;

/**
 * The new back office's own page rules (classic removal part 3, owner 2026-12-02): each App\Office\Rules class answers
 * exactly as the classic page it came from (who may open it, add, change, delete or view a record, whether it is in the
 * menu, its count, and which records it lists), for the owner and many roles. Kept until the classic pages go (part 4).
 */
function rulesPairs(): array
{
    return [
        [AccessRequestResource::class, AccessRequestRules::class, 'resource'],
        [AccessReviewPage::class, AccessReviewRules::class, 'page'],
        [AccountResource::class, AccountRules::class, 'resource'],
        [AccountingExportPage::class, AccountingExportRules::class, 'page'],
        [AgedPayables::class, AgedPayablesRules::class, 'page'],
        [AgedReceivables::class, AgedReceivablesRules::class, 'page'],
        [AiAlertResource::class, AiAlertRules::class, 'resource'],
        [AiRequestResource::class, AiRequestRules::class, 'resource'],
        [AlterationResource::class, AlterationRules::class, 'resource'],
        [ApiClientResource::class, ApiClientRules::class, 'resource'],
        [AppointmentResource::class, AppointmentRules::class, 'resource'],
        [AssetClassResource::class, AssetClassRules::class, 'resource'],
        [AuditEventResource::class, AuditEventRules::class, 'resource'],
        [Backups::class, BackupsRules::class, 'page'],
        [BankAccountResource::class, BankAccountRules::class, 'resource'],
        [BankReconciliation::class, BankReconciliationRules::class, 'page'],
        [BatchesExpiry::class, BatchesExpiryRules::class, 'page'],
        [BinResource::class, BinRules::class, 'resource'],
        [BomResource::class, BomRules::class, 'resource'],
        [BranchResource::class, BranchRules::class, 'resource'],
        [BrandResource::class, BrandRules::class, 'resource'],
        [BrandingPage::class, BrandingRules::class, 'page'],
        [Budgets::class, BudgetsRules::class, 'page'],
        [CashDesk::class, CashDeskRules::class, 'page'],
        [CashSetup::class, CashSetupRules::class, 'page'],
        [CategoryResource::class, CategoryRules::class, 'resource'],
        [CloseDay::class, CloseDayRules::class, 'page'],
        [CommissionReport::class, CommissionReportRules::class, 'page'],
        [CompanyWideAccess::class, CompanyWideAccessRules::class, 'page'],
        [ComputerResource::class, ComputerRules::class, 'resource'],
        [ConfirmItsYou::class, ConfirmItsYouRules::class, 'page'],
        [ConsignmentToPay::class, ConsignmentToPayRules::class, 'page'],
        [ControlledDrugRegister::class, ControlledDrugRegisterRules::class, 'page'],
        [Copilot::class, CopilotRules::class, 'page'],
        [CrmCampaignResource::class, CrmCampaignRules::class, 'resource'],
        [CrmDealResource::class, CrmDealRules::class, 'resource'],
        [CrmFollowUps::class, CrmFollowUpsRules::class, 'page'],
        [CrmLeadResource::class, CrmLeadRules::class, 'resource'],
        [CrmPipeline::class, CrmPipelineRules::class, 'page'],
        [CrmStageResource::class, CrmStageRules::class, 'resource'],
        [CustomerOrderResource::class, CustomerOrderRules::class, 'resource'],
        [CustomerPaymentResource::class, CustomerPaymentRules::class, 'resource'],
        [CustomerResource::class, CustomerRules::class, 'resource'],
        [CustomerScreen::class, CustomerScreenRules::class, 'page'],
        [Dashboard::class, DashboardRules::class, 'page'],
        [DepartmentResource::class, DepartmentRules::class, 'resource'],
        [DeviceResource::class, DeviceRules::class, 'resource'],
        [DiningOrderResource::class, DiningOrderRules::class, 'resource'],
        [DiningTableResource::class, DiningTableRules::class, 'resource'],
        [DirectPurchaseResource::class, DirectPurchaseRules::class, 'resource'],
        [DistributionReport::class, DistributionReportRules::class, 'page'],
        [DrugInteractionResource::class, DrugInteractionRules::class, 'resource'],
        [EmployeeLoanResource::class, EmployeeLoanRules::class, 'resource'],
        [EmployeeResource::class, EmployeeRules::class, 'resource'],
        [EstimatedCosts::class, EstimatedCostsRules::class, 'page'],
        [ExpenseClaimResource::class, ExpenseClaimRules::class, 'resource'],
        [ExpiryReturns::class, ExpiryReturnsRules::class, 'page'],
        [FinancialReports::class, FinancialReportsRules::class, 'page'],
        [FiscalPeriodResource::class, FiscalPeriodRules::class, 'resource'],
        [FiscalSubmissionResource::class, FiscalSubmissionRules::class, 'resource'],
        [FixedAssetResource::class, FixedAssetRules::class, 'resource'],
        [GoLive::class, GoLiveRules::class, 'page'],
        [GoodsReceiptResource::class, GoodsReceiptRules::class, 'resource'],
        [GroceryMarkdowns::class, GroceryMarkdownsRules::class, 'page'],
        [HealthReadingsPage::class, HealthReadingsRules::class, 'page'],
        [ImportData::class, ImportDataRules::class, 'page'],
        [IncomeControl::class, IncomeControlRules::class, 'page'],
        [IndustryResource::class, IndustryRules::class, 'resource'],
        [Insights::class, InsightsRules::class, 'page'],
        [IntegrationsPage::class, IntegrationsRules::class, 'page'],
        [InvoiceResource::class, InvoiceRules::class, 'resource'],
        [IotAlarms::class, IotAlarmsRules::class, 'page'],
        [IotClouds::class, IotCloudsRules::class, 'page'],
        [IotSensorResource::class, IotSensorRules::class, 'resource'],
        [ItActivity::class, ItActivityRules::class, 'page'],
        [JournalEntryResource::class, JournalEntryRules::class, 'resource'],
        [KitchenStationResource::class, KitchenStationRules::class, 'resource'],
        [LandedCostResource::class, LandedCostRules::class, 'resource'],
        [LeaveRequestResource::class, LeaveRequestRules::class, 'resource'],
        [LegalEntityResource::class, LegalEntityRules::class, 'resource'],
        [LicenceKeyResource::class, LicenceKeyRules::class, 'resource'],
        [LicensePage::class, LicenseRules::class, 'page'],
        [MaintenanceAssetResource::class, MaintenanceAssetRules::class, 'resource'],
        [MaintenanceOrderResource::class, MaintenanceOrderRules::class, 'resource'],
        [ManageModules::class, ManageModulesRules::class, 'page'],
        [ManageSettings::class, ManageSettingsRules::class, 'page'],
        [MedicineSignoffs::class, MedicineSignoffsRules::class, 'page'],
        [MembershipPlanResource::class, MembershipPlanRules::class, 'resource'],
        [MembershipResource::class, MembershipRules::class, 'resource'],
        [MessageResource::class, MessageRules::class, 'resource'],
        [MessageTemplateResource::class, MessageTemplateRules::class, 'resource'],
        [MessagingSetup::class, MessagingSetupRules::class, 'page'],
        [ModifierGroupResource::class, ModifierGroupRules::class, 'resource'],
        [MomoChargeResource::class, MomoChargeRules::class, 'resource'],
        [MoneyTransferResource::class, MoneyTransferRules::class, 'resource'],
        [MyApprovals::class, MyApprovalsRules::class, 'widget'],
        [MyDay::class, MyDayRules::class, 'page'],
        [MyHr::class, MyHrRules::class, 'page'],
        [MyTime::class, MyTimeRules::class, 'page'],
        [NhisClaimResource::class, NhisClaimRules::class, 'resource'],
        [OfficeReturnResource::class, OfficeReturnRules::class, 'resource'],
        [OwnerTodayPage::class, OwnerTodayRules::class, 'page'],
        [PayrollProfilePage::class, PayrollProfileRules::class, 'page'],
        [PayrollRunResource::class, PayrollRunRules::class, 'resource'],
        [PharmacyMarkdowns::class, PharmacyMarkdownsRules::class, 'page'],
        [PharmacyPanel::class, PharmacyPanelRules::class, 'widget'],
        [PossibleDuplicates::class, PossibleDuplicatesRules::class, 'page'],
        [PrescriptionResource::class, PrescriptionRules::class, 'resource'],
        [PriceListExport::class, PriceListExportRules::class, 'page'],
        [PriceListResource::class, PriceListRules::class, 'resource'],
        [PricesToReview::class, PricesToReviewRules::class, 'page'],
        [PricingRuleResource::class, PricingRuleRules::class, 'resource'],
        [ProductResource::class, ProductRules::class, 'resource'],
        [ProductionPlanning::class, ProductionPlanningRules::class, 'page'],
        [ProjectRates::class, ProjectRatesRules::class, 'page'],
        [ProjectResource::class, ProjectRules::class, 'resource'],
        [PromotionResource::class, PromotionRules::class, 'resource'],
        [PurchaseAgreementResource::class, PurchaseAgreementRules::class, 'resource'],
        [PurchaseOrderResource::class, PurchaseOrderRules::class, 'resource'],
        [PurchaseRequestResource::class, PurchaseRequestRules::class, 'resource'],
        [RefillReminderResource::class, RefillReminderRules::class, 'resource'],
        [ReorderRuleResource::class, ReorderRuleRules::class, 'resource'],
        [ReorderSuggestions::class, ReorderSuggestionsRules::class, 'page'],
        [RepTargetResource::class, RepTargetRules::class, 'resource'],
        [RepairJobResource::class, RepairJobRules::class, 'resource'],
        [ReportBuilder::class, ReportBuilderRules::class, 'page'],
        [ReservationResource::class, ReservationRules::class, 'resource'],
        [RestaurantReport::class, RestaurantReportRules::class, 'page'],
        [ReturnsReport::class, ReturnsReportRules::class, 'page'],
        [ReviewItemResource::class, ReviewItemRules::class, 'resource'],
        [RfqResource::class, RfqRules::class, 'resource'],
        [RoleResource::class, RoleRules::class, 'resource'],
        [SaleResource::class, SaleRules::class, 'resource'],
        [SalesChannelResource::class, SalesChannelRules::class, 'resource'],
        [SalesOrderResource::class, SalesOrderRules::class, 'resource'],
        [SalesRouteResource::class, SalesRouteRules::class, 'resource'],
        [SavedReportResource::class, SavedReportRules::class, 'resource'],
        [ScaleItems::class, ScaleItemsRules::class, 'page'],
        [SerialNumberResource::class, SerialNumberRules::class, 'resource'],
        [ServiceLevels::class, ServiceLevelsRules::class, 'page'],
        [ServicePassResource::class, ServicePassRules::class, 'resource'],
        [SetupWizard::class, SetupWizardRules::class, 'page'],
        [SharedProductsPage::class, SharedProductsRules::class, 'page'],
        [ShiftResource::class, ShiftRules::class, 'resource'],
        [ShrinkReport::class, ShrinkReportRules::class, 'page'],
        [SlowStock::class, SlowStockRules::class, 'page'],
        [SpendAnalyticsPage::class, SpendAnalyticsRules::class, 'page'],
        [StaffCalendar::class, StaffCalendarRules::class, 'page'],
        [StaffCards::class, StaffCardsRules::class, 'page'],
        [StockAdjustmentResource::class, StockAdjustmentRules::class, 'resource'],
        [StockCostRunResource::class, StockCostRunRules::class, 'resource'],
        [StockCountResource::class, StockCountRules::class, 'resource'],
        [StockLevelResource::class, StockLevelRules::class, 'resource'],
        [StockMovementResource::class, StockMovementRules::class, 'resource'],
        [StockRequestResource::class, StockRequestRules::class, 'resource'],
        [StockTransferResource::class, StockTransferRules::class, 'resource'],
        [StoredValueResource::class, StoredValueRules::class, 'resource'],
        [StyleReport::class, StyleReportRules::class, 'page'],
        [StyleResource::class, StyleRules::class, 'resource'],
        [SuggestedLevels::class, SuggestedLevelsRules::class, 'page'],
        [SupplierBillResource::class, SupplierBillRules::class, 'resource'],
        [SupplierInvoiceResource::class, SupplierInvoiceRules::class, 'resource'],
        [SupplierPaymentResource::class, SupplierPaymentRules::class, 'resource'],
        [SupplierReturnResource::class, SupplierReturnRules::class, 'resource'],
        [SupplierResource::class, SupplierRules::class, 'resource'],
        [SupportAccessGrantResource::class, SupportAccessGrantRules::class, 'resource'],
        [SupportConsole::class, SupportConsoleRules::class, 'page'],
        [SupportReportResource::class, SupportReportRules::class, 'resource'],
        [SyncPeerResource::class, SyncPeerRules::class, 'resource'],
        [SystemHealthPage::class, SystemHealthRules::class, 'page'],
        [TaxGroupResource::class, TaxGroupRules::class, 'resource'],
        [TaxRateResource::class, TaxRateRules::class, 'resource'],
        [TemperatureLog::class, TemperatureLogRules::class, 'page'],
        [TicketResource::class, TicketRules::class, 'resource'],
        [TillDrawerEventResource::class, TillDrawerEventRules::class, 'resource'],
        [TillFavourites::class, TillFavouritesRules::class, 'page'],
        [TillRequests::class, TillRequestsRules::class, 'page'],
        [TimeApprovals::class, TimeApprovalsRules::class, 'page'],
        [Timesheets::class, TimesheetsRules::class, 'page'],
        [UomResource::class, UomRules::class, 'resource'],
        [UserResource::class, UserRules::class, 'resource'],
        [VanResource::class, VanRules::class, 'resource'],
        [VanSettlementResource::class, VanSettlementRules::class, 'resource'],
        [VisitResource::class, VisitRules::class, 'resource'],
        [WaybillResource::class, WaybillRules::class, 'resource'],
        [WhatsappOrderResource::class, WhatsappOrderRules::class, 'resource'],
        [WithholdingTaxReturn::class, WithholdingTaxReturnRules::class, 'page'],
        [WorkCentreResource::class, WorkCentreRules::class, 'resource'],
        [WorkOrderResource::class, WorkOrderRules::class, 'resource'],
    ];
}

/** What a class answers, as text, for comparing (an error counts as an answer). */
function rulesAnswer(callable $ask): string
{
    try {
        $v = $ask();
        if ($v instanceof Builder) {
            return $v->toRawSql().' | with: '.implode(',', array_keys($v->getEagerLoads()));
        }

        return var_export($v, true);
    } catch (Throwable $e) {
        return 'error: '.$e::class;
    }
}

function rulesCompare(string $classic, string $rules, string $kind): array
{
    $asks = match ($kind) {
        'resource' => ['canAccess', 'canViewAny', 'canCreate', 'shouldRegisterNavigation', 'getNavigationBadge', 'getEloquentQuery'],
        'page' => ['canAccess', 'shouldRegisterNavigation', 'getNavigationBadge'],
        default => ['canView'],
    };
    $out = [];
    foreach ($asks as $m) {
        if (! method_exists($rules, $m) || ! method_exists($classic, $m)) {
            continue;
        }
        $a = rulesAnswer(fn () => $classic::$m());
        $b = rulesAnswer(fn () => $rules::$m());
        if ($a !== $b) {
            $out[] = "$classic::$m: classic=$a rules=$b";
        }
    }
    if ($kind === 'resource' && method_exists($classic, 'getModel') && ($model = $classic::getModel()) && ($record = rescue(fn () => $model::query()->first(), null, false))) {
        foreach (['canEdit', 'canDelete', 'canView'] as $m) {
            if (method_exists($rules, $m)) {
                $a = rulesAnswer(fn () => $classic::$m($record));
                $b = rulesAnswer(fn () => $rules::$m($record));
                if ($a !== $b) {
                    $out[] = "$classic::$m(record): classic=$a rules=$b";
                }
            }
        }
    }

    return $out;
}

beforeEach(function () {
    [$this->tenant, $this->owner] = installCompany();
    $this->branches = setUpBranches($this->owner);
    Filament::setCurrentPanel('admin');
});

it('answers every page rule as the classic page did', function (string $role, int $level, ?string $scope) {
    if ($role === 'owner, before setup') {
        $this->tenant->forceFill(['setup_completed_at' => null])->save();
        $role = 'owner';
    }
    $user = $role === 'owner' ? $this->owner
        : staff($this->owner, 'u'.$level.$role, $level, $role, $scope === 'branch' ? ScopeType::Branch : null, $scope === 'branch' ? $this->branches['HQ']->id : null);
    $this->actingAs(withMfa($user->fresh()), 'web');
    app()->forgetInstance(RequestMemo::class);

    $differences = [];
    foreach (rulesPairs() as [$classic, $rules, $kind]) {
        array_push($differences, ...rulesCompare($classic, $rules, $kind));
    }
    expect($differences)->toBe([]);
})->with([
    'owner' => ['owner', 9, null],
    'owner before setup' => ['owner, before setup', 9, null],
    'teller' => ['teller', 2, 'branch'],
    'storekeeper' => ['storekeeper', 2, 'branch'],
    'branch manager' => ['branch_manager', 4, 'branch'],
    'accountant' => ['accountant', 4, null],
    'it admin' => ['it_admin', 4, null],
    'pharmacist' => ['pharmacist', 4, 'branch'],
    'hr manager' => ['hr_manager', 4, null],
    'customer service' => ['customer_service', 2, 'branch'],
    'technician' => ['technician', 2, 'branch'],
    'general manager' => ['general_manager', 5, null],
    'purchasing officer' => ['purchasing_officer', 2, 'branch'],
    'auditor' => ['auditor', 1, null],
]);
