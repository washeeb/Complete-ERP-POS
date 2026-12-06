## Industry walls, part 1b (branch `industry-walls-1b`, on main after PR 333)
- **Moved:**
  - `modules/Distribution`: 4 services, 6 models (Visit, VanSettlement(+Line), SalesRoute, RouteStop, RepTarget), screen,
    6 rules (incl. VanRules), office controller, till controller (`Http/Api/VanController`), 2 test files.
  - `modules/Electronics`: ElectronicsSales, RepairService, TradeIn, RepairJob(+Line), screen, RepairJobRules,
    SerialNumberRules, office and till controllers, ElectronicsTest, OfficeElectronicsTest (split from the old
    OfficeFashionElectronicsTest; the Fashion half is now `tests/Feature/OfficeFashionTest.php`).
  - `modules/Grocery`: EslRelay, its menu (Markdowns, Scale items) and GroceryTest.
  - Logistics has no code of its own yet (stage "planned"), so it has no Module.php.
- **Stayed shared, renamed:** `App\Domain\Inventory\MarkdownService` (was Grocery; Pharmacy uses it too) and
  `App\Domain\Inventory\WaybillService` (was Logistics; every stock document uses it). The markdown pages and their
  rules (GroceryMarkdowns/PharmacyMarkdowns) and ScaleItemsRules stay shared; only the Grocery menu items moved.
- **New connection points** (`App\Modules\Hooks`, merged by `ModuleParts`):
  - `saleSteps()`: SaleStep check/tenders/settle in `SaleService::post()`. The shared code still insists that the
    "trade_in" tender equals what the steps account for (0 when no module takes trade-ins).
  - `tillEvents()`: TillEvent handlers in `PosSyncService` (`types()` = TYPES + module types).
  - `tillStart()`: TillStartPart keys merged into the till bootstrap (`van`). The key is absent, not null, without the module.
  - `relays()`: Relay classes run by `erp:relay`, each failure logged and retried.
  - `routes('api')` in the till group of `routes/api.php`.
- **Bug fixed:** offline `visit`/`order` till events were never in `PosSyncService::TYPES`, so they were rejected as
  malformed. Test: `modules/Distribution/tests/DistributionTest.php` "accepts visits and orders the van queued offline".
  It failed before the change (both rejected) and passes after.
- **Proof:** the route table is identical (986 routes: same action, name and middleware). Search order equals the
  pre-walls list (48 kinds). The menu fixture and rules answers are unchanged (8 rules class names updated in
  `tests/fixtures/office-rules.json`). Full suite results are in the PR.
- **Next:** 1c Fashion and Services (SaleService alterations/consignment/services, ReturnService, PayrollService →
  CommissionService, CatalogService → PassService; Restaurant's SmsRelay uses Services' SmsGateway), 1d Restaurant,
  1e Pharmacy (also BatchesScreen::KINDS for the Pharmacy markdowns page), 1f screens.
