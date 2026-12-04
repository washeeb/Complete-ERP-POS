<?php

use App\Domain\Access\AccessService;
use App\Domain\Access\SignInGuard;
use App\Domain\Crm\Crm;
use App\Domain\Purchasing\OrderSender;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Http\Controllers\AccessRequestController;
use App\Http\Controllers\BrandAssetController;
use App\Http\Controllers\DisplayImageController;
use App\Http\Controllers\ExpenseReceiptController;
use App\Http\Controllers\Office\AccessPagesController as OfficeAccessPagesController;
use App\Http\Controllers\Office\AccountingExportController as OfficeAccountingExportController;
use App\Http\Controllers\Office\AdjustmentsController as OfficeAdjustmentsController;
use App\Http\Controllers\Office\AssetsController as OfficeAssetsController;
use App\Http\Controllers\Office\BankingController as OfficeBankingController;
use App\Http\Controllers\Office\BatchesController as OfficeBatchesController;
use App\Http\Controllers\Office\BooksController as OfficeBooksController;
use App\Http\Controllers\Office\CashController as OfficeCashController;
use App\Http\Controllers\Office\CatalogToolsController as OfficeCatalogToolsController;
use App\Http\Controllers\Office\CompanyController as OfficeCompanyController;
use App\Http\Controllers\Office\ConnectionsController as OfficeConnectionsController;
use App\Http\Controllers\Office\CostingController as OfficeCostingController;
use App\Http\Controllers\Office\CounterController as OfficeCounterController;
use App\Http\Controllers\Office\CountsController as OfficeCountsController;
use App\Http\Controllers\Office\CrmController as OfficeCrmController;
use App\Http\Controllers\Office\CustomerOrdersController as OfficeCustomerOrdersController;
use App\Http\Controllers\Office\CustomersController as OfficeCustomersController;
use App\Http\Controllers\Office\CustomerScreenController as OfficeCustomerScreenController;
use App\Http\Controllers\Office\DevicesController as OfficeDevicesController;
use App\Http\Controllers\Office\DirectPurchasesController as OfficeDirectPurchasesController;
use App\Http\Controllers\Office\DistributionController as OfficeDistributionController;
use App\Http\Controllers\Office\ElectronicsController as OfficeElectronicsController;
use App\Http\Controllers\Office\EvatController as OfficeEvatController;
use App\Http\Controllers\Office\ExpenseClaimsController as OfficeExpenseClaimsController;
use App\Http\Controllers\Office\ExpiryController as OfficeExpiryController;
use App\Http\Controllers\Office\ExportController as OfficeExportController;
use App\Http\Controllers\Office\FashionController as OfficeFashionController;
use App\Http\Controllers\Office\FrameController as OfficeFrameController;
use App\Http\Controllers\Office\GoLiveController as OfficeGoLiveController;
use App\Http\Controllers\Office\GoodsReceiptsController as OfficeGoodsReceiptsController;
use App\Http\Controllers\Office\HrController as OfficeHrController;
use App\Http\Controllers\Office\HrSetupController as OfficeHrSetupController;
use App\Http\Controllers\Office\InsightsAiController as OfficeInsightsAiController;
use App\Http\Controllers\Office\InvoicesController as OfficeInvoicesController;
use App\Http\Controllers\Office\JournalsController as OfficeJournalsController;
use App\Http\Controllers\Office\MaintenanceController as OfficeMaintenanceController;
use App\Http\Controllers\Office\ManufacturingController as OfficeManufacturingController;
use App\Http\Controllers\Office\MergeController as OfficeMergeController;
use App\Http\Controllers\Office\MessagingController as OfficeMessagingController;
use App\Http\Controllers\Office\NotificationsController as OfficeNotificationsController;
use App\Http\Controllers\Office\OfficeController;
use App\Http\Controllers\Office\OnlineController as OfficeOnlineController;
use App\Http\Controllers\Office\PharmacyClaimsController as OfficePharmacyClaimsController;
use App\Http\Controllers\Office\PharmacyController as OfficePharmacyController;
use App\Http\Controllers\Office\PricingController as OfficePricingController;
use App\Http\Controllers\Office\ProcurementController as OfficeProcurementController;
use App\Http\Controllers\Office\ProductsController as OfficeProductsController;
use App\Http\Controllers\Office\ProfileController as OfficeProfileController;
use App\Http\Controllers\Office\ProjectsController as OfficeProjectsController;
use App\Http\Controllers\Office\PromotionsController as OfficePromotionsController;
use App\Http\Controllers\Office\PurchaseOrdersController as OfficePurchaseOrdersController;
use App\Http\Controllers\Office\ReceivablesController as OfficeReceivablesController;
use App\Http\Controllers\Office\ReconfirmController as OfficeReconfirmController;
use App\Http\Controllers\Office\ReferenceListsController as OfficeReferenceListsController;
use App\Http\Controllers\Office\ReorderController as OfficeReorderController;
use App\Http\Controllers\Office\ReportsController as OfficeReportsController;
use App\Http\Controllers\Office\RequestsController as OfficeRequestsController;
use App\Http\Controllers\Office\RestaurantController as OfficeRestaurantController;
use App\Http\Controllers\Office\ReturnsController as OfficeReturnsController;
use App\Http\Controllers\Office\RolesController as OfficeRolesController;
use App\Http\Controllers\Office\SalesController as OfficeSalesController;
use App\Http\Controllers\Office\SalesDeskController as OfficeSalesDeskController;
use App\Http\Controllers\Office\SensorsController as OfficeSensorsController;
use App\Http\Controllers\Office\ServiceDeskController as OfficeServiceDeskController;
use App\Http\Controllers\Office\ServicesController as OfficeServicesController;
use App\Http\Controllers\Office\SettingsController as OfficeSettingsController;
use App\Http\Controllers\Office\SetupWizardController as OfficeSetupWizardController;
use App\Http\Controllers\Office\ShiftsController as OfficeShiftsController;
use App\Http\Controllers\Office\SignInController as OfficeSignInController;
use App\Http\Controllers\Office\StockController as OfficeStockController;
use App\Http\Controllers\Office\StockFloorController as OfficeStockFloorController;
use App\Http\Controllers\Office\StockReportsController as OfficeStockReportsController;
use App\Http\Controllers\Office\SupplierBillsController as OfficeSupplierBillsController;
use App\Http\Controllers\Office\SupplierInvoicesController as OfficeSupplierInvoicesController;
use App\Http\Controllers\Office\SupplierPaymentsController as OfficeSupplierPaymentsController;
use App\Http\Controllers\Office\SuppliersController as OfficeSuppliersController;
use App\Http\Controllers\Office\SupportConsoleController as OfficeSupportConsoleController;
use App\Http\Controllers\Office\SystemController as OfficeSystemController;
use App\Http\Controllers\Office\TillFavouritesController as OfficeTillFavouritesController;
use App\Http\Controllers\Office\TodayController as OfficeTodayController;
use App\Http\Controllers\Office\TransfersController as OfficeTransfersController;
use App\Http\Controllers\Office\UsersController as OfficeUsersController;
use App\Http\Controllers\PrintController;
use App\Http\Controllers\RemoteConnectController;
use App\Http\Controllers\RfqQuoteController;
use App\Http\Controllers\ServiceDeskPublicController;
use App\Http\Controllers\StockPhotoController;
use App\Http\Controllers\StorefrontController;
use App\Http\Controllers\SupplierPortalController;
use App\Http\Controllers\SupportScreenshotController;
use App\Http\Controllers\WaybillConfirmController;
use App\Http\Controllers\WhatsappMediaController;
use App\Http\Middleware\OfficeMfa;
use App\Http\Middleware\SignOutWhenIdle;
use App\Http\Middleware\TrackComputer;
use App\Models\PurchaseAgreement;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Security\Authorizer;
use App\Security\Passkeys\PasskeyLoginController;
use App\Support\Progress;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Spatie\LaravelPasskeys\Http\Controllers\GeneratePasskeyAuthenticationOptionsController;

Route::get('/', fn () => redirect()->away(rtrim(url('/'), '/').'/office/')); // the back office

// The new back office (React + Fluent UI, built into public/office by `npm run build:office` in pos/). The page, and what it
// shows (OfficeController), for people signed in to the back office; pages not yet rebuilt open inside it.
// redirect()->away with the full address: redirect('/office/') would drop the final slash and send /office back to itself.
Route::get('/office', fn () => redirect()->away(rtrim(url('/'), '/').'/office/'));
// Signed out in the new back office: sign in, then back to the same page of it (only ever a page of /office).
Route::get('/office-signin', [OfficeController::class, 'signIn'])->name('office.sign-in');
// Signing in to the new back office (part 41): the page opens signed out; its steps (office-auth) are those of the current
// sign-in. Sign-out and setting up two-factor sign-in stay open to someone the two-factor rule is sending there.
// As the current back office: TrackComputer gives each browser its lasting ID (Setup → Computers, the audit log's computer);
// SignOutWhenIdle signs IT and support out after 15 minutes without a click or key.
Route::get('/office/sign-in', [OfficeController::class, 'signInPage'])->middleware(TrackComputer::class)->name('office.sign-in-page');
Route::prefix('office-auth')->middleware(['throttle:30,1,office-auth', TrackComputer::class])->group(function () {
    Route::get('state', [OfficeSignInController::class, 'state']);
    Route::post('sign-in', [OfficeSignInController::class, 'signIn']);
    Route::post('verify', [OfficeSignInController::class, 'verify']);
    Route::post('choose', [OfficeSignInController::class, 'choose']);
    Route::post('cancel', [OfficeSignInController::class, 'cancel']);
});
Route::prefix('office-api')->middleware(['auth', 'throttle:120,1,office', TrackComputer::class, SignOutWhenIdle::class])->group(function () {
    Route::post('sign-out', [OfficeSignInController::class, 'signOut']);
    Route::get('two-factor-setup', [OfficeProfileController::class, 'setupState']);
    Route::post('profile/two-factor/start', [OfficeProfileController::class, 'twoFactorStart']);
    Route::post('profile/two-factor/confirm', [OfficeProfileController::class, 'twoFactorConfirm']);
});
Route::get('/office/{path?}', [OfficeController::class, 'index'])->where('path', '.*')->middleware([TrackComputer::class, SignOutWhenIdle::class, OfficeMfa::class])->name('office');
Route::prefix('office-api')->middleware(['auth', 'throttle:120,1,office', TrackComputer::class, SignOutWhenIdle::class, OfficeMfa::class])->group(function () {
    Route::get('me', [OfficeController::class, 'me']);
    Route::post('scope', [OfficeController::class, 'scope']); // the industry and branch shown (parts 43, 45)
    // The bell (part 43): the person's notifications.
    Route::get('notifications', [OfficeNotificationsController::class, 'index']);
    Route::get('notifications/count', [OfficeNotificationsController::class, 'count']);
    Route::post('notifications/{id}/read', [OfficeNotificationsController::class, 'read'])->whereUuid('id');
    Route::post('notifications/read-all', [OfficeNotificationsController::class, 'readAll']);
    Route::post('notifications/clear', [OfficeNotificationsController::class, 'clear']);
    Route::get('menu', [OfficeController::class, 'menu']);
    Route::get('search', [OfficeController::class, 'search']);
    // Around every page, as the classic back office (classic removal part 4): the notices across the top, Powered by, Report a problem.
    Route::get('frame', [OfficeFrameController::class, 'frame']);
    Route::post('problems', [OfficeFrameController::class, 'report'])->middleware('throttle:10,10,office-problems');
    Route::post('prefs', [OfficeController::class, 'prefs']);
    Route::get('home', [OfficeController::class, 'home']);
    Route::post('home-layout', [OfficeController::class, 'homeLayout']);
    Route::get('todo', [OfficeController::class, 'todo']);
    Route::get('todo-count', [OfficeController::class, 'todoCount']);
    Route::post('till-requests/{id}/decide', [OfficeController::class, 'decideTillRequest'])->whereUuid('id');
    // Screens rebuilt in the new back office (release 2: sales and shifts).
    Route::get('sales', [OfficeSalesController::class, 'index']);
    Route::get('sales/options', [OfficeSalesController::class, 'options']);
    Route::get('sales/{id}', [OfficeSalesController::class, 'show'])->whereUuid('id');
    Route::post('sales/{id}/save-customer', [OfficeSalesController::class, 'saveCustomer'])->whereUuid('id');
    Route::get('shifts', [OfficeShiftsController::class, 'index']);
    Route::get('shifts/options', [OfficeShiftsController::class, 'options']);
    Route::get('shifts/{id}', [OfficeShiftsController::class, 'show'])->whereUuid('id');
    Route::get('shifts/{id}/report', [OfficeShiftsController::class, 'report'])->whereUuid('id');
    Route::post('shifts/{id}/close', [OfficeShiftsController::class, 'close'])->whereUuid('id');
    Route::post('shifts/{id}/correct', [OfficeShiftsController::class, 'correct'])->whereUuid('id');
    Route::post('shifts/{id}/count-vault', [OfficeShiftsController::class, 'countVault'])->whereUuid('id');
    Route::get('drawer', [OfficeShiftsController::class, 'drawer']);
    Route::get('products', [OfficeProductsController::class, 'index']);
    Route::get('products/options', [OfficeProductsController::class, 'options']);
    Route::get('products/{id}', [OfficeProductsController::class, 'show'])->whereUuid('id');
    Route::post('products/labels', [OfficeProductsController::class, 'labels']);
    Route::post('products/bulk', [OfficeProductsController::class, 'bulk']);
    Route::post('products/hand-off', [OfficeProductsController::class, 'handOff']);
    Route::post('products/batches-all', [OfficeProductsController::class, 'batchesAll']);
    Route::get('products/form', [OfficeProductsController::class, 'form']);
    Route::get('products/{id}/form', [OfficeProductsController::class, 'form'])->whereUuid('id');
    Route::post('products', [OfficeProductsController::class, 'save']);
    Route::post('products/{id}', [OfficeProductsController::class, 'save'])->whereUuid('id');
    Route::post('products/quick-add', [OfficeProductsController::class, 'quickAdd']);
    Route::get('products/ingredients', [OfficeProductsController::class, 'ingredients']);
    Route::post('products/{id}/describe', [OfficeProductsController::class, 'describe'])->whereUuid('id');
    Route::post('products/{id}/archive', [OfficeProductsController::class, 'archive'])->whereUuid('id');
    Route::get('stock', [OfficeStockController::class, 'levels']);
    Route::get('stock/options', [OfficeStockController::class, 'levelsOptions']);
    Route::get('stock/find', [OfficeStockController::class, 'find']);
    Route::get('stock/sheet', [OfficeStockController::class, 'sheet']);
    Route::post('stock/adjust', [OfficeStockController::class, 'adjust']);
    Route::get('stock/movements', [OfficeStockController::class, 'movements']);
    Route::get('stock/movements/options', [OfficeStockController::class, 'movementsOptions']);
    Route::get('stock/units', [OfficeAdjustmentsController::class, 'units']);
    Route::get('stock/unit-stock', [OfficeAdjustmentsController::class, 'unitStock']);
    Route::post('stock/photos', [OfficeAdjustmentsController::class, 'photo']);
    Route::get('adjustments', [OfficeAdjustmentsController::class, 'index']);
    Route::get('adjustments/options', [OfficeAdjustmentsController::class, 'options']);
    Route::get('adjustments/form', [OfficeAdjustmentsController::class, 'form']);
    Route::post('adjustments', [OfficeAdjustmentsController::class, 'save']);
    Route::get('adjustments/{id}', [OfficeAdjustmentsController::class, 'show'])->whereUuid('id');
    Route::get('adjustments/{id}/form', [OfficeAdjustmentsController::class, 'form'])->whereUuid('id');
    Route::post('adjustments/{id}', [OfficeAdjustmentsController::class, 'save'])->whereUuid('id');
    Route::post('adjustments/{id}/action', [OfficeAdjustmentsController::class, 'action'])->whereUuid('id');
    Route::get('adjustments/{id}/voucher', [OfficeAdjustmentsController::class, 'voucher'])->whereUuid('id');
    Route::get('counts', [OfficeCountsController::class, 'index']);
    Route::get('counts/options', [OfficeCountsController::class, 'options']);
    Route::post('counts', [OfficeCountsController::class, 'start']);
    Route::get('counts/{id}', [OfficeCountsController::class, 'show'])->whereUuid('id');
    Route::post('counts/{id}/record', [OfficeCountsController::class, 'record'])->whereUuid('id');
    Route::post('counts/{id}/action', [OfficeCountsController::class, 'action'])->whereUuid('id');
    Route::get('counts/{id}/sheet', [OfficeCountsController::class, 'sheet'])->whereUuid('id');
    Route::get('transfers', [OfficeTransfersController::class, 'index']);
    Route::get('transfers/options', [OfficeTransfersController::class, 'options']);
    Route::get('transfers/form', [OfficeTransfersController::class, 'form']);
    Route::post('transfers', [OfficeTransfersController::class, 'save']);
    Route::get('transfers/{id}', [OfficeTransfersController::class, 'show'])->whereUuid('id');
    Route::get('transfers/{id}/form', [OfficeTransfersController::class, 'form'])->whereUuid('id');
    Route::post('transfers/{id}', [OfficeTransfersController::class, 'save'])->whereUuid('id');
    Route::post('transfers/{id}/action', [OfficeTransfersController::class, 'action'])->whereUuid('id');
    Route::get('requests', [OfficeRequestsController::class, 'index']);
    Route::get('requests/options', [OfficeRequestsController::class, 'options']);
    Route::get('requests/form', [OfficeRequestsController::class, 'form']);
    Route::get('requests/stock', [OfficeRequestsController::class, 'stock']);
    Route::post('requests', [OfficeRequestsController::class, 'save']);
    Route::get('requests/{id}', [OfficeRequestsController::class, 'show'])->whereUuid('id');
    Route::get('requests/{id}/products', [OfficeRequestsController::class, 'products'])->whereUuid('id');
    Route::post('requests/{id}/action', [OfficeRequestsController::class, 'action'])->whereUuid('id');
    Route::get('customers', [OfficeCustomersController::class, 'index']);
    Route::get('customers/options', [OfficeCustomersController::class, 'options']);
    Route::get('customers/form', [OfficeCustomersController::class, 'form']);
    Route::post('customers', [OfficeCustomersController::class, 'save']);
    Route::get('customers/{id}', [OfficeCustomersController::class, 'show'])->whereUuid('id');
    Route::get('customers/{id}/form', [OfficeCustomersController::class, 'form'])->whereUuid('id');
    Route::post('customers/{id}', [OfficeCustomersController::class, 'save'])->whereUuid('id');
    Route::post('customers/{id}/action', [OfficeCustomersController::class, 'action'])->whereUuid('id');
    Route::get('invoices', [OfficeInvoicesController::class, 'index']);
    Route::get('invoices/options', [OfficeInvoicesController::class, 'options']);
    Route::get('invoices/{id}', [OfficeInvoicesController::class, 'show'])->whereUuid('id');
    Route::post('invoices/{id}/credit', [OfficeInvoicesController::class, 'credit'])->whereUuid('id');
    Route::get('suppliers', [OfficeSuppliersController::class, 'index']);
    Route::get('suppliers/options', [OfficeSuppliersController::class, 'options']);
    Route::get('suppliers/form', [OfficeSuppliersController::class, 'form']);
    Route::get('suppliers/units', [OfficeSuppliersController::class, 'units']);
    Route::post('suppliers', [OfficeSuppliersController::class, 'save']);
    Route::get('suppliers/{id}', [OfficeSuppliersController::class, 'show'])->whereUuid('id');
    Route::get('suppliers/{id}/form', [OfficeSuppliersController::class, 'form'])->whereUuid('id');
    Route::post('suppliers/{id}', [OfficeSuppliersController::class, 'save'])->whereUuid('id');
    Route::post('suppliers/{id}/action', [OfficeSuppliersController::class, 'action'])->whereUuid('id');
    Route::post('suppliers/{id}/documents', [OfficeSuppliersController::class, 'addDocument'])->whereUuid('id');
    Route::post('suppliers/{id}/documents/{doc}', [OfficeSuppliersController::class, 'document'])->whereUuid(['id', 'doc']);
    Route::get('suppliers/{id}/documents/{doc}/file', [OfficeSuppliersController::class, 'documentFile'])->whereUuid(['id', 'doc']);
    Route::get('purchase-orders', [OfficePurchaseOrdersController::class, 'index']);
    Route::get('purchase-orders/options', [OfficePurchaseOrdersController::class, 'options']);
    Route::get('purchase-orders/form', [OfficePurchaseOrdersController::class, 'form']);
    Route::get('purchase-orders/units', [OfficePurchaseOrdersController::class, 'units']);
    Route::get('purchase-orders/line-info', [OfficePurchaseOrdersController::class, 'lineInfo']);
    Route::get('purchase-orders/pack-code', [OfficePurchaseOrdersController::class, 'packCode']);
    Route::post('purchase-orders/add-supplier', [OfficePurchaseOrdersController::class, 'addSupplier']);
    Route::post('purchase-orders/import', [OfficePurchaseOrdersController::class, 'import']);
    Route::post('purchase-orders', [OfficePurchaseOrdersController::class, 'save']);
    Route::get('purchase-orders/{id}', [OfficePurchaseOrdersController::class, 'show'])->whereUuid('id');
    Route::get('purchase-orders/{id}/form', [OfficePurchaseOrdersController::class, 'form'])->whereUuid('id');
    Route::post('purchase-orders/{id}', [OfficePurchaseOrdersController::class, 'save'])->whereUuid('id');
    Route::post('purchase-orders/{id}/action', [OfficePurchaseOrdersController::class, 'action'])->whereUuid('id');
    Route::get('goods-receipts', [OfficeGoodsReceiptsController::class, 'index']);
    Route::get('goods-receipts/options', [OfficeGoodsReceiptsController::class, 'options']);
    Route::get('goods-receipts/{id}', [OfficeGoodsReceiptsController::class, 'show'])->whereUuid('id');
    Route::post('goods-receipts/{id}/action', [OfficeGoodsReceiptsController::class, 'action'])->whereUuid('id');
    Route::get('direct-purchases', [OfficeDirectPurchasesController::class, 'index']);
    Route::get('direct-purchases/options', [OfficeDirectPurchasesController::class, 'options']);
    Route::get('direct-purchases/form', [OfficeDirectPurchasesController::class, 'form']);
    Route::get('direct-purchases/units', [OfficeDirectPurchasesController::class, 'units']);
    Route::get('direct-purchases/unit', [OfficeDirectPurchasesController::class, 'unit']);
    Route::post('direct-purchases/upload', [OfficeDirectPurchasesController::class, 'upload']);
    Route::post('direct-purchases/scan', [OfficeDirectPurchasesController::class, 'scan']);
    Route::post('direct-purchases/add-product', [OfficeDirectPurchasesController::class, 'addProduct']);
    Route::post('direct-purchases', [OfficeDirectPurchasesController::class, 'save']);
    Route::get('direct-purchases/{id}', [OfficeDirectPurchasesController::class, 'show'])->whereUuid('id');
    Route::get('direct-purchases/{id}/form', [OfficeDirectPurchasesController::class, 'form'])->whereUuid('id');
    Route::get('direct-purchases/{id}/page/{n}', [OfficeDirectPurchasesController::class, 'page'])->whereUuid('id')->whereNumber('n');
    Route::post('direct-purchases/{id}', [OfficeDirectPurchasesController::class, 'save'])->whereUuid('id');
    Route::post('direct-purchases/{id}/action', [OfficeDirectPurchasesController::class, 'action'])->whereUuid('id');
    Route::get('supplier-invoices', [OfficeSupplierInvoicesController::class, 'index']);
    Route::get('supplier-invoices/options', [OfficeSupplierInvoicesController::class, 'options']);
    Route::get('supplier-invoices/{id}/bills', [OfficeSupplierInvoicesController::class, 'bills'])->whereUuid('id');
    Route::post('supplier-invoices/{id}/action', [OfficeSupplierInvoicesController::class, 'action'])->whereUuid('id');
    Route::get('consignment', [OfficeSupplierInvoicesController::class, 'consignment']);
    Route::post('consignment/settle', [OfficeSupplierInvoicesController::class, 'settle']);
    Route::get('reorder-rules', [OfficeReorderController::class, 'rules']);
    Route::get('reorder-rules/options', [OfficeReorderController::class, 'rulesOptions']);
    Route::get('reorder-rules/products', [OfficeReorderController::class, 'products']);
    Route::get('reorder-rules/units', [OfficeReorderController::class, 'productUnits']);
    Route::post('reorder-rules', [OfficeReorderController::class, 'saveRule']);
    Route::get('reorder-rules/{id}/form', [OfficeReorderController::class, 'ruleForm'])->whereUuid('id');
    Route::post('reorder-rules/{id}/default', [OfficeReorderController::class, 'useDefault'])->whereUuid('id');
    Route::get('what-to-order/options', [OfficeReorderController::class, 'orderOptions']);
    Route::post('what-to-order', [OfficeReorderController::class, 'suggestions']);
    Route::get('what-to-order/line', [OfficeReorderController::class, 'lineChoices']);
    Route::post('what-to-order/levels', [OfficeReorderController::class, 'saveLevels']);
    Route::post('what-to-order/moves', [OfficeReorderController::class, 'requestMoves']);
    Route::post('what-to-order/drafts', [OfficeReorderController::class, 'createDrafts']);
    Route::get('suggested-levels', [OfficeReorderController::class, 'suggested']);
    Route::post('suggested-levels/recalculate', [OfficeReorderController::class, 'recalculate']);
    Route::post('suggested-levels/accept', [OfficeReorderController::class, 'accept']);
    Route::get('expense-claims', [OfficeExpenseClaimsController::class, 'index']);
    Route::get('expense-claims/options', [OfficeExpenseClaimsController::class, 'options']);
    Route::get('expense-claims/form', [OfficeExpenseClaimsController::class, 'form']);
    Route::post('expense-claims', [OfficeExpenseClaimsController::class, 'save']);
    Route::get('expense-claims/{id}', [OfficeExpenseClaimsController::class, 'show'])->whereUuid('id');
    Route::post('expense-claims/{id}/action', [OfficeExpenseClaimsController::class, 'action'])->whereUuid('id');
    Route::get('supplier-bills', [OfficeSupplierBillsController::class, 'index']);
    Route::get('supplier-bills/options', [OfficeSupplierBillsController::class, 'options']);
    Route::get('supplier-bills/form', [OfficeSupplierBillsController::class, 'form']);
    Route::get('supplier-bills/billable', [OfficeSupplierBillsController::class, 'billable']);
    Route::post('supplier-bills/add-supplier', [OfficeSupplierBillsController::class, 'addSupplier']);
    Route::post('supplier-bills/scan', [OfficeSupplierBillsController::class, 'scan']);
    Route::post('supplier-bills', [OfficeSupplierBillsController::class, 'save']);
    Route::get('supplier-bills/{id}', [OfficeSupplierBillsController::class, 'show'])->whereUuid('id');
    Route::post('supplier-bills/{id}/action', [OfficeSupplierBillsController::class, 'action'])->whereUuid('id');
    Route::get('supplier-payments', [OfficeSupplierPaymentsController::class, 'index']);
    Route::get('supplier-payments/options', [OfficeSupplierPaymentsController::class, 'options']);
    Route::get('supplier-payments/preview', [OfficeSupplierPaymentsController::class, 'preview']);
    Route::post('supplier-payments', [OfficeSupplierPaymentsController::class, 'pay']);
    Route::get('aged-payables', [OfficeSupplierPaymentsController::class, 'aging']);
    Route::get('withholding-tax', [OfficeSupplierPaymentsController::class, 'withholding']);
    Route::get('withholding-tax/csv', [OfficeSupplierPaymentsController::class, 'withholdingCsv']);
    Route::get('fixed-assets', [OfficeAssetsController::class, 'index']);
    Route::get('fixed-assets/options', [OfficeAssetsController::class, 'options']);
    Route::post('fixed-assets', [OfficeAssetsController::class, 'store']);
    Route::get('fixed-assets/{asset}', [OfficeAssetsController::class, 'show'])->whereUuid('asset');
    Route::post('fixed-assets/{asset}/dispose', [OfficeAssetsController::class, 'dispose'])->whereUuid('asset');
    Route::get('asset-kinds', [OfficeAssetsController::class, 'classes']);
    Route::post('asset-kinds', [OfficeAssetsController::class, 'saveClass']);
    Route::post('asset-kinds/{class}', [OfficeAssetsController::class, 'saveClass'])->whereUuid('class');
    Route::get('accounting-export', [OfficeAccountingExportController::class, 'options']);
    Route::get('accounting-export/file', [OfficeAccountingExportController::class, 'download']);
    Route::get('gra-evat', [OfficeEvatController::class, 'index']);
    Route::get('gra-evat/options', [OfficeEvatController::class, 'options']);
    Route::post('gra-evat/send-waiting', [OfficeEvatController::class, 'batch']);
    Route::get('gra-evat/{report}', [OfficeEvatController::class, 'show'])->whereUuid('report');
    Route::post('gra-evat/{report}/send', [OfficeEvatController::class, 'retry'])->whereUuid('report');
    Route::get('users', [OfficeUsersController::class, 'index']);
    Route::get('users/options', [OfficeUsersController::class, 'options']);
    Route::post('users', [OfficeUsersController::class, 'store']);
    Route::get('users/{user}', [OfficeUsersController::class, 'show'])->whereUuid('user');
    Route::post('users/{user}', [OfficeUsersController::class, 'update'])->whereUuid('user');
    Route::post('users/{user}/pin', [OfficeUsersController::class, 'pin'])->whereUuid('user');
    Route::post('users/{user}/card', [OfficeUsersController::class, 'card'])->whereUuid('user');
    Route::post('users/{user}/card-lost', [OfficeUsersController::class, 'cardLost'])->whereUuid('user');
    Route::post('users/{user}/reset-two-step', [OfficeUsersController::class, 'resetMfa'])->whereUuid('user');
    Route::post('users/{user}/archive', [OfficeUsersController::class, 'archive'])->whereUuid('user');
    Route::post('users/{user}/restore', [OfficeUsersController::class, 'restore'])->whereUuid('user');
    Route::post('users/{user}/access', [OfficeUsersController::class, 'grant'])->whereUuid('user');
    Route::post('users/{user}/access/{grant}/revoke', [OfficeUsersController::class, 'revoke'])->whereUuid(['user', 'grant']);
    Route::get('roles', [OfficeRolesController::class, 'index']);
    Route::get('roles/form', [OfficeRolesController::class, 'form']);
    Route::post('roles', [OfficeRolesController::class, 'store']);
    Route::get('roles/{role}', [OfficeRolesController::class, 'show'])->whereUuid('role');
    Route::post('roles/{role}', [OfficeRolesController::class, 'update'])->whereUuid('role');
    Route::post('roles/{role}/archive', [OfficeRolesController::class, 'archive'])->whereUuid('role');
    Route::post('roles/{role}/restore', [OfficeRolesController::class, 'restore'])->whereUuid('role');
    Route::get('company-wide-access', [OfficeAccessPagesController::class, 'companyWide']);
    Route::post('company-wide-access/{grant}/narrow', [OfficeAccessPagesController::class, 'narrow'])->whereUuid('grant');
    Route::get('who-can-do-what', [OfficeAccessPagesController::class, 'review']);
    Route::get('who-can-do-what/csv', [OfficeAccessPagesController::class, 'reviewCsv']);
    Route::get('it-activity', [OfficeAccessPagesController::class, 'activity']);
    Route::get('staff-cards', [OfficeAccessPagesController::class, 'cards']);
    Route::post('staff-cards/print', [OfficeAccessPagesController::class, 'printCards']);
    Route::post('staff-cards/stop', [OfficeAccessPagesController::class, 'stopCards']);
    Route::get('settings', [OfficeSettingsController::class, 'settings']);
    Route::post('settings', [OfficeSettingsController::class, 'saveSettings']);
    Route::get('modules', [OfficeSettingsController::class, 'modules']);
    Route::post('modules', [OfficeSettingsController::class, 'saveModules']);
    Route::get('messaging', [OfficeMessagingController::class, 'setup']);
    Route::post('messaging/{channel}', [OfficeMessagingController::class, 'saveProvider'])->whereIn('channel', ['sms', 'whatsapp']);
    Route::post('messaging/{channel}/test', [OfficeMessagingController::class, 'test'])->whereIn('channel', ['sms', 'whatsapp', 'email']);
    Route::get('message-templates', [OfficeMessagingController::class, 'templates']);
    Route::post('message-templates/{template}', [OfficeMessagingController::class, 'saveTemplate'])->whereUuid('template');
    Route::post('message-templates/{template}/{step}', [OfficeMessagingController::class, 'archiveTemplate'])->whereUuid('template')->whereIn('step', ['archive', 'restore']);
    Route::get('message-log', [OfficeMessagingController::class, 'log']);
    Route::post('message-log/{message}/retry', [OfficeMessagingController::class, 'retry'])->whereUuid('message');
    // Customer screen: promotion slides and the mobile money QR code (owner 2026-11-29)
    Route::get('customer-screen', [OfficeCustomerScreenController::class, 'index']);
    Route::post('customer-screen/upload', [OfficeCustomerScreenController::class, 'upload']);
    Route::post('customer-screen/{id}', [OfficeCustomerScreenController::class, 'change'])->whereUuid('id');
    Route::post('customer-screen/{id}/remove', [OfficeCustomerScreenController::class, 'remove'])->whereUuid('id');
    // Duplicates: likely ones while typing, Possible duplicates, Merge into… (owner 2026-11-28)
    Route::get('merge/{kind}/similar', [OfficeMergeController::class, 'similar'])->whereIn('kind', ['product', 'supplier', 'customer', 'category', 'brand']);
    Route::get('merge/{kind}/groups', [OfficeMergeController::class, 'groups'])->whereIn('kind', ['product', 'supplier', 'customer', 'category', 'brand']);
    Route::get('merge/{kind}/preview', [OfficeMergeController::class, 'preview'])->whereIn('kind', ['product', 'supplier', 'customer', 'category', 'brand']);
    Route::get('merge/{kind}/candidates', [OfficeMergeController::class, 'candidates'])->whereIn('kind', ['product', 'supplier', 'customer', 'category', 'brand']);
    Route::post('merge/{kind}', [OfficeMergeController::class, 'merge'])->whereIn('kind', ['product', 'supplier', 'customer', 'category', 'brand']);
    Route::get('devices', [OfficeDevicesController::class, 'index']);
    Route::get('devices/options', [OfficeDevicesController::class, 'options']);
    Route::post('devices', [OfficeDevicesController::class, 'store']);
    Route::post('devices/{device}/new-code', [OfficeDevicesController::class, 'reissue'])->whereUuid('device');
    Route::post('devices/{device}/revoke', [OfficeDevicesController::class, 'revoke'])->whereUuid('device');
    Route::post('devices/{device}/fix', [OfficeDevicesController::class, 'fix'])->whereUuid('device');
    Route::get('devices/{device}/fixes', [OfficeDevicesController::class, 'fixes'])->whereUuid('device');
    Route::post('devices/{device}/{step}', [OfficeDevicesController::class, 'archive'])->whereUuid('device')->whereIn('step', ['archive', 'restore']);
    Route::get('computers', [OfficeDevicesController::class, 'computers']);
    Route::post('computers/{computer}/name', [OfficeDevicesController::class, 'nameComputer'])->whereUuid('computer');
    Route::get('lists/{kind}', [OfficeReferenceListsController::class, 'index'])->whereIn('kind', $refKinds = ['categories', 'brands', 'units', 'tax-rates', 'tax-groups', 'price-lists']);
    Route::get('lists/{kind}/options', [OfficeReferenceListsController::class, 'options'])->whereIn('kind', $refKinds);
    Route::post('lists/{kind}', [OfficeReferenceListsController::class, 'save'])->whereIn('kind', $refKinds);
    Route::post('lists/{kind}/{id}', [OfficeReferenceListsController::class, 'save'])->whereIn('kind', $refKinds)->whereUuid('id');
    Route::post('lists/{kind}/{id}/{action}', [OfficeReferenceListsController::class, 'action'])->whereIn('kind', $refKinds)->whereUuid('id')
        ->whereIn('action', ['delete', 'move', 'merge', 'verify', 'archive', 'restore']);
    Route::get('pricing-rules', [OfficePricingController::class, 'rules']);
    Route::get('pricing-rules/options', [OfficePricingController::class, 'options']);
    Route::get('pricing-rules/products', [OfficePricingController::class, 'products']);
    Route::post('pricing-rules', [OfficePricingController::class, 'save']);
    Route::post('pricing-rules/apply-all', [OfficePricingController::class, 'applyAll']);
    Route::post('pricing-rules/{rule}', [OfficePricingController::class, 'save'])->whereUuid('rule');
    Route::post('pricing-rules/{rule}/{step}', [OfficePricingController::class, 'archive'])->whereUuid('rule')->whereIn('step', ['archive', 'restore']);
    Route::get('prices-to-review', [OfficePricingController::class, 'suggestions']);
    Route::post('prices-to-review/{step}', [OfficePricingController::class, 'decide'])->whereIn('step', ['approve', 'keep']);
    Route::get('price-list', [OfficeCatalogToolsController::class, 'priceList']);
    Route::get('price-list/options', [OfficeCatalogToolsController::class, 'priceListOptions']);
    Route::get('price-list/products', [OfficeCatalogToolsController::class, 'priceListProducts']);
    Route::get('shared-products', [OfficeCatalogToolsController::class, 'shared']);
    Route::post('shared-products/move-all', [OfficeCatalogToolsController::class, 'moveAll']);
    Route::post('shared-products/move-suggested', [OfficeCatalogToolsController::class, 'moveSuggested']);
    Route::get('prescriptions', [OfficePharmacyController::class, 'prescriptions']);
    Route::get('prescriptions/{prescription}', [OfficePharmacyController::class, 'prescription'])->whereUuid('prescription');
    Route::get('refill-reminders', [OfficePharmacyController::class, 'reminders']);
    Route::post('refill-reminders/{reminder}/{step}', [OfficePharmacyController::class, 'reminder'])->whereUuid('reminder')->whereIn('step', ['send', 'cancel']);
    Route::get('drug-interactions', [OfficePharmacyController::class, 'interactions']);
    Route::post('drug-interactions', [OfficePharmacyController::class, 'saveInteraction']);
    Route::post('drug-interactions/starter', [OfficePharmacyController::class, 'starter']);
    Route::post('drug-interactions/{interaction}', [OfficePharmacyController::class, 'saveInteraction'])->whereUuid('interaction');
    Route::get('controlled-drug-register', [OfficePharmacyController::class, 'register']);
    Route::get('nhis-claims', [OfficePharmacyClaimsController::class, 'claims']);
    Route::get('nhis-claims/unclaimed', [OfficePharmacyClaimsController::class, 'unclaimed']);
    Route::post('nhis-claims', [OfficePharmacyClaimsController::class, 'prepare']);
    Route::get('nhis-claims/{claim}', [OfficePharmacyClaimsController::class, 'claim'])->whereUuid('claim');
    Route::post('nhis-claims/{claim}/{step}', [OfficePharmacyClaimsController::class, 'step'])->whereUuid('claim')->whereIn('step', ['submit', 'settle', 'withdraw']);
    Route::get('medicine-signoffs', [OfficePharmacyClaimsController::class, 'signoffs']);
    Route::get('medicine-signoffs/csv', [OfficePharmacyClaimsController::class, 'signoffsCsv']);
    Route::post('medicine-signoffs', [OfficePharmacyClaimsController::class, 'sign']);
    Route::get('promotions', [OfficePromotionsController::class, 'index']);
    Route::get('promotions/options', [OfficePromotionsController::class, 'options']);
    Route::get('promotions/products', [OfficePromotionsController::class, 'products']);
    Route::get('promotions/{promotion}', [OfficePromotionsController::class, 'show'])->whereUuid('promotion');
    Route::post('promotions', [OfficePromotionsController::class, 'save']);
    Route::post('promotions/{promotion}', [OfficePromotionsController::class, 'save'])->whereUuid('promotion');
    Route::post('promotions/{promotion}/{step}', [OfficePromotionsController::class, 'archive'])->whereUuid('promotion')->whereIn('step', ['archive', 'restore']);
    Route::get('access-requests', [OfficeRolesController::class, 'requests']);
    Route::post('access-requests/{accessRequest}/{step}', [OfficeRolesController::class, 'decide'])->whereUuid('accessRequest')->whereIn('step', ['approve', 'reject', 'withdraw']);
    Route::get('bank-accounts', [OfficeBankingController::class, 'accounts']);
    Route::get('bank-accounts/forms', [OfficeBankingController::class, 'forms']);
    Route::post('bank-accounts', [OfficeBankingController::class, 'saveAccount']);
    Route::post('bank-accounts/{bank}', [OfficeBankingController::class, 'saveAccount'])->whereUuid('bank');
    Route::post('bank-accounts/{bank}/archive', [OfficeBankingController::class, 'archive'])->whereUuid('bank');
    Route::post('bank-accounts/{bank}/import', [OfficeBankingController::class, 'import'])->whereUuid('bank');
    Route::get('bank-accounts/{bank}/reconcile', [OfficeBankingController::class, 'reconcile'])->whereUuid('bank');
    Route::post('bank-accounts/{bank}/reconcile/{step}', [OfficeBankingController::class, 'reconcileAction'])->whereUuid('bank');
    Route::get('money-moved', [OfficeBankingController::class, 'transfers']);
    Route::post('money-moved', [OfficeBankingController::class, 'transfer']);
    Route::get('accounts', [OfficeBooksController::class, 'accounts']);
    Route::get('accounts/form', [OfficeBooksController::class, 'accountForm']);
    Route::post('accounts', [OfficeBooksController::class, 'saveAccount']);
    Route::post('accounts/{account}', [OfficeBooksController::class, 'saveAccount'])->whereUuid('account');
    Route::post('accounts/{account}/archive', [OfficeBooksController::class, 'archiveAccount'])->whereUuid('account');
    Route::get('month-end', [OfficeBooksController::class, 'periods']);
    Route::post('month-end/year', [OfficeBooksController::class, 'setupYear']);
    Route::post('month-end/{period}/close', [OfficeBooksController::class, 'closePeriod'])->whereUuid('period');
    Route::post('month-end/{period}/reopen', [OfficeBooksController::class, 'reopenPeriod'])->whereUuid('period');
    Route::get('budgets', [OfficeBooksController::class, 'budget']);
    Route::get('budgets/spread', [OfficeBooksController::class, 'spread']);
    Route::post('budgets', [OfficeBooksController::class, 'saveBudget']);
    Route::get('journals', [OfficeJournalsController::class, 'index']);
    Route::get('journals/options', [OfficeJournalsController::class, 'options']);
    Route::post('journals', [OfficeJournalsController::class, 'store']);
    Route::post('journals/post-now', [OfficeJournalsController::class, 'postNow']);
    Route::get('journals/{journal}', [OfficeJournalsController::class, 'show'])->whereUuid('journal');
    Route::post('journals/{journal}/reverse', [OfficeJournalsController::class, 'reverse'])->whereUuid('journal');
    Route::get('financial-reports', [OfficeReportsController::class, 'financial']);
    Route::get('financial-reports/options', [OfficeReportsController::class, 'financialOptions']);
    Route::get('financial-reports/export', [OfficeReportsController::class, 'financialExport']);
    Route::post('financial-reports/share-head-office', [OfficeReportsController::class, 'shareHeadOffice']);
    Route::get('insights', [OfficeReportsController::class, 'insights']);
    Route::get('insights/export', [OfficeReportsController::class, 'insightsExport']);
    Route::get('shrink', [OfficeStockReportsController::class, 'shrink']);
    Route::get('shrink/export', [OfficeStockReportsController::class, 'shrinkExport']);
    Route::get('slow-stock', [OfficeStockReportsController::class, 'slow']);
    Route::get('slow-stock/export', [OfficeStockReportsController::class, 'slowExport']);
    Route::post('slow-stock/move', [OfficeStockReportsController::class, 'move']);
    Route::get('batches', [OfficeBatchesController::class, 'show']);
    Route::get('batches/products', [OfficeBatchesController::class, 'products']);
    Route::get('batches/product-batches', [OfficeBatchesController::class, 'productBatches']);
    Route::post('batches/markdowns', [OfficeBatchesController::class, 'apply']);
    Route::post('batches/markdowns/{markdown}/withdraw', [OfficeBatchesController::class, 'withdraw'])->whereUuid('markdown');
    Route::post('batches/correct', [OfficeBatchesController::class, 'correct']);
    Route::post('batches/add', [OfficeBatchesController::class, 'addBatch']);
    Route::get('expiry', [OfficeExpiryController::class, 'index']);
    Route::get('expiry/options', [OfficeExpiryController::class, 'options']);
    Route::get('expiry/register', [OfficeExpiryController::class, 'register']);
    Route::post('expiry/dispose', [OfficeExpiryController::class, 'dispose']);
    Route::post('expiry/return', [OfficeExpiryController::class, 'return']);
    Route::post('expiry/markdown', [OfficeExpiryController::class, 'markdown']);
    Route::get('cash/close-day', [OfficeCashController::class, 'closeDay']);
    Route::post('cash/close-day', [OfficeCashController::class, 'close']);
    Route::get('cash/desk', [OfficeCashController::class, 'desk']);
    Route::get('cash/desk/tellers', [OfficeCashController::class, 'tellers']);
    Route::post('cash/desk/issue', [OfficeCashController::class, 'issue']);
    Route::post('cash/desk/hand-over', [OfficeCashController::class, 'handOver']);
    Route::post('cash/desk/{session}/cancel', [OfficeCashController::class, 'cancel'])->whereUuid('session');
    Route::post('cash/desk/{session}/receive', [OfficeCashController::class, 'receiveVault'])->whereUuid('session');
    Route::get('cash/income', [OfficeCashController::class, 'income']);
    Route::post('cash/income/{handover}/receive', [OfficeCashController::class, 'receiveHandover'])->whereUuid('handover');
    Route::post('cash/income/{handover}/deposit', [OfficeCashController::class, 'deposit'])->whereUuid('handover');
    Route::post('cash/income/differences/{variance}', [OfficeCashController::class, 'decide'])->whereUuid('variance');
    Route::get('cash/setup', [OfficeCashController::class, 'setup']);
    Route::get('cash/setup/sellers', [OfficeCashController::class, 'sellers']);
    Route::post('cash/setup/shifts', [OfficeCashController::class, 'saveShift']);
    Route::post('cash/setup/own-vaults', [OfficeCashController::class, 'saveOwnVault']);
    Route::post('cash/setup/vaults/{vault}', [OfficeCashController::class, 'saveVault'])->whereUuid('vault');
    Route::post('cash/setup/vaults/{vault}/lend', [OfficeCashController::class, 'lend'])->whereUuid('vault');
    Route::get('customer-orders', [OfficeCustomerOrdersController::class, 'index']);
    Route::get('customer-orders/options', [OfficeCustomerOrdersController::class, 'options']);
    Route::get('customer-orders/form', [OfficeCustomerOrdersController::class, 'form']);
    Route::get('customer-orders/customers', [OfficeCustomerOrdersController::class, 'customers']);
    Route::get('customer-orders/units', [OfficeCustomerOrdersController::class, 'units']);
    Route::get('customer-orders/available', [OfficeCustomerOrdersController::class, 'available']);
    Route::post('customer-orders/add-customer', [OfficeCustomerOrdersController::class, 'addCustomer']);
    Route::post('customer-orders', [OfficeCustomerOrdersController::class, 'save']);
    Route::get('customer-orders/{id}', [OfficeCustomerOrdersController::class, 'show'])->whereUuid('id');
    Route::get('customer-orders/{id}/form', [OfficeCustomerOrdersController::class, 'form'])->whereUuid('id');
    Route::post('customer-orders/{id}', [OfficeCustomerOrdersController::class, 'save'])->whereUuid('id');
    Route::post('customer-orders/{id}/action', [OfficeCustomerOrdersController::class, 'action'])->whereUuid('id');
    Route::get('customer-payments', [OfficeReceivablesController::class, 'payments']);
    Route::get('customer-payments/options', [OfficeReceivablesController::class, 'options']);
    Route::get('aged-receivables', [OfficeReceivablesController::class, 'aging']);
    Route::get('till-requests', [OfficeSalesDeskController::class, 'tillRequests']);
    // Sales → Till favourites (till new look, part 1b): the tiles a branch's tills show first.
    Route::get('till-favourites', [OfficeTillFavouritesController::class, 'index']);
    Route::get('till-favourites/products', [OfficeTillFavouritesController::class, 'products']);
    Route::post('till-favourites/{id}', [OfficeTillFavouritesController::class, 'save'])->whereUuid('id');
    Route::post('till-requests/push', [OfficeSalesDeskController::class, 'push']);
    Route::get('office-returns', [OfficeSalesDeskController::class, 'returns']);
    Route::get('office-returns/{id}', [OfficeSalesDeskController::class, 'returnShow'])->whereUuid('id');
    Route::post('office-returns/{id}/{step}', [OfficeSalesDeskController::class, 'returnStep'])->whereUuid('id')->whereIn('step', ['approve', 'cancel']);
    Route::get('sales/{sale}/return', [OfficeSalesDeskController::class, 'returnForm'])->whereUuid('sale');
    Route::post('sales/{sale}/return', [OfficeSalesDeskController::class, 'returnSubmit'])->whereUuid('sale');
    Route::get('review-queue', [OfficeSalesDeskController::class, 'review']);
    Route::post('review-queue/{id}/resolve', [OfficeSalesDeskController::class, 'resolve'])->whereUuid('id');
    Route::get('gift-cards', [OfficeSalesDeskController::class, 'cards']);
    Route::get('gift-cards/customers', [OfficeSalesDeskController::class, 'cardCustomers']);
    Route::get('gift-cards/{id}/history', [OfficeSalesDeskController::class, 'cardHistory'])->whereUuid('id');
    Route::post('gift-cards', [OfficeSalesDeskController::class, 'sellCard']);
    Route::get('supplier-returns', [OfficeStockFloorController::class, 'returns']);
    Route::get('supplier-returns/{id}', [OfficeStockFloorController::class, 'returnShow'])->whereUuid('id');
    Route::post('supplier-returns/{id}/{step}', [OfficeStockFloorController::class, 'returnStep'])->whereUuid('id')->whereIn('step', ['post', 'settle', 'cancel']);
    Route::get('waybills', [OfficeStockFloorController::class, 'waybills']);
    Route::get('waybills/form', [OfficeStockFloorController::class, 'waybillForm']);
    Route::post('waybills', [OfficeStockFloorController::class, 'waybillPrepare']);
    Route::get('waybills/{id}', [OfficeStockFloorController::class, 'waybillShow'])->whereUuid('id');
    Route::post('waybills/{id}/{step}', [OfficeStockFloorController::class, 'waybillStep'])->whereUuid('id')->whereIn('step', ['dispatch', 'deliver', 'cancel']);
    Route::get('bins', [OfficeStockFloorController::class, 'bins']);
    Route::get('bins/help', [OfficeStockFloorController::class, 'binHelp']);
    Route::post('bins', [OfficeStockFloorController::class, 'binSave']);
    Route::post('bins/{id}/move', [OfficeStockFloorController::class, 'binMove'])->whereUuid('id');
    Route::post('bins/{id}/{step}', [OfficeStockFloorController::class, 'binArchive'])->whereUuid('id')->whereIn('step', ['archive', 'restore']);
    Route::get('my-day', [OfficeStockFloorController::class, 'myDay']);
    Route::post('my-day/start-cycle', [OfficeStockFloorController::class, 'startCycle']);
    Route::get('procurement/units', [OfficeProcurementController::class, 'units']);
    Route::get('procurement/available', [OfficeProcurementController::class, 'available']);
    Route::get('purchase-requests', [OfficeProcurementController::class, 'requests']);
    Route::get('purchase-requests/form', [OfficeProcurementController::class, 'requestForm']);
    Route::post('purchase-requests', [OfficeProcurementController::class, 'requestSave']);
    Route::get('purchase-requests/{id}', [OfficeProcurementController::class, 'requestShow'])->whereUuid('id');
    Route::post('purchase-requests/{id}/action', [OfficeProcurementController::class, 'requestAction'])->whereUuid('id');
    Route::get('rfqs', [OfficeProcurementController::class, 'rfqs']);
    Route::get('rfqs/form', [OfficeProcurementController::class, 'rfqForm']);
    Route::post('rfqs', [OfficeProcurementController::class, 'rfqSave']);
    Route::get('rfqs/{id}', [OfficeProcurementController::class, 'rfqShow'])->whereUuid('id');
    Route::post('rfqs/{id}/action', [OfficeProcurementController::class, 'rfqAction'])->whereUuid('id');
    Route::get('agreements', [OfficeProcurementController::class, 'agreements']);
    Route::get('agreements/form', [OfficeProcurementController::class, 'agreementForm']);
    Route::post('agreements', [OfficeProcurementController::class, 'agreementSave']);
    Route::get('agreements/{id}', [OfficeProcurementController::class, 'agreementShow'])->whereUuid('id');
    Route::get('agreements/{id}/form', [OfficeProcurementController::class, 'agreementForm'])->whereUuid('id');
    Route::post('agreements/{id}', [OfficeProcurementController::class, 'agreementSave'])->whereUuid('id');
    Route::post('agreements/{id}/action', [OfficeProcurementController::class, 'agreementAction'])->whereUuid('id');
    Route::get('landed-costs', [OfficeCostingController::class, 'landed']);
    Route::get('landed-costs/form', [OfficeCostingController::class, 'spreadForm']);
    Route::post('landed-costs', [OfficeCostingController::class, 'spread']);
    Route::get('landed-costs/{id}', [OfficeCostingController::class, 'landedShow'])->whereUuid('id');
    Route::get('cost-runs', [OfficeCostingController::class, 'runs']);
    Route::get('cost-runs/form', [OfficeCostingController::class, 'runForm']);
    Route::get('cost-runs/products', [OfficeCostingController::class, 'runProducts']);
    Route::post('cost-runs', [OfficeCostingController::class, 'runSave']);
    Route::get('cost-runs/{id}', [OfficeCostingController::class, 'runShow'])->whereUuid('id');
    Route::post('cost-runs/{id}/action', [OfficeCostingController::class, 'runAction'])->whereUuid('id');
    Route::get('estimated-costs', [OfficeCostingController::class, 'estimates']);
    Route::get('spend-analytics', [OfficeCostingController::class, 'spend']);
    Route::get('spend-analytics/export', [OfficeCostingController::class, 'spendExport']);
    Route::get('branches', [OfficeCompanyController::class, 'branches']);
    Route::get('branches/form', [OfficeCompanyController::class, 'branchForm']);
    Route::post('branches', [OfficeCompanyController::class, 'branchCreate']);
    Route::get('branches/{id}', [OfficeCompanyController::class, 'branchShow'])->whereUuid('id');
    Route::post('branches/{id}', [OfficeCompanyController::class, 'branchSave'])->whereUuid('id');
    Route::post('branches/{id}/stores', [OfficeCompanyController::class, 'storeSave'])->whereUuid('id');
    Route::post('branches/{id}/tills', [OfficeCompanyController::class, 'tillSave'])->whereUuid('id');
    Route::post('company/archive', [OfficeCompanyController::class, 'archive']);
    Route::get('industries', [OfficeCompanyController::class, 'industries']);
    Route::post('industries', [OfficeCompanyController::class, 'industrySave']);
    Route::post('industries/{id}', [OfficeCompanyController::class, 'industrySave'])->whereUuid('id');
    Route::get('legal-entities', [OfficeCompanyController::class, 'entities']);
    Route::post('legal-entities', [OfficeCompanyController::class, 'entitySave']);
    Route::post('legal-entities/{id}', [OfficeCompanyController::class, 'entitySave'])->whereUuid('id');
    Route::get('branding', [OfficeCompanyController::class, 'branding']);
    Route::post('branding', [OfficeCompanyController::class, 'brandSave']);
    Route::post('branding/{kind}', [OfficeCompanyController::class, 'brandUpload'])->whereIn('kind', ['logo', 'logo_dark', 'icon']);
    Route::post('branding/{kind}/remove', [OfficeCompanyController::class, 'brandRemove'])->whereIn('kind', ['logo', 'logo_dark', 'icon']);
    Route::get('health-checks', [OfficeCounterController::class, 'readings']);
    Route::get('health-checks/form', [OfficeCounterController::class, 'readingForm']);
    Route::get('health-checks/patients', [OfficeCounterController::class, 'patients']);
    Route::post('health-checks', [OfficeCounterController::class, 'record']);
    Route::post('health-checks/service', [OfficeCounterController::class, 'addService']);
    Route::get('scale-items', [OfficeCounterController::class, 'scale']);
    Route::get('scale-items/export', [OfficeCounterController::class, 'scaleExport']);
    Route::get('employees', [OfficeHrController::class, 'employees']);
    Route::get('employees/form', [OfficeHrController::class, 'employeeForm']);
    Route::post('employees', [OfficeHrController::class, 'employeeSave']);
    Route::get('employees/{id}/form', [OfficeHrController::class, 'employeeForm'])->whereUuid('id');
    Route::post('employees/{id}', [OfficeHrController::class, 'employeeSave'])->whereUuid('id');
    Route::post('employees/{id}/action', [OfficeHrController::class, 'employeeAction'])->whereUuid('id');
    Route::get('timesheets', [OfficeHrController::class, 'timesheets']);
    Route::post('timesheets/clock', [OfficeHrController::class, 'clock']);
    Route::get('leave', [OfficeHrController::class, 'leave']);
    Route::get('leave/form', [OfficeHrController::class, 'leaveForm']);
    Route::post('leave', [OfficeHrController::class, 'leaveRequest']);
    Route::post('leave/{id}/action', [OfficeHrController::class, 'leaveAction'])->whereUuid('id');
    Route::get('payroll', [OfficeHrController::class, 'runs']);
    Route::post('payroll', [OfficeHrController::class, 'prepare']);
    Route::get('payroll/{id}', [OfficeHrController::class, 'runShow'])->whereUuid('id');
    Route::post('payroll/{id}/action', [OfficeHrController::class, 'runAction'])->whereUuid('id');
    Route::get('loans', [OfficeHrController::class, 'loans']);
    Route::post('loans', [OfficeHrController::class, 'loanIssue']);
    Route::get('my-hr', [OfficeHrController::class, 'mine']);
    Route::get('system/health', [OfficeSystemController::class, 'health']);
    Route::get('system/backups', [OfficeSystemController::class, 'backups']);
    Route::post('system/backups', [OfficeSystemController::class, 'backupAction']);
    Route::post('system/backups/destinations', [OfficeSystemController::class, 'destinationSave']);
    Route::post('system/backups/destinations/{id}', [OfficeSystemController::class, 'destinationSave'])->whereUuid('id');
    Route::get('backups/{id}/download', [OfficeSystemController::class, 'download'])->whereUuid('id');
    Route::get('system/licence', [OfficeSystemController::class, 'licence']);
    Route::post('system/licence', [OfficeSystemController::class, 'licenceAction']);
    Route::get('system/audit', [OfficeSystemController::class, 'audit']);
    Route::post('system/audit/verify', [OfficeSystemController::class, 'auditVerify']);
    Route::get('system/audit/{id}', [OfficeSystemController::class, 'auditShow'])->whereUuid('id');
    Route::get('system/problem-reports', [OfficeSystemController::class, 'reports']);
    Route::post('system/problem-reports/{id}/action', [OfficeSystemController::class, 'reportAction'])->whereUuid('id');
    Route::get('system/integrations', [OfficeSystemController::class, 'integrations']);
    Route::get('support-console', [OfficeSupportConsoleController::class, 'index']);
    Route::get('support-console/{id}', [OfficeSupportConsoleController::class, 'show'])->whereUuid('id');
    Route::get('system/api-clients', [OfficeConnectionsController::class, 'apiClients']);
    Route::post('system/api-clients', [OfficeConnectionsController::class, 'apiCreate']);
    Route::post('system/api-clients/{id}/action', [OfficeConnectionsController::class, 'apiAction'])->whereUuid('id');
    Route::get('system/momo', [OfficeConnectionsController::class, 'momo']);
    Route::post('system/momo/gateway', [OfficeConnectionsController::class, 'momoGateway']);
    Route::get('system/support-access', [OfficeConnectionsController::class, 'support']);
    Route::post('system/support-access', [OfficeConnectionsController::class, 'supportGrant']);
    Route::post('system/support-access/{id}/revoke', [OfficeConnectionsController::class, 'supportRevoke'])->whereUuid('id');
    Route::get('system/sync', [OfficeConnectionsController::class, 'sync']);
    Route::post('system/sync/branch', [OfficeConnectionsController::class, 'addBranch']);
    Route::post('system/sync/import', [OfficeConnectionsController::class, 'import']);
    Route::post('system/sync/{id}/action', [OfficeConnectionsController::class, 'syncAction'])->whereUuid('id');
    Route::get('system/sync/{id}/export', [OfficeConnectionsController::class, 'syncExport'])->whereUuid('id');
    Route::get('system/go-live', [OfficeGoLiveController::class, 'show']);
    Route::post('system/go-live', [OfficeGoLiveController::class, 'action']);
    Route::get('system/import', [OfficeGoLiveController::class, 'importPage']);
    Route::get('system/import/download/{what}', [OfficeGoLiveController::class, 'download'])->whereIn('what', ['template', 'guide', 'current']);
    Route::post('system/import/upload', [OfficeGoLiveController::class, 'upload']);
    Route::post('system/import/run', [OfficeGoLiveController::class, 'run']);
    Route::get('system/import/{id}', [OfficeGoLiveController::class, 'importShow'])->whereUuid('id');
    Route::post('system/import/{id}/import', [OfficeGoLiveController::class, 'importChecked'])->whereUuid('id');
    Route::get('system/import/{id}/errors', [OfficeGoLiveController::class, 'errors'])->whereUuid('id');
    Route::get('crm/leads', [OfficeCrmController::class, 'leads']);
    Route::get('crm/leads/form', [OfficeCrmController::class, 'lead']);
    Route::post('crm/leads', [OfficeCrmController::class, 'leadSave']);
    Route::get('crm/leads/{id}', [OfficeCrmController::class, 'lead'])->whereUuid('id');
    Route::post('crm/leads/{id}', [OfficeCrmController::class, 'leadSave'])->whereUuid('id');
    Route::post('crm/leads/{id}/action', [OfficeCrmController::class, 'leadAction'])->whereUuid('id');
    Route::get('crm/deals', [OfficeCrmController::class, 'deals']);
    Route::get('crm/deals/form', [OfficeCrmController::class, 'deal']);
    Route::get('crm/contacts', [OfficeCrmController::class, 'contacts']);
    Route::post('crm/deals', [OfficeCrmController::class, 'dealSave']);
    Route::get('crm/deals/{id}', [OfficeCrmController::class, 'deal'])->whereUuid('id');
    Route::post('crm/deals/{id}', [OfficeCrmController::class, 'dealSave'])->whereUuid('id');
    Route::post('crm/deals/{id}/action', [OfficeCrmController::class, 'dealAction'])->whereUuid('id');
    Route::get('crm/pipeline', [OfficeCrmController::class, 'pipeline']);
    Route::get('crm/follow-ups', [OfficeCrmController::class, 'followUps']);
    Route::post('crm/activities', [OfficeCrmController::class, 'activity']);
    Route::post('crm/activities/{id}/action', [OfficeCrmController::class, 'activityAction'])->whereUuid('id');
    Route::get('crm/campaigns', [OfficeCrmController::class, 'campaigns']);
    Route::get('crm/campaigns/form', [OfficeCrmController::class, 'campaign']);
    Route::post('crm/campaigns/reach', [OfficeCrmController::class, 'reach']);
    Route::post('crm/campaigns', [OfficeCrmController::class, 'campaignSave']);
    Route::get('crm/campaigns/{id}', [OfficeCrmController::class, 'campaign'])->whereUuid('id');
    Route::post('crm/campaigns/{id}', [OfficeCrmController::class, 'campaignSave'])->whereUuid('id');
    Route::post('crm/campaigns/{id}/action', [OfficeCrmController::class, 'campaignAction'])->whereUuid('id');
    Route::get('crm/stages', [OfficeCrmController::class, 'stages']);
    Route::post('crm/stages', [OfficeCrmController::class, 'stageSave']);
    Route::post('crm/stages/{id}', [OfficeCrmController::class, 'stageSave'])->whereUuid('id');
    Route::post('crm/stages/{id}/archive', [OfficeCrmController::class, 'stageArchive'])->whereUuid('id');
    Route::get('services/calendar', [OfficeServicesController::class, 'calendar']);
    Route::get('services/appointments', [OfficeServicesController::class, 'appointments']);
    Route::get('services/appointments/form', [OfficeServicesController::class, 'bookingForm']);
    Route::get('services/staff', [OfficeServicesController::class, 'staff']);
    Route::get('services/customers', [OfficeServicesController::class, 'customers']);
    Route::post('services/appointments', [OfficeServicesController::class, 'book']);
    Route::post('services/appointments/{id}/action', [OfficeServicesController::class, 'appointmentAction'])->whereUuid('id');
    Route::get('services/passes', [OfficeServicesController::class, 'passes']);
    Route::get('services/passes/{id}', [OfficeServicesController::class, 'passHistory'])->whereUuid('id');
    Route::post('services/passes/{id}/void', [OfficeServicesController::class, 'passVoid'])->whereUuid('id');
    Route::get('services/memberships', [OfficeServicesController::class, 'memberships']);
    Route::post('services/memberships', [OfficeServicesController::class, 'enrol']);
    Route::post('services/memberships/{id}/action', [OfficeServicesController::class, 'membershipAction'])->whereUuid('id');
    Route::get('services/plans', [OfficeServicesController::class, 'plans']);
    Route::post('services/plans', [OfficeServicesController::class, 'planSave']);
    Route::post('services/plans/{id}', [OfficeServicesController::class, 'planSave'])->whereUuid('id');
    Route::post('services/plans/{id}/archive', [OfficeServicesController::class, 'planArchive'])->whereUuid('id');
    Route::get('services/commissions', [OfficeServicesController::class, 'commissions']);
    Route::get('services/keys', [OfficeServicesController::class, 'keys']);
    Route::post('services/keys', [OfficeServicesController::class, 'keysLoad']);
    Route::post('services/keys/owed', [OfficeServicesController::class, 'keysOwed']);
    Route::get('services/keys/{id}', [OfficeServicesController::class, 'keyShow'])->whereUuid('id');
    Route::post('services/keys/{id}/void', [OfficeServicesController::class, 'keyVoid'])->whereUuid('id');
    // Projects (new look, part 27): projects with their tasks, milestones and costs, My time, Time to approve, Hourly rates.
    Route::get('projects', [OfficeProjectsController::class, 'index']);
    Route::get('projects/form', [OfficeProjectsController::class, 'show']);
    Route::get('projects/customers', [OfficeProjectsController::class, 'customers']);
    Route::get('projects/services', [OfficeProjectsController::class, 'services']);
    Route::get('projects/units', [OfficeProjectsController::class, 'units']);
    Route::post('projects', [OfficeProjectsController::class, 'save']);
    Route::get('projects/{id}', [OfficeProjectsController::class, 'show'])->whereUuid('id');
    Route::post('projects/{id}', [OfficeProjectsController::class, 'save'])->whereUuid('id');
    Route::post('projects/{id}/action', [OfficeProjectsController::class, 'action'])->whereUuid('id');
    Route::post('projects/{id}/tasks/{task?}', [OfficeProjectsController::class, 'taskSave'])->whereUuid(['id', 'task']);
    Route::post('projects/{id}/milestones/{milestone?}', [OfficeProjectsController::class, 'milestoneSave'])->whereUuid(['id', 'milestone']);
    Route::post('projects/{id}/milestones/{milestone}/invoice', [OfficeProjectsController::class, 'milestoneInvoice'])->whereUuid(['id', 'milestone']);
    Route::get('my-time', [OfficeProjectsController::class, 'myTime']);
    Route::get('my-time/tasks', [OfficeProjectsController::class, 'timeTasks']);
    Route::post('my-time/timer', [OfficeProjectsController::class, 'timer']);
    Route::post('my-time/{id?}', [OfficeProjectsController::class, 'timeLog'])->whereUuid('id');
    Route::post('my-time/{id}/remove', [OfficeProjectsController::class, 'timeRemove'])->whereUuid('id');
    Route::get('time-approvals', [OfficeProjectsController::class, 'approvals']);
    Route::post('time-approvals', [OfficeProjectsController::class, 'approve']);
    Route::get('project-rates', [OfficeProjectsController::class, 'rates']);
    Route::post('project-rates/{user}', [OfficeProjectsController::class, 'rateSave'])->whereUuid('user');
    // Service desk (new look, part 28): tickets (list, new, one with its conversation and actions) and deadlines.
    Route::get('tickets', [OfficeServiceDeskController::class, 'index']);
    Route::get('tickets/form', [OfficeServiceDeskController::class, 'form']);
    Route::get('tickets/customers', [OfficeServiceDeskController::class, 'customers']);
    Route::post('tickets', [OfficeServiceDeskController::class, 'store']);
    Route::get('tickets/{id}', [OfficeServiceDeskController::class, 'show'])->whereUuid('id');
    Route::post('tickets/{id}/action', [OfficeServiceDeskController::class, 'action'])->whereUuid('id');
    Route::get('service-levels', [OfficeServiceDeskController::class, 'levels']);
    Route::post('service-levels/{id}', [OfficeServiceDeskController::class, 'levelSave'])->whereUuid('id');
    // Insights (new look, part 29): Ask your business, Alerts, AI usage log.
    Route::get('ask', [OfficeInsightsAiController::class, 'ask']);
    Route::post('ask', [OfficeInsightsAiController::class, 'question']);
    Route::post('ask/quick', [OfficeInsightsAiController::class, 'quick']);
    // Today (new look, part 37): the owner's phone view of the business today or yesterday.
    Route::get('today', [OfficeTodayController::class, 'show']);
    // The last pages (new look, part 38): departments, tax and SSNIT rules, and the first-run setup wizard.
    Route::get('departments', [OfficeHrSetupController::class, 'departments']);
    Route::post('departments/{id?}', [OfficeHrSetupController::class, 'departmentSave'])->whereUuid('id');
    Route::post('departments/{id}/archive', [OfficeHrSetupController::class, 'departmentArchive'])->whereUuid('id');
    Route::get('payroll-rules', [OfficeHrSetupController::class, 'rules']);
    Route::post('payroll-rules/verify', [OfficeHrSetupController::class, 'verify']);
    Route::get('payroll-rules/export', [OfficeHrSetupController::class, 'rulesExport']);
    Route::get('setup-wizard', [OfficeSetupWizardController::class, 'show']);
    Route::post('setup-wizard', [OfficeSetupWizardController::class, 'save']);
    // My profile (new look, part 39): details, look, preferences, notifications, password, two-factor sign-in, passkeys.
    Route::get('profile', [OfficeProfileController::class, 'show']);
    Route::post('profile', [OfficeProfileController::class, 'save']);
    Route::post('profile/photo', [OfficeProfileController::class, 'photo']);
    Route::post('profile/two-factor/recovery-codes', [OfficeProfileController::class, 'twoFactorRegenerate']);
    Route::post('profile/two-factor/disable', [OfficeProfileController::class, 'twoFactorDisable']);
    Route::post('profile/passkeys/options', [OfficeProfileController::class, 'passkeyOptions']);
    Route::post('profile/passkeys', [OfficeProfileController::class, 'passkeyStore']);
    Route::post('profile/passkeys/{id}/remove', [OfficeProfileController::class, 'passkeyRemove']);
    // "Confirm it's you" (new look, part 40): the app code, a code sent, the password, or a passkey, before money leaves.
    Route::get('confirm-its-you', [OfficeReconfirmController::class, 'show']);
    Route::post('confirm-its-you', [OfficeReconfirmController::class, 'confirm'])->middleware('throttle:20,1,confirm-its-you');
    Route::post('confirm-its-you/send', [OfficeReconfirmController::class, 'send'])->middleware('throttle:6,1,confirm-its-you-send');
    Route::post('confirm-its-you/passkey/options', [OfficeReconfirmController::class, 'passkeyOptions'])->middleware('throttle:20,1,confirm-its-you-passkey');
    Route::post('confirm-its-you/passkey', [OfficeReconfirmController::class, 'passkey'])->middleware('throttle:20,1,confirm-its-you-passkey');
    Route::get('alerts', [OfficeInsightsAiController::class, 'alerts']);
    Route::post('alerts/refresh', [OfficeInsightsAiController::class, 'alertsRefresh']);
    Route::post('alerts/{id}', [OfficeInsightsAiController::class, 'alertHandle'])->whereUuid('id');
    Route::get('ai-usage', [OfficeInsightsAiController::class, 'usage']);
    Route::get('ai-usage/{id}', [OfficeInsightsAiController::class, 'usageShow'])->whereUuid('id');
    // Restaurant (new look, part 30): bookings, bills, floor plan, kitchen stations, modifiers, tips & voids.
    Route::get('restaurant/bookings', [OfficeRestaurantController::class, 'bookings']);
    Route::get('restaurant/bookings/form', [OfficeRestaurantController::class, 'bookingForm']);
    Route::post('restaurant/bookings/{id?}', [OfficeRestaurantController::class, 'bookingSave'])->whereUuid('id');
    Route::post('restaurant/bookings/{id}/action', [OfficeRestaurantController::class, 'bookingAction'])->whereUuid('id');
    Route::get('restaurant/bills', [OfficeRestaurantController::class, 'bills']);
    Route::get('restaurant/bills/{id}', [OfficeRestaurantController::class, 'bill'])->whereUuid('id');
    Route::get('restaurant/tables', [OfficeRestaurantController::class, 'tables']);
    Route::post('restaurant/tables/{id?}', [OfficeRestaurantController::class, 'tableSave'])->whereUuid('id');
    Route::get('restaurant/stations', [OfficeRestaurantController::class, 'stations']);
    Route::post('restaurant/stations/{id?}', [OfficeRestaurantController::class, 'stationSave'])->whereUuid('id');
    Route::get('restaurant/modifiers', [OfficeRestaurantController::class, 'modifiers']);
    Route::get('restaurant/modifiers/products', [OfficeRestaurantController::class, 'modifierProducts']);
    Route::post('restaurant/modifiers/{id?}', [OfficeRestaurantController::class, 'modifierSave'])->whereUuid('id');
    Route::post('restaurant/archive', [OfficeRestaurantController::class, 'archive']);
    Route::get('restaurant/tips-voids', [OfficeRestaurantController::class, 'report']);
    // Maintenance (new look, part 31): equipment (with servicing plans) and work orders.
    Route::get('maintenance/equipment', [OfficeMaintenanceController::class, 'equipment']);
    Route::get('maintenance/equipment/form', [OfficeMaintenanceController::class, 'asset']);
    Route::get('maintenance/customers', [OfficeMaintenanceController::class, 'customers']);
    Route::get('maintenance/units', [OfficeMaintenanceController::class, 'units']);
    Route::get('maintenance/services', [OfficeMaintenanceController::class, 'services']);
    Route::post('maintenance/equipment', [OfficeMaintenanceController::class, 'assetSave']);
    Route::get('maintenance/equipment/{id}', [OfficeMaintenanceController::class, 'asset'])->whereUuid('id');
    Route::post('maintenance/equipment/{id}', [OfficeMaintenanceController::class, 'assetSave'])->whereUuid('id');
    Route::post('maintenance/equipment/{id}/action', [OfficeMaintenanceController::class, 'assetAction'])->whereUuid('id');
    Route::post('maintenance/equipment/{id}/archive', [OfficeMaintenanceController::class, 'archive'])->whereUuid('id');
    Route::post('maintenance/equipment/{id}/plans/{plan?}', [OfficeMaintenanceController::class, 'planSave'])->whereUuid(['id', 'plan']);
    Route::get('maintenance/orders', [OfficeMaintenanceController::class, 'orders']);
    Route::get('maintenance/orders/form', [OfficeMaintenanceController::class, 'orderForm']);
    Route::post('maintenance/orders', [OfficeMaintenanceController::class, 'orderStore']);
    Route::get('maintenance/orders/{id}', [OfficeMaintenanceController::class, 'order'])->whereUuid('id');
    Route::post('maintenance/orders/{id}/action', [OfficeMaintenanceController::class, 'orderAction'])->whereUuid('id');
    // Sensors (new look, part 32): sensors, alarms, temperature log, sensor clouds.
    Route::get('sensors', [OfficeSensorsController::class, 'index']);
    Route::get('sensors/form', [OfficeSensorsController::class, 'show']);
    Route::post('sensors', [OfficeSensorsController::class, 'save']);
    Route::get('sensors/alarms', [OfficeSensorsController::class, 'alarms']);
    Route::post('sensors/alarms/{id}', [OfficeSensorsController::class, 'acknowledge'])->whereUuid('id');
    Route::get('sensors/log', [OfficeSensorsController::class, 'log']);
    Route::get('sensors/clouds', [OfficeSensorsController::class, 'clouds']);
    Route::post('sensors/clouds/{id?}', [OfficeSensorsController::class, 'cloudSave'])->whereUuid('id');
    Route::post('sensors/clouds/{id}/read', [OfficeSensorsController::class, 'cloudRead'])->whereUuid('id');
    Route::get('sensors/{id}', [OfficeSensorsController::class, 'show'])->whereUuid('id');
    Route::post('sensors/{id}', [OfficeSensorsController::class, 'save'])->whereUuid('id');
    Route::post('sensors/{id}/action', [OfficeSensorsController::class, 'action'])->whereUuid('id');
    Route::get('sensors/{id}/address', [OfficeSensorsController::class, 'address'])->whereUuid('id');
    Route::post('sensors/{id}/archive', [OfficeSensorsController::class, 'archive'])->whereUuid('id');
    // Online (new look, part 33): online orders, channels, WhatsApp orders.
    Route::get('online/orders', [OfficeOnlineController::class, 'orders']);
    Route::get('online/orders/{id}', [OfficeOnlineController::class, 'order'])->whereUuid('id');
    Route::post('online/orders/{id}/action', [OfficeOnlineController::class, 'orderAction'])->whereUuid('id');
    Route::get('online/channels', [OfficeOnlineController::class, 'channels']);
    Route::get('online/channels/form', [OfficeOnlineController::class, 'channel']);
    Route::post('online/channels', [OfficeOnlineController::class, 'channelSave']);
    Route::get('online/channels/{id}', [OfficeOnlineController::class, 'channel'])->whereUuid('id');
    Route::post('online/channels/{id}', [OfficeOnlineController::class, 'channelSave'])->whereUuid('id');
    Route::post('online/channels/{id}/action', [OfficeOnlineController::class, 'channelAction'])->whereUuid('id');
    Route::post('online/channels/{id}/archive', [OfficeOnlineController::class, 'channelArchive'])->whereUuid('id');
    Route::get('online/whatsapp', [OfficeOnlineController::class, 'whatsapp']);
    Route::get('online/whatsapp/units', [OfficeOnlineController::class, 'units']);
    Route::get('online/whatsapp/{id}', [OfficeOnlineController::class, 'message'])->whereUuid('id');
    Route::post('online/whatsapp/{id}/action', [OfficeOnlineController::class, 'messageAction'])->whereUuid('id');
    // Sales & distribution (new look, part 34): vans, van settlements, routes, visits, rep targets, rep performance.
    Route::get('distribution/vans', [OfficeDistributionController::class, 'vans']);
    Route::get('distribution/units', [OfficeDistributionController::class, 'units']);
    Route::post('distribution/vans/{id?}', [OfficeDistributionController::class, 'vanSave'])->whereUuid('id');
    Route::post('distribution/vans/{id}/action', [OfficeDistributionController::class, 'vanAction'])->whereUuid('id');
    Route::get('distribution/settlements', [OfficeDistributionController::class, 'settlements']);
    Route::get('distribution/settlements/{id}', [OfficeDistributionController::class, 'settlement'])->whereUuid('id');
    Route::post('distribution/settlements/{id}/action', [OfficeDistributionController::class, 'settlementAction'])->whereUuid('id');
    Route::get('distribution/settlements/{id}/sheet', [OfficeDistributionController::class, 'sheet'])->whereUuid('id');
    Route::get('distribution/routes', [OfficeDistributionController::class, 'routes']);
    Route::get('distribution/customers', [OfficeDistributionController::class, 'customers']);
    Route::post('distribution/routes/{id?}', [OfficeDistributionController::class, 'routeSave'])->whereUuid('id');
    Route::post('distribution/archive', [OfficeDistributionController::class, 'archive']);
    Route::get('distribution/visits', [OfficeDistributionController::class, 'visits']);
    Route::get('distribution/targets', [OfficeDistributionController::class, 'targets']);
    Route::post('distribution/targets', [OfficeDistributionController::class, 'targetSave']);
    Route::get('distribution/performance', [OfficeDistributionController::class, 'performance']);
    // Manufacturing (new look, part 35): work orders, bills of materials, production planning, work centres.
    Route::get('manufacturing/orders', [OfficeManufacturingController::class, 'orders']);
    Route::get('manufacturing/orders/form', [OfficeManufacturingController::class, 'orderForm']);
    Route::get('manufacturing/customer-orders', [OfficeManufacturingController::class, 'customerOrders']);
    Route::post('manufacturing/orders', [OfficeManufacturingController::class, 'orderStore']);
    Route::get('manufacturing/orders/{id}', [OfficeManufacturingController::class, 'order'])->whereUuid('id');
    Route::post('manufacturing/orders/{id}/action', [OfficeManufacturingController::class, 'orderAction'])->whereUuid('id');
    Route::get('manufacturing/orders/{id}/card', [OfficeManufacturingController::class, 'card'])->whereUuid('id');
    Route::get('manufacturing/boms', [OfficeManufacturingController::class, 'boms']);
    Route::get('manufacturing/boms/form', [OfficeManufacturingController::class, 'bomForm']);
    Route::get('manufacturing/products', [OfficeManufacturingController::class, 'products']);
    Route::get('manufacturing/units', [OfficeManufacturingController::class, 'units']);
    Route::post('manufacturing/boms', [OfficeManufacturingController::class, 'bomSave']);
    Route::get('manufacturing/boms/{id}', [OfficeManufacturingController::class, 'bom'])->whereUuid('id');
    Route::get('manufacturing/boms/{id}/form', [OfficeManufacturingController::class, 'bomForm'])->whereUuid('id');
    Route::post('manufacturing/boms/{id}', [OfficeManufacturingController::class, 'bomSave'])->whereUuid('id');
    Route::post('manufacturing/boms/{id}/action', [OfficeManufacturingController::class, 'bomAction'])->whereUuid('id');
    Route::get('manufacturing/planning', [OfficeManufacturingController::class, 'planning']);
    Route::post('manufacturing/planning', [OfficeManufacturingController::class, 'plan']);
    Route::get('manufacturing/centres', [OfficeManufacturingController::class, 'centres']);
    Route::post('manufacturing/centres/{id?}', [OfficeManufacturingController::class, 'centreSave'])->whereUuid('id');
    Route::post('manufacturing/centres/{id}/archive', [OfficeManufacturingController::class, 'centreArchive'])->whereUuid('id');
    // Fashion and Electronics (new look, part 36): styles, alterations, sell-through & consignment; repairs, serial numbers.
    Route::get('fashion/styles', [OfficeFashionController::class, 'styles']);
    Route::get('fashion/styles/form', [OfficeFashionController::class, 'styleForm']);
    Route::post('fashion/styles', [OfficeFashionController::class, 'styleSave']);
    Route::get('fashion/styles/{id}', [OfficeFashionController::class, 'style'])->whereUuid('id');
    Route::get('fashion/styles/{id}/form', [OfficeFashionController::class, 'styleForm'])->whereUuid('id');
    Route::post('fashion/styles/{id}', [OfficeFashionController::class, 'styleSave'])->whereUuid('id');
    Route::post('fashion/styles/{id}/action', [OfficeFashionController::class, 'styleAction'])->whereUuid('id');
    Route::post('fashion/styles/{id}/archive', [OfficeFashionController::class, 'styleArchive'])->whereUuid('id');
    Route::get('fashion/alterations', [OfficeFashionController::class, 'alterations']);
    Route::post('fashion/alterations', [OfficeFashionController::class, 'alterationStore']);
    Route::post('fashion/alterations/{id}/action', [OfficeFashionController::class, 'alterationAction'])->whereUuid('id');
    Route::get('fashion/report', [OfficeFashionController::class, 'report']);
    Route::post('fashion/report/settle', [OfficeFashionController::class, 'settle']);
    Route::get('electronics/repairs', [OfficeElectronicsController::class, 'repairs']);
    Route::post('electronics/repairs', [OfficeElectronicsController::class, 'repairStore']);
    Route::get('electronics/repairs/{id}', [OfficeElectronicsController::class, 'repair'])->whereUuid('id');
    Route::post('electronics/repairs/{id}/action', [OfficeElectronicsController::class, 'repairAction'])->whereUuid('id');
    Route::get('electronics/units', [OfficeElectronicsController::class, 'units']);
    Route::get('electronics/suppliers', [OfficeElectronicsController::class, 'suppliers']);
    Route::get('electronics/serials', [OfficeElectronicsController::class, 'serials']);
    Route::get('electronics/serials/{id}', [OfficeElectronicsController::class, 'serial'])->whereUuid('id');
    Route::get('electronics/serial-products', [OfficeElectronicsController::class, 'serialProducts']);
    Route::post('electronics/serials/register', [OfficeElectronicsController::class, 'register']);
    Route::get('returns', [OfficeReturnsController::class, 'index']);
    Route::get('returns/options', [OfficeReturnsController::class, 'options']);
    Route::get('returns/{sale}/slip', [OfficeReturnsController::class, 'slip'])->whereUuid('sale');
    Route::get('report-builder/options', [OfficeReportsController::class, 'builderOptions']);
    Route::post('report-builder/run', [OfficeReportsController::class, 'builderRun']);
    Route::get('report-builder/export', [OfficeReportsController::class, 'builderExport']);
    Route::get('saved-reports', [OfficeReportsController::class, 'savedReports']);
    Route::post('saved-reports', [OfficeReportsController::class, 'saveReport']);
    Route::get('saved-reports/{report}', [OfficeReportsController::class, 'savedReport'])->whereUuid('report');
    Route::delete('saved-reports/{report}', [OfficeReportsController::class, 'deleteReport'])->whereUuid('report');
    Route::post('saved-reports/{report}/send', [OfficeReportsController::class, 'sendReport'])->whereUuid('report');
    Route::get('export/{list}', [OfficeExportController::class, 'export'])->whereIn('list', ['customer-orders', 'customer-payments', 'sales', 'shifts', 'drawer', 'products', 'stock', 'movements', 'adjustments', 'counts', 'transfers', 'requests', 'customers', 'invoices', 'suppliers', 'purchase-orders', 'goods-receipts', 'direct-purchases', 'supplier-invoices', 'reorder-rules', 'expense-claims', 'supplier-bills', 'supplier-payments', 'returns', 'journals', 'fixed-assets', 'price-list']);
});

// The till app (built into public/pos by `npm run build:server` in pos/). Its files are served directly by the web server;
// these routes only catch the bare address and a till app that has not been built yet.
// A company's logo, icon or monogram (Setup → Branding), public: it prints on receipts and shows in the online shop.
Route::get('/display/{slug}/{id}', DisplayImageController::class)->where('slug', '[a-z0-9-]+')->whereUuid('id')->name('display.image');
Route::get('/brand/{slug}/{kind}', BrandAssetController::class)->where(['slug' => '[a-z0-9-]+', 'kind' => 'logo|logo_dark|icon|monogram\.svg'])->name('brand.asset');

Route::get('/pos', fn () => redirect()->away(rtrim(url('/'), '/').'/pos/')); // the final slash kept, as /office
Route::get('/pos/{path?}', function () {
    $index = public_path('pos/index.html');

    return is_file($index) ? response()->file($index, ['Cache-Control' => 'no-cache'])
        : response('The till app is not installed on this server yet. In the pos folder run: npm run build:server', 404);
})->where('path', '.*');

// Passkey sign-in for the back office (package routes, with our hardened login controller).
Route::prefix('passkeys')->middleware('throttle:10,1,passkeys')->group(function () {
    Route::get('authentication-options', GeneratePasskeyAuthenticationOptionsController::class)->name('passkeys.authentication_options');
    Route::post('authenticate', PasskeyLoginController::class)->name('passkeys.login');
});

// Built-in online shop (one per storefront channel; 404 unless the channel is active).
Route::prefix('shop/{slug}')->where(['slug' => '[a-z0-9-]+'])->group(function () {
    Route::get('/', [StorefrontController::class, 'index'])->name('shop.index');
    Route::post('cart', [StorefrontController::class, 'add'])->name('shop.add')->middleware('throttle:60,1,shop-cart');
    Route::get('cart', [StorefrontController::class, 'cartView'])->name('shop.cart');
    Route::post('cart/update', [StorefrontController::class, 'update'])->name('shop.update')->middleware('throttle:60,1,shop-cart');
    Route::post('checkout', [StorefrontController::class, 'checkout'])->name('shop.checkout')->middleware('throttle:10,1,shop-checkout');
    Route::get('order/{order}', [StorefrontController::class, 'order'])->name('shop.order')->whereUuid('order')->middleware('signed');
});

// A4 documents (print or save as PDF from the browser). Signed-in back-office users only; permission-checked per document.
Route::prefix('print')->middleware(['auth', 'license:output'])->name('print.')->group(function () {
    Route::get('invoice/{invoice}', [PrintController::class, 'invoice'])->name('invoice')->whereUuid('invoice');
    Route::get('staff-cards/{token}', [PrintController::class, 'staffCards'])->name('staff-cards')->where('token', '[A-Za-z0-9]{40}'); // new staff cards, printable once
    Route::get('receipt/{sale}', [PrintController::class, 'receipt'])->name('receipt')->whereUuid('sale'); // a till sale's receipt, marked COPY
    Route::get('order/{order}', [PrintController::class, 'order'])->name('order')->whereUuid('order');
    Route::get('statement/{customer}', [PrintController::class, 'statement'])->name('statement')->whereUuid('customer');
    Route::get('payment/{payment}', [PrintController::class, 'payment'])->name('payment')->whereUuid('payment');
    Route::get('wht/{payment}', [PrintController::class, 'whtCertificate'])->name('wht')->whereUuid('payment'); // withholding tax credit certificate
    Route::get('markdown-labels', [PrintController::class, 'markdownLabels'])->name('markdown-labels');
    Route::get('payslip/{payslip}', [PrintController::class, 'payslip'])->name('payslip')->whereUuid('payslip');
    Route::get('payroll/{run}/payslips', [PrintController::class, 'payslips'])->name('payslips')->whereUuid('run');
    Route::get('payroll/{run}/pay-sheet', [PrintController::class, 'paySheet'])->name('pay-sheet')->whereUuid('run');
    Route::get('payroll/{run}/pay-list.csv', [PrintController::class, 'payList'])->name('pay-list')->whereUuid('run');
    Route::get('controlled-register', [PrintController::class, 'controlledRegister'])->name('controlled-register');
    Route::get('nhis-claims.csv', [PrintController::class, 'nhisClaims'])->name('nhis-claims');
    Route::get('nhis-claim/{claim}.csv', [PrintController::class, 'nhisClaim'])->name('nhis-claim')->whereUuid('claim');
    Route::get('supplier-return/{return}', [PrintController::class, 'supplierReturn'])->name('supplier-return')->whereUuid('return');
    Route::get('disposal/{adjustment}', [PrintController::class, 'disposal'])->name('disposal')->whereUuid('adjustment');
    Route::get('disposal-register', [PrintController::class, 'disposalRegister'])->name('disposal-register');
    Route::get('waybill/{waybill}', [PrintController::class, 'waybill'])->name('waybill')->whereUuid('waybill');
    Route::get('labels/{token}', [PrintController::class, 'labels'])->name('labels')->whereUuid('token');
    Route::get('purchase-order/{po}', [PrintController::class, 'purchaseOrder'])->name('purchase-order')->whereUuid('po');
    Route::get('goods-receipt/{grn}', [PrintController::class, 'goodsReceipt'])->name('goods-receipt')->whereUuid('grn');
    Route::get('transfer/{t}', [PrintController::class, 'transfer'])->name('transfer')->whereUuid('t');
    Route::get('stock-request/{r}', [PrintController::class, 'stockRequest'])->name('stock-request')->whereUuid('r');
    Route::get('purchase-request/{r}', [PrintController::class, 'purchaseRequest'])->name('purchase-request')->whereUuid('r');
    Route::get('waybill/{waybill}/pod', [PrintController::class, 'waybillPod'])->name('waybill.pod')->whereUuid('waybill');
});

// Receipt photos attached to expense claims (private storage).
Route::get('remote/connect/{device}/{mode}', RemoteConnectController::class)->middleware(['auth', 'throttle:30,1,remote-connect'])->name('remote.connect')->whereUuid('device')->where('mode', 'view|control');
Route::get('whatsapp-file/{order}/{index}', WhatsappMediaController::class)->middleware(['auth'])->name('whatsapp.file')->whereUuid('order')->whereNumber('index');
Route::get('support-screenshot/{report}', SupportScreenshotController::class)->middleware(['auth'])->name('support.screenshot')->whereUuid('report');
Route::get('expense-receipt/{claim}', ExpenseReceiptController::class)->middleware(['auth', 'license:output'])->name('expense.receipt')->whereUuid('claim');

// Disposal certificates attached to disposals of expired or damaged stock (private storage).
Route::get('disposal-certificate/{adjustment}', [PrintController::class, 'disposalCertificate'])->middleware(['auth', 'license:output'])->name('disposal.certificate')->whereUuid('adjustment');

// The receiver of a waybill confirms delivery from the QR code: no sign-in, the waybill's secret link only.
Route::get('w/{token}', [WaybillConfirmController::class, 'show'])->name('waybill.confirm')->middleware('throttle:30,1,waybill');
Route::post('w/{token}', [WaybillConfirmController::class, 'confirm'])->middleware('throttle:10,1,waybill-confirm');

// A supplier downloads the purchase order sent to them by WhatsApp: no sign-in, a signed link for 30 days, that PDF only.
Route::get('po/{po}', function (string $po) {
    $path = OrderSender::download($po);
    abort_unless($path, 404);

    return Storage::disk('local')->download($path, PurchaseOrder::withoutGlobalScopes()->whereKey($po)->value('number').'.pdf');
})->name('purchase-order.pdf')->whereUuid('po')->middleware(['signed', 'throttle:30,1,po-pdf']);

// Someone stops campaign e-mails from the link in one (CRM): no sign-in, a signed link. The page asks first, so mail
// "This wasn't me" (owner decision 2026-11-13): from the new-computer notice or e-mail. The link shows the page; the
// button signs the account out everywhere (scanners opening links change nothing). Signed, 7 days.
Route::get('account/not-me/{user}/{computer}', fn (string $user) => view('access.not-me', ['done' => false, 'name' => User::withoutGlobalScopes()->findOrFail($user)->name, 'locked' => false]))
    ->name('account.not-me')->whereUuid(['user', 'computer'])->middleware(['signed', 'throttle:20,1,not-me']);
Route::post('account/not-me/{user}/{computer}', function (Request $request, string $user, string $computer) {
    $user = User::withoutGlobalScopes()->findOrFail($user);
    app(SignInGuard::class)->notMe($user, $computer, $request->boolean('lock'));

    return view('access.not-me', ['done' => true, 'name' => $user->name, 'locked' => $request->boolean('lock')]);
})->whereUuid(['user', 'computer'])->middleware(['signed', 'throttle:20,1,not-me-answer']);

// scanners opening links do not unsubscribe people; the button posts.
Route::get('u/{kind}/{id}/{channel}', fn (string $kind, string $id, string $channel) => view('crm-unsubscribe', ['done' => false, 'company' => null]))
    ->name('crm.unsubscribe')->where(['kind' => 'customer|lead', 'channel' => 'email|sms|whatsapp'])->whereUuid('id')->middleware(['signed', 'throttle:30,1,unsubscribe']);
Route::post('u/{kind}/{id}/{channel}', fn (string $kind, string $id, string $channel) => view('crm-unsubscribe', ['done' => true,
    'company' => app(Crm::class)->unsubscribe($kind, $id, $channel)]))
    ->where(['kind' => 'customer|lead', 'channel' => 'email|sms|whatsapp'])->whereUuid('id')->middleware(['signed', 'throttle:10,1,unsubscribe-answer']);

// Service desk (paid add-on): customers report a problem on the company's web form; "How did we do?" after a ticket is
// resolved (signed link; the page asks first).
Route::get('help/{company}', [ServiceDeskPublicController::class, 'form'])->where('company', '[a-z0-9-]+')->middleware('throttle:30,1,help')->name('service.help');
Route::post('help/{company}', [ServiceDeskPublicController::class, 'submit'])->where('company', '[a-z0-9-]+')->middleware('throttle:5,1,help-submit');
Route::get('r/{ticket}', [ServiceDeskPublicController::class, 'rateForm'])->whereUuid('ticket')->middleware(['signed', 'throttle:30,1,rate'])->name('ticket.rate');
Route::post('r/{ticket}', [ServiceDeskPublicController::class, 'rate'])->whereUuid('ticket')->middleware(['signed', 'throttle:10,1,rate-submit']);

// A supplier quotes on a request for quotation from the link sent to them: no sign-in, that request only.
Route::get('q/{token}', [RfqQuoteController::class, 'show'])->name('rfq.quote')->middleware('throttle:30,1,rfq');
Route::post('q/{token}', [RfqQuoteController::class, 'quote'])->middleware('throttle:10,1,rfq-submit');

// The supplier portal: the supplier's own page from their secret link (orders, invoices, payments). 404 while it is off.
Route::prefix('s/{token}')->middleware('throttle:30,1,supplier-portal')->group(function () {
    Route::get('/', [SupplierPortalController::class, 'home'])->name('supplier.portal');
    Route::get('order/{po}', [SupplierPortalController::class, 'order'])->name('supplier.portal.order')->whereUuid('po');
    Route::get('order/{po}/pdf', [SupplierPortalController::class, 'orderPdf'])->name('supplier.portal.order-pdf')->whereUuid('po');
    Route::post('order/{po}', [SupplierPortalController::class, 'act'])->whereUuid('po')->middleware('throttle:10,1,supplier-order');
    Route::post('invoice', [SupplierPortalController::class, 'invoice'])->name('supplier.portal.invoice')->middleware('throttle:10,1,supplier-invoice');
    Route::get('wht/{payment}', [SupplierPortalController::class, 'wht'])->name('supplier.portal.wht')->whereUuid('payment');
});
Route::get('agreement-file/{agreement}', function (PurchaseAgreement $agreement, Authorizer $authz) {
    $u = request()->user();
    abort_unless($u && $u->tenant_id === $agreement->tenant_id && collect(['purchasing.view', 'purchasing.manage', 'purchasing.approve'])->contains(fn ($p) => $authz->allowsAnywhere($u, $p)), 403);
    abort_unless($agreement->file_path && Storage::disk('local')->exists($agreement->file_path), 404);

    return Storage::disk('local')->response($agreement->file_path, $agreement->file_name);
})->middleware(['auth'])->name('agreement.file')->whereUuid('agreement');
Route::get('supplier-invoice/{invoice}', [SupplierPortalController::class, 'file'])->middleware(['auth'])->name('supplier-invoice.file')->whereUuid('invoice');

// The photo on a stock adjustment line: for people who may see that store's stock.
Route::get('stock-photo/{line}', StockPhotoController::class)->middleware(['auth'])->name('stock-photo')->whereUuid('line');

// "Ask for access" from the no-access page: the people who give roles are told who asked, for which page and why.
Route::post('access-request', AccessRequestController::class)->middleware(['auth', 'throttle:5,10,access-request'])->name('access.request');

// How far the signed-in person's long work has got (imports, bulk changes): asked by the progress card every second.
Route::get('progress-status', fn () => response()->json(Progress::live()))->middleware(['auth'])->name('progress.status');

// A person's profile photo: for people signed in to the same company. Cached by the browser (the address changes
// with the photo).
Route::get('user-photo/{user}', function (User $user) {
    $me = request()->user();
    abort_unless($me && $me->tenant_id === $user->tenant_id, 403);
    abort_unless($user->avatar_path && Storage::disk('local')->exists($user->avatar_path), 404);

    return Storage::disk('local')->response($user->avatar_path, 'photo.jpg', ['Cache-Control' => 'private, max-age=604800, immutable']);
})->middleware(['auth'])->name('user.photo')->whereUuid('user');

// The star on the menu band: adds the page to the person's favourites, or takes it off (new look).
Route::post('admin-ui/favourite', function (Request $request, AccessService $access) {
    $data = $request->validate(['url' => ['required', 'string', 'max:500'], 'label' => ['nullable', 'string', 'max:200']]);
    try {
        $list = DB::transaction(fn () => $access->toggleOwnFavourite(Actor::user($request->user()), $request->user(), $data['url'], (string) ($data['label'] ?? '')));
    } catch (DomainException $e) {
        return response()->json(['message' => $e->getMessage()], 422);
    }

    return response()->json(['favourites' => $list]);
})->middleware(['auth', 'throttle:30,1,favourite'])->name('ui.favourite');

// A page of the classic back office that no longer exists (classic removal part 4): a saved link or bookmark opens its
// page in the new back office, as when the classic pages were only switched off (ClassicOff). Anything else stays 404.
Route::fallback('App\Http\Middleware\ClassicOff@fallback');
