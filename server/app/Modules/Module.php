<?php

namespace App\Modules;

use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;

/**
 * What an industry or add-on module adds to the shared parts of the ERP (ZionEX product line, part 1, owner
 * 2026-12-06). Each module folder may hold `Module.php` (class `Modules\<Folder>\Module` extending this). Shared code
 * never names a module's classes: it asks ModuleParts what the installed modules add, so an edition built without a
 * module simply has nothing from it. ModuleWallsTest fails the build if shared code reaches into a module.
 *
 * Routes go in the module's `routes/<group>.php` (office = the back office API, api = the till API, web = pages and
 * printouts); the shared route files include them inside their own group, so middleware and prefixes stay the same.
 * Tables stay in database/migrations and ship in every edition (empty when the module is not used), so adding an
 * industry later is a licence change, not a reinstall.
 */
abstract class Module
{
    /** Back office menu items, the same shape as MenuRegistry::items(). */
    public function menu(): array
    {
        return [];
    }

    /** Global search kinds, the same shape as Search::kinds(). */
    public function search(): array
    {
        return [];
    }

    /** Documents whose lines travel inside their sync snapshot: model class => [relation, table] (Replication). */
    public function syncChildren(): array
    {
        return [];
    }

    /**
     * Records archived the shared way: model class => [label, audit name, permission, switch, scoped to a branch] (ArchiveRules),
     * optionally with a sixth item, a class-string<Hooks\ArchiveGuard> saying why one cannot be archived yet.
     */
    public function archiveTypes(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\SaleStep>> its part in every till sale (SaleService), in this order */
    public function saleSteps(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\TillEvent>> work the till queues offline and sends later: event type => handler (PosSyncService) */
    public function tillEvents(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\DeviceKind>> kinds of device it adds, signed in on by PIN: kind => description (Device, PosAuthService) */
    public function deviceKinds(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\TillStartPart>> what the till gets when it starts: key => part (PosController::bootstrap) */
    public function tillStart(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\Relay>> deliveries run every second by erp:relay: label for the log => relay */
    public function relays(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\SaleLinePart>> its look at each cart line of a till sale (SaleService), in this order */
    public function saleLines(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\ReturnStep>> its part in every till return (ReturnService) */
    public function returnSteps(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\TillCatalogPart>> what the till keeps with its catalogue: key => part (PosController::catalog) */
    public function tillCatalog(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\ReceiptPart>> what a till receipt shows: key => part (PosController::showSale) */
    public function receipt(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\ProductField>> product fields it checks when a product is saved: field => checker (CatalogService) */
    public function productFields(): array
    {
        return [];
    }

    /** @return array<string, list<array{0: class-string, 1: string, 2: string}>> its records that follow a merge: kind (customer, category…) => [[model, column, "membership" (one, made plural when counted)]] (MergeService) */
    public function mergeMoves(): array
    {
        return [];
    }

    /** @return list<class-string<Command>> its artisan commands (registered by AppServiceProvider) */
    public function commands(): array
    {
        return [];
    }

    /** Its scheduled commands (routes/console.php calls this with the scheduler). */
    public function schedule(Schedule $schedule): void {}

    /** @return list<class-string<Hooks\SaleRule>> its rules for a till sale, checked after the payments (SaleService), in this order */
    public function saleRules(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\TenderCheck>> checks of its own tenders before the sale is saved: payment method => check (SaleService) */
    public function tenderChecks(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\TillCustomerFields>> fields it adds to the customers the till keeps (PosController::customers) */
    public function tillCustomers(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\DayCloseCheck>> its checks on the branch day-close list (DayCloseService) */
    public function dayCloseChecks(): array
    {
        return [];
    }

    /** @return array<string, list<class-string<Hooks\MergeStep>>> what it does with its records when duplicates merge, beyond plain moves: kind => steps (MergeService) */
    public function mergeSteps(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\CustomerPart>> sections of the back office customer page: key (also the page action) => part (CustomersScreen) */
    public function customerParts(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\StatementPart>> lines under a customer's statement (StatementSender) */
    public function statementParts(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\TodoPart>> groups on a person's To-do (TodoData) */
    public function todoParts(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\DemoPart>> its sample records for erp:demo-records (DemoRecordsCommand) */
    public function demoParts(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\DemoRange>> its industry's product range for the sales demo (erp:demo-build) */
    public function demoRanges(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\DemoLife>> what goes on in its businesses during the sales demo's months of trading (erp:demo-build) */
    public function demoLives(): array
    {
        return [];
    }

    /** @return array<string, array{0: class-string, 1: class-string}> its near-expiry markdown page: kind => [report, rules] (BatchesScreen) */
    public function markdownPages(): array
    {
        return [];
    }

    /** @return class-string<Hooks\ServiceChargePart>|null its service-charge line on a bill (SaleService and the till's catalogue) */
    public function serviceCharge(): ?string
    {
        return null;
    }

    /** @return array<string, class-string<Hooks\TenderUse>> what paying by one of its tenders does: payment method => handler (SaleService) */
    public function tenderUses(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\TillChannel>> live-update channels the till listens on (PosController::bootstrap) */
    public function tillChannels(): array
    {
        return [];
    }

    /** @return list<class-string<Hooks\OnlineOrderCheck>> what it must see before an online order is accepted (OnlineOrderService, the online shop) */
    public function onlineOrderChecks(): array
    {
        return [];
    }

    /** @return array<string, class-string<Hooks\ChannelIntake>> online orders it takes in itself: kind of channel (delivery) => intake (WebhookIntake) */
    public function channelIntakes(): array
    {
        return [];
    }

    /** @return class-string<Hooks\ShopDelivery>|null home delivery for the built-in online shop (StorefrontController) */
    public function shopDelivery(): ?string
    {
        return null;
    }

    /** @return class-string<Hooks\OrderTerms>|null agreed terms for customers' quotations and orders (CustomerOrderService) */
    public function orderTerms(): ?string
    {
        return null;
    }

    /** @return array<string, class-string<Hooks\ProductChoices>> pick lists on the back office product form: key => list (ProductForm) */
    public function productChoices(): array
    {
        return [];
    }
}
