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

    /** Records archived the shared way: model class => [label, audit name, permission, switch, scoped to a branch] (ArchiveRules). */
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

    /** @return array<string, list<array{0: class-string, 1: string, 2: string}>> its records that follow a merge: kind (customer, category…) => [[model, column, "membership(s)"]] (MergeService) */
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
}
