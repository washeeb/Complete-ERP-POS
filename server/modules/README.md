# Modules: industries and add-ons

Each folder here is one module of ZionEX Suite: the core, the 7 industries (Pharmacy, Restaurant, Grocery, Fashion,
Electronics, Retail & Wholesale, Services) and the 4 add-ons (Online Storefront, Sales & Distribution, Logistics,
Manufacturing). A single-industry edition such as ZionEX Pharmacy is built from this same code without the other
industries' folders. Decision: `docs/decisions/2026-12-06-zionex-product-line.md`.

## Inside a module folder

```
modules/Manufacturing/
  module.json         key, name, kind, requires, permissions (read by ModuleRegistry)
  Module.php          Modules\Manufacturing\Module: what it adds to shared lists (menu, search, sync, archiving)
  Domain/             services             Modules\Manufacturing\Domain\…
  Models/             Eloquent models      Modules\Manufacturing\Models\…
  Office/             back office screens, Rules/ (who sees which page), Reports/
  Http/               back office controllers; Http/Api/ for the till's
  routes/office.php   back office API routes; also api.php (till) and web.php (pages, printouts) when needed
  tests/              its tests (run with the rest by `php artisan test`)
```

## What a module can add (methods of `App\Modules\Module`)

| Method | Shared code that asks | Example |
|---|---|---|
| `menu()` | `MenuRegistry::items()` | Distribution's Vans, Routes, Visits… |
| `search()` | `Search::kinds()` | repair jobs, van settlements |
| `syncChildren()` | `Replication::children()` | a van settlement's lines |
| `archiveTypes()` | `ArchiveRules::types()` | sales routes |
| `saleSteps()` | `SaleService::post()` (`App\Modules\Hooks\SaleStep`) | Electronics' trade-ins as part-payment |
| `tillEvents()` | `PosSyncService` (`Hooks\TillEvent`) | a van's offline visits and orders |
| `tillStart()` | the till's start-up data (`Hooks\TillStartPart`) | the van's route for today |
| `relays()` | `erp:relay` (`Hooks\Relay`) | Grocery's shelf-label prices |
| `saleLines()` | each cart line in `SaleService::post()` (`Hooks\SaleLinePart`) | Fashion's alteration charge, a Services pass session |
| `returnSteps()` | `ReturnService` (`Hooks\ReturnStep`) | Services: sessions given back, licence keys taken back |
| `tillCatalog()` | the till's catalogue (`Hooks\TillCatalogPart`) | Fashion's styles, Services' staff list |
| `receipt()` | the till receipt (`Hooks\ReceiptPart`) | licence keys |
| `productFields()` | `CatalogService` saving a product (`Hooks\ProductField`) | a Services prepaid pack |
| `mergeMoves()` | `MergeService` (merging duplicates) | memberships follow a merged customer |
| `commands()`, `schedule()` | `AppServiceProvider`, `routes/console.php` | `erp:bill-memberships` |
| `serviceCharge()` | `SaleService`, the till's catalogue (`Hooks\ServiceChargePart`) | Restaurant's service charge line |
| `tenderUses()` | `SaleService` paying by that method (`Hooks\TenderUse`) | a Restaurant booking deposit spent on the bill |
| `tillChannels()` | the till's live-update channels (`Hooks\TillChannel`) | the Restaurant's bills |
| `channelIntakes()` | `WebhookIntake` (`Hooks\ChannelIntake`) | delivery-app orders become kitchen bills |
| `onlineOrderChecks()` | `OnlineOrderService`, the online shop's checkout (`Hooks\OnlineOrderCheck`) | a prescription a pharmacist checks before the order is accepted |
| `orderTerms()` | `CustomerOrderService`, quotations and orders (`Hooks\OrderTerms`) | Retail & Wholesale's tiers, mixed deals and minimum order |
| `productChoices()` | the product form's pick lists (`Hooks\ProductChoices`) | kitchen stations, modifier groups |
| `saleRules()` | `SaleService::post()` after payments and credit (`Hooks\SaleRule`) | Pharmacy's prescription-only medicines |
| `tenderChecks()` | `SaleService` checking a payment method (`Hooks\TenderCheck`) | NHIS paying part of a pharmacy sale |
| `tillCustomers()` | the till's customer list (`Hooks\TillCustomerFields`) | a patient's allergies and NHIS card |
| `dayCloseChecks()` | `DayCloseService` (`Hooks\DayCloseCheck`) | medicine sales still to sign off |
| `mergeSteps()` | `MergeService` preview and merge (`Hooks\MergeStep`) | a merged customer's patient record |
| `customerParts()` | the back office customer page (`Hooks\CustomerPart`) | the Patient section |
| `markdownPages()` | Batches → markdowns (`BatchesScreen::kinds()`) | Pharmacy's near-expiry medicines |
| `demoParts()` | `erp:demo-records` (`Hooks\DemoPart`) | sample prescriptions and an NHIS claim |
| `demoRanges()` | `erp:demo-build` (`Hooks\DemoRange`) | the industry's product range in the sales demo (medicines with batches, a menu with recipes) |
| `demoLives()` | `erp:demo-build` (`Hooks\DemoLife`) | what goes on in its businesses in the sales demo, day by day (production runs, van routes, repairs, bookings) |
| `routes/<group>.php` | `ModuleParts::routes('office' / 'api' / 'kds' / 'print')` | the module's API routes; `kds` = kitchen screens; `print` = printouts |

A sale step's findings may carry `sale` (columns saved on the sale, such as the bill it pays) and `tip_to` (who gets a
tip). An `archiveTypes()` entry may add a sixth item, an `ArchiveGuard` class saying why a record cannot be archived yet.
A sale rule's `lines()` runs before the sale's lines are saved (posted lines cannot be changed afterwards) and may give
columns for some lines, such as the prescription a medicine was sold on; a sale line part may replace the line's `note`
(an HIV test prints only "HIV test done").

A module's parts are there whenever its folder is in the build. Whether it is switched on for a branch is still
checked at run time, exactly as before (`ModuleService`).

A feature that more than one industry uses stays in shared code even when it started in one industry, for example
near-expiry markdowns (Grocery and Pharmacy), waybills (every stock document), serial numbers (stock), consignment
stock (any shop), commissions (Services staff and a van's rep), the SMS gateway and booking-message relay (bookings and appointments)
and recipes (a dish, or anything made to order, uses up its ingredients when sold). The
industry's module then only adds its menu item for it.

## The walls (tests/Unit/ModuleWallsTest.php)

- Shared code (`app/`, `routes/`, `database/`, `config/`, `tests/`) never names a module's class. It asks
  `App\Modules\ModuleParts` for what the installed modules add. When a shared list needs a new kind of entry from
  modules, add a method to `App\Modules\Module` and a merge in `ModuleParts`; never `if (class_exists(...))`.
- A module names another module's classes only when its `module.json` `requires` that module.
- Every class a module names must exist. This catches an import lost when a class moved.

Text keys (permission names, setting keys, table names) are data, not walls. **Tables stay in `database/migrations`
and ship in every edition**, empty where the module is not used, so adding an industry later is only a licence change.

## Moving an industry here (part 1 of the product line)

1. Find what is its own: `app/Domain/<Industry>`, its models, office screens, rules, reports, controllers, commands
   and tests.
2. `git mv` them into the module folder, rewrite namespaces and references, add lost imports, and run
   `composer dump-autoload`.
3. Move its entries out of the shared lists (MenuRegistry, Search, Replication, ArchiveRules, routes) into its
   `Module.php` and `routes/`.
4. Run `php artisan test tests/Unit/ModuleWallsTest.php`, then the menu snapshot test and the module's tests. Then
   run the full suite.

## Back-office screens (`pos/office/src/modules/<Name>`)

A module's back-office pages live next to the shared ones, in `pos/office/src/modules/<Name>/`:

- `routes.ts` exports `routes: ModuleRoutes`. `pages` lists each page's key, address (an id, if any, is the first
  group), the classic page it stands for (`admin`, for the menu area and favourites) and a list page's `title`.
  `rebuilt` lists the classic `/admin/...` addresses that open the module's pages.
- `pages.tsx` exports `pages: ModulePages`, which maps each page key to its screen.
- The screens and their parts sit in the same folder and import shared code with `../../`.

Shared code (`paths.ts`, `App.tsx`) finds them with `import.meta.glob`, so an edition built without a module folder
simply has none of its pages. Shared code never imports a module's file, and no module imports another
(`pos/codeRules.test.ts`). `office/src/moduleKit.test.ts` checks that every key has a screen and that no key appears
twice. `office-routes.json` (the server's copy of the address map) is unchanged by a move.

## Editions (`config/editions.php`, `release:build --edition`)

An edition is one product: the core plus one industry, with any add-ons on its licence (Online Storefront, Sales &
Distribution, Logistics, Manufacturing). `release:build --edition=pharmacy --addons=storefront` keeps `modules/Core`,
`modules/Pharmacy` and `modules/Storefront`, drops every other module folder, and builds the back office with
`OFFICE_MODULES=Core,Pharmacy,Storefront`, so the other modules' screens load as empty stubs and never reach the
bundle. The signed manifest names the edition and its modules (`App\Domain\Licensing\Edition`), and the licence must
include the edition's industry. Because shared code finds modules only through `ModuleParts`, `ModuleRegistry` and
`import.meta.glob`, a copy without a module folder needs no other change. The copy is also named after its edition:
`Edition::applyBrand()` sets `brand.name` at boot (unless a reseller set `BRAND_NAME`), and `release:build` passes
`PRODUCT_NAME` to the till and back-office builds for their window titles and home-screen names.

The edition's client also gets:
- **its own guide:** `npm run manual -- --edition=pharmacy`. Mark a chapter's industry-only section
  `<!-- industry: pharmacy -->` … `<!-- /industry -->` so other editions' guides leave it out;
- **its own Windows installer:** `server-setup.iss /DEdition=pharmacy "/DDisplay=ZionEX Pharmacy"`;
- **a first-run wizard that suggests only its industry.**
