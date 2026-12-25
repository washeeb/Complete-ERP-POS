# State (resume file)

**Phase:** all phases of the master plan built; first client (a pharmacy) live since 2026-10-19 on an Ubuntu server, with releases delivered by `release:build` and the Ubuntu installer.
**Updated:** 2026-11-07 · every section below is merged to `main` (latest release BKUIGWAAY; BOMHFJLAL was the last one confirmed installed at the first client; their one-year licence runs to 2027-10-31). The SES Licensing sync API is in that release but switched off: no licence server is deployed yet.














## Interface update and new modules (owner request 2026-11-02, competitors NetSuite & co.) — plan
One branch, PR and release per stage. Paid = licence option, hidden until licensed (owner decides paid/free for every new feature; Oheneba's licence includes the paid ones).
| Stage | What | Paid? |
|---|---|---|
| 1a | New look laid out like NetSuite (standard look): header with wide search, + New, name and role; steel-blue band with Recent / Favourites / Home and hover tabs; dark-rail side look; Classic kept; profile photos; profile page in sections | free — branch `new-look-1a` (PR #125) |
| 1b | Dashboards per role with panels (figures, charts, tables, waiting for you, shortcuts), Arrange/reset; Preferences and Notifications (Profile); Integrations page | free; Integrations paid — branch `stage-1b-dashboards` |
| 2 | CRM: leads, deals pipeline, quotations, follow-ups, campaigns | paid add-on — branch `crm` |
| 3 | Projects and job costing | paid add-on — branch `projects` |
| 4 | Service desk (tickets) and asset maintenance | paid add-on — branch `service-desk` |
| 5 | IoT: fridge / cold-room sensors with alerts and a regulator's log | paid add-on — branch `iot` |

## Archive industries, legal entities and branches (free) — branch `archive-org`
- `ArchiveService` (`blockers`, `archive`, `restore`), migration `2026_12_23_100001_archive_org_units` (`archived_at/by`, `archive_reason`, branch `archived_children`; rows already switched off marked archived), `ArchiveUi` (column, filter, actions), `Branch::choices` / `LegalEntity::choices` in the pickers that give something a branch or company. Licence counts leave archived branches out. Test: ArchiveOrgTest.
## ZionEX loader — branch `logo-loader`
- `branding/product/loader.svg` (one source) → `pos/scripts/brand-loader.mjs` (`npm run brand:loader`, also in `npm run brand`) copies it to `server/public/brand`, `pos/src/assets` and the opening pages (`pos/index.html`, both `src-tauri/setup/index.html`, between `<!-- zx-loader -->` markers). Back office: `App\Support\Loader`, `branding/loader` view, `layout/page-loader` (Navigation API, 0.5 s delay), progress card. Till: `LogoLoader.tsx`. Till 0.30.3, Suite 1.0.6. Test: LogoLoaderTest.
## Progress card vs background imports — branch `progress-popup`
- `Progress::start(..., background:)`, `Progress::live` adds `left` and `background`; `ImportService::$inBackground` set by `runQueued`; overlay ignores background work and uses the server's `left`. Tests in BackgroundImportTest.

## Till enrolment: computer-name header — branch `till-enrol-fix`
- `pos/src/clientInfo.ts` escapes non-ASCII in `X-SES-Client`; `api.ts` `timeoutSignal` (falls back from `AbortSignal.timeout` for old WebView2); `api.ts` adds the browser's reason to "Cannot reach the server". Test in clientInfo.test.ts. Served by the server: no new till installer.

## Archive everywhere (free) — branch `archive-everywhere`
- `ArchiveRules` (kinds, permission, switch: replaced / kept / none, checks), `ArchiveService` generalised (`allowed`, branch children by archived_at), `Concerns\Archivable` (forces is_active off while archived, `inUse` scope), migration `2026_12_24_100001_archive_everywhere`, `ArchiveUi::apply` on 31 lists, archived left out of the product, department, role and equipment pickers. Test: ArchiveEverywhereTest.
## Till and receipt wording — branch `till-privacy`
- Receipts (screen, ESC/POS, server print), slips and `print/layout` without connection notes or the visible `Ref`; bootstrap `license` reduced to read-only + a plain message; till messages without "server"; `ApiError.detail` (browser reason) shown only on the enrol screen. Tests: slip.test.ts, LicensingTest.

## Every industry independent — branch `industry-independence`
- `Concerns\BelongsToIndustry` (global scope from `IndustryContext::visibleIds`: chosen industry, the person's own, or the till's branch; default industry on create; `withoutIndustryScope()` for codes and duplicates) on Customer, Supplier, Category, Brand, Promotion, Style, ModifierGroup, CrmCampaign; `IndustryContext::assign/defaultId/userScope`; `IndustryField` on their forms; `IndustryScope` (branches / product / owner / journal) on 26 lists; imports ask the industry for customers and suppliers, and products' missing categories go to the product's industry. `IndustryContext::assign` checks the acting user's choices (imports run without a signed-in person). Migration `2026_12_25_100001_industry_owned_records` (backfill by use, split shared categories/brands, brand names unique per industry). Test: IndustryIndependenceTest.

## Archive dialog button; new windows in the desktop apps — branch `fix-archive-print`
- `ArchiveUi::archive` `modalSubmitAction(fn (Action $action, …))` (Filament injects the dialog's button only as `$action`), label Archive; test in ArchiveEverywhereTest. `on_new_window` in `desktop/src-tauri` and `pos/src-tauri` lib.rs (server pages: Allow; other: opener / Deny). ZionEX Suite 1.0.7, ZionEX Till 0.30.4.

## Print in the desktop apps, same window — branch `print-same-window`
- Suite: `tauri_plugin_opener::Builder::new().open_js_links_on_click(false)`; `on_new_window` navigates the main window to the server's page and denies the pop-up (both apps). Print pages (`print/receipt`, `print/layout`, `print/labels`) have a Back / Close button (`data-zx-leave`). ZionEX Suite 1.0.8, ZionEX Till 0.30.5.

## Owner's list of 2026-11-09 — branch `owner-list-11-09`
- `Branding::receiptCredit` one line, printed before `powered_by` (till Receipt.tsx, escpos.ts, print/receipt, print/layout). `Look::SUBGROUPS` / `subgroups()` (tab panels `zx-mega-sub`, side menu `zx-sn-g`; one-section tabs become columns). `--zx-topbar-h` pins the tab band under the top bar. Slim header keeps its lost height as `margin-bottom` (`--zx-slim-keep`). `StockCostRuns::replaceExisting` + *Replace their costs too* + preview description. Tests: StockCostRunsTest, BrandingTest, escpos.test.ts.

## Industry pricing; plain words — branch `industry-pricing`
- `Authorizer::industryIds/allowsForIndustry` (industry, branch or legal-entity grants), `Erp::canForIndustry`; CatalogService product prices and `savePriceList`, PricingRules (`requirePricing(?industry)`, follow-all on own industries, approve/dismiss per suggestion), `SimpleCatalogResource::$industryPricing` (price lists, pricing rules), PricesToReview. `App\Support\Plain` (limits, field, value, action, record, source) on the access list, grant form (four fields) and audit log. Test: IndustryPricingTest.

## Correct a direct purchase waiting for approval — branch `direct-purchase-edit`
- `DirectPurchases::save` allows `submitted` for `mayCorrect` (preparer / sender with purchasing.direct, or purchasing.direct.approve at the store), audit `direct_purchase.corrected`; `DirectPurchaseResource::canEdit`; edit page subheading. Test in DirectPurchasesTest.

## Sales below zero costed when stock comes in — branch `oversold-cost` (built on `opening-after-sales`)
- `StockLedger::settleOversold()` after every posting except its own: per product, incoming positive movements with a cost (not putaway, batch_assign, cost_set/cost_change, unit_conversion, sale_return) settle `min(incoming, below zero before, unsettledAtNoCost)` as a pair of `oversold_cost` movements in the base unit (out at cost per base, in with null cost: quantity and average unchanged), same batch, outside bins; serial products skipped. `unsettledAtNoCost` = sales/returns at no cost − settled − cost-run `sold_qty`. AutoPoster `oversold_cost` → cogs; StockCostRuns excludes settled quantities (soldAtNoCost) and the null-cost IN (receivedAtNoCost). Owner: free, from now on (no backfill). Tests: OversoldCostTest (books tie, partial settlement, costed sales untouched, cost run).

## Opening stock after sales — branch `opening-after-sales`
- `InventoryService::SELLING` (`sale`, `sale_return`) no longer blocks an opening balance; `OpeningStockImporter::costOnFile()` (stock average, else supplier_products.last_cost_minor by newest id) when unit_cost is empty or 0. Test in DataExchangeTest. SUPBOG file built from the owner's workbook: `.local-secrets/SUPBOG-opening-stock-2026-11-15.csv` (518 rows) and `-to-check.csv` (93 notes: 91 without cost, 1 formula cell read as 6, 1 matched by name). Sales below zero: settled by `oversold-cost` (below).
- `InventoryService::SELLING` (`sale`, `sale_return`) no longer blocks an opening balance; `OpeningStockImporter::costOnFile()` (stock average, else supplier_products.last_cost_minor by newest id) when unit_cost is empty or 0. Test in DataExchangeTest. SUPBOG file built from the owner's workbook: `.local-secrets/SUPBOG-opening-stock-2026-11-15.csv` (518 rows) and `-to-check.csv` (93 notes: 91 without cost, 1 formula cell read as 6, 1 matched by name). Known gap, not in this change: sales made below zero carry no cost (no average yet), so their cost of goods is understated until a settlement exists.
## Till fixes — branch `till-fixes`
- Shift opened twice: `shift_aliases` (`2026_12_29_100001`), `ShiftService::resolve()` (own id or alias) used by offline sales, drawer events and queued closes; `ShiftService::open()` (offline, with id) matches a shift on the same device by the same user within `TWIN_MINUTES` (10) of `opened_at`, stores the alias, audits `shift.opened_twice`, returns it (sync answers `duplicate`). Offline sale into a closed shift → review flag `after_count`. Till: `openShift` single-flight, Open/Close shift buttons disabled while working. Tests: ShiftOpenedTwiceTest, pos/src/shiftopen.test.ts. Read-only probes used: `.local-secrets/zx-refused-check.php`, `zx-shift-check.php`.
- Desktop till 0.30.6: a new install starts with `drawer: true` (saved configs keep theirs).

## Sign-in protection — branch `signin-protection`
- `App\Domain\Access\SignInGuard`: `isWatched` (owner account or technical role, not support), `isStrict` (support or technical role), `isTechnical`; `signedIn()` from the Login listener (AppServiceProvider, before `auth.signed_in` is recorded) compares the computer key (TrackComputer cookie, audit `client->computer_key`) with earlier sign-ins → bell + e-mail with a 7-day signed link `account.not-me` (GET shows, POST acts) → `notMe()` deletes sessions, rotates remember token, deletes API tokens, optional lock, notifies settings.business/admin.users.manage holders and mails `erp.support_email`; audit `auth.new_computer`, `auth.not_me`.
- `SignOutWhenIdle` (persistent auth middleware): strict users signed out after 15 min; activity = page loads and Livewire requests with updates or calls other than `$refresh`; Livewire gets 419. `access/idle.blade.php` signs the open page out (localStorage across tabs). `User::requiresMfa` true for owner/technical/support regardless of `security.mfa_from_level`; `EnsureMfaForLevel` requires the authenticator secret or passkey session for strict users; AccessService refuses technical roles for `signin_method = code`. Tests: SignInProtectionTest.

## Access requests — branch `access-requests`
- `AccessRequest` model/table (`2026_12_28_100001`), `AccessRequests` service (submit/approve/reject/withdraw/expire), `SentForApproval` exception. AccessService: `viaApproval()` in createUser, updateUser (`sensitiveChanges`), setPin (other user; `hashed:` on approval), resetMfa, saveRole, grant, for anyone not owner/support; `asApproved()` runs the request with the approver as actor, `require()` checks the asker, technical permissions are checked against the asker (`holdsCompanyWide`/`actorHolds`), `approvalNote()` adds "Asked by"; `tellOwner()` notifies owners (permission settings.business) when support changes access. Erp::run shows "Sent for approval"; user/role create and edit pages redirect. `AccessRequestResource` (People & access), MyApprovals item, `erp:access-requests` hourly. Tests: AccessRequestsTest.

## Owner runs the business — branch `owner-business-only`
- `App\Domain\Access\OwnerSeparation`: `apply()` detaches technical permissions (all but `admin.users.view`) from the Owner role once an active superadmin or it_admin grant exists (called by AccessService::grant of it_admin, SupportAccount::ensure, migration `2026_12_27_100001_owner_business_only`); AccessCatalogSync skips technical new permissions for a separated owner; banner `access/owner-technical-banner` while not separated. AccessService: Owner role cannot get technical perms back (once separated); owner account ↔ technical role refused both ways; last it_admin/superadmin grant cannot be revoked.
- Settings `'who'` (business default / technical / superadmin), `Settings::mayChange()`; ManageSettings and branch own-values (BranchResource + OrgService::updateBranch) greyed and guarded. New permission `settings.business`; `api.manage` technical (min L4), given to IT Admin. Tests: OwnerSeparationTest.
- Next steps agreed (owner 2026-11-13): IT Admin access changes as requests approved by owner or Superadmin (72 h expiry), Superadmin acts directly and the owner is alerted; passkey/2-step always + 15 min idle for IT/Superadmin; owner alerted on new-device sign-ins ("This wasn't me" signs out everywhere); step-up re-confirmation for big money; IT activity page for the owner.
## Stalled requests — branch `stalled-requests`
- `resources/views/layout/connection-notices.blade.php`: first script (also in debug mode) arms a 60 s timer per Livewire request (`interceptRequest` onSend); no answer and no progress reported (`progress.status`) → `request.controller.abort()` (Livewire's failure path frees the component queue) and a persistent notice; `request.zxNoAnswer` keeps the usual "Could not reach" notice quiet. `window.zxRequestLimit` shortens it for browser tests. Page test in DirectPurchasesTest.

## Prices set by hand stay — branch `prices-set-by-hand`
- `prices.set_by_hand_at` + `set_by_hand_cost_line_id` (the latest delivery line when set; indexed, no FK — prices reach branches apart from deliveries) (migration `2026_12_26_100001_prices_set_by_hand`: backfill, then `PriceRepair::restoreDirectPurchasePrices` / `dismissSuggestionsOverHandPrices` per tenant). Set by `CatalogService` price writes and `DirectPurchases::newPrice` (`setPrice(byHand: true)`); cleared by rule writes; `Price::markSetByHand()`; `PricingRules::follow` skips a price set by hand while the latest cost line is still the one it was set on (`latestCost` has `line`). Tests in DirectPurchasesTest.

## Industry confinement — branch `industry-confinement`
- `IndustryContext` (`selected`, `companyWide`, `choices`, `sharingAllowed`, `productScope`), `CatalogService::industryFor`, `SharedProducts`, `SharedProductsPage`, `CompanyWideAccess`, `AccessService::mayBeCompanyWide` and `narrow`. Settings `catalog.shared_products`, `access.company_wide`. Tests: IndustryConfinementTest.

## Desktop reconnect screen — branch `desktop-offline-screen`
- `desktop/src-tauri/src/lib.rs` (`watch_connection`, `open_offline`, `remember_support`, Support in config), `setup/index.html` reconnect mode, capabilities and build.rs commands, `zx-support` meta in AdminPanelProvider. ZionEX Suite 1.0.3.
## ZionEX artwork — branch `zionex-artwork`
- `branding/make-artwork.py`, `make-wordmark.py`, `wordmark.json`, `product/*.svg` (mark, mark-flat, mark-mono, logo, logo-dark, logo-mono, brand-sheet.png), `concepts/`; `pos/scripts/brand.mjs` also does desktop icons. Till 0.30.1, ZionEX Suite 1.0.4.

## Off-site backup add-on — branch `offsite-backups-addon`
- `Destinations::PAID/ADDON/allowed`, `backup_destinations.grandfathered` (migration `2026_12_22_100001`), Backups page and `BackupService::run` checks, `VendorLicensing` add-on `offsite_backup`. Tests: OffsiteBackupAddonTest.

## Barcodes per industry — branch `barcodes-per-industry`
- Migration `2026_12_21_100001_barcodes_per_industry`, `Barcode::scanned/industryOf/inSeveralIndustries`, `CatalogService::barcodeClash/moveBarcodes`, StockRows/OrderImporter/WmsController in the store's industry. Tests: BarcodesPerIndustryTest.
## Large imports in the background — branch `background-imports`
- `ImportService::queue/runQueued/abandonStale`, `$backgroundFrom` (500), `erp:imports` (every minute, own lock), DataImport statuses `queued`/`running`, page progress (`ImportData::background`), `Progress::timeLeft`, progress card stale message. Tests: BackgroundImportTest.

## Opening stock by barcode or name — branch `opening-stock-by-name`
- `StockRows::productOrName`, `OpeningStockImporter` (barcode and name columns; empty qty skipped). Test in DataExchangeTest.

## Codes given by the system — branch `automatic-codes`
- `App\Support\Codes` (`fromName`, `numbered`, `after`) used by OrgService (branches, stores, tills), VanService, HrService, BomService, RouteService, MembershipService, RestaurantSetup, StyleService, AssetService, CatalogService (price lists, tax groups), IndustryService and the vendor Create pages. Typed with suggestions: accounts, bins, tables. Tests: AutomaticCodesTest.

## Owner's list of 2026-11-06 — merged (PRs #148, #149, release BKKN6UX7G)
- Stage 1: Tauri ACL (`pos/src-tauri` and `desktop/src-tauri`: `build.rs` app manifest, capabilities `setup` local and `till` / `office` remote; Till 0.29.0, Back Office 1.0.1), PDF limit 800 rows (`Exporter::PDF_ROW_LIMIT`, measured), ledger filters, `PriceListExport`, `CatalogService::switchOnBatches`. Tests: ListExportsTest.
- Stage 2 returns: `ReturnService` (`book`, `fromOffice`, REASONS, quarantine store `warehouses.is_quarantine`, settings `returns.manager_approval`, `approval_above_minor`, `medicines_to_quarantine`), `OfficeReturns`, `OfficeReturnResource`, `ReturnsReport` (with `slip`), `ReturnScreen.tsx`. Sales now allow null till, device, shift and seq for back-office returns; `sale_payments.account_id` with AutoPoster paying from that account. Medicines go back on sale by default; `returns.medicines_to_quarantine` turns quarantine on (owner 2026-11-07). Tests: ReturnsTest, PosSaleTest. `installCompany` in tests turns approval off.
- Stage 3: `products.reading_kind`, `HealthReading`, `HealthReadings` (flags, `fromSale`), `HealthReadingsPage`, till `ReadingPrompt.tsx`, `reading.ts`. Tests: HealthReadingsTest, PosSaleTest.
- Ledger "exported empty": not a fault; the owner found the PDF complete on opening it again.

## Errors say what happened; supplier codes automatic — branch `supplier-terms-empty`
- `App\Support\PlainError` + render in `bootstrap/app.php` for Livewire requests (`problem`, `reference`), shown by `layout.connection-notices`. `DocumentNumbers::$outerTransactions` = 1 in `tests/TestCase.php`, so a number taken outside a transaction fails under test. Supplier number moved inside the save; code field disabled on the form.

## Direct purchases (free) — merged (PR #144, release BARYN2U6Z)
- `App\Domain\Purchasing\DirectPurchases`, models `DirectPurchase` / `DirectPurchaseLine` (migration 2026_12_19_100002, also `products.consignment_cost_minor` and account 3310 `stock_to_clear`), `DirectPurchaseResource`, page `ConsignmentToPay`. Posting calls `GoodsReceiptService::receive`, `BillService::create`, `SupplierPaymentService::pay` with `authorised: true` (the document has its own permissions `purchasing.direct`, `purchasing.direct.approve`). `InvoiceScanner::scanPurchase` (pages, lots, expiry). `ConsignmentService::share` (agreed cost or share). Movement type `stock_received` → `stock_to_clear`. Settings `purchasing.direct_approval_minor`, `short_dated_months`, `direct_min_margin_pct`. Prefix DP. Tests: DirectPurchasesTest.

## Landed costs in the stock sub-ledger — merged (PR #142, in release BARYN2U6Z and later)
- `GlCheck::subLedgers` adds `landed_costs.to_stock_minor` to the movement sum, so `erp:gl-check`, month close and go-live reconciliation tie after a landed cost. Test in `LandedCostTest`. No migration.
- Agrees with `StockCostRuns::booksHold` (same figure per store and product, from the lines). Test in `LandedCostTest` covers a cost run on stock with a landed cost.
- Landed costs replicate whole: `Replication::snapshot` sends charges and lines, `ReplicationApplier::landedCost` adds the per-piece rise once via `StockProjection::addToAverage`. Ones replicated earlier are not backfilled.

## Cost runs (free) — merged (PR #141, release BTMQHFOWQ)
- `App\Domain\Inventory\StockCostRuns`, models `StockCostRun` / `StockCostRunLine` (migration 2026_12_19_100001), UI `StockCostRunResource` + `LinesRelationManager`, page `EstimatedCosts`, bulk action on Products. Movement types `cost_set` (opening_equity) and `cost_change` (stock_adjustment), or the run's `account_id`; `StockLedger` lets those two carry an explicit cost going out. AutoPoster source `stock_cost_runs` (catch-up: cogs against the same account). Permissions `stock.cost.manage`, `stock.cost.approve`; setting `stock.cost_run_two_people`; document prefix CST. Line: `kind` estimate / overwrite / top_up / skipped. Tests: StockCostRunsTest. **First client:** ÷ 1.4, shelf price, catch-up on; to be prepared, checked by their accountant and posted by them (not posted as of 2026-11-05).

## IotTest clock pinned — merged (PR #138)
- `IotTest` `beforeEach` starts with `travelTo(now()->setTime(12, 0))` in place of the closing `freezeTime()`. Tests only.
- `erp_test` is one shared database: a second test run on this PC at the same time fails with deadlocks on `drop table`. Check for a running `artisan test` / `pest` first.

## SES Licensing sync — merged (PR #137), not deployed
- Desktop app: folder `../SES-Licensing`, private repo `washeeb/SES-Licensing`, pushed (Tauri 2, React; vault, in-memory SQLite written out encrypted, hash-chained log, backups, sync). Decisions in its README.
- Here: `App\Domain\Licensing\Vendor\{LicenseSync,SyncDevices}`, `LicenseSyncController`, `VerifySyncSignature`, `routes/license-sync.php` (loaded by `VendorPanelProvider`), `Models\Vendor\Concerns\Syncable` (version + `vendor_sync_changes`), `VendorSyncDevice`, `SyncDeviceResource`, `license:sync-device`, `license:sync-prune`; migration `2026_12_18_100001_license_sync`. Files left out of client builds are listed in `ReleaseBuildCommand`. Migration `2026_12_18_100002_license_sync_invoices`: invoices and payments sync through `VendorBilling`. `update` routes hand the app its new versions from `storage/app/ses-licensing/`. Tests: `LicenseSyncTest` (24), `LicenseSyncVectorTest`. Doc: `docs/licensing.md`.
- Licence page shows a QR of the installation code.
- Next: owner to deploy the licence server (nothing deployed yet), then connect the app.

## Shift report redesign — merged (PR #136)
- `ShiftResource::reportContent()` (intro tiles / facts / branch line / sign + sheets); `Exporter::pdf(..., $intro)`; sheets take `foot` and `skip_empty` (exports/table.blade.php). Test in PosSaleTest (grand total tile and foot).

## Clean list lines + connection notices — merged (PR #135, release B6B9IOFXS)
- `App\Filament\Support\CleanTextColumn` is bound in place of Filament's `TextColumn` (AppServiceProvider::register): no wrapping, descriptions merged into the tooltip, columns that asked to wrap are cut at 40 characters (full text in the tooltip); `asPerson` cuts names at 24. Dotted underline on tooltipped cells (look-head). Infolists untouched. Failed requests: Filament's error notifications off; `layout.connection-notices` (HEAD_END) handles them (background failure quiet until 2 in a row, clicked = always, `beforeunload` ignored, status texts 419/429/503/5xx/other). Tests: ListLinesTest.

## Back-office desktop app (free) — merged (PR #134)
- `desktop/src-tauri` (Tauri 2, crate `zionex-backoffice`, product *ZionEX Back Office*, id `com.synclytics.zionex.backoffice`): set-up page (server, `/up` check), `set_server` / `open_setup` / `show_window` / `get_config`; navigation limited to the server, other links via `tauri-plugin-opener`; `on_download` → Downloads (no overwrite) and open; `ses_client` cookie (as the till) + Ctrl+Shift+S. Build: `cd pos; npm run desktop:build` (installer in `desktop/src-tauri/target/release/bundle/nsis`). Rust tests: `cd desktop/src-tauri; cargo test`. No auto-update yet (needs an update server, like the licence server).

## List filters (owner request) — merged (PR #133, release BHQ5DOJPI)
- `App\Filament\Support\ListFilters` (person from the page's own scoped list, amount range (signed for over / short), date range) on Till sales (teller, total, payment method filter and sort, days), Shifts, MoMo charges, Customer payments, Invoices, Sales orders, Customer orders, Till drawer. Filament injects callback arguments by name: use `$query`.

## Stage 5: Sensors / IoT (paid add-on `iot`) — merged (PR #132, release BHQ5DOJPI)
- `App\Domain\Iot\Sensors` (save, newToken, parse, receive, record, evaluate, raise, end, watch, acknowledge, check, alert) and `Clouds` (save, pollDue, poll; SensorPush, Tuya signed GETs). Tables `iot_connections` (encrypted credentials), `iot_sensors`, `iot_readings` (unique sensor+time), `iot_days`, `iot_alarms`, `iot_checks`.
- `GET|POST /api/v1/iot/{token}` (`IotController`, throttle `iot`); `erp:iot` every minute. Fridge alarms → `Maintenance::breakdown()`. Template `iot_alarm` (WhatsApp template `sensor_alarm`), notify topic `iot` (bell / WhatsApp / SMS).
- UI: `IotSensorResource` (+ alarms, checks; now + 24 h chart; address; record a check), `IotAlarms`, `TemperatureLog` (printable), `IotClouds`, `IotPanel`. `IotTest` (8).
- Next: owner to confirm the recommended / supplied sensor model.

## Stage 4: Service desk and maintenance (paid add-on `service`) — merged (PR #131, release B3W1JTCQ6)
- `App\Domain\Service\ServiceDesk` (levels, open, fromWeb/fromEmail/absorbWhatsapp/fromWhatsappOrder, reply, note, assign, resolve, reopen, customerSaid, rate, watch, warranty) and `Maintenance` (assets, meter, plans, duePlans, open, breakdown, fromTicket, start, waitForParts, labour, parts, collectBill, complete, cancel, invoice). Tables `service_levels`, `tickets`, `ticket_messages`, `maintenance_assets`, `maintenance_plans`, `maintenance_orders`, `maintenance_parts`; `supplier_bill_lines.maintenance_order_id`.
- Books: stock types `maintenance_issue/return` → `repairs` (6600, now keyed) / `warranty_costs` (6610) / `cogs` by the job. Public: `ServiceDeskPublicController` (`/help/{slug}`, signed `/r/{ticket}`, `POST /api/v1/service/email/{key}`). `erp:service` every 5 min. WhatsApp: `WhatsappOrders::store` hands messages to an open WhatsApp ticket.
- UI: `TicketResource` (list / create / view with conversation and actions; "My requests" for staff), `ServiceLevels`, `MaintenanceAssetResource` (+ plans, orders), `MaintenanceOrderResource`, `ServicePanel`, WhatsApp entry "Make a ticket", bill charge "For work order"; settings group hidden without the add-on (`ManageSettings`). Planned manifests Helpdesk and Assets removed (reservations deleted). `ServiceDeskTest` (11).
- Next: stage 5 IoT (paid): sensors call `Maintenance::breakdown()`.

## Stage 3: Projects and job costing (paid add-on `projects`) — merged (PR #130, release B3W1JTCQ6)
- `App\Domain\Projects\Projects` (projects, tasks, milestones, rates, `issue` stock, `collectBill/collectExpense/collectTime`, `invoiceMilestone`, `invoiceTime`, `close`, `figures`) and `Timesheets` (log, timer, `submitWeek`, approve/reject). Tables `projects`, `project_tasks`, `project_milestones`, `project_rates`, `time_entries`, `project_issues`, `project_costs` (append-only, unique per source), `project_billings` (GL source: WIP → project costs); `project_id` on `journal_lines`, `invoices`, `purchase_order_lines`, `supplier_bill_lines`, `expense_claims`.
- Books: accounts `project_wip` 1345, `sales_projects` 4130, `project_costs` 5700 (ChartTemplate adds them). AutoPoster: stock types `project_issue/return` → WIP (internal → project costs); bill/expense lines of billed projects → WIP; project invoices → sales_projects; `project_billings` source. `GeneralLedger` merges on project_id.
- Hooks: `BillService::post` → collectBill; `ExpenseService::pay` → collectExpense; `Fields::projectField` on PO service lines, bill charges, expense claims.
- UI: `ProjectResource` (+ Tasks / Milestones / Costs relation managers, header actions), `MyTime`, `TimeApprovals`, `ProjectRates`, `ProjectsPanel`, MyApprovals "Timesheets". Planned module manifest `modules/Projects` removed (reservations deleted in the migration). `ProjectsTest` (9).
- Next: stage 4 Service desk and asset maintenance (paid).

## Stage 2: CRM (paid add-on `crm`) — merged (PR #129, release BBO3CYZUS)
- `App\Domain\Crm\Crm` (stages, leads, deals, follow-ups, campaigns, unsubscribe); tables `crm_stages`, `crm_leads`, `crm_deals`, `crm_activities`, `crm_campaigns`, `crm_campaign_recipients`; stages seeded in `TenantBaseline` (head office). Hooks: `CustomerOrderService::confirm/release` → `Crm::orderConfirmed` (deal won). `Messenger::queue` for campaign messages; routes `crm.unsubscribe` (GET asks, POST acts, signed). `erp:crm` every 5 min (reminders, scheduled campaigns). UI: `CrmPipeline`, `CrmFollowUps`, `CrmLeadResource`, `CrmDealResource`, `CrmCampaignResource`, `CrmStageResource`, `CrmUi`, `CrmPanel`; customer page *Follow-up* / *New deal*. Licence: `VendorLicensing::ADDON_FEATURES` + `crm`. `CrmTest` (13).
- Dev installation runs a development licence with finance, hr, integrations, crm (for screenshots).

## Pricing rules (free) — merged (PR #128, release BJRSVTMLP)
- `App\Domain\Pricing\PricingRules` (saveRule, ruleFor, latestCost, priceFor, follow, followAll, approve, dismiss); tables `pricing_rules`, `price_suggestions`. Hooks: `GoodsReceiptService::post`, `LandedCostService::post`; hourly `erp:pricing-rules` (head office). Pages: `PricingRuleResource`, `PricesToReview`; panel kind `prices`; notify topic `pricing`; note on the product form. `PricingRulesTest` (10).

## Catalogue for branch stock people — branch `catalog-branch-staff`
- `catalog.*` checked anywhere (pages, `SimpleCatalogResource`, `CatalogService`, `UnitChangeService`, `StyleService`); `pricing.*` stays company-wide. `StockControllerRoleTest` updated.

## Interface stage 1b: dashboards, preferences, notifications, integrations — merged (PR #126, release BAQTHZO0G)
- Migration `2026_12_12_100001` (`users.dashboard`, `notify_prefs`, `ui_prefs`). `App\Support\Dashboard\Panels`, `App\Filament\Pages\Dashboard` (Arrange / Back to my role's), widgets `App\Filament\Widgets\Panels\*` (+ BusinessStats, IndustryOverview, IndustryHighlights as panels), views `filament/widgets/{my-approvals,shortcuts}`.
- `UserPrefs`, `NotifyPrefs`, `HomeLoginResponse`; profile cards Preferences + Notifications; `Notifier` topics; per-channel filters in DailySummary / PaymentAlerts.
- `IntegrationsOverview`, `IntegrationsPage` (add-on `integrations`). Oheneba's licence should get the add-on (founding-client benefit) — new key needed.
- Tests: `DashboardPanelsTest` (6), `PreferencesNotificationsTest` (4). Guide: chapter 7 step 6c, chapter 11.7.

## Interface stage 1a: new look + profile photos — merged (PR #125, release BRMTHCJYP)
- `App\Support\Look` (DEFAULT top, LOOKS, TABS, MENU_WORDS, for/current/hasTopTabs/htmlClasses/tabs/quickCreate/homeUrl/favourites/roleLine); setting `ui.look` (Appearance, default top); `users.ui_look`, `users.avatar_path`, `users.ui_favourites` (migration `2026_12_11_100001`); route `ui.favourite` (POST) → `AccessService::toggleOwnFavourite`.
- Views `layout/look-head` (HEAD_END), `layout/tabbar` (TOPBAR_AFTER, top only: Recent/Favourites/Home + tabs), `layout/look-actions` (GLOBAL_SEARCH_BEFORE: + New, and Find a page in the side look), `layout/who` (USER_MENU_BEFORE); passkeys view restyled; CSS `public/css/seslabs/new-look.css` (+ `.zx-pk-*` in admin.css).
- `ProfilePhoto`, `AccessService::updateOwnProfile` (ui_look, photo; `PHOTO_UPLOADS`), `EditProfile` form, `User::getFilamentAvatarUrl`, route `user.photo`, `LocalAvatars` (both panels), users list photo column.
- Dev: `ServeCommand::$passthroughVariables` gains TMP/TEMP (Windows uploads under `artisan serve`). Guide: chapter 7 step 6b (where each menu section sits in the tabs); pictures `look-tabs`, `look-finder`, `look-side`, `profile-look` (the script switches the dev account to the side look and back); every other guide picture now shows the tabs.
- Brand-driven colours (`tenants.brand_menu_color`, Branding page *Menu colour*), page banners, cards, side look redesign (`layout/sidenav`, `layout/sidebar-brand`, `layout/page-icon`), profile redesign (`filament/profile/{nav,look-picker,password-strength}`); New/Edit buttons authorised app-wide (`AppServiceProvider`).
- Tests: `NewLookTest` (9), `AccessAndMenuTest` (+2).

## Guide screenshots and fixes found with them — merged (PR #124, release BJN1N5YGS)
- `pos/scripts/manual-screens.mjs`: sign-in by `autocomplete=username`; installation code hidden by content; 15 new pages (cash setup, channels, GRA E-VAT, stock counts, what to order, supplier, landed costs, RFQ, supplier invoices, purchase request, budgets, agreement, spend analytics, purchase order, expiry returns) placed in chapters 7, 9, 11 and 14 (`devices.png` now used in 9).
- Fixes: spend analytics glued `@if`; labels on supplier invoices / agreements; "their own vault" wording. New `BladeDirectivesTest`.
- `import-check.png` is not made by the script (it shows the result of checking a file); keep the existing one.

## Procurement stage 5: smarter invoice reading + spend analytics — merged (PR #123)
- `InvoiceScanner`: `order_number`, `orderOf`, service-line matching (`order_lines`), `checks()`; `scan(..., $supplier, $supplierInvoiceId)`. `CreateSupplierBill`: `?invoice=` (portal invoice, marked entered on create), checks in the subheading. `SupplierInvoiceResource`: *Read with AI*, *Enter as bill*. `Purchasing\SpendAnalytics` + page `SpendAnalyticsPage` (`spend-analytics`, view `filament.pages.spend-analytics`). Test `ProcurementStage5Test` (3).
- This completes the owner's 2026-11-01 procurement plan (stages 1–5).
## Procurement stage 4: services and non-stock buying, budget check, contracts and blanket orders — merged (PR #122)
- Migration `2026_12_10_100001_procurement_stage4` (`purchase_agreements` + lines; nullable product on request / order lines + `account_id`, `department_id`, `agreement_line_id`, `est_unit_cost_minor`; `purchase_orders.agreement_id|department_id|over_budget|budget_note`; `supplier_bill_lines.purchase_order_line_id|department_id`; `journal_lines.department_id`). `Purchasing\AgreementService`, `Purchasing\BudgetCheck`, `PurchaseOrderService::confirmDelivered` + budget at submit / approve + agreement pricing in `priceLines`, `BillService::billableOrderLines` + order-line bills, `PurchaseRequestService::budget`, GL `department_id`. UI: `Fields::spendLine` / `departmentField` on requests, orders and agreements; PO *Confirm delivered*, department, agreement, over-budget note; bill *Services and non-stock items on orders*; `PurchaseAgreementResource` (Put in force, Order against it, Close; file route `agreement.file`). Setting `purchasing.budget_check` (off), permission `purchasing.approve_over_budget` (GM, Finance Manager), numbers `AGR-`. Test `ProcurementStage4Test` (4).
## Procurement stage 3: requests for quotation + supplier portal — merged (PR #121)
- Migration `2026_12_09_100001_rfqs_and_supplier_portal` (`rfqs`, `rfq_lines`, `rfq_suppliers`, `rfq_quote_lines`, `supplier_invoices`; `purchase_orders.rfq_id` + supplier confirmation / dispatch columns; `suppliers.portal_token|portal_sent_at`). `Purchasing\RfqService` (create, fromRequest, invite, send, quote, decline, close, cancel, compare, award), `Purchasing\SupplierPortal` (link, send, confirm, dispatch, submitInvoice, markEntered, reject, statement), `Purchasing\SupplierMessages` (shared e-mail / WhatsApp sending). Public `RfqQuoteController` (`/q/{token}`), `SupplierPortalController` (`/s/{token}/…`, staff file `supplier-invoice/{id}`), views `portal/*`. UI: `RfqResource` (sealed view, comparison, Send / Supplier links / Ask another / Enter a quote / Close and compare / Award / Cancel), `SupplierInvoiceResource`, *Ask for quotes* on purchase requests (status `quoting`), *Portal link* on suppliers, PO *Supplier confirmed* / *On the way*. Setting `purchasing.supplier_portal` (off), templates `rfq_invite`, `supplier_portal`, numbers `RFQ-`. Tests `RfqTest` (6), `SupplierPortalTest` (2).
## Procurement stage 2b + 2c: withholding tax, landed costs — merged (PR #120, with 2a)
- Migration `2026_12_08_100002_withholding_tax` (supplier_payments wht columns; account 2240 → `wht_payable`). `Payables\WithholdingTax`, `SupplierPaymentService::pay(withhold, whtMinor)`, AutoPoster split, `DocumentNumbers` `wht_certificate` (WHT-), settings `payables.wht*`, `print.wht` certificate, page `WithholdingTaxReturn` (Finance), pay form preview. Test `WithholdingTaxTest`.
- 2c: migration `2026_12_08_100003_landed_costs`, `Purchasing\LandedCostService` (post, spread), `LandedCostResource` (Purchasing), AutoPoster `landed_costs`, account 1360 `landed_clearing`, numbers `LC-`. Test `LandedCostTest`.
## Procurement stage 2a: supplier onboarding + scorecards — merged (PR #120)
- Migration `2026_12_08_100001_supplier_onboarding` (supplier status / approval / bank fields / supply_kind; `supplier_documents`). `SupplierOnboarding`, `SupplierScorecard`, `SupplierDocument`, `erp:supplier-documents` (daily 06:15), settings `purchasing.supplier_approval|supplier_documents|document_warning_days`, permission `suppliers.approve`. Checks in `PurchaseOrderService` (saveDraft, submit, approve) and `SupplierPaymentService::pay`. UI: supplier form *How they are paid*, list status / score / Approve / Block / Verify bank / Scorecard, `DocumentsRelationManager`. Test `SupplierOnboardingTest`.
- Next: 2b withholding tax (supplier_payments wht, account 2240 `wht_payable`, certificate, monthly GRA schedule), 2c landed costs.
## ZionEX (stage 1 of the owner's 2026-11-01 request) — merged (PR #119)
- Visible rename only (see DECISIONS). New artwork in `branding/product/` (mark, logo, logo-dark), `npm run brand` output, `config/brand.php` legacy-name rule, tagline on the sign-in page, licence texts via `config('brand.name')`, guides.
- Next stages (owner's order): 2 supplier onboarding + scorecards, withholding tax, landed costs · 3 RFQ / compare / award + supplier portal · 4 contracts + blanket orders, budget check, non-stock and service buying · 5 AI invoice capture, spend analytics.
## Receipt footer lines, bold maker credit — merged (PR #118)
- `pos/src/footer.ts` (+ test) used by `Receipt.tsx` and `escpos.ts`; `.receipt-credit` bold; ESC/POS credit lines bold; `print/receipt.blade.php` same split and bold; `receipt.footer` setting `'rows' => 3` → Textarea in `ManageSettings`.
## Personal vaults, idle lock, staff cards — merged (PR #117)
- Migration `2026_12_07_100001_teller_vaults`; `App\Domain\Pos\TellerVaults` (flow, trays, save, availableFor, forOpen, lend, lendByPin, check, canSellAt); `ShiftService::open(vaultId)`; settings `cash.personal_vaults`, `cash.vault_trays`, `pos.idle_lock_minutes`; permissions `cash.vault.check`, `cash.vault.lend`; `POST pos/vaults/lend`; bootstrap `personal_vaults`, `idle_lock_minutes`; CashSetup personal section; ShiftResource *Count the vault*; `AccessService::issueBadge/revokeBadge`, `StaffCard`, EditUser *Staff card*. Till: `person.ts`, `IdleLock.tsx`, OpenShift vault picker + `LendVault`, card sign-in. Tests `TellerVaultsTest`, `person.test.ts`.
- Two cash drawers on one till: owner said not needed now (2026-10-31).
## Handover without a PIN, no saved PINs — merged (PR #116)
- `AutoShifts::beforeOpen` `till_closed` only for the same `opened_by`. Till: every PIN box masked text (`.pin-mask`), usernames `autoComplete="off"`; `screens/SignedIn.tsx` (`setSignedInName` from App) above each manager PIN; Open shift shows the person and *Sign out*. Test in `DosageAlertsShiftsTest`.
## Buying in packs — merged (PR #115)
- Migration `2026_12_06_100001_buying_units` (`products.buying_uom_id`, `supplier_products.order_multiple`, backfill). `Fields::productUnit(buying: true)`, `PurchaseOrderResource::packRule`, `PurchaseOrderService::priceLines` checks, `ReorderService` multiple, `ReorderLevels::buyingFactors` usual unit, `CatalogService` (buying unit check, `inputOf` keeps buy-only units), `App\Support\Gs1` + receive form *Scan the pack code*. Tests in `PurchasingWmsTest`.
## Till settings and start-up — merged (PR #114)
- Till: `screens/TillSettings.tsx`, `prefs.ts` (text size, beep), `hardware.ts` (Config, printersInfo, saveHardware, testPrint, width), `escpos.ts`/`slip.ts` width, ⚙ Settings in `Sell.tsx`, stage `settings`. Desktop 0.28: `set_settings`, `printers_info`, `print_raw(kind, printer)`, `show_window`, `printer::usable/looks_like_receipt`, window shown on non-local load. Server: permission `pos.settings`, `PosController::settings` (route `pos/settings`). Test in `TillDrawerTest`, `escpos.test.ts`. Next: buying in packs (purchase units per supplier, MOQ/multiples, receive by pack, GS1 DataMatrix).
## Till updates at sign-in — merged (PR #113)
- `pos/src/swUpdate.ts` (registerSW, 30-min update check, `applyUpdateIfWaiting`), `main.tsx startUpdates()`, `Login` applies a waiting version when not typing; `vite.config.ts injectRegister: false`; tsconfig types `vite-plugin-pwa/client`.
## One shift per person — merged (PR #112)
- Setting `pos.shift_per_person` (default on); `SaleService` online refuse / offline flag `shift_other_person`; `shiftJson` `opened_by_id`, bootstrap `shift_per_person`; `ShiftResource::sellers`. Till: `Handover` (Setup.tsx), App stage `handover`, close then `load`; LocalShift `openedById/openedByName`. Test in `PosSaleTest`.
## Stock apart from the catalog — merged (PR #111)
- `PosController::stock` (route `pos/stock`), `stockFigures()` shared with `catalog`; catalog version without stock. Till: `api.stock`, `App.tsx refreshStock` (after sale, poll), `live.ts` stock events → stock only; cache `stockVersion`. Installers: Ubuntu FPM workers from memory (www pool too), Windows 8 workers. Test in `PosSaleTest`.
- Also: `shift.ts shiftClosedOnServer` — App start-up and `submitSale` (`no_shift`) drop the local shift note when the server has no open shift and no `shift_open` is queued (test `shift.test.ts`).
## Refunds at the close — merged (PR #110)
- `ShiftService::takings` returns `refunds` (returns' refunds by method); till `CloseShift` red *Returns refunded* lines; `ShiftResource::takings` adds them. Test in `PosSaleTest`.
## Shift takings — merged (PR #109)
- `ShiftService::takings`, `PosController::shiftJson` `takings` (when revealed), till `CloseShift` (Setup.tsx) *Sales this shift*, `ShiftResource` *Sales total* column. Test in `PosSaleTest`.
## Till and back-office fixes — merged (PR #108)
- Desktop till 0.27: `save_unsent` (lib.rs), `saveUnsentBackup` (hardware.ts), App.tsx every 15 min while items wait. `shift.ts staleShiftSince` + banner in Sell.tsx; `ShiftResource::leftOpen`. `menu-search.blade.php sesMenuToActive`. ReportEngine measure labels.

## No-sale drawer approval — merged (PR #108)
- Permission `pos.no_sale` (Core module.json; general_manager, branch_manager), setting `pos.no_sale_approval` (default on), boot `drawer.no_sale_approval`, `DrawerService` (verify with `pos.no_sale`; offline replay flags `drawer_unapproved`), till `Drawer.tsx` (Manager fieldset). Tests in `TillDrawerTest`.

## MFA reset and licensed users — merged (PR #107)
- `AccessService::resetMfa`, `EditUser` action `resetMfa`, command `erp:mfa-reset` (`MfaResetCommand`), test `MfaResetTest`. `User::licensedCount()` used by `AccessService` (create/reactivate), `LicensePage`, `LicenseService::report`; test in `LicensingTest`.

## Suggested levels speed — merged (PR #106)
- `SuggestedLevels::allRows` adds each row's buying unit (`ReorderLevels::buyingUnits`, once per list); columns pass `$record['unit']` to `inBuyingUnit()`. Locally 353 → 56 reads with 469 suggestions.

## Page speed — merged (PR #104)
- From the client's `erp:page-timings` output: `DemandForecaster::calendar()` shared per run (1,500 products 5.1 s → 0.47 s, same results); `SalesHistory::daily` index-friendly range; `SystemHealth::unsynced()` (HQ peers' `last_pushed_seq`, test in `HealthHeartbeatTest`); GoLive plan/figures memo per render, `GoLiveService::steps($plan, $figures)`, `GlCheck::run($tenant, $subLedgers)`.

## Desktop till start-up — merged (PR #103)
- `pos/src-tauri/src/lib.rs`: window `.visible(false)` + `on_page_load` (Finished → show) + 4 s fallback; app 0.26.0. `setup/index.html`: `#opening` status, `#form` hidden until `showForm()`. `pos/index.html`: inline theme script and background. Ship the till installer (Packaging workflow, Run workflow) with the release.

## Pharmacy extras — merged (PR #101)
- **NHIS:** migration `2026_12_05_100001_nhis_claims` (`products.nhis_price_minor`, `nhis_claims`, `nhis_claim_lines`; chart `nhis_receivable` 1245, `nhis_rejected` 6720 via `ChartTemplate::ensure`). Tender `nhis` (`SalePayment::METHODS`, `AutoPoster::TENDER`), checked in `SaleService::nhis()`; till `pharmacy.ts nhisCover`, `Pay` prop `nhis`, boot `pharmacy.nhis` from setting `pharmacy.nhis_at_till`. `App\Domain\Pharmacy\NhisClaims` (prepare, submit, withdraw, settle; permission `pharmacy.nhis`), AutoPoster kind `nhis_claims`, `NhisClaimResource` (+ `LinesRelationManager`), CSV `print.nhis-claim` (`PharmacyReports::claimLines`). Products file column `nhis_price`.
- **Interactions:** `InteractionStarter::ROWS`, `PharmacyService::addStarter()` and `unchecked()`; header action on `ListDrugInteractions`.
- **Markdowns:** till catalog `grocery` block sent for every branch (scale prefixes only with Grocery); `PharmacyMarkdowns` page (extends `GroceryMarkdowns`, `$module`); markdown settings in group Stock.
- Tests: `PharmacyTest` (NHIS, claims, starter list, markdowns), `MedicineImportTest` (export columns line up), `GroceryTest`, `pos/src/pharmacy.test.ts`.

## One scroll, speed, access review, WhatsApp orders — merged (PR #100)
- **One scroll:** admin.css frame removed; `public/js/seslabs/hscroll.js` (BODY_END hook in `AdminPanelProvider`) pins a side-to-side bar for wide `.fi-ta-content-ctn` / `.fi-fo-table-repeater`.
- **Speed:** `erp:page-timings {--as=} {--deep} {--top=} {--page=}`, `erp:demo-scale {--as=} {--products=1500} {--sales=2000} {--days=60}` (not in production). `Authorizer` (all permissions in one query, branch memo, `Branch::saved` forgets), `App\Domain\Modules\EnabledModules` (scoped; `BranchModule` saved/deleted forget), `App\Support\RequestMemo` (scoped; `Tenant::saved` forgets) used by `FinanceUi::currency`, `AccountResource`, `ReorderRuleResource::page()`; `ReorderLevels::buyingUnits()` (bulk). Dev data after demo-scale: dashboard 43 queries (was 159), accounts 47 (154), reorder rules 61 (94); median 266 ms.
- **Access review:** `App\Domain\Access\AccessReview` (RULES, `build`, `risksFor`, `rows`), page `AccessReviewPage` (`/admin/access-review`, People & access, `audit.view`), view `filament/pages/access-review`. Test `AccessReviewTest`.
- **WhatsApp orders:** migration `2026_12_04_100001` (`whatsapp_orders`, number `WA`); `App\Domain\Channels\WhatsappOrders` (verify, receive, fetchMedia, fetchPending, makeOrder, decline, reply, tellReady), `WhatsappConnector` (type `whatsapp`, `ConnectorRegistry::ordersOnly`), `Api\V1\WhatsappController` (`GET|POST api/v1/whatsapp/{provider}`), `WhatsappMediaController` (`whatsapp-file/{order}/{index}`), `WhatsappOrderResource` (Online), `erp:whatsapp-media` every minute; `Gateways::whatsappText/whatsappMedia`, `Messenger::REPLY`; meta credentials + `app_secret`, generated `verify_token`; settings `whatsapp.orders`, `whatsapp.order_reply`; `OnlineOrderService::markReady` tells WhatsApp customers. Test `WhatsappOrdersTest`.

## Till extras and waybills — merged (PR #68)
- **Database:** migration `2026_11_15_100001`: `sales.comment`, `comment_on_receipt`, `walk_in_name`, `walk_in_phone`, `extras`; `waybills` (number `WB`).
- **Sales:** `App\Domain\Pos\SaleDetails::from` (validation, extras whitelist, `pos.require_details` per branch; offline → review item `details_missing`); `saleJson` returns comment (if printed) and walk-in; receipt copy and ESC/POS print them; Sale view shows them with *Save as customer*.
- **Till:** `src/calc.ts` (calculator, change breakdown), `src/screens/TillTools.tsx` (Calculator, SaleDetailsDialog, detailsMissing, detailsPayload); Sell: Details button, F1, require check; Pay: change in notes and coins, calculator.
- **Back office:** calculator in the top bar (`resources/views/filament/calculator.blade.php`).
- **Waybills:** `App\Domain\Logistics\WaybillService` (prepare, dispatch, deliver, cancel), `WaybillResource` (list, create, view), `print.waybill` with QR (`App\Support\Qr`), `print.waybill.pod`, public `waybill.confirm` (`WaybillConfirmController`). Shortcuts on transfers, customer orders, supplier returns, goods received. Sync: warehouse group; in `TestTradingReset`.
- **Tests:** `SaleDetailsWaybillTest` (3), `calc.test.ts`, `saleDetails.test.ts`. · Top search across 37 lists with details (SKU for products), product pickers show the SKU (branch `global-search`) · Licence generator `/vendor` (branch `licence-generator`) · Pharmacy sale rules (PR #65) · Medicine schedule in the products file and a bulk action on the list (branch `medicine-import`) · Repo private


## Licence generator — merged (PR #66)
- **Database:** migration `2026_11_14_100001`: `vendor_customers`, `vendor_plans`, `vendor_addons`, `vendor_invoices`, `vendor_payments`, `vendor_reminders`; `vendor_licenses` + customer_id, plan_id, addons, kind, site, starts_on, expires_on, price, replaces, request_code, notes, revoked_by, last_checkin_at (dates backfilled from payloads).
- **Rules:** `VendorLicensing` (`allowed`, `modules`, `package`, `issue`, `renew`, `revoke`, `health`), `VendorBilling` (`invoice`, `invoiceForLicense`, `pay`, `void`, `figures`); `LicenseIssuer` accepts an installation for renewals; `CheckinServer` records last seen.
- **Panel:** `VendorPanelProvider` (`/vendor`, registered only with `LICENSE_SERVER=true`, MFA required): Dashboard (LicenceFigures, LicenceAttention), Licences (list, issue, view: renew / change / e-mail / certificate / revoke), Customers, Plans, Add-ons, Invoices (payments, print, void), Check-ins. Prints in `routes/vendor.php` + `VendorPrintController` (certificate, invoice, CSV).
- **Config:** `license.server.url`, `staff`, `payment_details` (`LICENSE_SERVER_URL`, `LICENSE_VENDOR_STAFF`, `LICENSE_PAYMENT_DETAILS`). Command `vendor:license-reminders` 08:00.
- **Builds:** `release:build` removes the panel, screens, prints and routes. `phpunit.xml` sets `LICENSE_SERVER=true` so the panel is tested.
- **Tests:** `VendorLicensingTest` (7); LicensingTest checks the build leaves the generator out.

## Pharmacy sale rules — merged (PR #65)
- **Database:** migration `2026_11_13_100001`: `branches.settings` (jsonb, branch overrides), `pharmacy_signoffs` (one per sale).
- **Settings:** `pharmacy.pom_rule`, `pharmacy.controlled_rule` (approve | details | patient | free), `pharmacy.controlled_always_strict`, `pharmacy.max_qty_without_pharmacist`, `pharmacy.major_warning_needs_pharmacist`, `pharmacy.after_sale_check` (signoff | summary | none), all `'branch' => true`. `Settings::forBranch`, `branchKeys`, `valid`; `OrgService::updateBranch` takes `settings`.
- **Rules:** `App\Domain\Pharmacy\PharmacyRules` (`forBranch`, `saleLevel`, `unapproved`), `PharmacySignoffs::sign`; `SaleService::prescription` follows the level.
- **Till:** catalogue `pharmacy.rules`; `pharmacy.ts saleLevel`; the prescription form asks only what the level needs; pharmacist optional below `approve`.
- **Screens:** Pharmacy → Sales to sign off (`MedicineSignoffs`, filters, bulk sign off, CSV); branch form *Pharmacy rules for this branch*. Command `erp:pharmacy-signoffs` 19:00.
- **Sync / reset:** `pharmacy_signoff` in the reviews group; in `TestTradingReset`.
- **Tests:** PharmacyTest (+3), `pharmacy.test.ts`.

## Minimum stock — merged (PR #63)
- **Database:** migration `2026_11_12_100001`: `reorder_rules.source` (own | smart | default), `reorder_level_suggestions` (weekly working list).
- **Rules:** `App\Domain\Purchasing\ReorderLevels` (`forWarehouse`, `buyingFactors`, `buyingUnit`, `low`); `SmartReorderLevels` (`recalculate`, `accept`) on `DemandForecaster`; `ReorderService::saveRule($source)`, `useDefault`, `store`; suggestions cover every product, at the minimum counts.
- **Settings:** `stock.default_min_qty` (5), `stock.default_exclude_slow_movers` (off), `stock.smart_levels` (suggest | auto | off), `stock.low_stock_alerts` (on).
- **Command:** `erp:reorder-levels --smart` (Mondays 05:00), `--alerts` (daily 07:00, notifies `purchasing.manage`).
- **Screens:** Reorder levels (own figure in any unit, every store, *Use the default*, source column), Suggested levels page, *What to order* shows the source, dashboard *Low stock*. Products import/export `min_qty` / `max_qty` (buying unit). Till: catalogue `min_qty`, `isLow` → amber *Low* (`.stock-low`).
- **Tests:** `ReorderLevelsTest` (5), `pos/src/stock.test.ts`.
- **Docs:** manual 14.5 (expiry moved to 14.6); purchasing-and-warehouse; CHANGELOG; DECISIONS.

## Expiry & returns — merged (PR #62)
- **Database:** migration `2026_11_11_100001`: `stock_adjustments.kind` (`adjustment` | `disposal`), `disposal_method`, `disposed_on`, `witness_name`, `certificate_path`; `suppliers.return_days_before_expiry`; `supplier_returns` + `supplier_return_lines` (number `RTS`, `refund_account_id`); account `1350 supplier_returns` via `ChartTemplate::ensure`.
- **Rules:** `App\Domain\Inventory\ExpiryService`: `batches()` (filters), `dispose()`, `prepareReturn()`, `postReturn()` (movement `supplier_return`, strict; supplier-ledger `debit_note` for credit note / replacement), `settle()` (refund needs `payables.pay`), `cancelReturn()`, `requireApprover()`. `StockAdjustmentService::post` always needs a different approver for disposals. `StockBatches::fefo` honours `stock.block_sale_days_before_expiry`.
- **Accounts:** AutoPoster `STOCK_COUNTER['supplier_return']`, kinds `supplier_returns` and `supplier_refunds`.
- **Settings:** `stock.expiry_alert_days` (90), `stock.block_sale_days_before_expiry` (0), `stock.disposal_evidence` (`method_witness`).
- **Access:** `stock.expiry` (Core, L2) for general/warehouse/branch managers, storekeeper, pharmacist, pharmacy technician, superintendent (who also gets `stock.adjust.approve` on new installs; existing companies add it by hand). Notifications `stock_disposal.prepared`, `supplier_return.prepared`.
- **Screens:** `ExpiryReturns` page (array table, bulk Dispose / Return to supplier / Mark down, disposal register), `SupplierReturnResource` (list, view: Approve and send, settlement, cancel, return note), disposal section and print on stock adjustments, supplier return window field, pharmacy dashboard stats. Prints `print.supplier-return`, `print.disposal`, `print.disposal-register`; `disposal.certificate`. Batches & expiry's one-person write-off removed (link instead).
- **Sync / reset:** `supplier_return` in the warehouse group with its lines; included in `TestTradingReset` (`RTS` restarts).
- **Tests:** `ExpiryReturnsTest` (7).
- **Docs:** manual 14.5; pharmacy guide; storekeeper guide; CHANGELOG; DECISIONS.

## Separate books — merged (PR #38)
- **Database:** migration `2026_11_05_100001`:
  - `legal_entities.is_primary`, `address` and `is_active` (the earliest entity becomes primary);
  - `journal_lines.legal_entity_id`, backfilled from the branch, else the primary;
  - account `1250 intercompany` (control) via `ChartTemplate::ensure`.
- **Ledger:** `GeneralLedger::post` stamps each line's entity (`entityOf`) and adds pairwise intercompany lines (`balanceEntities`). `JournalService` lets a line without a branch name its `legal_entity_id`, and reversals keep the entity.
- **Org:** `OrgService::saveLegalEntity` (exactly one primary; no switching off while in use); `LegalEntityResource` (Company → Legal entities). `IndustryService` keeps the branches' `legal_entity_id` in line with the industry's (`syncEntity`); the industry form calls it *Books (legal entity)*. `LegalEntity::primary()`.
- **Default:** setting `finance.separate_books` (on). `IndustryService::ensureCompany` runs on industry creation and `applyBooksChoice` when the setting changes; migration `2026_11_05_100002` keeps existing tenants off.
- **Stock:** AutoPoster credits the sender's in-transit on `transfer_in`.
- **Reports:** an `$entity` parameter on TB, P&L, BS, ledger, profit by industry and VAT (`entityBranches`). The page has a *Books* filter, shown when there is more than one active entity; the VAT return defaults to the primary. `GlCheck` checks per-entity balance and intercompany agreement.
- **E-VAT:** the `X-Taxpayer-TIN` header is the selling company's TIN.
- **Tests:** `SeparateBooksTest` (5).
- **Docs:** manual 8.0 *Separate books*; accountant guide; CHANGELOG 0.34.0; DECISIONS.

## Industries part C — merged (PR #37)
- **Database:** migration `2026_11_04_100001`: `journal_lines.industry_id`, backfilled from branches with the append-only trigger lifted for that one statement.
- **Ledger:** `GeneralLedger::post` stamps each line with its branch's industry (or an explicit `industry_id`). `JournalService::reverse` keeps the industry and can reverse `allocation` journals.
- **Reports:** `FinancialReports` methods take `?string $industry` (an id, or `FinancialReports::COMPANY`) and add `profitByIndustry()`. The page has a *Profit by industry* report and an Industry filter (defaulting to `IndustryContext`); the balance-sheet note covers one industry.
- **Sharing:** `App\Domain\Finance\HeadOfficeShare` (proposal, post), setting `finance.share_head_office_costs` (off), and the page action *Share head office costs* (`finance.journal`).
- **Tests:** `IndustryBooksTest` (3).
- **Docs:** manual 8.0 (Accounts by industry); accountant guide; CHANGELOG 0.33.0; DECISIONS.

## Industries part B — merged (PR #36)
- **Database:** migration `2026_11_03_100001`: `stock_requests` + `stock_request_lines` (number `SRQ`); `stock_transfers.stock_request_id`; `stock_transfer_lines.to_product_id`.
- **Rules:** `App\Domain\Inventory\StockRequestService` (request, approve, reject, cancel, supply).
  - Requests between industries need two approvals: the asking side (not the requester), then the supplier. `StockRequest::waitingFor()` returns requester, supplier, supply or null.
  - `supply` creates and dispatches the transfer; `TransferService::receive` closes the request.
- **TransferService:**
  - refuses transfers between industries without a request, and products from another industry's catalogue (`assertCatalogue`);
  - mapped lines land as `to_product_id`, base unit for base unit, at cost, with batches recreated.
- **Access:** `stock.request`, `stock.request.approve` (Core 0.16.0, RoleCatalog).
- **Sync:** `stock_request` in the `warehouse` group, with its lines in `CHILDREN`.
- **Screens:** `StockRequestResource` (list, create, view with Approve / Send / Reject / Cancel; the badge counts what waits on you).
- **Tests:** `StockRequestTest` (4).
- **Docs:** manual 8.0; storekeeper and manager guides; CHANGELOG 0.32.0; DECISIONS.

## Industries part A — merged (PR #35)
- **Database:** migration `2026_11_02_100001`:
  - `industries` (code, name, module_key, legal_entity_id for part C, sort, is_active);
  - `branches.industry_id` (null = company-level), `products.industry_id` and `price_lists.industry_id` (null = shared);
  - backfill: one industry per enabled industry module, assigned to its branches.
- **Rules:**
  - `IndustryService` (save, assign, ensureFor). `ModuleService::setStatus` calls `ensureFor` on enable: one industry per branch; the industry is auto-created on first use.
  - `ModuleManifest::definesIndustry()` and `addon`: Distribution is an add-on.
  - `OrgService::updateBranch` takes `industry_id`.
- **Access:**
  - `ScopeType::Industry`: `Authorizer::scopePath` includes `industry:X`; `branchIds` expands industry grants.
  - `AccessService::resolveScope`; the grant form; `RoleAssignment::scopeLabel`.
- **Switcher:**
  - `App\Support\IndustryContext` (session `erp.industry`, options limited to what the person reaches);
  - `Livewire\IndustrySwitcher` on the GLOBAL_SEARCH_BEFORE hook;
  - `Erp::branchIds` intersects with the chosen industry.
- **Catalogue:**
  - ProductResource and PriceListResource: an Industry field (default = chosen industry), a column, and a filter on the chosen industry plus shared;
  - CatalogService saves `industry_id`;
  - PosController `catalog()` and `lists()` filter by the branch's industry (plus shared); `catalogVersion(industry)`.
- **Screens:** IndustryResource (Company → Industries); BranchResource Industry field and column; dashboard widgets IndustryOverview (all industries) and IndustryHighlights (chosen industry: pharmacy, grocery).
- **Sync:** `industry` in the `org` group.
- **Licensed modules only:** `ModuleService::licensed()` (wizard, Modules screen, industry module picker); `Industry::licensed()` / `inUse()` (pickers / switcher and dashboards); `enabledAnywhere` requires the licence. The pentest copy has one branch per industry.
- **Tests:** `IndustriesTest` (5). SetupAndModulesTest is updated: Food Court is restaurant only, and the module-scope test uses grocery.
- **Docs:** manual 8.0 (Industries), 7 (Step 4b); CHANGELOG 0.31.0; DECISIONS.

## Cash control — merged (PR #34)
- **Owner answers (2026-10-12):** industries (one industry per branch; head office may be company-level; books chosen per installation; fully separate catalogues; cross-industry transfers at cost with approval from both sides; industries come after the cash chain). Cash: vault = cash tray per till per shift; blind counts at every step; the Cashier does not sell; differences go to over/short or are charged to staff; the Income Controller records deposits.
- **Database:** migration `2026_11_01_100001`:
  - tables `shift_templates`, `vaults`, `vault_sessions`, `cash_handovers`, `cash_variances`, `cash_movements` (append-only trigger);
  - `shifts.vault_session_id` and `counted_denoms`;
  - the `cashier` role renamed `teller`;
  - Morning/Afternoon backfilled; accounts `cash_cashier` (1115) and `cash_differences` (1125).
- **Server:**
  - `app/Domain/Pos/CashControl` (issue/cancel, attachShift, tellerCounted, receiveVault with one blind recount, handOver, receiveHandover, decide, deposit, ensureVaults, DENOMINATIONS);
  - ShiftService open/close and PosSyncService replay carry `vault_session_id` and `denoms`; PosController bootstrap `cash`;
  - AutoPoster kind `cash`; `shifts` excludes vault shifts;
  - BankingService::transfer takes a permission; EmployeeLoan kind `shortage`; TenantBaseline seeds the shifts;
  - Settings `cash.vaults`; Replication groups `org` (+shift_template, vault) and new `cash`; DocumentNumbers `CH`.
- **Screens:** Filament pages CashDesk, IncomeControl and CashSetup (nav group *Cash*); `Filament/Support/CashCountForm`.
- **Till:** OpenShift (vault choice and float confirmation) and CloseShift (denomination grid; blind result on a vault); `till.ts`, `api.ts`, `types.ts` (CashInfo), `db.ts` LocalShift `vault`.
- **Roles and permissions:** RoleCatalog teller/cashier/income_controller; Core 0.15.0 adds `cash.view`, `cash.setup`, `cash.vault.issue`, `cash.vault.receive`, `cash.handover`, `cash.control`, `cash.variance.approve`, `cash.deposit`.
- **Tests:**
  - `CashControlTest` (4): the full chain with books, the staff charge, cancel and simple mode, the screens;
  - tests now use the `teller` role key;
  - e2e `cash-vault.spec.ts` (with axe).
- **Docs:** manual 7 (Step 14), 17.7, 18.2; training 01 (Teller quick card) and new 07; user-manual cashier; pentest environment; CHANGELOG 0.30.0; DECISIONS.

## Ubuntu server: Caddy + HTTPS — merged (PR #30)
- **Script:** `installer/ubuntu/install.sh` (10 steps).
  - Caddy from its apt repository; nginx and certbot retired.
  - `/etc/caddy/Caddyfile` is generated: sites are `--domain` (Let's Encrypt) or `<ip>, <hostname>` with `tls internal` plus an http block serving `/ca.crt`; CI uses localhost with `default_bind 127.0.0.1`.
  - `php_fastcgi` goes to the unix socket; the `caddy` user is in `www-data`.
  - Root certificate copied to `/usr/local/share/ca-certificates/seslabs-<host>.crt` and `<dir>/seslabs-certificate.crt`.
  - `seslabs-reverb` runs on 127.0.0.1:8080.
  - `ufw` allows SSH (port from `sshd -T`), 80 and 443.
  - Every run sets `APP_URL=https://…`, `SESSION_SECURE_COOKIE` and the `REVERB_*` client and publish values, and creates the Reverb keys once.
  - The script requires systemd.
- **CI** (`packaging.yml` ubuntu-script): installs over an nginx site and checks nginx is retired; https login; `.env` gives 404; the `/pos/` deep link; Reverb on loopback; an update run.
- **Docs:** manual 5.0, 5.4, 5.6–5.9, 3, 4.9, 9.2–9.3, 12, 18.4; launch checklist 2; CHANGELOG 0.29.0; DECISIONS.
- **Not changed:** Docker (nginx in the container; HTTPS from the host's proxy).
- **Company contacts (same branch):** `config/brand.php` `website`, `support_phone`, `support_email` (SyncLytics defaults unless `BRAND_VENDOR`); `erp.support_email` defaults to info@synclyticsenterprisesystems.com; `Branding::vendorContact()` used in licence/module messages; Licence page contact line; manual About/6/13/18. Client pack (git-ignored `client-pack/`, generator in the session scratchpad) carries address, phones, hotline, e-mail, website; registration no. and TIN still blank.

## Windows server: Caddy + HTTPS — merged (PR #29)
- **Installer:** `installer/windows/install.ps1`.
  - New step 4/10, Caddy: `-CaddyVersion` (2.10.0, SHA-512 verified), `-Domain`, `-Email`, `-Workers` (4). It writes `C:\SESLabs\Caddyfile` and `php-worker.cmd`.
  - Tasks: `<Brand> Web` (Caddy), `<Brand> PHP 1..N`, Scheduler, Live (Reverb on 127.0.0.1:8080).
  - Trusts its local certificate authority on the server and copies it to `C:\SESLabs\SESLabs-certificate.crt`.
  - Firewall allows 80 and 443 only.
  - Every run sets `APP_URL=https://…`, `SESSION_SECURE_COOKIE`, `REVERB_*` (client: site:443 https; publish: 127.0.0.1:8080 http) and creates the Reverb keys.
- **Setup wizard:** `server-setup.iss` has a "Reached from the internet?" page (`InternetArgs`). Uninstall removes the tasks, processes, the trusted certificate authority and the firewall rule.
- **Server:** `config/broadcasting.php` `reverb.options` reads `REVERB_PUBLISH_*` (falling back to `REVERB_*`); the new `reverb.client` is what the till bootstrap and the storefront hand out. Test in `ShopifyAndLiveTest`.
- **CI** (`packaging.yml` windows-installer): checks over https://localhost; `.env` gives 404; the `/pos/` deep link; 8010 closed and 8080 loopback only; an update run.
- **Docs:** manual 4.0/4.6/4.8/4.9 (new: trusting the server), 1, 2, 6, 7, 9, 13, 18.4; launch checklist 2; the pentest scope; CHANGELOG 0.28.0; DECISIONS.
- Ubuntu followed in the next branch (above).

## Penetration test pack — merged (PR #28)
- **Owner answers:** test machine at the SyncLytics office; grey box; Ghana-based and international firms; certified testers.
- **Docs:** `docs/pentest/`
  - `README` (the owner's steps);
  - `01-scope-and-rules` and `02-request-for-quote` (sent to firms; PDFs in `pdf/` via `npm run pentest`);
  - `03-test-environment` (building the isolated machine);
  - `04-findings-handling` (severity deadlines; Critical and High block the pilot; contract clauses).
- **Server:** `app/Domain/Launch/PenTestEnvironment` and `erp:pentest-setup --license=<key|file> [--out=]`.
  - Refuses if any company exists; one transaction.
  - Creates two companies (grocery, restaurant, pharmacy and services modules; HQ plus Branch A), one sign-in per role in `PenTestEnvironment::PEOPLE` with PINs for till roles, and demo data.
  - Registers a pending till device and two API clients (wide, and `products:read` only).
  - Writes secrets to `storage/app/private/pentest-accounts.txt` (0600).
- **Tests:** `PenTestEnvironmentTest` (refusals, a bad key leaves it empty, the file contents).
- **Also:**
  - launch checklist line 21;
  - manual 17.9 and 18.5;
  - `security-review.md` follow-up;
  - `training.mjs` takes a folder and pattern;
  - CHANGELOG 0.27.0; DECISIONS.
- The Windows `php artisan serve` / plain-http item was fixed before the test (Windows HTTPS, above).

## Product name and branding — merged (PR #27)
- **Owner answers:** product name **SES Labs** (no company name anywhere visible); licence-controlled white-label.
- **Product brand:** `branding/product/{mark,logo,logo-dark}.svg` + `brand.json` (traced from `original/`) → `npm run brand` (pos) writes `server/public/brand/*`, `server/public/favicon.ico`, `installer/windows/app.ico`, `pos/public` icons, `pos/src-tauri/icons` + `tauri.conf.json` name; `config/brand.php` (`BRAND_NAME`, `BRAND_VENDOR`, `BRAND_WEBSITE`); publisher/licensor = SyncLytics (`BRAND_VENDOR`, `brand.json` `company`: licence messages, installer and till Publisher/copyright, guide cover); product name SES Labs everywhere else (code, installers `server-setup.iss`/`-Brand`/`SLUG`, Docker, desktop till, guides → `SES-Labs-Installation-Guide.pdf`); webhook headers `X-Webhook-*`.
- **Client brand:** migration `2026_10_31_100001` (`brand_assets`; `tenants.brand_color`, `brand_receipt_logo`); `app/Domain/Branding/Branding`; `BrandAssetController` (`/brand/{slug}/{kind}`); `Filament/Support/PanelBrand`; page Company → Branding (`BrandingPage`); setup wizard "Your brand" step; prints, PDF exports, online shop; till bootstrap `brand`, `pos/src/brand.ts` (cache, accent, dithered ESC/POS logo), Receipt/Sell; practice copies; replication `brand_asset`.
- **Tests:** BrandingTest (5); `brand.test.ts` (3); e2e receipt logo printed as raster + axe with branding. Totals: 358 Pest, 62 Vitest, 18 Playwright. Sample client logo `branding/samples/demo-client-logo.svg` (made up) used in the guide screenshots.
- **Docs:** `branding/README.md`; manual 7 (Your brand), 18 (env); CHANGELOG 0.26.0; DECISIONS.

## Phase 14 — done (merged, PR #26)
- **Owner answers:** migration from Excel/CSV, QuickBooks, another till system, or fresh (all); training: quick card, role guides, practice mode, video scripts (all); cut-over parallel (default) / one day / one till first; pilot one shop (default) / several / internal dry run.
- **Server:** migration `2026_10_30_100001` (`tenants.is_practice`, `practice_of`; `go_live_plans`, `parallel_days`, `support_reports`); `app/Domain/Imports/ImportSources` + importers `Accounts`, `OpeningBalances`, `CustomerBalances`, `SupplierBalances`, `LoyaltyPoints`, `GiftCards` (+ `Lookup`; `Importer::finish` hook; suppliers without codes); AutoPoster posts loyalty `opening` and `*_opening` stored values to opening equity; `app/Domain/Launch/{GoLiveService, PracticeCompany, SupportReports, PilotReport}`; practice guards in FiscalService, Messenger (status `practice`), WebhookDispatcher, ChannelSync; `erp:pilot-report` (every 15 min); `config('erp.version')`, `ERP_SUPPORT_EMAIL`; till API `POST pos/problems`, bootstrap `company.practice`.
- **Back office:** System → Go-live (plan, checklist, figures check, parallel run, practice company, pilot report, go-live backup, go live / roll back), System → Problem reports; "Report a problem" (top bar) for everyone; PRACTICE banner; Import data "Coming from" + "Balances as of".
- **Till:** PRACTICE banner; "Report a problem" (bottom of the screen) with the screen and the till's last errors (`pos/src/problems.ts`).
- **Permissions:** `golive.manage` (Owner, General Manager), `support.view` (technical) — Core 0.14.0.
- **Tests:** LaunchTest (5: QuickBooks + other-POS migration tying to zero, go-live flow with parallel run/pilot report/rollback, practice company copy + guards, problem reports back office/till, screens); `problems.test.ts`; e2e practice + report a problem (axe). Totals: 353 Pest, 59 Vitest, 18 Playwright.
- **Docs:** manual chapter 17 Going live (new; reference → 18), 14.2 imports, 18 env/commands/checklist; `docs/training/*` + PDFs (`npm run training`); go-live.md; launch-checklist.md; CHANGELOG 0.25.0; DECISIONS 14.

## Phase 13 — done (merged, PR #25)
- **Owner answers:** backups to USB/folder, S3-compatible, Google Drive, SFTP; Windows installer + Docker + Ubuntu script; desktop till now; all three E-VAT modes selectable.
- **Server:** migration `2026_10_29_100001` (`backup_destinations`, `backup_runs`, `fiscal_submissions`); `app/Domain/Backup/{BackupCrypto, Destinations, BackupService}`, `config/backup.php`, commands `erp:backup` (+ `--verify`), `erp:backup:restore`, `erp:backup:key`; `app/Domain/Fiscal/{FiscalAdapter, GraEvatAdapter, FiscalService, FiscalRelay}`, `config/fiscal.php`, `erp:evat-batch`, settings `evat.mode`, `evat.daily_time`, receipt `fiscal`; `SystemHealth` + `erp:health` (scheduler heartbeat every minute, relay heartbeat); `SecurityHeaders` middleware; `erp:load-test`; phpseclib.
- **Back office:** System → Backups, Health; Finance → GRA E-VAT.
- **Installers:** `installer/windows/{install.ps1, synclytics.iss}`, `installer/ubuntu/install.sh`, `installer/docker/*` (+ `.dockerignore`); CI workflow `packaging.yml` builds and smoke-tests all of them and the desktop till; main CI installs PostgreSQL 17 client tools.
- **Desktop till:** `pos/src-tauri` (Tauri 2: printer RAW/9100, drawer, serial scale, set-up page, navigation lock); `pos/src/{escpos.ts, hardware.ts}`; Receipt silent print + set-up; Sell "Weigh".
- **Tests:** HardeningTest (6, real pg_dump backup); `escpos.test.ts`; e2e `a11y-desktop.spec.ts` (axe WCAG 2.2 AA + desktop print); cargo test (scale parsing) in CI. Totals: 348 Pest, 57 Vitest, 17 Playwright. Rust is installed locally (rustup; `npx tauri build` in `pos`). Docker and Inno Setup are not: the Docker image and server installers are verified only in CI (packaging.yml).
- **Docs:** security-review.md, performance.md, launch-checklist.md, evat.md; manual 4.0, 5.0, 9.7, 11.5, 12.2–12.3, 13, 17; CHANGELOG 0.24.0; DECISIONS 13.

## Phase 12 — done (merged, PR #24)
- **Owner answers:** SMS Hubtel/Arkesel/mNotify/webhook (client chooses); SMTP e-mail; WhatsApp built, off until keys; public API with scoped keys; QuickBooks, Xero, Sage exports.
- **Server:** migration `2026_10_28_100001` (`notifications`, `message_providers`, `message_templates`, `messages`, `saved_reports`, `api_clients`, `webhook_endpoints`, `webhook_deliveries`); `app/Domain/Messaging/*` (Messenger, Gateways, Phone, Templates, ProviderSetup, Notifier, NotificationRelay, ReceiptSender), `app/Mail/PlainMessage`; `app/Domain/Reports/*` (ReportEngine, ReportService), command `erp:reports`; `app/Domain/Api/*` (ApiClients, OpenApi, WebhookDispatcher), `EnsureApiClient` middleware, `PublicApiController` (`/api/public/v1`); `Domain/Finance/AccountingExport`; `Support/Exports/XlsxWriter`, `Domain/Imports/SheetFile`; relay runs notifications, message retries, webhooks; panel database notifications.
- **Back office:** System → Messaging, API clients; Messages → Message log, Templates; Reports → Report builder, Saved reports; Finance → Export to QuickBooks / Xero / Sage; Excel on every Export; Import data takes .xlsx with preview and column matching; dashboard stats.
- **Till:** Send receipt (SMS / WhatsApp / e-mail) on the receipt screen.
- **Permissions:** `reports.build`, `reports.schedule`, `messaging.view`, `messaging.templates`, `messaging.manage` (technical), `api.manage` (Core 0.13.0).
- **Tests:** MessagingReportsApiTest (7); full suite 342 Pest + 53 Vitest. New screens checked in a real browser (manual screenshots).
- **Docs:** integrations.md, api.md, manual chapter 16 (new; reference → 17) and 11/14 updates, CHANGELOG 0.23.0, DECISIONS 12.

## Phase 11 — done (merged, PR #23)
- **Owner answers:** no cloud AI for now (off by default, local Ollama optional); names masked + personal data local if cloud is used; copilot for managers and up; invoice scan, shop descriptions, cash-flow forecast, pricing advice.
- **Server:** migration `2026_10_27_100001` (`ai_requests`, `ai_alerts`, `ai_documents`); `app/Domain/Analytics/*` (forecast, holidays, stock health, loss prevention, customers, pricing, cash flow, alerts); `app/Domain/Ai/*` (gateway, Ollama/Claude providers, masker, copilot + tools, invoice scanner, product writer); `config/ai.php`; command `erp:insights` (04:30); settings `ai.*`, `insights.margin_alert_pct`, new `choice` setting type.
- **Back office:** Insights group — Ask your business, Insights (6 tabs), Alerts, AI usage log; Supplier bills → Scan an invoice (pre-fills the bill form); Product → Write description (AI).
- **Permissions:** `insights.view`, `insights.loss_prevention`, `ai.copilot`, `ai.usage.view` (Core 0.12.0).
- **Tests:** AiInsightsTest (8) with `tests/Support/FakeAiProvider`; full suite 335 Pest. Screens checked in a real browser (manual screenshots).
- **Docs:** ai.md, manual chapter 15 (new; reference → 16), 00/03/04 updates, CHANGELOG 0.22.0, DECISIONS 11.

## Phase 10f — done (merged, PR #22)
- **Owner answer:** actual cost. Other choices in DECISIONS 10f.
- **Server:** migrations `2026_10_25_100001` (container deposit accounts), `2026_10_26_100001` (`work_centres`, `boms` + `bom_lines`, `work_orders` + `work_order_materials`, `work_order_costs`, `qc_inspections`; accounts wip/production_absorbed/production_variance; releases reserved module); models `WorkCentre`, `Bom(Line)`, `WorkOrder`, `WorkOrderMaterial`, `WorkOrderCost`, `QcInspection`; `app/Domain/Manufacturing/{BomService, WorkOrderService, MrpPlanner}`; StockLedger types `production_issue` (strict), `production_return`, `production_output`, `by_product`; AutoPoster kind `production`; WO/QC numbers; sync group `production`.
- **Container deposits:** setting `distribution.deposits_as_liability`; AutoPoster splits container lines to `container_deposits` and container stock to `containers_out`.
- **Back office:** Manufacturing → Work orders (actions: release, output, quality check, issue, time, return, finish, cancel, job card), Bills of materials (in use / revision / make), Production planning (MRP), Work centres; `Filament/Support/MiniTable`.
- **Permissions/roles:** `manufacturing.setup|produce|qc`; Production Manager, Machine Operator, Quality Inspector; module 0.1.0.
- **Tests:** ManufacturingTest (5), DistributionTest +1 (deposits as liability); module tests now use Logistics as the planned example; full suite 327 Pest.
- **Docs:** manufacturing.md, distribution.md (deposits), modules.md, manual 08 + 15, CHANGELOG 0.21.0, DECISIONS.

## Phase 10e — done (merged, PR #21)
- **Owner answers (2026-10-23):** fully offline phone app; credit within limit; load + daily settlement; routes/visits, targets/commission, orders for delivery, returns/empties.
- **Server:** migration `2026_10_24_100001` (warehouse van fields; product containers; `routes`, `route_stops`, `visits`, `rep_targets`, `van_settlements` + lines; releases reserved modules); models `SalesRoute`, `RouteStop`, `Visit`, `RepTarget`, `VanSettlement(Line)`; `app/Domain/Distribution/{VanService, VanSettlementService, RouteService, DistributionReports}`; `VanController` (`pos/van/*`), bootstrap `van`, sync events `visit`/`order`; SaleService containers (minus lines, deposit pay-out); rep commission on van tills.
- **Back office:** Distribution → Vans (load/unload/settle), Van settlements, Routes, Visits, Rep targets, Rep performance; Product → Returnable containers; permissions `distribution.routes`, `distribution.settle`; module 0.1.0.
- **Till:** `pos/src/distribution.ts` (deposits, route, GPS), `screens/Van.tsx` (route, empties); van chip, Route (F3), Take order, Empties returned, deposit pay-out.
- **Themes:** till picker (`pos/src/theme.ts`), back office (Filament switcher; pages fixed for dark), online shop footer.
- **Tests:** DistributionTest (5), `distribution.test.ts`, e2e `van.spec.ts`; totals 321 Pest + 53 Vitest + 15 Playwright.
- **Docs:** distribution.md, manual (08 checklist, 09 van phones + theme, 07 back-office theme, 15 F3), api.md, cashier.md, CHANGELOG 0.20.0, DECISIONS 10e + themes.

## Phase 10d — done (merged, PR #20)
- CSV/PDF export everywhere, CSV imports, stock adjustments, stock sheets — see manual chapter 14.

## Phase 10d — details
- **Server:** `Support/Exports/Exporter` (CSV/PDF, dompdf); `Filament/Support/{TableExport, ExportsPage}` (Export on every table and report page; AppServiceProvider); migration `2026_10_23_100001` (`stock_adjustments` + lines, `data_imports`); `Domain/Inventory/StockAdjustmentService`; `Domain/Imports/{CsvFile, Importer, ImportService, Importers/*}` (products, prices, customers, suppliers, opening stock, stock adjustment, stock count; `StockRows` stock sheet); `CatalogService::inputOf()/withPrice()`.
- **Back office:** System → Import data (CSV); Stock → Stock adjustments (draft/submit/post, voucher PDF); Stock on hand → Stock sheet, Update stock from CSV; stock count → count sheet, import counts; Import shortcuts on Products, Customers, Suppliers.
- **Permissions/settings:** `stock.adjust.approve` (Core 0.11.0); `stock.adjustment_approval_minor`; ADJ numbers.
- **Tests:** DataExchangeTest (8); full suite 316 Pest. Real-browser check of upload → check and of PDF/CSV downloads.
- **Docs:** manual chapter 14 (+ screenshots), CHANGELOG 0.19.0, DECISIONS 10d.

## Phase 10c — done (merged, PR #19; 308 Pest + 49 Vitest + 14 Playwright at the time)
- **Server:**
  - migration `2026_10_22_100001_create_services_tables`: `products.service_minutes`, `commission_bp`, `pack`, `licence_keys`; `employees.takes_appointments`, `commission_bp`; `service_passes`, `service_pass_uses`, `appointments`, `membership_plans`, `memberships`, `commissions`, `licence_keys`; `sale_lines.staff_id`, `service_pass_id`, `pass_item`, `appointment_id`; `payslips.commission_minor`; `invoices.membership_id`;
  - `app/Domain/Services/{PassService, AppointmentService, MembershipService, CommissionService, LicenceKeyService, ServiceSales, SmsGateway}`; `app/Domain/Sales/InvoiceService` (shared with deliveries);
  - SaleService/ReturnService hooks via `ServiceSales`; payroll earning COMMISSION; SMS relay handles appointments;
  - `ServicesController` (`pos/services/*`); catalog `services` block; sale response `licence_keys`; empty payments allowed when the total is 0;
  - commands `erp:appointment-reminders` (5 min), `erp:bill-memberships` (01:30, HQ only).
- **Back office:** Services → Staff calendar, Appointments, Prepaid passes, Memberships, Membership plans, Commissions, Licence keys; Product → Services; Employee → takes appointments, commission %; role `service_staff`; `services.*` settings; module 0.1.0.
- **Till:** `pos/src/services.ts`; `screens/Services.tsx` (staff prompt, appointments F10, passes); pass lines at 0 in `cart.ts`; receipt licence keys.
- **Till hosting:** `npm run build:server` → `server/public/pos` (git-ignored), served at `/pos/`; release builds include it.
- **Installation guide:** `docs/manual/00–14-*.md` → `SES-Labs-Installation-Guide.pdf` (`npm run manual`; screenshots `npm run manual:screens`, dev server on 8010). Update it every phase.
- **Tests:** ServicesTest (6), SetupAndModulesTest (services permissions), `services.test.ts`, e2e `services.spec.ts`.
- **Docs:** services.md, api.md, modules.md (statuses), cashier.md, DECISIONS 10c + guide, CHANGELOG 0.18.0.

## Phase 10b — done (merged, PR #18)
- Fashion: styles with a size × colour matrix, consignment, alterations, sell-through — see docs/fashion.md.

## Phase 10b — details (302 Pest + 45 Vitest + 13 Playwright at the time)
- **Server:**
  - migration `2026_10_21_100001_create_fashion_tables`: `styles`; `products.style_id`, `size`, `colour`, `consignor_id`, `consignment_bp`; `consignment_sales`; `alterations`; `sale_lines.alteration_id`;
  - `app/Domain/Fashion/{StyleService, ConsignmentService, AlterationService, FashionReports}`;
  - SaleService and ReturnService hooks (alteration lines, consignment shares);
  - `FashionController` (`pos/alterations`); catalog `fashion` block.
- **Back office:**
  - Fashion → Styles (grid, create sizes and colours, one price for all), Alterations, Sell-through & consignment (settle);
  - Product → Consignment;
  - role `tailor`; setting `fashion.alteration_sku`.
- **Till:** `pos/src/fashion.ts`; `screens/Fashion.tsx` (style picker, alterations F9); alteration lines priced at their charge in `cart.ts`.
- **Tests:** FashionTest (5), SetupAndModulesTest (fashion permissions), `fashion.test.ts`, e2e `fashion.spec.ts`.
- **Docs:** fashion.md, api.md, DECISIONS 10b, CHANGELOG 0.17.0.

## Phase 10a — done (merged, PR #17)
- Electronics: serial/IMEI numbers in the ledger, warranties, repairs, trade-ins — see docs/electronics.md.

## Phase 10a — details (297 Pest + 43 Vitest + 12 Playwright at the time)
- **Owner answers (2026-10-19):** order Electronics → Fashion → Services → Distribution → Manufacturing; manufacturing at actual cost; services with both prepaid packs and recurring invoices; distribution via a phone app with vans as warehouses.
- **Server:**
  - migration `2026_10_20_100001_create_electronics_tables`: `products.track_serials` and `warranty_months`, `serial_numbers`, `stock_movement_serials`, `serials` on sale, GRN and transfer lines, `repair_jobs` and lines, `trade_ins`, account 1180;
  - `app/Domain/Inventory/SerialRegistry` (in `StockLedger::post`);
  - `app/Domain/Electronics/{RepairService, ElectronicsSales}`;
  - serials through GRN, handheld, transfers, sales and returns;
  - `InventoryService::registerSerials`; `ElectronicsController` (`pos/serials`, `pos/repairs`).
- **Back office:**
  - Electronics → Serial numbers (history, register for stock on hand) and Repairs (progress, parts and labour, hand over);
  - Product → Serial numbers and warranty;
  - serial inputs on PO receiving and transfers;
  - role `technician`.
- **Till:**
  - `pos/src/electronics.ts`;
  - `screens/Electronics.tsx` (serial prompt, trade-in, repairs with warranty check);
  - Pay trade-in; receipt serials and warranty; handheld serial scanning.
- **Tests:** ElectronicsTest (6), SetupAndModulesTest (electronics permissions), `electronics.test.ts`, e2e `electronics.spec.ts`.
- **Docs:** electronics.md, api.md, DECISIONS 10 / 10a, CHANGELOG 0.16.0.

## Phase 9 — done (merged, PRs #13–#16)
- Grocery (batches, scale labels, markdowns), Pharmacy, Restaurant (floor, kitchen, recipes, tips) and Restaurant extras (bookings, deposits, SMS, delivery apps, waste) — see docs/grocery.md, pharmacy.md, restaurant.md.

## Phase 9d — done (291 Pest + 40 Vitest + 11 Playwright)
- **Owner answers (2026-10-18):** bookings with an optional deposit and SMS; delivery apps by webhook and manual entry; kitchen staff log waste, a manager approves above a limit.
- **Server:**
  - migration `2026_10_19_100001_create_restaurant_extras_tables`: `reservations`, `deposit_movements`, delivery fields on `dining_orders`, accounts 1240/2330/4800 keys;
  - `app/Domain/Restaurant/{ReservationService, DeliveryOrders, WasteService, SmsRelay}`;
  - `DeliveryConnector` (bolt_food, glovo, chowdeck);
  - tenders `deposit` and `aggregator`; AutoPoster `deposits`; shift cash includes deposits;
  - `erp:reservation-reminders`; SMS in `erp:relay`.
- **Back office:** Restaurant → Bookings; delivery-app channels under Online → Sales channels; `restaurant.*` settings; module 0.2.0 with `restaurant.waste`.
- **Till:**
  - `screens/RestaurantExtras.tsx` (bookings, deposit/refund, delivery order, waste);
  - floor shows booked and late tables;
  - Pay: "Use deposit" and "Paid by {app}";
  - kitchen screen: Log waste.
- **Tests:** RestaurantExtrasTest (6), `restaurant.test.ts` (bookings on the floor), e2e `restaurant-extras.spec.ts` (2).
- **Docs:** restaurant.md (bookings, delivery, waste), api.md, DECISIONS 9d, CHANGELOG 0.15.0.

## Phase 9c — done (merged, PR #15)
- Restaurant core: floor and tables, bar tabs, modifiers and courses, kitchen screens, split bills, recipes, tips and service charge — see docs/restaurant.md.

## Phase 9c — details (285 Pest + 39 Vitest + 9 Playwright at the time)
- **Owner answers (2026-10-17):**
  - tips plus an optional service charge, paid out via payroll;
  - kitchen screens with printer fallback;
  - recipes deducted when the bill is paid;
  - extras wanted: reservations, aggregators, waste log, bar tabs (bar tabs done; the rest is 9d).
- **Server:**
  - migration `2026_10_18_100001_create_restaurant_tables`: `kitchen_stations`, `dining_tables`, `modifier_groups`/`options`, `recipe_lines`, `dining_orders`/`items`; `products.station` and `modifier_group_ids`; sale tip, bill and service-line columns; `payslips.tips_minor`; account 2260;
  - `app/Domain/Restaurant/{RestaurantSetup, DiningService, DiningSales}`;
  - SaleService hooks: service line, tip, bill check and settle, recipe stock;
  - `RestaurantController` (`pos/restaurant/*`, `kds/*`); live channel `dining`;
  - tips in AutoPoster and payroll.
- **Back office:** Restaurant menu (Bills, Floor plan, Kitchen stations, Modifiers, Tips & voids); Product → Restaurant section; settings `restaurant.*`; module 0.1.0; roles `waiter` and `kitchen_staff`.
- **Till:**
  - `pos/src/restaurant.ts`;
  - `screens/Restaurant.tsx` (floor, bill, modifier picker, void);
  - `screens/Kitchen.tsx` (kitchen display mode for `kds` devices);
  - Sell: Tables (F6), paying bills, counter choices;
  - Pay: tip and even split;
  - Receipt: order number, notes, tip, offline kitchen ticket.
- **Tests:**
  - RestaurantTest (8);
  - SetupAndModulesTest (manufacturing is now the unreleased example);
  - `restaurant.test.ts`, e2e `restaurant.spec.ts` (2).
- **Docs:** restaurant.md, api.md, DECISIONS 9c, CHANGELOG 0.14.0.

## Phase 9b — done (merged, PR #14)
- Pharmacy: drug fields, patients, pharmacist PIN approval, prescriptions, warnings, controlled-drug register, NHIS CSV — see docs/pharmacy.md.

## Phase 9b — details (277 Pest + 36 Vitest + 7 Playwright at the time)
- **Server:**
  - migration `2026_10_17_100001_create_pharmacy_tables` (drug fields on products, `patient_profiles`, `drug_interactions`, `prescriptions`, `sale_lines.prescription_id`);
  - `app/Domain/Pharmacy/{PharmacyService, PharmacyReports}`;
  - in `SaleService::prescription()`: the pharmacist approval and the prescription;
  - catalog `drug` and `pharmacy`; customers carry allergies and NHIS details for pharmacy staff only.
- **Back office:**
  - Product → Medicine section; Customer → Patient details;
  - Pharmacy menu: Prescriptions, Drug interactions, Controlled-drug register (print view and NHIS CSV);
  - settings `pharmacy.*`; Pharmacy module 0.1.0; roles `pharmacist` and `pharmacy_technician`.
- **Till:** `pos/src/pharmacy.ts` (warnings, generics); prescription form before payment in Sell; `till.ts` sends `prescription`, `pharmacist_approval` and `pharmacist_offline_by`.
- **Tests:** PharmacyTest (8), SetupAndModulesTest (restaurant is now the unreleased example), `pharmacy.test.ts`, e2e `pharmacy.spec.ts`.
- **Docs:** pharmacy.md, api.md, DECISIONS 9b, CHANGELOG 0.13.0.

## Phase 9a — done (269 Pest + 33 Vitest + 6 Playwright; browser-checked)
- **Owner answers (2026-10-16):** scale labels with weight in barcode; FEFO + suggested markdowns applied by a manager; pharmacist approves POM sales (9b); restaurant table service + counter with kitchen screens (9c).
- **Core:** batches in the stock ledger — `products.track_batches`, `stock_batches` (UUID v5 ids), `stock_movements.batch_id`, `stock_batch_levels`; `StockBatches` (ensure / FEFO / latest / check); `StockLedger::withBatches`, `assignOpeningBatches` (`batch_assign`, excluded from GL); batches through GRN (+ handheld), adjustments, transfers, returns, reversals; offline expired sales flagged `expired_sold`.
- **Grocery module (0.1.0, per branch):** `app/Domain/Grocery/{MarkdownService,EslRelay}`, `App\Support\Ean13`, markdown stickers (`markdowns`, sale line `markdown_id`), scale labels on the till (`pos/src/scale.ts`), Stock → Batches & expiry, Stock → Shrink, sticker print route, settings `grocery.*`.
- **Tests:** GroceryTest (5), SetupAndModulesTest updated (grocery released), `scale.test.ts`, e2e `grocery.spec.ts`.
- **Docs:** grocery.md, api.md (grocery), DECISIONS 9a, CHANGELOG 0.12.0.

## Licensing (merged, PR #12)
- Signed activation keys, expiry with grace then read-only, daily check-in, tamper detection, watermarks — see docs/licensing.md. Dev licence valid to 2027-12-31 (dev key in `.local-secrets/license-dev.json`). Before the first customer release: production key (`license:keygen`), its public key in `config/license.php`, a licence server.

## Next
- Before a second client: third-party penetration test (pack in `docs/pentest`); GRA E-VAT verified with real credentials; training videos recorded (scripts in `docs/training`).

## Owner decisions pending
- Accountant check of the Ghana tax set-up (VAT/NHIL/GETFund rates and the payroll PAYE bands / SSNIT rates — Payroll → Tax and SSNIT rules) before go-live.
- WooCommerce/Shopify: connect a real store only with the owner's keys.

## Dev environment notes
- **Test DBs:** `erp_test` (HQ) and `erp_test_node` (branch server in NodeSyncTest).
- **Local test credentials (git-ignored):**
  - `.local-secrets/dev-owner.txt`: owner email/password/TOTP secret, cashier;
  - `.local-secrets/dev-handheld.txt`: `yaw`/`kojo` PINs.
  - TOTP codes: run `php artisan tinker` with a script using `PragmaRX\Google2FA\Google2FA::getCurrentOtp()`.
- **Browser devices:** till on `localhost:5173`; handheld on `handheld.localhost:5173`; back office on `localhost:8010/admin` (the Browser pane is small — drive Filament forms with JS `input`/`change` events if clicking is awkward). Till staff tokens expire; sign out and in again on a 401.
- **Sample data:**
  - `erp:demo-catalog`;
  - `erp:demo-purchasing`;
  - `erp:demo-sales` (fictitious customers + 5 sample promotions).
- **Processes** (`.claude/launch.json`): `server` (8010; 8000 belongs to another project), `pos` (5173), `reverb` (8080), `relay`. After `git pull`, run `migrate` and `db:seed`.
- **PHP and shells:**
  - PHP is Herd's; use script files with `php artisan tinker <file>`.
  - PowerShell double-quoted strings eat backticks and `${…}`, which breaks TS template literals; use the Edit/Write tools for code.
- **Filament 5:**
  - closures name the value `$state`, the search callback `$search`, and the option label `$value`;
  - entries use `belowContent()`;
  - use `Hidden::make()` for hidden values;
  - in tests, `flushSession()` before switching users.

## Blockers
- None.

## IT and support activity (owner separation step 5) — branch `it-activity`
- `App\Filament\Pages\ItActivity` (People & access, sort 4; support, owner account or `audit.view`): AuditEvent rows where the actor is a technical person (`technicalPeople()`: Platform level, or anyone who holds or held a role with `is_technical`) or the action matches `ItActivity::TECHNICAL` (minus personal screen preferences). Filters `who`, `when` (default 30 days); ViewAction reuses `AuditEventResource::infolist`; nav badge = last 7 days. Tests: ItActivityTest.
- Filament injects a filter's / `modifyQueryUsing`'s query **only by the parameter name `$query`**; 13 closures named `$q` got an empty query (filter ignored, or Customers "Owes money" crashed: `balance()` on null). All renamed; TableFiltersTest scans `app/Filament` so a `$q` cannot come back, and checks the customers "owing" filter.

## Confirm it's you before money leaves — branch `money-reconfirm`
- `App\Security\Reconfirm::require(actor, amountMinor, what, always)` (web actors only; session `erp.reconfirmed_at`, 5 min; `$assumeConfirmed` for tests, set in TestCase) throws `ReconfirmNeeded` (DomainException code `reconfirm`); `Erp::run` shows a persistent note with a new-tab link to `ConfirmItsYou` (authenticator via AppAuthentication::verifyCode, SignInCode send/verify, password if no authenticator or passkey; passkey via PasskeyLoginController when already signed in as the same user; audit `auth.reconfirmed`; 5 tries a minute).
- Called in SupplierPaymentService::pay (not `authorised`), ExpenseService::pay, PayrollService::pay, BankingService::transfer (banking.manage only), HrService::issueLoan; always: ReceivablesService::creditNote without goods back, SupplierService bank change, HrService::saveEmployee bank/MoMo change, ManageSettings change of `security.reconfirm_above_minor` (default 300000). Tests: ReconfirmTest.

## Notes without conflicts — branch `notes-without-conflicts`
- Per-change note files: `changes/`, `docs/state/`, `docs/decisions/` (READMEs there); `pos/scripts/notes.mjs` (`npm run notes`, `--dry`) folds them into CHANGELOG.md (under [Unreleased], grouped by kind), docs/STATE.md and docs/DECISIONS.md (appended), then deletes them. CLAUDE.md end-of-task rule changed accordingly. `docs/manual/*-Installation-Guide.pdf` untracked and git-ignored (built locally by `npm run manual`).

## Remote approvals at the till — branch `remote-approvals`
- `till_approvals` + `App\Domain\Pos\TillApprovals`:
  - `ask`
  - `decide`: web; Reconfirm is always required to approve.
  - `approveHere`: card or username plus PIN, via SupervisorApproval.
  - `cancel`, `status`, `consume`.
- `TillApproval::KINDS` maps each kind to a permission (plus a limit key where one applies):
  - return → `pos.return.no_receipt`
  - discount → `pos.discount` (limit `discount_bp`)
  - void → `pos.void` (new)
  - no_sale, drawer
  - restaurant_void → `restaurant.void`
- Approval rules:
  - lasts 10 minutes and works once;
  - same device, cashier and permission;
  - amount no more than what was asked;
  - the approver is re-checked when the till uses it.
- `SupervisorApproval::verify` accepts `{request_id}` (it calls consume) and a staff-card code in `username`.
- Till API:
  - `pos/approvals` (ask)
  - `GET pos/approvals/{id}`
  - `/here`, `/cancel`
  - `/use` (voids)
- Back office: `TillRequests` page under Sales. It refreshes every 5 s, shows only the person's branches, and has a menu badge.
- Web Push uses `minishlink/web-push`:
  - Tables: `push_subscriptions`, and `web_push_keys` (VAPID keys per tenant, private key encrypted).
  - `App\Domain\Messaging\PhonePush` is called from `Notifier::toPermission` and sends after the response (`defer`).
  - NotifyPrefs has a new `push` channel for approvals, iot and cash.
  - Browser side: `public/push-sw.js` and the `layout.push` script; the button is on TillRequests.
  - Tests read `PhonePush::$sent`.
- `DomainException` takes `data`, returned as `data` in the JSON. `discount_needs_approval` sends `limit_amount` (bp).
- Settings: `pos.void_approval` (off) and `pos.void_approval_above_minor`. Bootstrap sends `drawer.void_approval_minor` (null = off).
- Till:
  - `screens/ManagerApproval.tsx`: ask remotely, or manager is here; `spend` for voids.
  - `approve.ts`: `waitForAnswer` and the removal high-water marks.
  - Used in Drawer, ReturnScreen, Sell (discount and voids), Restaurant void and the deposit refund.
- Tests: TillApprovalsTest, approve.test.ts.

## New back office, release 1 part 1 (shell) — branch `office-shell`
- **The app.** Source in `pos/office/` (React 19, Fluent UI v9 9.75.1, icons 2.0.345, pinned exact).
  - Build config `pos/vite.office.config.ts` (root `office`, base `/office/`, output `server/public/office`, or `OFFICE_OUT_DIR`).
  - Scripts: `npm run build:office`, `npm run dev:office` (port 5175, proxies to 8010), `npm run check:office` (signs in as the dev owner, both looks × two sizes, screenshots in `.local-secrets/office-*.png`).
  - `npm run build` and `npm test` include it; `tsconfig.office.json` is referenced from `tsconfig.json`.
- **Address.** `/office`, because `/app/*` is Reverb on installed servers (Caddy `@live`).
  - Web servers hand out `/office/*` statically with a fallback to its index: Caddy (Ubuntu and Windows `handle /office/*`) and nginx (Docker `location /office/`).
  - Laravel routes `/office/{path}` (dev and tests), `/office-signin?to=` (puts `url.intended`, accepts only `/office` paths) and `/office-api/{me,menu,search,prefs}` (auth, throttle 120/min).
- **Server.** `App\Http\Controllers\Office\OfficeController` sets the Filament admin panel and reuses:
  - `Look::tabs()` for the menu (tabs → sections → groups → items, `/admin` paths);
  - `Look::quickCreate()` for Create;
  - Filament's global search;
  - `UserPrefs` with the new `office_look` (`top` | `side`, default `top`), saved through `AccessService::updateOwnProfile`.
- **Old screens inside.** `layout.embedded` (panel HEAD_END hook): when framed by the same origin, it adds `html.zx-embedded` (hides the sidebar, topbar and tab band) and posts `{type: 'zx-page', title, path}` to the parent. `ClassicPage` (iframe) follows it with `history.replaceState`; a login or logout path takes the whole window.
- **Releases and installers.** `release:build --with-pos` also runs `build:office`. The Dockerfile and Ubuntu installer build it from source when it is missing; `/office/assets/*` are cached for a year.
- **Home.**
  - Server: `App\Domain\Office\HomeData`, at `GET /office-api/home?period=&top=`. It returns:
    - reminders: `MyApprovals::items()`, numeric menu badges (big only for `WAITING_ON_SOMEONE`), stock below minimum / expired / expiring, and POs due or open;
    - KPIs: sales, receipts, average sale, stock value, open POs and their value, bought, customers owe, we owe; each with the previous comparable period and up to 12 spark buckets;
    - the top 15 items by base quantity, and a 12-month trend of sales and purchases.
  - Layout: `POST /office-api/home-layout` stores `ui_prefs.office_home` (`UserPrefs::cleanHome`: cols, panels, up to 8 tiles, meter).
  - Client:
    - `pages/HomePage.tsx`: header, Personalize, Layout, HTML5 drag by the handle, keyboard moves in each panel's ⋯ menu, and the tile picker;
    - `home/Panels.tsx`;
    - `home/charts.tsx`: SVG sparkline, gauge, donut (top 7 plus Other), time chart (one axis, 2px gaps, rounded tops), bars and tooltips;
    - `home/layout.ts` and `home/format.ts`.
  - Chart colours are the dataviz validated categorical set (`--zx-s1…8`, light and dark under `html[data-theme]`).
  - "Opened lately" is kept in the browser only (`zx-recent`).
- Tests: OfficeShellTest, `office/src/*.test.ts`.
- Next parts: the Home dashboard of tiles, then To-do, then everyone signs in to `/office`.

## New back office: To-do and sign-in landing — branch `office-todo`
- **Server:** `App\Domain\Office\TodoData`.
  - Groups:
    - till requests (`TillApprovals::mayDecide`);
    - each `MyApprovals::KINDS` (now public), with its documents listed: number, who, amount, reason, time, view or edit URL;
    - access requests (`MyApprovals::decidesAccess`, now public);
    - the review queue (count);
    - timesheets (count).
  - Endpoints: `GET /office-api/todo`, `GET /office-api/todo-count`, and `POST /office-api/till-requests/{id}/decide` `{yes, note}`.
  - The decide endpoint answers 428 `{error: reconfirm, url}` when "Confirm it's you" is needed, 403 when the person may not decide, and 422 for any other refusal.
- **Client:**
  - `pages/TodoPage.tsx`: tabs per group, inline Approve/Decline for till requests, the confirm page in a dialog iframe, then "Approve now"; refreshes every 15 s.
  - The To-do icon with a count (polled every 30 s) in both looks. In the side look it sits under Create, as in the template.
  - `ApiError.url`; 429 is shown in plain words.
- **Landing:** `UserPrefs::officeHomeUrl()`: the dashboard maps to `/office/`; any other home `/admin/x` maps to `/office/a/x`. It is used by `HomeLoginResponse` and `PasskeyLoginController`. The panel's own `homeUrl` is unchanged.
- **Classic back office:** a user menu item, "New back office".
- **Checks:**
  - `layout-check` and `manual-screens` accept landing on `/office`.
  - `layout-check` starts at `/admin` and waits for the profile's reload after Save. A fixed 600 ms lost the race and cut off the next page.
- Tests: OfficeTodoTest; OfficeShellTest (landing); PreferencesNotificationsTest (home inside the new back office).

## Staff card generator — branch `staff-cards`
- `App\Support\StaffCard`:
  - `issue(actor, users, layout)` makes new badges through `AccessService::issueBadge` and puts the codes, encrypted, in the cache (`staff-cards:{token}`, 10 min). It returns the URL of `print.staff-cards`.
  - `take(token, userId)` works once, and only for the person who made the batch.
  - `face()` builds what goes on a card: photo as a data URI, top role and its scope, and a Code 128 SVG (the `<desc>` holding the code is stripped).
- Print view: `resources/views/print/staff-cards.blade.php`. It has A4 and CR80 (`@page 85.6mm 54mm`) layouts and prints on load.
- Page `App\Filament\Pages\StaffCards` (People & access, `admin.users.manage`): bulk **Print new cards** and **Card lost**. `EditUser`'s Staff card action uses the same flow; the old modal and `StaffCard::html` are gone.
- New badge codes are `SLB1-` plus 14 characters (19 in total). Old 20-character codes keep working (they are looked up by hash).
- `pos.card_only_sign_in` (off):
  - `PosAuthService::pinLogin` with an empty PIN and a card signs the person in, and returns `offline_grant` null so the till keeps its grant.
  - With the setting off it answers `pin_required`.
  - An empty PIN with a username is also `pin_required`, and is not counted as a failed attempt.
  - `OfflineGrant` carries a signed `card_only` flag.
- Till:
  - `Login` (Setup.tsx) keeps the box until the scanner's Enter (`scanned` state), then tries the card alone, else asks for the PIN.
  - `offlineCardOnly` in offline.ts.
- Tests: StaffCardsTest, e2e/staff-card.spec.ts.

## New back office, release 3 part 2: the product form — branch `office-product-form`
- **Server:** `App\Domain\Office\ProductForm`.
  - `form(?Product)` gives values, choices, `sections`, `base_unit_locked` (stock has moved), the pricing note and the AI availability.
  - `save()` maps the values to `CatalogService::saveProduct`. Only the sections in use are sent, so a hidden module's fields are never cleared. Prices are sent only with `pricing.manage` for the product's industry. The base unit is not sent once stock has moved. The NHIS price goes to minor units.
- **Routes (ProductsController):**
  - `GET products/form`, `products/{id}/form`
  - `POST products`, `products/{id}` (save)
  - `POST products/quick-add` (category, brand or unit, via `QuickCreate::existing` and `saveSimple`)
  - `GET products/ingredients`
  - `POST products/{id}/describe` (ProductWriter)
- **Client:**
  - `pages/ProductFormPage.tsx`.
  - `form/Fields.tsx`: Choose (type-to-narrow plus "+"), ChooseMany, Tags (scan, then Enter), TextField, LongText, Toggle. Each field may shrink to its grid column.
  - Routes `/office/products/new` and `/office/products/{id}/edit`.
  - `REBUILT` maps `/admin/products/create` and `/admin/products/{uuid}/edit` to them; **Classic form** links to the old one.
- **office-check:** Edit opens the form, typing keeps its place, screenshots of units and prices, then Cancel.
- **Tests:** OfficeProductsTest (12).
- **Next in release 3:** stock on hand, stock movements, adjustments, counts, transfers and requests.

## New back office, release 3 (products and stock) part 1: Products — branch `office-products`
- **Server:** `App\Domain\Office\ProductsScreen`.
  - `filtered()` / `list()`: q (SKU, name, shelf, or an exact barcode); industry (`shared` for shared items); category; active; schedule (`none` = not a medicine); stock=`out`; sort name/sku.
  - The on-hand figure is a subquery over `stock_levels` in the warehouses the person may see (`StockLevelResource::warehouseIds`, and none without `stock.view`); `stock_shown` says whether it is shown.
  - `options()`: filters, `can` flags, `links` (classic create/import pages), and the actions' choices.
  - `show()`: facts, medicine, units, prices, `pricing_note` and `below_cost` (only with `pricing.manage`), stock per warehouse, batches with stock (`stock_batch_levels`), and the last 15 movements.
- **Controller:** `Office\ProductsController`.
  - `index`, `options`, `show`.
  - `labels` (`Labels::giveBarcodes` and `prepare`, returning the URL).
  - `bulk`: move, schedule, batches and industry go through CatalogService in one transaction; unit goes through `ProductResource::changeUnit` per product (a refused product is listed, not failed).
  - `hand-off` (session `price_list.products` / `stock_cost_run.products`, returning the classic page) and `batches-all`.
  - Products are picked as `ids[]` (≤ 5000) or `match` (the list filters), always inside `IndustryContext::productScope`.
- **Client:**
  - `pages/ProductsPage.tsx` (tick boxes, "Tick all N that match", the actions bar), `pages/ProductPage.tsx` and `pages/ProductActions.tsx` (one dialog per action).
  - `DataTable` gains optional `selected`/`onSelect`.
  - `REBUILT` maps `/admin/products` to `/office/products` and carries `tableSearch` over as `q`. `/admin/products/{id}/edit` and `/create` stay classic (framed).
- **office-check:** a Products step (rows, tick, the Print labels form, open a product). The framed-page example is now Stock on hand.
- **Tests:** OfficeProductsTest (8), paths.test.
- **Next in release 3:** the product form itself (create/edit with its module sections), then stock on hand, stock movements, adjustments, counts, transfers and requests.

## New back office, release 2: Till sales — branch `office-sales`
- **Server:** `App\Domain\Office\SalesScreen`.
  - `list`: q, branch, period, from, to, teller, `methods[]`, min, max, kind, sort, dir, page, per; it also returns totals and the top 4 ways of paying.
  - `options`; `show`, with `actions.save_customer` following the classic rule.
  - Routes `/office-api/sales`, `/office-api/sales/options`, `/office-api/sales/{id}` and `POST /office-api/sales/{id}/save-customer`, all through `App\Http\Controllers\Office\SalesController`. Scope is `sales.view` with `Erp::branchIds`.
- **Client:**
  - `list/query.ts`: the list state in the address (`useQueryParams`; `name[]` for arrays; any filter change goes back to page 1).
  - `list/DataTable.tsx`: sortable Fluent table and Pager.
  - `pages/SalesPage.tsx` and `pages/SalePage.tsx`.
  - `paths.ts`:
    - `REBUILT` maps `/admin/sales[/{id}]` to `/office/sales[/{id}]`;
    - `classicPathFor()` gives the framed old version;
    - `adminEquivalent()` marks the menu area and the star;
    - `followFrame` keeps the `/office/a/…` form for framed pages.
- **Request limits:** every `throttle:N,M` now has its own name (third value).
  - Laravel keys plain limits by user id, or by IP for guests, so all routes shared one counter.
  - `RouteLimitsTest` scans every route (the Livewire library's upload route is excepted) and reproduces the favourite case; with the old routes it got 429.
- **Next:** Shifts (and the till drawer), then products and stock.

## New back office, release 2: Till shifts and Till drawer — branch `office-shifts`
- **Server:** `App\Domain\Office\ShiftsScreen`.
  - `shifts`: status, branch, teller, period, from, to, os_min, os_max (the corrected over/short via a subquery on `shift_count_corrections.corrected_at`), vault_waiting, sort `opened_at`/`over_short`.
  - `shift`: `ShiftResource::reportContent` gives the tiles, facts and sheets; plus actions report, close, correct, count_vault.
  - `drawer`: kind, branch, person, dates; totals per kind.
  - `options`.
  - It reuses ShiftResource's public helpers (`takings` via ShiftService, `sellers`, `leftOpen`, `drawerSummary`, `otherSummary`), so the figures are identical to the classic screen's.
- **Routes:** `/office-api/shifts`, `/shifts/options`, `/shifts/{id}`, `/shifts/{id}/report` (PDF through Exporter), `POST /shifts/{id}/close` and `/correct` (ShiftService `closeFromOffice` and `correctCount`), and `/drawer`, all through `Office\ShiftsController`. Scope: `sales.view` and branch; the actions need `cash.setup`, as before.
- **Client:**
  - `pages/ShiftsPage.tsx`, `ShiftPage.tsx` (the report's tiles and tables, and the count dialog) and `DrawerPage.tsx`.
  - New shared pieces: `list/useList.ts` (a request replaced by a newer one is cancelled) and `list/ListParts.tsx` (PageHead with Classic version, PeriodButtons, Cards, `when`, `overShortColour`).
  - `REBUILT` adds `/admin/shifts` → `/office/shifts` and `/admin/till-drawer-events` → `/office/drawer`.
- **Not rebuilt yet:** the manager's vault count (denominations form). It links to the classic screen.
- Tests: OfficeShiftsTest (5).

## New back office, release 2 finished: the vault count — branch `office-vault-count`
- **Server:** `POST /office-api/shifts/{id}/count-vault` (`Office\ShiftsController::countVault`).
  - Takes `denoms` (key → whole count, keys from `CashControl::denominations`) or `amount`.
  - Calls `TellerVaults::check` in one transaction and returns `{status: recount|checked, shift}`.
  - AccessDenied gives 403 and DomainException gives 422 (e.g. a third count, or an unknown note).
  - `ShiftsScreen::shift` now also returns `denominations` (key, label, value, note/coin) and `vault_recounts`.
- **Client:** `pages/VaultCount.tsx` (the dialog and `countTotal`), opened from `ShiftPage`. The classic link for the vault count is gone.
- **Tests:** OfficeVaultCountTest (2) and VaultCount.test.ts (2).
- **Browser check:** `office-check.mjs` changes the shift answer in the browser only (to offer `count_vault`), fills two boxes, and expects the total; nothing is saved.
- **Dev only:** `php artisan serve` cannot serve a deep `/office/…` address on reload (404).
  - PHP's built-in server takes `public/office/index.html` as the script and `/shifts` as PATH_INFO, so Laravel sees the wrong path.
  - The installed servers (Caddy, nginx, Docker) use try_files and are fine. In dev, open `/office/` and click through.
- **Release 2 is complete** (sales, shifts, drawer, vault count). Next: release 3, products and stock.

## New back office, release 3 part 4a: stock adjustments — branch `office-adjustments`
- **Server:**
  - `App\Domain\Office\AdjustmentsScreen`:
    - `filtered`, `sorted` and `rowOf` (on `StockAdjustmentResource::getEloquentQuery`); `list` (status counts select only `status`, because the screen's query carries `withCount('lines')`); `options` (import and supplier-invoice links).
    - `show`: `lineRows`, gross-based `over_limit`, photos, actions.
    - `form` and `save` (`StockAdjustmentService::saveDraft`).
  - `Office\AdjustmentsController`: index, options, show, form, save, `action` (submit, post, reopen, cancel), `voucher` (`StockAdjustmentResource::voucher`), `photo` (stores to the local disk under `stock-photos/`).
  - Shared for the documents still to come:
    - `GET stock/units?q=` (`StockScreen::units`, as `Fields::productUnit`).
    - `GET stock/unit-stock?unit=&warehouse=&batch=` (`Fields::stockOf`, limited to warehouses the person may see).
  - `ListExport` gains `adjustments`.
- **Client:**
  - `pages/AdjustmentsPage.tsx`, `AdjustmentPage.tsx` (Confirm dialog for each action), `AdjustmentFormPage.tsx` (`LineRow` fetches the unit's stock live; `lineEffect` and `alsoOn` are tested).
  - `form/UnitPicker.tsx` (reusable).
  - `download()` lives in `list/ExportMenu.tsx`.
  - `REBUILT` maps the list, `/create`, `/{uuid}` and `/{uuid}/edit`.
- **office-check:** the list, the form (pick a product: Available and After show), one adjustment drawn from an answer made up in the browser (nothing saved), and Stock counts as the framed example.
- **Tests:** OfficeAdjustmentsTest (4) and AdjustmentFormPage.test.
- **Next:** stock counts, then transfers and requests.

## New back office, release 3 part 4b: stock counts — branch `office-counts`
- **Server:**
  - `App\Domain\Office\CountsScreen`:
    - `filtered`, `sorted` and `rowOf` on `StockCountResource::getEloquentQuery` plus `withCount('lines')`; `list` (status counts with `select('status')`).
    - `options`: the warehouses one may count in, with their bins when they use bins.
    - `show`: lines ordered by id (UUIDv7, so in counting order); expected and difference only when `StockCountResource::showsExpected`; bins to choose from when the warehouse uses bins and the count is not for one bin; actions.
  - `Office\CountsController`: index, options, show, `start`, `record` (items; a refused line says its number), `action` (submit, post, cancel; post returns `posted_lines`), `sheet` (the stock_count importer's export rows, as ViewStockCount).
  - `ListExport` gains `counts`. `StockScreen::units` now also returns `product_id`.
- **Client:**
  - `pages/CountsPage.tsx` (Start dialog) and `CountPage.tsx` (EnterCounts dialog with `UnitPicker` rows; `repeated` and `diffColour` are tested; Confirm for submit, post and cancel).
  - `REBUILT` maps `/admin/stock-counts` and `/{uuid}`.
- **office-check:** the list, the Start dialog, a real count's lines, and a count drawn from a made-up answer with Enter counts open (nothing saved). The framed example is now Transfers.
- **Tests:** OfficeCountsTest (3) and CountPage.test.
- **Next:** transfers, then stock requests.

## New back office: Export on the rebuilt lists — branch `office-export`
- **Server:**
  - Each screen class now exposes its list as a filtered query, a sorted query and one row:
    - SalesScreen: `filtered`, `order`, `sorted`, `rowOf`.
    - ShiftsScreen: `shiftsFiltered`, `shiftsSorted`, `row`, `drawerFiltered`, `drawerSorted`, `drawerRow`.
    - ProductsScreen: `filtered`, `sorted`, `rowOf`, `stockShown`.
    - StockScreen: `levelsFiltered`, `levelsSorted`, `levelRow`, `movementsFiltered`, `movementsSorted`, `movementRow`.
  - The lists use these too, so screen and file cannot differ.
  - `App\Domain\Office\ListExport::sheet($list, $params)` gives the Exporter sheet (headings as on screen, money with currency, local times) and the filters as text.
  - `GET /office-api/export/{list}?format=xlsx|csv|pdf&…` (`Office\ExportController`) checks the screen's own view permission. A PDF over `Exporter::PDF_ROW_LIMIT` is refused with a 422 and an explanation.
- **Client:**
  - `list/ExportMenu.tsx`: fetches the file (so a refusal shows as a dialog, not a broken download) and saves it under the server's file name. PDF is greyed out over 800 rows.
  - It is on all six rebuilt lists.
- **office-check:** Stock ledger → Export → CSV must give a file with the ledger's columns.
- **Tests:** OfficeExportTest (3), ExportMenu.test.
- **From now on**, every rebuilt list adds its case to `ListExport` and puts `<ExportMenu>` in its toolbar.

## New back office, release 3 part 5: stock requests (branch `office-requests`)
- **Server:**
  - `App\Domain\Office\RequestsScreen`:
    - `filtered`, `sorted` and `rowOf` on `StockRequestResource::getEloquentQuery` with `withCount('lines')`. Filters: `from_wh` (asked of), `to_wh` (for), `cross`, and `waiting`.
    - `waitingOnMe()` is the menu badge's rule in SQL (send / supplier approval / requester approval by branch), used both for the `waiting` filter and for the card.
    - `show`: facts, the transfer, the lines (asked and sent), and actions with the approval text.
    - `form`, `stock` ("You have" / "They have": any warehouse, as the current form), `ownProducts` (between industries, the supplier's catalogue), and `request`.
  - `Office\RequestsController`:
    - index, options, show, form, stock, save.
    - `products`: only for someone who may send the request now.
    - `action`: approve; supply with `lines[line_id] = {qty, send_product_id}`; reject or cancel with a reason.
  - `ListExport` gains `requests`.
- **Client:**
  - `pages/RequestsPage.tsx`.
  - `RequestPage.tsx`: the Send dialog with an own-product search per line between industries, and `nextStep`.
  - `RequestFormPage.tsx`.
  - `REBUILT` maps the list, `/create` and `/{uuid}`. There is no edit page: a request is cancelled and asked again.
- **office-check:**
  - Covers the list, a real request (if any), and the form ("You have" / "They have" shown).
  - Also checks Send on a request between industries, drawn from a made-up answer (nothing saved).
  - **Waybills** is now the framed example.
- **Tests:** OfficeRequestsTest (3).
- **Next:** release 4, customers and invoices.

## New back office, release 3 part 3: stock on hand and the stock ledger — branch `office-stock`
- **Server:** `App\Domain\Office\StockScreen`.
  - It uses the current screens' own queries (`StockLevelResource::getEloquentQuery` and `StockMovementResource::getEloquentQuery`), so warehouse and industry scope are identical to the current screens.
  - `levels()`: q (SKU, name or exact barcode); warehouse; category; level (in, out, negative); sort product, on_hand or updated_at. Counts come from FILTER aggregates.
  - `movements()`: q; product id; period or from/to; types[]; warehouses[]; categories[]; brands[]; by.
  - `find()`: products that track stock, with their units, for the adjustment form.
- **Controller:** `Office\StockController`.
  - `GET stock` (with `/options`, `/find`), `GET stock/sheet` (the stock sheet, ported from ListStockLevels), `POST stock/adjust` (`InventoryService::adjust`).
  - `GET stock/movements` (with `/options`).
- **Client:**
  - `pages/StockPage.tsx` (Filters; the StockSheet and Adjust dialogs) and `pages/MovementsPage.tsx` (multi-select filters).
  - The product page links to `/office/stock/movements?product=…`.
  - `REBUILT` maps `/admin/stock-levels` (carrying `tableSearch` over as `q`) and `/admin/stock-movements`.
- **office-check:** steps for both lists, plus opening the adjustment form. The framed-page example is now Stock adjustments.
- **Tests:** OfficeStockTest (5).
- **Gap found:** the rebuilt lists (sales, shifts, drawer, products, stock) have no **Export** yet. The current tables all get one from `TableExport::group()` (AppServiceProvider). To do: one shared export for the rebuilt lists.
- **Next in release 3:** stock adjustments, counts, transfers and requests.

## New back office, release 3 part 4c: transfers — branch `office-transfers`
- **Server:**
  - `App\Domain\Office\TransfersScreen`:
    - `filtered`, `sorted` and `rowOf` on `StockTransferResource::getEloquentQuery` plus `withCount('lines')`; the filters `from_wh` and `to_wh` (not from/to, which mean dates in the export description) and `difference`.
    - `list`: counts by status, and `to_receive` (in transit to the person's branches, as the menu badge).
    - `show`: lines sent and received; bins when the receiving warehouse uses them; actions plus the print and waybill links.
    - `form` and `save` (`TransferService::saveDraft`).
  - `Office\TransfersController`: index, options, show, form, save, `action` (dispatch; receive with `received[line_id]`, `to_bin_id` and `note`; cancel with a reason).
  - `ListExport` gains `transfers`.
- **Client:**
  - `pages/TransfersPage.tsx`, `TransferPage.tsx` (the Receive dialog is filled in with what was sent and flags a difference) and `TransferFormPage.tsx` (live stock to send from `stock/unit-stock`; `repeated` from CountPage for duplicate lines).
  - `REBUILT` maps the list, `/create`, `/{uuid}` and `/{uuid}/edit`.
- **office-check:** the list, a real transfer, the form (a product shows its stock to send), and Receive on a transfer drawn from a made-up answer (nothing saved). Stock requests is the framed example; its Recent and favourite link is matched with `/request/i`.
- **Tests:** OfficeTransfersTest (2).
- **Next:** stock requests, the last part of release 3.

## Installer keeps the domain on updates (branch `installer-keep-domain`)
- `installer/ubuntu/install.sh`: without `--domain` (and not `--ci`), an update reads the host of `APP_URL` in the existing `server/.env`; a name (not an IP, not localhost) becomes `DOMAIN`, and `EMAIL` comes from the `email` line of `/etc/caddy/Caddyfile` unless given. New flag `--no-domain` skips this.
- Manual chapter 12 (updates) says so.

## New back office, release 4 part 1: customers (branch `office-customers`)
- **Server:**
  - `App\Domain\Office\CustomersScreen`:
    - `filtered`, `sorted` and `rowOf` on `CustomerResource::getEloquentQuery` (industry scope). Filters: `q` (also the normalised phone), `type`, `owing`, `credit`, `show` ('' in use, `archived`, `all`). Sorts: name, code, balance.
    - `list` cards: total, owing, owed, credit, hold.
    - `show`: facts, account (balance, overdue, limit, available, terms), open items with a link (invoice or sale), patient facts, and `actions` carrying what each dialog needs (branches and methods for a payment, the current credit, the patient's values, CRM types and people, archive blockers).
    - `form` / `toDomain`: the current form's fields; industry only when the person has more than one; credit only when adding, at head office.
  - `Office\CustomersController`: index, options, show, form, save, and `action` (pay, credit, opening, patient, follow_up, archive, restore), each through its service.
  - `ListExport` gains `customers`.
  - `PharmacyService::savePatient` now checks `pharmacy.patients` anywhere (was company-wide only).
- **Client:** `pages/CustomersPage.tsx`, `CustomerPage.tsx` (dialogs: Pay, Statement, Credit, Opening, Patient, FollowUp, Archive, Restore), `CustomerFormPage.tsx`. `REBUILT` maps the list (a search carries over), `/create`, `/{uuid}` and `/{uuid}/edit`.
- **office-check:** the list, a customer, the Record payment, Credit and Statement dialogs, and the add form (Save turns on once the name and industry are in; nothing saved).
- **Tests:** OfficeCustomersTest (4).
- **Next:** release 4 part 2, invoices.

## New back office, release 5 part 4: direct purchases (branch `office-direct-purchases`)
- **Server:** `App\Domain\Office\DirectPurchasesScreen` (`filtered` / `sorted` / `rowOf` on `DirectPurchaseResource::getEloquentQuery`: q on number, invoice, supplier; status; settlement; cards posted, waiting, drafts; `show` with `whyNotPost`, `warnings`, lines with margin, links; `form` / `toDomain`; `lineValues` / `sellUnits` for a line's unit, factor, batch flag and sell units). `Office\DirectPurchasesController`: index, options, show, form, units, unit, save (attachments only the purchase's own or uploaded by this person in this session), upload, scan (`InvoiceScanner::scanPurchase`), page (an attachment by number), addProduct (`CatalogService::saveProduct`, as the current form), `action` (submit, post, cancel). `ListExport` gains `direct-purchases`.
- **Client:** `pages/DirectPurchasesPage.tsx`, `DirectPurchasePage.tsx`, `DirectPurchaseFormPage.tsx` (Scan and Add product dialogs; the margin / short-dated check worked out on the page as the current form does). `REBUILT` maps the list, `/create`, `/{uuid}`, `/{uuid}/edit`.
- **office-check:** the list, a purchase (when the dev data has one), the form with one line filled (product search, units, margin shown) and the Scan dialog; nothing saved.
- **Tests:** OfficeDirectPurchasesTest (4).
- **Next:** release 5 part 5, invoices from suppliers and consignment to pay.

## New back office, release 6 part 1: expense claims (branch `office-expense-claims`)
- **Release 6 plan:** (1) expense claims, (2) supplier bills, (3) supplier payments and aged payables, (4) withholding tax. The rest of Finance (journals, budgets, month-end, chart of accounts, bank & cash, money moved, fixed assets, accounting exports, GRA E-VAT) goes with the later releases (reports, settings and admin).
- **Server:** `App\Domain\Office\ExpenseClaimsScreen` (`filtered` / `sorted` / `rowOf` on `ExpenseClaimResource::getEloquentQuery`: q on number, description, claimant, payee; status; mine; cards waiting (not one's own, for approvers) and to pay; `show` with approve / reject (not one's own) and pay (money accounts, petty cash by default); `form`). `Office\ExpenseClaimsController`: index, options, show, form, save (multipart with the receipt; the file is deleted if the claim is refused), `action` (approve, reject, pay; `ReconfirmNeeded` → 428). `ListExport` gains `expense-claims`.
- **Client:** `pages/ExpenseClaimsPage.tsx`, `ExpenseClaimPage.tsx` (Pay opens Confirm it's you when asked), `ExpenseClaimFormPage.tsx`. `REBUILT` maps `/admin/expense-claims`, `/create`, `/{uuid}`.
- **office-check:** the list, a claim (when there is one), and the New claim form (Submit off while empty).
- **Tests:** OfficeExpenseClaimsTest (3).
- **Next:** release 6 part 2, supplier bills.

## New back office, release 5 part 3: goods received (branch `office-goods-received`, stacked on `office-purchase-orders`)
- **Server:** `App\Domain\Office\GoodsReceiptsScreen` (`filtered` / `sorted` / `rowOf` on `GoodsReceiptResource::getEloquentQuery`: q on number, delivery note, supplier, order; status; warehouse; cards value posted and held; `show` with lines, product ids for labels, and actions accept / refuse / reverse for `stock.receive.approve`, labels, waybill view-or-create). `Office\GoodsReceiptsController`: index, options, show, `action` through `GoodsReceiptService`. `ListExport` gains `goods-receipts`.
- **Client:** `pages/GoodsReceiptsPage.tsx`, `GoodsReceiptPage.tsx` (Print labels opens the Products page's `ProductAction` labels dialog with the note's products). `REBUILT` maps `/admin/goods-receipts` (a search carries over; the purchase order's "Goods received" lands here) and `/{uuid}`, to `/office/goods-received`.
- **office-check:** the list, a note, and the labels dialog (nothing made).
- **Tests:** OfficeGoodsReceiptsTest (3).
- **Next:** release 5 part 4, direct purchases.

## New back office, release 4 part 2: invoices (branch `office-invoices`)
- **Server:**
  - `App\Domain\Office\InvoicesScreen`:
    - `filtered`, `sorted` and `rowOf` on `InvoiceResource::getEloquentQuery` (branches with `sales.orders.view` or `receivables.view`), with `open_minor` as a subselect (the invoice's ledger entry less its allocations, as `CustomerLedger::openItems`). Filters: `q` (number, customer, reference), `status`, `owed`, `overdue`, `period`, `from`, `to`, `min`, `max`. Sorts: issued_on, due_on, number, total_minor, open_minor.
    - `list` cards: count, sum, open, overdue.
    - `show`: details, lines, tax breakdown, `settled` (allocations joined to the ledger), `credit_notes`, and `actions` (print path; credit with the warehouses of `sales.deliver`, when posted and `receivables.credit_note` at its branch).
  - `Office\InvoicesController`: index, options, show, `credit` (through `ReceivablesService::creditNote`; `ReconfirmNeeded` → 428 with the Confirm it's you address).
  - `ListExport` gains `invoices`.
- **Client:** `pages/InvoicesPage.tsx`, `pages/InvoicePage.tsx` (Credit note dialog), `form/ConfirmItsYou.tsx` (shared; To-do uses it too). `REBUILT` maps `/admin/invoices` (a search carries over) and `/admin/invoices/{uuid}`, so the customer's open items open the rebuilt invoice.
- **office-check:** the list, an invoice, the Credit note dialog (Issue stays off without a reason; nothing issued).
- **Tests:** OfficeInvoicesTest (3).
- **Next:** release 5, purchasing.

## New back office, release 5 part 2: purchase orders (branch `office-purchase-orders`, stacked on `office-suppliers`)
- **Server:**
  - `App\Domain\Office\PurchaseOrdersScreen`: `filtered` / `sorted` / `rowOf` on `PurchaseOrderResource::getEloquentQuery` (status[] multi, supplier, warehouse, q on number and supplier name); `list` cards (sum of non-drafts, waiting, open); `show` with each action's data (send channels, confirm-delivered service lines, receive lines with batched/serialised and bins); `form` / `toDomain` (stock lines carry the unit, service lines the account, description, unit, department, project); `lineInfo` (pack rule and stock in the store).
  - `Office\PurchaseOrdersController`: index, options, show, form, units (buying units, as the supplier form), lineInfo, packCode (`Gs1::parse`), addSupplier (QuickCreate's duplicate check, then `SupplierService`), save, `action` (submit, approve, reject, send, copy, confirm_delivered, receive, close_short, cancel), `import` (multipart; a list is deleted after reading, a pro-forma kept with the AI record).
  - `ListExport` gains `purchase-orders`.
- **Client:** `pages/PurchaseOrdersPage.tsx` (with Order from a file), `PurchaseOrderPage.tsx` (dialogs: Confirm, Reason, Send, ConfirmDelivered, Receive), `PurchaseOrderFormPage.tsx` (lines, add-supplier dialog). `REBUILT` maps the list, `/create`, `/{uuid}`, `/{uuid}/edit`.
- **office-check:** the list, an order, and the new-order form (Save off while empty; a service line asks "What"; nothing saved).
- **Tests:** OfficePurchaseOrdersTest (4).
- **Next:** release 5 part 3, goods received.

## New back office, release 5 part 6: reorder levels, what to order, suggested levels (branch `office-reorder`, stacked on `office-supplier-invoices`)
- **Server:** `App\Domain\Office\ReorderScreen` (rules list on `ReorderRuleResource::getEloquentQuery` with the page's buying units and stock worked out once; product search and units with the buying unit chosen; rule form in base units; `suggestions` from `ReorderService::suggestions` with the buyer's changes applied by `ReorderService::change`; line choices; suggested levels). `Office\ReorderController`: rules, options, products, units, ruleForm, saveRule (one store or every store, figures converted to base units), useDefault; what-to-order options, suggestions (POST with the changes), line, levels, moves, drafts; suggested, recalculate, accept (only stores the person sets levels for). `ListExport` gains `reorder-rules`.
- **`Fields::qty`** accepts quantities with more than three decimals when the extra digits are zeros (unit factors), and shows a true fraction as it is.
- **Client:** `pages/ReorderLevelsPage.tsx`, `WhatToOrderPage.tsx` (changes held in the page and sent with each load and with Create draft purchase orders; client-side paging), `SuggestedLevelsPage.tsx`. `REBUILT` maps `/admin/reorder-rules`, `/admin/reorder-suggestions`, `/admin/suggested-levels`.
- **office-check:** all three open from the Purchasing menu and load (Suggested levels skipped when smart levels are off); the Own figure dialog.
- **Tests:** OfficeReorderTest (4).
- **Next:** release 6, expenses.

## New back office, release 6 part 2: supplier bills (branch `office-supplier-bills`, stacked on `office-expense-claims`)
- **Server:** `App\Domain\Office\SupplierBillsScreen` (`filtered` / `sorted` / `rowOf` on `SupplierBillResource::getEloquentQuery`: q on number, their invoice, supplier; status; supplier; cards posted and waiting; `show` with lines and approve / reject for `payables.approve`, not one's own; `form(scan, invoice)` filled from an `AiDocument` form with `InvoiceScanner::checks`, or from a `SupplierInvoice`; `billable` with each received line's goods received note, from `SupplierBillResource::billableLines` / `billableOrderLines`). `Office\SupplierBillsController`: index, options, show, form, billable, addSupplier (QuickCreate's duplicate check, `SupplierService`), scan (`InvoiceScanner::scan`), save (`BillService::create` with `SupplierBillResource::toDomain`, then `InvoiceScanner::used` and `SupplierPortal::markEntered`), `action` (approve, reject). `ListExport` gains `supplier-bills`.
- **Client:** `pages/SupplierBillsPage.tsx` (Scan an invoice), `SupplierBillPage.tsx`, `SupplierBillFormPage.tsx` (reads `scan` / `invoice` from the address). `REBUILT` maps `/admin/supplier-bills`, `/create` (with `scan` or `invoice` carried over, so the buttons on Invoices from suppliers land here) and `/{uuid}`.
- **office-check:** the list, a bill, and Enter a bill with a supplier chosen (what is still to bill shows; nothing saved).
- **Tests:** OfficeSupplierBillsTest (4).
- **Next:** release 6 part 3, supplier payments and aged payables.

## New back office, release 5 part 5: invoices from suppliers and consignment to pay (branch `office-supplier-invoices`, stacked on `office-direct-purchases`)
- **Server:** `App\Domain\Office\SupplierInvoicesScreen` (`filtered` on `SupplierInvoiceResource::getEloquentQuery`: q on their invoice number or supplier; status '' = To enter, `all`, or a status; `rowOf` with the actions open / read / enter / mark / reject; `bills` for Mark entered; `consignment` from `ConsignmentService::owed`). `Office\SupplierInvoicesController`: index, options, bills, `action` (read → `InvoiceScanner::scan`, answering where the draft bill opens; mark → `SupplierPortal::markEntered`; reject → `SupplierPortal::reject`), consignment, settle (`ConsignmentService::settle`).
- **Client:** `pages/SupplierInvoicesPage.tsx` (a row opens a dialog with its buttons), `ConsignmentPage.tsx` (table and Settle). `REBUILT` maps `/admin/supplier-invoices` and `/admin/consignment-to-pay`.
- **office-check:** both open from the Purchasing menu and show their list (waits until loaded).
- **Tests:** OfficeSupplierInvoicesTest (3).
- **Next:** release 5 part 6, reorder levels, what to order and suggested levels.

## New back office, release 6 part 3: supplier payments and aged payables (branch `office-supplier-payments`, stacked on `office-supplier-bills`)
- **Server:** `App\Domain\Office\SupplierPaymentsScreen` (`filtered` / `sorted` / `rowOf` on `SupplierPaymentResource::getEloquentQuery`: q on number, reference, supplier; method; supplier; cards settled and WHT; `payForm`; `whtPreview` as the current dialog's; `aging` from `SupplierLedger::aging` with totals). `Office\SupplierPaymentsController`: index, options, aging, preview, pay (`SupplierPaymentService::pay`; `ReconfirmNeeded` → 428). `ListExport` gains `supplier-payments`.
- **Client:** `pages/PaySupplier.tsx` (shared dialog: preview as typed, Confirm it's you), `SupplierPaymentsPage.tsx`, `AgedPayablesPage.tsx`. `REBUILT` maps `/admin/supplier-payments` and `/admin/aged-payables`.
- **office-check:** both open from the Finance menu; the Pay a supplier dialog with a supplier and amount (nothing paid).
- **Tests:** OfficeSupplierPaymentsTest (3).
- **Next:** release 6 part 4, withholding tax.

## New back office, release 5 part 1: suppliers (branch `office-suppliers`)
- **Server:**
  - `App\Domain\Office\SuppliersScreen`:
    - `filtered`, `sorted` and `rowOf` on `SupplierResource::getEloquentQuery`. Filters: `q` (code, name, phone, email, contact), `status`, `unverified`, `owed` (payables people at head office), `show`. Sorts: name, code, owed. Rows carry the onboarding gaps (or the block reason), the scorecard grade and `bank_unchecked`.
    - `show`: facts, bank (shown to people who manage or approve suppliers; others see "On file"), products, documents (with per-row verify and remove), scorecard, and `actions`.
    - `form` / `toDomain` (with the products), and `units` (buying units of any active product, as the current form's product field).
  - `Office\SuppliersController`: index, options, show, form, units, save, `action` (approve, block, unblock, verify_bank, portal, opening, archive, restore), `addDocument` (multipart, file kept only when the document is saved), `document` (verify, remove), `documentFile`. `ReconfirmNeeded` → 428.
  - `ListExport` gains `suppliers`.
- **Client:** `pages/SuppliersPage.tsx`, `SupplierPage.tsx`, `SupplierFormPage.tsx`; `form/Ask.tsx` (the dialog from CustomerPage, now shared); `UnitPicker` takes a `search` source. `REBUILT` maps `/admin/suppliers` (a search carries over), `/create`, and `/{uuid}/edit` (to the supplier's page, as the classic screen has no view page).
- **office-check:** the list, a supplier, the Scorecard dialog, and the add form (Save off while a product line is empty; nothing saved).
- **Tests:** OfficeSuppliersTest (5).
- **Next:** release 5 part 2, purchase orders.

## /office and /pos redirect loop fixed (branch `fix-slash-redirects`)
- `routes/web.php`: `/office` and `/pos` redirect with `redirect()->away(<full address>/office/)`; `OfficeController::signIn` likewise for a signed-in person.
- `SlashRedirectTest` (2).

## Dev preview deep links (branch `dev-preview-deep-links`)
- `server/server.php` is our router for `php artisan serve` (Laravel uses it instead of its own when present). It sends any address that is not a real file to `/index.php`, then hands over to Laravel's own router.
- A running preview keeps the router it started with: restart "ERP preview" after pulling this.

## New back office, release 8 part 3: bank & cash, reconciliation, money moved (branch `office-banking`, stacked on `office-accounts`)
- **Server:** `App\Domain\Office\BankingScreen` (accounts, forms, reconciliation data, money moved list); `Office\BankingController` through `BankingService` (save account, import, transfer, match, auto, clear as earlier, post from statement, ignore, unmatch) and `ArchiveService`. Import takes the CSV as a multipart upload with the column names.
- **Client:** `pages/BankAccountsPage.tsx` (with the account, import and archive dialogs), `pages/ReconcilePage.tsx`, `pages/MoneyMovedPage.tsx`, `pages/MoveMoney.tsx` (shared dialog). `/admin/bank-accounts`, `/admin/bank-reconciliation?bank=…` and `/admin/money-transfers` map to `/office/bank-accounts`, `/office/bank-accounts/{id}/reconcile`, `/office/money-moved`.
- **Tests:** `OfficeBankingTest`. office-check opens Bank & cash and Money moved, and Reconcile when the data has a bank account (the demo data has none, so Reconcile was not seen on screen).
- **Next:** release 8 part 4, fixed assets.

## New back office, release 7 part 4b: Batches & expiry (branch `office-batches`, stacked on `office-stock-reports`)
- **Server:** `App\Domain\Office\BatchesScreen` uses the current page's queries (`BatchesExpiry` as a plain object) and the same services (`MarkdownService` apply/withdraw, `InventoryService::correctBatch`, `StockAdjustmentService` for Add or move a batch). `Office\BatchesController` checks the store is one the person may see before any action.
- **Client:** `pages/BatchesPage.tsx` (Correct expiry and Add or move a batch dialogs). `/admin/batches-expiry` maps to `/office/batches`. Grocery and Pharmacy → Markdowns still open the classic page (they move with the industry pages).
- **Tests:** `OfficeBatchesTest`. office-check opens it from the Stock menu.
- **Next:** release 7 part 4c, Returns.

## New back office, release 8 part 2: chart of accounts, month-end, budgets (branch `office-accounts`, stacked on `office-journals`)
- **Server:** `App\Domain\Office\BooksScreen` (accounts, account form with the next free code by type and by heading, periods with what blocks closing, budgets and Spread); `Office\BooksController` through `AccountService`, `ArchiveService`, `PeriodService`, `GeneralLedger::period` (set up a year) and `BudgetService`.
- **Client:** `pages/AccountsPage.tsx`, `pages/MonthEndPage.tsx`, `pages/BudgetsPage.tsx` (asks before leaving with unsaved amounts). `/admin/accounts`, `/admin/fiscal-periods` and `/admin/budgets` map to `/office/accounts`, `/office/month-end`, `/office/budgets`.
- **Permissions as now:** a finance manager closes a month, reopening needs `finance.reopen` (the general manager); an accountant sees the chart but does not change it.
- **Tests:** `OfficeBooksTest`. office-check opens all three from the Finance menu.
- **Next:** release 8 part 3, bank & cash and money moved.

## New back office, release 7 part 1: financial reports (branch `office-reports`)
- **Release 7 plan (reports):** (1) financial reports, (2) Insights, (3) report builder and saved reports, (4) stock reports (shrink, slow and dead stock, batches and expiry, returns report).
- **Server:** `App\Domain\Office\FinancialReportsScreen` turns each report of `App\Domain\Finance\FinancialReports` / `GlCheck` into tables of ready-written cells (text, link, tone), plus notes, cards and the Share head office costs proposal; `sheets()` gives the same tables to the Exporter. `Office\ReportsController`: `financial`, `financialOptions`, `financialExport`, `shareHeadOffice`. `industry=all` means every industry (absent = the industry chosen at the top).
- **Client:** `pages/FinancialReportsPage.tsx` renders the tables generically; `ExportMenu` takes a `url` as well as a list. `REBUILT` maps `/admin/financial-reports?…` to `/office/financial-reports?…` (query kept).
- **Tests:** `OfficeFinancialReportsTest`. office-check opens Finance → Reports.
- **Next:** release 7 part 2, Insights.

## New back office, release 7 part 2: Insights (branch `office-insights`, stacked on `office-reports`)
- **Server:** `App\Domain\Office\InsightsScreen` (tabs as `ReportTables`, same tab rules as the classic page), `ReportsController::insights` and `insightsExport`. `ReportTables` (new) holds the table/rows/sheets helpers shared with `FinancialReportsScreen`; the controller's export is shared too.
- **Client:** `pages/InsightsPage.tsx`; `list/ReportTables.tsx` (`ReportTable`) now draws both report pages' tables. `/admin/insights?…` maps to `/office/insights?…`.
- **Tests:** `OfficeInsightsTest`. office-check opens Insights and its Stock health tab.
- **Dev preview:** until PR 222 (`server/server.php`) is merged, a preview started on a branch that has that file stops answering after switching to one that does not; restart "ERP preview".
- **Next:** release 7 part 3, report builder and saved reports.

## New back office, release 8 part 1: journals (branch `office-journals`)
- **Release 8 plan:** the rest of Finance first — (1) journals, (2) chart of accounts, month-end and budgets, (3) bank & cash and money moved, (4) fixed assets, (5) accounting export and GRA E-VAT — then settings and admin (users and roles, settings and modules, messaging, devices, catalog and pricing setup).
- **Server:** `App\Domain\Office\JournalsScreen`, `Office\JournalsController` (index, options, show, store = New journal or Opening balances, reverse, post-now) through `JournalService` and `AutoPoster`. `ListExport` has `journals`.
- **Client:** `pages/JournalsPage.tsx` (with the journal form and account picker), `pages/JournalPage.tsx`. `/admin/journal-entries` and `/admin/journal-entries/{id}` map to `/office/journals…`, so the ledger's journal links open the new page.
- **Tests:** `OfficeJournalsTest`. office-check opens Finance → Journals and one journal.
- **Next:** release 8 part 2, chart of accounts, month-end and budgets.

## New back office, release 7 part 3: report builder and saved reports (branch `office-report-builder`, stacked on `office-insights`)
- **Server:** `App\Domain\Office\ReportBuilderScreen` (allowed datasets with their columns and figures, definition from the builder's choices and back, the run as a `ReportTables` table whose lines carry `drill`, saved reports list). `ReportsController`: `builderOptions`, `builderRun` (POST), `builderExport` (`?choices=JSON`), `savedReports`, `savedReport`, `saveReport`, `deleteReport`, `sendReport`, and a shared `act()` for 403/422.
- **Client:** `pages/ReportBuilderPage.tsx` (with the Save dialog), `pages/SavedReportsPage.tsx`; `ReportTable` takes `onDrill`. `/admin/report-builder?report=…` and `/admin/saved-reports` map to `/office/…`.
- **Tests:** `OfficeReportBuilderTest`. office-check opens both from the Insights menu and opens a line's rows when the report has lines.
- **Next:** release 7 part 4, stock reports (shrink, slow and dead stock, batches and expiry, returns report).

## New back office, release 7 part 4c: Returns (branch `office-returns`, stacked on `office-batches`)
- **Server:** `App\Domain\Office\ReturnsScreen` builds on `SalesScreen::filtered` (kind = return) and adds reason, product and approval filters, the rows, the 30-day summary and the options. `Office\ReturnsController` (index, options, slip). `ReturnsReport::slipPdf()` (new) makes the slip for both back offices; the classic `slip()` calls it. `ListExport` has `returns`.
- **Client:** `pages/ReturnsPage.tsx`. `/admin/returns` maps to `/office/returns`. Back-office returns (`/admin/office-returns`) stay classic for now.
- **Tests:** `OfficeReturnsTest`. office-check opens it from the Sales menu and waits for the 30-day summary (it arrives after the list).
- **Release 7 done.** Next: release 8, settings and admin (with the rest of Finance: journals, budgets, month-end, chart of accounts, bank & cash, money moved, fixed assets, accounting exports, GRA E-VAT).

## New back office, release 7 part 4a: Shrink and Slow & dead stock (branch `office-stock-reports`, stacked on `office-report-builder`)
- **Release 7 part 4 is split:** 4a Shrink and Slow & dead stock (this), 4b Batches & expiry (markdowns, correct expiry, add or move a batch), 4c Returns (list, filters, return slip).
- **Server:** `App\Domain\Office\StockReportsScreen` uses the current pages' own queries (`ShrinkReport`, `SlowStock`, set up as plain objects) so both show the same; `Office\StockReportsController` (shrink, slow, exports, `move` = draft transfer). Report cells may now carry `bar` (a percentage bar).
- **Client:** `pages/ShrinkPage.tsx`, `pages/SlowStockPage.tsx`. `/admin/shrink-report` and `/admin/stock/slow-stock` map to `/office/shrink` and `/office/slow-stock` (query kept).
- **Tests:** `OfficeStockReportsTest` (the slow-stock case moves the clock forward: the stock ledger refuses back-dated rows). office-check opens both from the Stock menu.
- **Next:** release 7 part 4b, Batches & expiry.

## New back office, release 6 part 4: withholding tax (branch `office-withholding`, stacked on `office-supplier-payments`)
- **Server:** `SupplierPaymentsScreen::withholding(month)` (default last month), `whtMonths`, `whtPayments`; `SupplierPaymentsController::withholding` and `withholdingCsv` (the current page's CSV columns). Same access as Aged payables.
- **Client:** `pages/WithholdingTaxPage.tsx`. `REBUILT` maps `/admin/withholding-tax-return` to `/office/withholding-tax`.
- **office-check:** opens from the Finance menu with Supplier payments and Aged payables.
- **Tests:** added to OfficeSupplierPaymentsTest (month, due date, default month, CSV, teller 403).
- **Release 6 done.** Next: release 7, reports.
- **Seen twice:** the first `check:office` after a fresh dev-server start can miss "the Waybills page did not open inside" (a classic page loading slowly while the server warms up); a second run passes.

## Till start-up watchdog (branch `till-start-watchdog`)
- **Seen:** a supermarket's desktop till stayed on "Starting the till…" after the update of 19 November 2026, also after restarting the app. Cause not confirmed yet: the owner was not on site.
- **Found:** every start-up request gives up after 20 s except the product list (`api.catalog`), which had no time limit, so a slow or stalled answer kept the till on the loader with nothing to press.
- **Changed:** `api.catalog` gives up after `CATALOG_WAIT_MS` (2 minutes, including reading the answer) with an `ApiError('network', …, 'catalog_timeout')`, which `fetchOrCache` already answers with the saved copy. `App.tsx` names each start-up step and, after `START_WATCHDOG_MS` (2.5 minutes) still loading, shows it on the error screen with Try again.
- **Next:** when the supermarket till starts again, read what the screen says (or System → Health → Slow pages for `pos/catalog`) to confirm the cause; if the product list itself is too slow to build, that is the next fix (on the server).

## New back office, settings and admin part 3: the other People & access pages (branch `office-access-pages`, stacked on `office-roles`)
- **Server:** `App\Domain\Office\AccessPagesScreen` (company-wide access, access review, IT activity, staff cards) and `Office\AccessPagesController` (narrow, review CSV, print and stop cards) through `AccessService`, `AccessReview` and `StaffCard`.
- **Fix in `AccessService::narrow`:** IT's request is submitted before the transaction, as the new kind `access.narrow` (`AccessRequest::KINDS`, performed in `AccessRequests::perform`). **Fix in the classic `StaffCards` page:** the list is filtered by company.
- **Routes:** `office-api/company-wide-access`, POST `company-wide-access/{grant}/narrow`, `who-can-do-what`, `who-can-do-what/csv`, `it-activity`, `staff-cards`, POST `staff-cards/print|stop`.
- **Client:** `pages/CompanyWidePage.tsx`, `pages/AccessReviewPage.tsx`, `pages/ItActivityPage.tsx`, `pages/StaffCardsPage.tsx`. `/admin/company-wide-access`, `/admin/access-review`, `/admin/it-activity` and `/admin/staff-cards` map to the new pages.
- **Tests:** `OfficeAccessPagesTest`. office-check opens the four pages from People.
- **Next:** settings and admin part 4: settings and modules.

## New back office, release 8 part 5: accounting export and GRA E-VAT (branch `office-accounting-export`, stacked on `office-assets`)
- **Server:** `App\Domain\Office\EvatScreen` (list with counts by status, options with the mode, one report with what was sent and GRA's answer), `Office\EvatController` (index, options, show, retry through `FiscalService::submit`, batch through `FiscalService::batch`), `Office\AccountingExportController` (options with last month, the file through `AccountingExport::download`).
- **Routes:** `office-api/gra-evat`, `gra-evat/options`, POST `gra-evat/send-waiting`, `gra-evat/{report}`, POST `gra-evat/{report}/send`; `office-api/accounting-export`, `accounting-export/file`.
- **Client:** `pages/EvatPage.tsx`, `pages/EvatReportPage.tsx`, `pages/AccountingExportPage.tsx`. `/admin/gra-evat` and `/admin/accounting-export` map to the new pages.
- **Tests:** `OfficeEvatExportTest` (fake GRA). office-check opens both from the Finance menu; screenshot names now drop slashes from menu labels.
- **Not seen on screen:** one GRA report (the demo has GRA E-VAT off) and the file download (covered by the server test).
- **Next:** Finance is done in the new look. Release 8 continues with settings and admin (users and roles, settings and modules, messaging, devices, catalog and pricing setup).

## New back office, release 8 part 4: fixed assets (branch `office-assets`, stacked on `office-banking`)
- **Server:** `App\Domain\Office\AssetsScreen` (register list, one asset with its depreciation schedule, kinds of asset), `Office\AssetsController` through `AssetService` (register, dispose, saveClass). `ListExport` has `fixed-assets`.
- **Client:** `pages/FixedAssetsPage.tsx` (with Register), `pages/FixedAssetPage.tsx` (with Dispose of), `pages/AssetKindsPage.tsx`. `/admin/fixed-assets`, `/admin/fixed-assets/create`, `/admin/fixed-assets/{id}` and `/admin/asset-classes` map to the new pages.
- **Tests:** `OfficeAssetsTest`. office-check opens Fixed assets and Kinds of asset (the demo data has no asset, so one asset's page was not seen on screen).
- **Next:** release 8 part 5, accounting export and GRA E-VAT.

## New back office, settings and admin part 6: devices and computers (branch `office-devices`, stacked on `office-messaging`)
- **Server:** `App\Domain\Office\DevicesScreen` (devices through `DeviceResource::getEloquentQuery`, options for Register, fixes history, computers) and `Office\DevicesController` (register, new code, revoke, fix, archive/restore, name a computer) through `DeviceService`, `DeviceHealth`, `ArchiveService` and `Recorder`. The enrolment code is only in the answer to Register or New code.
- **Routes:** `office-api/devices`, `devices/options`, POST `devices`, POST `devices/{id}/new-code|revoke|fix|archive|restore`, `devices/{id}/fixes`, `computers`, POST `computers/{id}/name`.
- **Client:** `pages/DevicesPage.tsx` (also `?register=1`), `pages/ComputersPage.tsx`. `/admin/devices`, `/admin/devices/create` and `/admin/computers` map to the new pages. "What it did" opens the audit log (classic, in the frame).
- **Tests:** `OfficeDevicesTest`. office-check opens Devices (and the Register dialog, left) and Computers.
- **Next:** catalog and pricing setup.

## New back office, settings and admin part 5: messaging (branch `office-messaging`, stacked on `office-settings`)
- **Server:** `App\Domain\Office\MessagingScreen` (set-up with each credential only as saved or not, templates, log) and `Office\MessagingController` (save provider, test SMS/WhatsApp/e-mail, save/archive/restore template, Try again) through `ProviderSetup`, `Templates`, `Messenger` and `ArchiveService`.
- **Routes:** `office-api/messaging`, POST `messaging/{sms|whatsapp}`, POST `messaging/{sms|whatsapp|email}/test`, `message-templates`, POST `message-templates/{id}` and `/{archive|restore}`, `message-log`, POST `message-log/{id}/retry`.
- **Client:** `pages/MessagingPage.tsx`, `pages/MessageTemplatesPage.tsx`, `pages/MessageLogPage.tsx`. `/admin/messaging`, `/admin/message-templates` and `/admin/message-log` map to the new pages.
- **Tests:** `OfficeMessagingTest` (also checks no saved credential appears in the answer). office-check opens the three from Setup.
- **Next:** settings and admin part 6: devices; then catalog and pricing setup.

## New back office, part 8: pricing rules and prices to review (branch `office-pricing`, base main)
- **Server:** `App\Domain\Office\PricingScreen` (rules through `PricingRuleResource::getEloquentQuery`, options, product search, suggestions for the industries this person prices) and `Office\PricingController` (save rule, apply all, archive/restore, approve or keep ticked suggestions) through `PricingRules` and `ArchiveService`.
- **Routes:** `office-api/pricing-rules` (GET, POST), `pricing-rules/options`, `pricing-rules/products?q=`, POST `pricing-rules/apply-all`, POST `pricing-rules/{id}`, POST `pricing-rules/{id}/{archive|restore}`, `prices-to-review`, POST `prices-to-review/{approve|keep}`.
- **Client:** `pages/PricingRulesPage.tsx`, `pages/PricesToReviewPage.tsx`. `/admin/pricing-rules` and `/admin/prices-to-review` map to the new pages. API types are `PricingRule*` (the reorder rules already use `Rule*`).
- **Tests:** `OfficePricingTest` (real deliveries change the cost). office-check opens both from Stock.
- **Next:** part 9: promotions; then price list export and shared products.

## New back office, part 7: catalogue and pricing reference lists (branch `office-catalog-setup`, stacked on `office-devices`)
- **Server:** one screen for six lists, `App\Domain\Office\ReferenceListsScreen` (`KINDS`: Resource, model, product field to move by, deletable, archivable; `FIELDS`: what each form saves), and `Office\ReferenceListsController` through `CatalogService` (`saveSimple`, `saveTaxGroup`, `savePriceList`, `moveProducts`, `mergeUom`, `deleteSimple`, `verifyTaxGroup`) and `ArchiveService`.
- **Routes:** `office-api/lists/{kind}` (GET, POST), `lists/{kind}/options`, POST `lists/{kind}/{id}`, POST `lists/{kind}/{id}/{delete|move|merge|verify|archive|restore}`.
- **Client:** one page, `pages/ReferenceListPage.tsx`, configured per kind. `/office/categories`, `/brands`, `/units`, `/tax-rates`, `/tax-groups`, `/price-lists`; the classic `/admin/categories`, `/brands`, `/uoms`, `/tax-rates`, `/tax-groups`, `/price-lists` map to them.
- **Tests:** `OfficeReferenceListsTest`. office-check opens all six from Stock and a price list's form.
- **Next:** part 8: pricing rules, promotions, prices to review, price list export, shared products.

## New back office, settings and admin part 2: roles and access requests (branch `office-roles`, stacked on `office-users`)
- **Server:** `App\Domain\Office\RolesScreen` (roles list through `RoleResource::getEloquentQuery`, form with levels and permissions by area, one role with holders, access requests with the current status filter), `Office\RolesController` through `AccessService::saveRole`, `AccessRequests` and `ArchiveService`. The approval-aware `act()` moved to `Office\Concerns\ActsOnAccess`, used by `UsersController` too.
- **Routes:** `office-api/roles`, `roles/form`, POST `roles`, `roles/{role}` (GET and POST), POST `roles/{role}/archive|restore`, `access-requests`, POST `access-requests/{id}/approve|reject|withdraw`.
- **Client:** `pages/RolesPage.tsx`, `pages/RolePage.tsx` (also `/office/roles/new`), `pages/AccessRequestsPage.tsx`. `/admin/roles`, `/admin/roles/create`, `/admin/roles/{id}/edit` and `/admin/access-requests` map to the new pages.
- **Tests:** `OfficeRolesTest`. office-check opens Roles, one role and Access requests.
- **Next:** settings and admin part 3: company-wide access, access review, IT and support activity, staff cards.

## New back office, settings and admin part 4: settings and modules (branch `office-settings`, stacked on `office-access-pages`)
- **Server:** `App\Domain\Office\SettingsScreen` (settings by group from `Settings::DEFINITIONS`, hiding industry and add-on groups as now; modules of one branch), `Office\SettingsController` (save only changed settings this person may change, "confirm it's you" for the payment-confirmation limit; modules enabled before turned off) through `Settings` and `ModuleService`.
- **Routes:** `office-api/settings` (GET, POST), `office-api/modules` (GET with `?branch=`, POST).
- **Client:** `pages/SettingsPage.tsx`, `pages/ModulesPage.tsx`. `/admin/manage-settings` and `/admin/manage-modules` map to the new pages.
- **Tests:** `OfficeSettingsTest`. office-check opens both from Setup and searches the settings.
- **Next:** settings and admin part 5: messaging, devices, then catalog and pricing setup.

## New back office, settings and admin part 1: users (branch `office-users`, base main)
- **Server:** `App\Domain\Office\UsersScreen` (list through `UserResource::getEloquentQuery`, options with levels up to your own, sign-in methods, card layouts, roles and places for Grant access; one user with access and name history), `Office\UsersController` through `AccessService`, `StaffCard` and `ArchiveService`. Its `act()` catches `SentForApproval` inside the transaction, so an IT Admin's request is kept and the answer is `{pending: true, message}`.
- **Routes:** `office-api/users`, `users/options`, POST `users`, `users/{user}` (GET and POST), POST `users/{user}/pin|card|card-lost|reset-two-step|archive|restore|access`, `users/{user}/access/{grant}/revoke`.
- **Client:** `pages/UsersPage.tsx`, `pages/UserPage.tsx`, `pages/UserForm.tsx` (with `useReconfirm`). `/admin/users`, `/admin/users/create` and `/admin/users/{id}/edit` map to the new pages.
- **Tests:** `OfficeUsersTest`. office-check opens People → Users and the first user.
- **Next:** settings and admin part 2: roles, access requests, company-wide access, access review, IT activity and staff cards.

## Demo records (branch `health-tests`)
- `App\Console\Commands\DemoRecordsCommand` (`erp:demo-records --as=`): one step per kind, each in its own transaction and only when that kind has no record yet; a step that cannot be made (no supplier, stock or sale) is reported and the rest still run. Never in production. The pharmacy part enrols a sample till device at the pharmacy branch and adds a sample pharmacist (`demo.pharmacist`, random password kept nowhere, never signs in); with cash control on, the owner issues their float.
- Run on the dev demo company 2026-11-21 (with cash control, `refill.reminders` and `pharmacy.nhis_at_till` switched on there). Still empty on purpose: GRA E-VAT submissions (feature off) and access requests (only with an IT Admin, which would take user management from the owner).
- **Tests:** `DemoRecordsTest`.

## More health checks (branch `health-tests`, base `office-cash`)
- `HealthReading::KINDS` gains `hb`, `hiv`, `typhoid`, `wound`; `RESULTS` (the rapid tests' results), `RECEIPT_ONLY_DONE` (hiv), FLAGS `retest` and `done`; new column `health_readings.result` (migration `2027_01_05_100001_health_test_results`). `HealthReadings::flag()` takes the result; `make()` checks each kind (HB 1–25 g/dL, a result for the tests, a note for a wound).
- `HealthReading::auditRedacted()` and `AuditLog::record()`: an HIV test's result, flag and note are `[redacted]` in the audit row. `SaleService` replaces an HIV line's note with "HIV test done" whatever the till sent.
- Till: `reading.ts` (`RESULTS`, `UNITS`, `readingReady`), `ReadingPrompt` (result buttons, "What was done"), `types.ts`. Classic Health checks page records the new kinds.
- **Tests:** `HealthReadingsTest`, `PosSaleTest` (HIV receipt), till `reading.test.ts`.

## Installer: carry on when only PHP's source is mid-update (branch `installer-php-tolerant`, base `main`)
- `install.sh`: `only_php_source_failed` (every `E:` line from `apt-get update`, apart from "Some index files failed", names packages.sury.org); `apt_update` retries four times, then carries on when that is true and `php${PHP_V}-fpm` is installed, otherwise stops.
- `installer/ubuntu/test-apt-update.sh` checks the decision against the apt output from a client update (and three cases that must stop or need nothing); CI runs it, and runs an update with packages.sury.org unreachable.

## Installer: PHP from packages.sury.org (branch `installer-php-source`, base `main`)
- `installer/ubuntu/install.sh` step 1 removes any `ondrej/php` source (files in `/etc/apt/sources.list.d/`, lines in `sources.list`) before the first `apt-get update`, installs `debsuryorg-archive-keyring.deb` and writes `/etc/apt/sources.list.d/php.list` (`https://packages.sury.org/php/ ${VERSION_CODENAME} main`). `software-properties-common` is no longer needed.
- CI (`packaging.yml`, ubuntu-script) adds the old PPA first, as an older server has it, and checks it is gone and `php.list` points to sury.
- Manual chapter 5.4 uses the new source.
- Both `apt-get update` calls go through `apt_update`, which tries four times 30 seconds apart (CI hit "File has unexpected size … Mirror sync in progress?" from packages.sury.org once).

## New back office, part 14: the Cash area (branch `office-cash`, base `office-markdowns`)
- **Server:** `App\Domain\Office\CashScreen` (closeDay, desk, tellers, income, setup, sellers; `scope()` joins the branches of several permissions) and `Office\CashController` (close; issue, cancel, receiveVault, handOver; receiveHandover, decide, deposit; saveShift, saveVault, saveOwnVault, lend), through `DayCloseService`, `CashControl` and `TellerVaults` as the current pages. Routes under `office-api/cash/…` (close-day, desk, income, setup). Records are looked up within the person's branches for that work; the services check again.
- **Client:** `CloseDayPage`, `CashDeskPage`, `IncomeControlPage`, `CashSetupPage`, shared `CashParts` (Panel, BranchPick) and `BlindCount` (the note-and-coin blind count, now also behind `VaultCount`). `/admin/cash/close-day` → `/office/close-day` (branch and date kept), `/admin/cash-desk` → `/office/cash-desk`, `/admin/income-control` → `/office/income-control`, `/admin/cash-setup` → `/office/cash-setup`.
- **Tests:** `OfficeCashTest` (3). office-check opens each from Sales → Cash (Cash desk and Income control only where cash control is on).
- **Next:** the owner's choice of area.

## New back office, part 10: price list and shared products (branch `office-catalog-tools`, base `office-promotions`)
- **Server:** `App\Domain\Office\PriceListScreen` (the classic page's query, prices, tax split, stock and cost; `rowOf` shared with the export) and `SharedProductsScreen`; `Office\CatalogToolsController` (lists, options, product search, move all, move suggested through `SharedProducts`). `ListExport` gains `price-list` (cost and margin only for `pricing.manage`).
- **Routes:** `office-api/price-list`, `price-list/options`, `price-list/products?q=`, `export/price-list`, `shared-products`, POST `shared-products/move-all`, POST `shared-products/move-suggested`.
- **Ticked products:** the Products hand-off still keeps the ids in the session (`price_list.products`) and now returns `/admin/price-list?only=1`; the new page shows only those while `only=1` is in the address ("Show all products" drops it). The classic page still pulls them on opening.
- **Client:** `pages/PriceListPage.tsx`, `pages/SharedProductsPage.tsx`; `/admin/price-list` (keeping `?only=1`) and `/admin/shared-products` map to the new pages.
- **Tests:** `OfficeCatalogToolsTest`. office-check opens both (Shared products only where the menu shows it).
- **Next:** the catalog and pricing setup is rebuilt; the next area is the owner's choice.

## New back office, part 20: company setup and two counter pages (branch `office-company`, base `main`)
- **Server:** `App\Domain\Office\CompanyScreen` (branches / branch (own settings by section, stores, tills, archive state), industries, entities, branding; `archiveOf()` gives a row's can_archive / archive_blockers / can_restore) and `Office\CompanyController` (createBranch / updateBranch / saveWarehouse / saveTill / saveLegalEntity through `OrgService`, `IndustryService::save`, `Branding` upload / remove / saveSettings, one `company/archive` endpoint through `ArchiveService`). `CounterScreen` + `CounterController`: health readings (filters, patient search, `HealthReadings::record`, `HealthReadingsPage::addService`, now public), scale items (from `ScaleItems::items()`) with export. Routes `office-api/branches…`, `company/archive`, `industries…`, `legal-entities…`, `branding…`, `health-checks…`, `scale-items(/export)`.
- **Client:** `CompanyParts` (ShowFilter, Status, ArchiveAsk), `BranchesPage`, `BranchPage` (new and edit), `IndustriesPage`, `LegalEntitiesPage`, `BrandingPage`, `HealthChecksPage`, `ScaleItemsPage`. Paths `/admin/branches(/create, /{id}/edit)`, `/admin/industries`, `/admin/legal-entities`, `/admin/branding`, `/admin/health-checks`, `/admin/grocery/scale-items` → `/office/…`.
- **Tests:** `OfficeCompanyTest` (3). office-check opens the four from Setup, a branch and the New branch form, Health checks from Pharmacy and Scale items from Grocery.
- **Next:** HR & payroll, then System.

## New back office, part 19: landed costs, cost runs, estimated costs, spend analytics (branch `office-costing`, base `office-purchasing-rest`)
- **Server:** `App\Domain\Office\CostingScreen` (landed / landedLines / spreadForm, runs / run (products paged, kind and search filters, buttons) / runForm (pulls `stock_cost_run.products` from the session, as the current form) / products, estimates, spend / spendSheets) and `Office\CostingController` (spread through `LandedCostService::post`; prepare / recalculate / replaceExisting / submit / post / cancel / undo through `StockCostRuns`; spend export through `Exporter`). `EstimatedCosts::baseQuery()` and `withRealCost()` are now public static, shared by both pages. Routes `office-api/landed-costs…`, `cost-runs…`, `estimated-costs`, `spend-analytics(/export)`.
- **Client:** `LandedCostsPage` (list, Per product dialog, Spread dialog), `CostRunsPage`, `CostRunPage`, `CostRunFormPage`, `EstimatedCostsPage`, `SpendAnalyticsPage`. Paths `/admin/landed-costs`, `/admin/stock-cost-runs(/create, /{id})`, `/admin/estimated-costs`, `/admin/spend-analytics` → `/office/landed-costs`, `/office/cost-runs…`, `/office/estimated-costs`, `/office/spend-analytics`.
- **Tests:** `OfficeCostingTest` (3). office-check opens the four from their menus, the New cost run form and the Spread dialog; its "old page inside" step now uses Sales → Leads (CRM, not rebuilt yet).
- **Next:** the Stock and Purchasing menus are fully rebuilt; continue with the next menu.

## New back office, part 13: markdowns and expiry returns (branch `office-markdowns`, base `office-pharmacy-claims`)
- **Markdowns:** `BatchesScreen` takes an industry (`KINDS`: grocery → `GroceryMarkdowns`, pharmacy → `PharmacyMarkdowns`) and then runs that page (its stores, its access rule, `markdownsOnly`); `BatchesController` reads `industry` from the query or body (not `kind`: Add or move a batch already sends `kind` found/move). Client: `BatchesPage` with `industry`; `/admin/{grocery|pharmacy}/markdowns` → `/office/{grocery|pharmacy}/markdowns`.
- **Expiry & returns:** `App\Domain\Office\ExpiryScreen` (the list from `ExpiryService::batches`, options, the evidence setting) and `Office\ExpiryController` (dispose as a form with the certificate file, return, markdown skipping expired batches, the disposal register URL). Routes `office-api/expiry`, `expiry/options`, `expiry/register`, POST `expiry/dispose`, `expiry/return`, `expiry/markdown`. Client `pages/ExpiryPage.tsx`; `/admin/expiry-returns` → `/office/expiry`. A prepared disposal opens the rebuilt adjustment; a prepared return opens the current supplier return page (not rebuilt yet).
- **Tests:** `OfficeExpiryTest`. office-check opens Expiry & returns from Stock and Pharmacy's markdowns from Industries.
- **Next:** pharmacy and the catalog are rebuilt; the next area is the owner's choice (cash and day-end was suggested).

## New back office, part 12: NHIS claims and sales to sign off (branch `office-pharmacy-claims`, base `main`)
- **Server:** `App\Domain\Office\NhisClaimsScreen` (claims list, unclaimed preview, claim with paged sales, sign-off list from `PharmacyRules::unapproved`) and `Office\PharmacyClaimsController` (prepare, submit, settle, withdraw through `NhisClaims`; sign through `PharmacySignoffs`; the sign-off CSV). Who may see and do what is the classic screens' (`NhisClaimResource`, `MedicineSignoffs`).
- **Routes:** `office-api/nhis-claims`, `nhis-claims/unclaimed`, POST `nhis-claims`, `nhis-claims/{id}`, POST `nhis-claims/{id}/{submit|settle|withdraw}`, `medicine-signoffs`, `medicine-signoffs/csv`, POST `medicine-signoffs`.
- **Fix:** `Sale::customer()` added; the classic claim page's sales list (`LinesRelationManager`) eager-loads `sale.customer` and failed for any claim with sales.
- **Client:** `pages/NhisClaimsPage.tsx` (with Prepare a claim), `NhisClaimPage.tsx`, `SignoffsPage.tsx`; `/admin/nhis-claims`, `/admin/nhis-claims/{uuid}`, `/admin/medicine-signoffs` map to them.
- **Tests:** `OfficePharmacyClaimsTest` (including the classic claim page's sales). office-check opens both from Industries → Pharmacy.
- **Next:** part 13: near-expiry markdowns (grocery and pharmacy together) and expiry returns. The temperature log goes with the Sensors screens.

## New back office, part 11: pharmacy records (branch `office-pharmacy`, base `main`)
- **Server:** `App\Domain\Office\PharmacyScreen` (prescriptions list and detail, refill reminders, interactions, controlled-drug register from `PharmacyReports::controlledRegister`) and `Office\PharmacyController` (through `RefillReminders::sendNow/cancel`, `PharmacyService::saveInteraction/addStarter`). Who may see and do what is the classic screens' (`PrescriptionResource`, `RefillReminderResource`, `DrugInteractionResource`, `ControlledDrugRegister`); Send now and Cancel need `customers.manage` in the reminder's branch, as before.
- **Routes:** `office-api/prescriptions`, `prescriptions/{id}`, `refill-reminders`, POST `refill-reminders/{id}/{send|cancel}`, `drug-interactions`, POST `drug-interactions`, `drug-interactions/starter`, `drug-interactions/{id}`, `controlled-drug-register`.
- **Client:** `pages/PrescriptionsPage.tsx` (a row opens the prescription in a dialog, `?open=id`), `RefillRemindersPage.tsx`, `DrugInteractionsPage.tsx`, `ControlledRegisterPage.tsx`; `/admin/prescriptions`, `/admin/prescriptions/{uuid}` (→ `?open=`), `/admin/refill-reminders`, `/admin/drug-interactions`, `/admin/controlled-drug-register` map to them.
- **Tests:** `OfficePharmacyTest`. office-check opens the four screens from Industries → Pharmacy where the module is on (the demo company has it on Branch C).
- **Next:** pharmacy part 12 (NHIS claims, medicine sign-offs, temperature log, pharmacy markdowns, expiry returns).

## New back office, part 18: purchase requests, RFQs, contracts (branch `office-purchasing-rest`, base `office-stock-rest`)
- **Server:** `App\Domain\Office\ProcurementScreen` (requests / request / requestForm, rfqs / rfq (comparison, award form) / rfqForm, agreements / agreement / agreementForm, available) and `Office\ProcurementController` (request save and order / quotes / reject / cancel through `PurchaseRequestService` and `RfqService::fromRequest`; RFQ create and send / invite / quote / close / award / cancel through `RfqService`; agreement save (multipart: the signed file in `agreements`, lines as JSON) and activate / release / close through `AgreementService`). Routes `office-api/procurement/units|available`, `purchase-requests…`, `rfqs…`, `agreements…`.
- **Client:** `ProcurementParts` (ProcList, Panel, Fact), `form/SpendLineFields` (product or service line), `PurchaseRequestsPage` / `PurchaseRequestPage` / `PurchaseRequestFormPage`, `RfqsPage` / `RfqPage` / `RfqFormPage`, `AgreementsPage` / `AgreementPage` / `AgreementFormPage`. Paths `/admin/purchase-requests…`, `/admin/rfqs…`, `/admin/purchase-agreements…` → `/office/purchase-requests…`, `/office/rfqs…`, `/office/agreements…`.
- **Tests:** `OfficeProcurementTest` (3). office-check opens the three from Purchasing and each New form.
- **Next:** part 19 — Landed costs, Cost runs, Estimated costs, Spend analytics (then switch office-check's "old page inside" step off Cost runs).

## New back office, part 9: promotions (branch `office-promotions`, base `office-pricing`)
- **Server:** `App\Domain\Office\PromotionsScreen` (list through `PromotionResource::getEloquentQuery`, options, product search, one promotion as the form shows it) and `Office\PromotionsController` (save, archive/restore) through `PromotionService`, `PromotionResource::toDomain` and `ArchiveService`.
- **Routes:** `office-api/promotions` (GET, POST), `promotions/options`, `promotions/products?q=`, `promotions/{id}` (GET, POST), POST `promotions/{id}/{archive|restore}`.
- **Client:** `pages/PromotionsPage.tsx` (form in a dialog). `/admin/promotions` maps to `/office/promotions`, `/admin/promotions/create` to `?new=1`, `/admin/promotions/{id}/edit` to `?edit={id}`.
- **Tests:** `OfficePromotionsTest`. office-check opens Promotions from Stock and the New promotion form.
- **Next:** price list export (`PriceListExport`) and shared products (`SharedProductsPage`).

## New back office, part 16: the rest of Sales (branch `office-sales-rest`, base `office-sales-orders`)
- **Server:** `App\Domain\Office\SalesDeskScreen` (tillRequests with the push key, returns / returnDoc / returnForm, review, cards / cardHistory) and `Office\SalesDeskController` (push subscribe; return approve / cancel; `sales/{sale}/return` form and submit through `OfficeReturns::submit`; resolve through `ReviewQueue`; sell through `StoredValues::sellCard`). Approving a till request still goes through `OfficeController::decideTillRequest`. `SalesScreen` gives the sale page `actions.return`.
- **Push keys:** `PhonePush::newKeys()` makes the VAPID pair with `resources/openssl/openssl.cnf`; `installer/windows/install.ps1` sets `OPENSSL_CONF` (machine and `php-worker.cmd`) so the library's per-message key works on Windows. Dev on Windows: start PHP with `OPENSSL_CONF` set to that file to send notifications locally.
- **Client:** `TillRequestsPage` (polls every 5 s; `home/push.ts` registers `/push-sw.js`), `OfficeReturnsPage`, `OfficeReturnPage`, `ReturnGoods` (on `SalePage`), `ReviewQueuePage`, `GiftCardsPage`. Paths `/admin/till-requests(?id=)`, `/admin/office-returns(/{id})`, `/admin/review-items`, `/admin/stored-values` → `/office/till-requests`, `/office/office-returns…`, `/office/review-queue`, `/office/gift-cards`.
- **Tests:** `OfficeSalesDeskTest` (4, including the notification key). office-check opens the four from Sales.
- **Next:** the Sales menu is fully rebuilt; the next area is the owner's choice.

## New back office, part 15: quotes & orders and receivables (branch `office-sales-orders`, base `main`)
- **Server:** `App\Domain\Office\CustomerOrdersScreen` (list, options, show with actions, form, customers, units, available) and `Office\CustomerOrdersController` (save through `CustomerOrderService::saveQuotation`; action confirm / release / deliver (`DeliveryService`) / cancel; add-customer like the current quick-create). `ReceivablesScreen` + `ReceivablesController` (payments list and options from `CustomerPaymentResource`'s query, aging from `CustomerLedger::aging`). Routes `office-api/customer-orders…`, `customer-payments…`, `aged-receivables`. `ListExport`: `customer-orders`, `customer-payments`.
- **Client:** `CustomerOrdersPage`, `CustomerOrderPage`, `CustomerOrderFormPage`, `CustomerPaymentsPage`, `AgedReceivablesPage`, new `form/SearchPicker` (customer by name, code or phone, with Add). Paths `/admin/customer-orders` (create, view, edit, `tableSearch`) → `/office/customer-orders…`, `/admin/customer-payments` → `/office/customer-payments`, `/admin/aged-receivables` → `/office/aged-receivables`.
- **Tests:** `OfficeCustomerOrdersTest` (2). office-check opens the three from Sales (a quote or order with its lines, the empty quotation form).
- **Next (part 16):** Till requests, Back-office returns, Review queue, Gift cards & credit.

## New back office, part 17: the stock floor (branch `office-stock-rest`, base `office-sales-rest`)
- **Server:** `App\Domain\Office\StockFloorScreen` (returns / returnDoc, waybills / waybill / sources / waybillKinds, bins / binHelp / units, myDay) and `Office\StockFloorController` (return post / settle / cancel through `ExpiryService`; waybill prepare / dispatch / deliver (multipart, `waybill-pod`) / cancel through `WaybillService`; bin save / move / archive through `BinService` and `ArchiveService`; start the cycle count through `CycleCounts`). Routes `office-api/supplier-returns…`, `waybills…`, `bins…`, `my-day…`.
- **Client:** `SupplierReturnsPage`, `SupplierReturnPage`, `WaybillsPage`, `WaybillPage`, `WaybillFormPage`, `BinsPage`, `MyDayPage`; `WhatToOrderPage` reads `?warehouse=`. Paths `/admin/supplier-returns(/{id})`, `/admin/waybills(/create?kind&source, /{id})`, `/admin/bins`, `/admin/stock/my-day` → `/office/…`.
- **Tests:** `OfficeStockFloorTest` (3). office-check opens the four from Stock.
- **Next:** part 18 — Purchase requests, Requests for quotation, Contracts and blanket orders; part 19 — Landed costs, Cost runs, Estimated costs, Spend analytics.

## Bank reconciliation: recent matches in true order (branch `fix-banking-reconcile-order`, base `main`)
- `App\Domain\Office\BankingScreen::reconcile()` and `App\Filament\Pages\BankReconciliation` list `bank_matches` by `created_at` desc, then `id` desc. `created_at` is stored to the second; the ids are uuid7, so they keep the true order within a second.
- `OfficeBankingTest` undoes the deposit's match by its amount (not "the first in the list"), and checks the order: matched earlier, then the bank charge, then the deposit.

## New back office, part 23: API clients, Mobile money, Support access, Sync Center (branch `office-system-rest`, base `office-system`)
- **Server:** `App\Domain\Office\ConnectionsScreen` (apiClients, momo (with the gateway form: secret fields come back empty with a "saved" flag), supportAccess, sync (waiting counts, review groups, modes)) and `Office\ConnectionsController` (ApiClients create / issueKey / addWebhook / revoke; MomoCollections::saveGateway; RemoteAccess grant / revoke; SyncEngine run / decide / resetForFullResync, modes and toggle through Recorder, SyncFile export / import, NodeSetup::addBranchNode, TillFileImport). Keys and secrets are answered once as `secret` and never listed. Routes `office-api/system/api-clients…`, `system/momo…`, `system/support-access…`, `system/sync…`.
- **Client:** `ShownOnce` (dialog with Copy), `ApiClientsPage`, `MobileMoneyPage`, `SupportAccessPage`, `SyncCenterPage`. Paths `/admin/api-clients`, `/admin/momo-charges`, `/admin/support-access-grants`, `/admin/sync-peers` → `/office/api-clients`, `/office/mobile-money`, `/office/support-access`, `/office/sync-center`.
- **Tests:** `OfficeConnectionsTest` (3). office-check opens each from Setup where the person may see it.
- **Next:** part 24 — Go-live and Import data (the last two System pages).

## New back office, part 25: CRM (branch `office-crm`, base `office-golive`)
- **Server:** `App\Domain\Office\CrmScreen` (leads / lead, deals / deal (customer from `?customer=`), contacts search, pipeline (columns, month figures), followUps (and the query used to find one), campaigns / campaign / reach, stages with archive state) and `Office\CrmController` (saveLead, convertLead, loseLead; saveDeal, quoteForDeal, winDeal, loseDeal, reopenDeal, moveDeal; logActivity, completeActivity, rescheduleActivity; saveCampaign, preview, send, cancel, copy; saveStage and archive through ArchiveService). Routes `office-api/crm/…`.
- **Client:** `CrmParts` (FollowUpAsk, Activities), `CrmPipelinePage` (drag and drop, Move to…), `CrmLeadsPage` / `CrmLeadPage`, `CrmDealsPage` / `CrmDealPage`, `CrmFollowUpsPage`, `CrmCampaignsPage` / `CrmCampaignPage`, `CrmStagesPage`. Paths `/admin/crm-…` → `/office/crm/…`.
- **office-check:** its "old page inside" step now uses Industries → Restaurant → Kitchen stations; the path test's "not rebuilt" example moved there too.
- **Tests:** `OfficeCrmTest` (3).
- **Next:** Services (Appointments, Memberships and plans, Prepaid passes, Licence keys, Commissions, Staff calendar), then Projects and Service desk.

## New back office, part 24: Go-live and Import data (branch `office-golive`, base `office-system-rest`)
- **Server:** `App\Domain\Office\GoLiveScreen` (goLive: plan, steps (manual ones marked), figures, old totals as amounts, parallel days, practice, report, snapshot, actions; importPage, options (as the current page works them out), contexts, import (result or live progress via `Progress::live`)) and `Office\GoLiveController` (one `action` for the go-live buttons through GoLiveService, PracticeCompany and PilotReport; import download (template / guide / current), upload (the file stored in `imports`, kept under a per-person token in the cache for a day; preview and suggested matches), run (duplicate check, background above `ImportService::$backgroundFrom`), importShow, importChecked, errors). Routes `office-api/system/go-live`, `system/import…`.
- **Client:** `GoLivePage`, `ImportDataPage` (follows a background import every 2 s). Paths `/admin/go-live` → `/office/go-live`, `/admin/import-data?…` → `/office/import?…` (so every Import button opens the new page).
- **Tests:** `OfficeGoLiveTest` (3). office-check opens both from Setup.
- **Next:** CRM, Services and the industry menus not used yet by a client (Restaurant, Manufacturing, Distribution …).

## New back office, part 21: HR & payroll (branch `office-hr`, base `office-company`)
- **Server:** `App\Domain\Office\HrScreen` (employees / employeeForm (pay as plain amounts; archive state), timesheets (branch, month, person, events), leave / leaveForm, runs / run (payslips from their employee snapshot; print links), loans (with the issue form), mine) and `Office\HrController` (saveEmployee / terminate through `HrService`, archive through `ArchiveService`; clock add / void through `AttendanceService`; leave request (multipart; the document stored in `leave-documents`), decide and cancel; payroll prepare / recalculate / approve / pay through `PayrollService`; issueLoan). Routes `office-api/employees…`, `timesheets(/clock)`, `leave…`, `payroll…`, `loans`, `my-hr`.
- **Client:** `EmployeesPage`, `EmployeeFormPage`, `TimesheetsPage`, `LeavePage` (with the shared `LeaveAsk`), `PayrollPage`, `PayrollRunPage`, `LoansPage`, `MyHrPage`. Paths `/admin/employees(/create, /{id}/edit)`, `/admin/timesheets`, `/admin/leave-requests`, `/admin/payroll-runs(/{id})`, `/admin/employee-loans`, `/admin/my-hr` → `/office/…`. Departments and Tax and SSNIT rules still open their current pages.
- **Tests:** `OfficeHrTest` (3). office-check opens each from People, the Add employee form and the Prepare payroll dialog.
- **Next:** System (Backups, Health, Import data, Licence, Go-live, Audit log …).

## New back office, part 29: Ask your business, Alerts, AI usage log (branch `office-insights-ai`, base `office-servicedesk`)
- **Server:** `App\Domain\Office\InsightsAiScreen` (quick questions and AI status, alerts with filters, usage log with spend, one request) and `Office\InsightsAiController` (question with the chat so far, quick question, alert dealt with / not a problem, refresh now). Routes `office-api/ask…`, `office-api/alerts…`, `office-api/ai-usage…`.
- **Client:** `AskPage`, `AlertsPage`, `AiUsagePage`. Paths `/admin/copilot`, `/admin/alerts`, `/admin/ai-usage` → `/office/ask`, `/office/alerts`, `/office/ai-usage`.
- **office-check:** opens the three from Insights; on Ask your business it presses the first quick question and waits for its answer table.
- **Tests:** `OfficeInsightsAiTest` (3).
- **Next:** Industries: Restaurant, then Distribution, Manufacturing, Fashion, Electronics, Sensors, Maintenance and Online.

## New back office, part 31: Maintenance (branch `office-maintenance`, base `office-restaurant`)
- **Server:** `App\Domain\Office\MaintenanceScreen` (equipment list, one piece of equipment with plans, work orders and archive state; work orders list, the new-order form, one work order with cost, checklist and parts) and `Office\MaintenanceController` (equipment save, breakdown, meter, plan save, archive / restore; work order open and start, labour, parts, parts back, wait, complete, invoice, cancel; customer, unit and service searches). Routes `office-api/maintenance/…`.
- **Client:** `EquipmentPage`, `AssetPage`, `WorkOrdersPage`, `WorkOrderNewPage`, `WorkOrderPage`. Paths `/admin/equipment…`, `/admin/maintenance-orders…` → `/office/maintenance/equipment…`, `/office/maintenance/orders…` (a ticket's Work order now lands on the new page).
- **office-check:** opens Equipment and Work orders from Stock, the first of each, and New work order (nothing saved). Its "old page inside" step now uses Stock → Sensors; the path test's "not rebuilt" example moved there too.
- **Tests:** `OfficeMaintenanceTest` (3).
- **Next:** Sensors (Sensors, Alarms, Temperature log, Sensor clouds), then Online (Sales), Distribution, Manufacturing, Fashion and Electronics.

## New back office, part 33: Online (branch `office-online`, base `office-sensors`)
- **Server:** `App\Domain\Office\OnlineScreen` (online orders and one order; channels and the channel form with, per kind, the secrets it needs and whether each is saved; WhatsApp orders and one message with its media links) and `Office\OnlineController` (order ready, hand over, cancel; channel save, activate, pause, compare with store, retry, archive / restore; WhatsApp make the order, reply, decline, make a ticket; item search). Routes `office-api/online/…`.
- **Client:** `OnlineOrdersPage`, `OnlineOrderPage`, `ChannelsPage`, `ChannelPage`, `WhatsappOrdersPage`, `WhatsappOrderPage`. Paths `/admin/{sales-orders, sales-channels, whatsapp-orders}…` → `/office/online/{orders, channels, whatsapp}…`.
- **office-check:** opens the three from Sales (WhatsApp orders where switched on), the first order or message, and New channel (nothing saved). Its "old page inside" step now uses Insights → Today (a dashboard: it checks the heading, not a list); the path test's "not rebuilt" example moved there too, and its "/admin/sales-orders is not till sales" line now expects the new online orders page.
- **Tests:** `OfficeOnlineTest` (3).
- **Next:** Distribution, Manufacturing, Fashion and Electronics (industry pages), and Today.

## New back office, part 27: Projects (branch `office-projects`, base `main`)
- **Server:** `App\Domain\Office\ProjectsScreen` (projects list, one project with figures, tasks, milestones and costs, My time with the running timer, approvals by person, hourly rates) and `Office\ProjectsController` (save; issue / return stock, invoice time and materials (all or chosen costs), finish, cancel, reopen; save task, save and invoice milestone; customer, service and unit searches; log, change, remove time, timer start / stop, send the week; approve / send back; save rates). Routes `office-api/projects/…`, `my-time/…`, `time-approvals`, `project-rates/…`.
- **Client:** `ProjectsPage`, `ProjectPage`, `MyTimePage`, `TimeApprovalsPage`, `ProjectRatesPage`. Paths `/admin/projects…`, `/admin/my-time`, `/admin/time-approvals`, `/admin/project-rates` → `/office/projects…`, `/office/my-time`, `/office/time-approvals`, `/office/project-rates`.
- **office-check:** opens each Projects page from Sales where the add-on is on, the first project with its figures and costs, New project and Add time (nothing saved).
- **Tests:** `OfficeProjectsTest` (3).
- **Next:** Service desk (Tickets, Deadlines), then Insights (Alerts, Ask your business, AI usage log).

## New back office, part 30: Restaurant (branch `office-restaurant`, base `office-insights-ai`)
- **Server:** `App\Domain\Office\RestaurantScreen` (bookings and the booking form, bills and one bill, floor plan with the next table number per branch, kitchen stations, modifiers with their choices and industry, Tips & voids through the current page's own queries) and `Office\RestaurantController` (booking save, no-show, cancel, keep deposit; table, station and modifier save; one archive endpoint for table / station / modifier). Routes `office-api/restaurant/…`.
- **Client:** `RestaurantParts` (ArchiveMenu), `BookingsPage`, `BillsPage` (the bill opens in a dialog; `?bill=`), `FloorPlanPage`, `KitchenStationsPage`, `ModifiersPage`, `TipsVoidsPage`. Paths `/admin/{reservations, dining-orders(/id), dining-tables, kitchen-stations, modifier-groups, restaurant-report}` → `/office/restaurant/{bookings, bills(?bill=), tables, stations, modifiers, tips-voids}`.
- **office-check:** opens the six from Industries (or a Restaurant tab), and New booking, New table, New kitchen station and New modifier group (nothing saved). Its "old page inside" step now uses Stock → Equipment; the path test's "not rebuilt" example moved there too.
- **Tests:** `OfficeRestaurantTest` (3).
- **Next:** Maintenance and Sensors (Stock tab), then Online (Sales), Distribution, Manufacturing, Fashion and Electronics.

## New back office, part 32: Sensors (branch `office-sensors`, base `main`)
- **Server:** `App\Domain\Office\SensorsScreen` (sensors list, one sensor with reading, 24-hour chart data, alarms, checks and archive state; alarms; the temperature log through the current page's own queries; sensor clouds without their secrets) and `Office\SensorsController` (save, record a check, address, new address, archive / restore; acknowledge; cloud save and read now). Routes `office-api/sensors/…`.
- **Client:** `SensorParts` (AlarmTable, AcknowledgeAsk, DayChart), `SensorsPage`, `SensorPage`, `SensorAlarmsPage`, `TemperatureLogPage` (prints only the log), `SensorCloudsPage`. Paths `/admin/{sensors…, iot-alarms, temperature-log, iot-clouds}` → `/office/sensors{…, /alarms, /log, /clouds}`.
- **office-check:** opens the four from Stock, the first sensor with its reading now and Record a check (nothing signed). Its "old page inside" step now uses Sales → Online orders; the path test's "not rebuilt" example moved there too.
- **Tests:** `OfficeSensorsTest` (3).
- **Next:** Online (Online orders, Channels), then Distribution, Manufacturing, Fashion and Electronics.

## New back office, part 28: Service desk (branch `office-servicedesk`, base `office-projects`)
- **Server:** `App\Domain\Office\ServiceDeskScreen` (tickets list with filters and where tickets come from, the new-ticket form, one ticket with clocks, conversation and actions, deadlines) and `Office\ServiceDeskController` (open; reply, note, pass on, work order (opens the current work order page), resolve, reopen; save a deadline). Routes `office-api/tickets/…`, `office-api/service-levels/…`.
- **Client:** `TicketsPage`, `TicketNewPage`, `TicketPage`, `ServiceLevelsPage`. Paths `/admin/tickets…`, `/admin/service-levels` → `/office/tickets…`, `/office/service-levels`.
- **office-check:** opens Tickets and Deadlines from Sales where the add-on is on, the first ticket with its conversation and Note, and New ticket (nothing saved).
- **Tests:** `OfficeServiceDeskTest` (3).
- **Next:** Insights (Alerts, Ask your business, AI usage log).

## New back office, part 26: Services (branch `office-services`, base `office-crm`)
- **Server:** `App\Domain\Office\ServicesScreen` (booking branches and form, staff, appointments, calendar cells keyed staff → slot, passes and pass history, memberships, plans with their values and archive state, commissions, licence keys) and `Office\ServicesController` (book, appointment actions arrived / no_show / change / cancel; void pass; enrol and membership actions bill / pause / resume / cancel; save and archive plan; load keys, hand out owed keys, show and void a key). Routes `office-api/services/…`.
- **Client:** `ServicesParts` (BookAsk, ApptMenu), `StaffCalendarPage`, `AppointmentsPage`, `ServicePassesPage`, `MembershipsPage`, `MembershipPlansPage`, `CommissionsPage`, `LicenceKeysPage`. Paths `/admin/{staff-calendar, appointments, service-passes, memberships, membership-plans, commissions, licence-keys}` → `/office/services/{calendar, appointments, passes, memberships, plans, commissions, keys}`.
- **office-check:** opens each Services page from More (a More holding only Services is named Services) where the module is on (skips the ones not in the menu) and opens Book appointment, Sign up a customer, New plan and Load keys without saving.
- **Tests:** `OfficeServicesTest` (3).
- **Next:** Projects and Service desk, then Insights (Alerts, Ask your business, AI usage log).

## New back office, part 22: System, first half (branch `office-system`, base `office-hr`)
- **Server:** `App\Domain\Office\SystemScreen` (health, backups (destination secrets blanked), licence (code and QR only for the owner / GM), audit / auditEvent (Plain wording), reports / report, integrations) and `Office\SystemController` (BackupService run / verifyLatest; destination save with `Destinations::test` and the paid add-on check; download with an audit row; LicenseService activate / checkIn; AuditVerifier; SupportReports close / send). Routes `office-api/system/…` and `office-api/backups/{id}/download`.
- **Client:** `SystemHealthPage`, `BackupsPage`, `LicencePage`, `AuditLogPage`, `ProblemReportsPage`, `IntegrationsPage`; `TextField` takes `type="password"`. Paths `/admin/health`, `/admin/backups`, `/admin/licence`, `/admin/audit-events`, `/admin/problem-reports`, `/admin/integrations` → `/office/system-health`, `/office/backups`, `/office/licence`, `/office/audit-log`, `/office/problem-reports`, `/office/integrations`.
- **Tests:** `OfficeSystemTest` (3). office-check opens each from Setup and an audit entry (nothing is run or changed).
- **Next:** part 23, System second half — Go-live, Import data, API clients, Mobile money, Support access, Sync Center.

## New back office, part 42: every address the server sends (branch `office-addresses`, base `office-signin`)
- **One map:** `server/resources/office-routes.json` holds every page of the current back office (GET `/admin…`) with its new-look address, written by `npm run office:routes` (pos: `scripts/office-routes.mjs` runs `route:list`, then `office/src/office-routes.test.ts` in write mode, through the client's own `appPathFor`). The pos test fails when it no longer matches `paths.ts`; `OfficeUrlTest` fails when a route is missing. Run it after adding or moving a page.
- **`App\Support\OfficeUrl`:** `from()` (any current-back-office address → new; `tableSearch` → `q`; other sites untouched) and `of()` (a route template).
- **Call sites:** 59 files now write the new address (notifications, Home, To-do, screens' links, reports, go-live, commands, the "Confirm it's you" answer); dynamic ones (menu, search, Quick create, To-do lists, Integrations) go through `OfficeUrl::from` (`OfficeController::path`, `HomeData` / `TodoData::path`). Favourites (`toggleOwnFavourite`), the home choice and Home tiles (`UserPrefs`) are kept as new-look addresses; `officeHomeUrl` opens the new page.
- **Migration `2027_01_10_100001_office_addresses`:** favourites, home, Home tiles and notification links moved once.
- **Client:** `appPathFor` passes new-look addresses through; the menu area and the star use `appPathFor(adminEquivalent(route))`; Recent keeps new-look addresses (old ones converted on reading); Home's default tiles are new-look addresses.
- **Left for part 43 (the classic back office itself):** `PageTimingsCommand`, `EnforceLicense`, `RedirectToSetupWizard`, `IndustrySwitcher`, `UserPrefs::homeUrl`, `me.classic`, the client's "Classic version" links and the `/office/a` frame. **Also part 43: a notifications bell in the new look** (notifications show only in the classic one today).
- **Tests:** `OfficeUrlTest` (3); `office-routes.test.ts`.

## New back office, part 45: industry and branch picker (branch `office-branch`, base `office-polish`)
- **`App\Support\WorkScope`:** `picker(User)` (null under two branches): `industries` = "All industries" (when the person may choose an industry: several, or company-wide) + each industry with the person's branches in it (`BranchContext::optionsIn`), `industry`/`branch` chosen, `recent` (up to 5, still reachable, with labels). `allows()`, `choose()` (sets both contexts and saves `ui_prefs.scope` through `AccessService::updateOwnProfile`: audited).
- **`BranchContext`** (session `erp.branch`) and **`IndustryContext`** read the session, or at the start of a session the saved `ui_prefs.scope`; a value no longer offered is ignored. `BranchContext::optionsIn(User, ?industry)`: active, unarchived branches the grants cover (company → all; legal entity, industry, branch).
- **`Erp::branchIds`** intersects the industry's and branch's ids (narrows only): lists, reports, `HomeData`, `TodoData`, the forms' store choices (new documents default to the branch's store). Transfers still offer every destination.
- **`UserPrefs::cleanScope`** keeps `scope` (ids only) when other preferences are saved.
- **API:** `me.scope`; `POST office-api/scope {industry, branch}` (422 for a place not offered). The part-43 `POST office-api/industry` is gone.
- **Client:** `shell/ScopePicker.tsx` (button with the place, panel with industries / branches / search / Lately; an icon on a phone); replaces IndustrySwitch. `api.chooseScope`; asks before leaving unsaved work, then reloads.
- **Tests:** `OfficeScopeTest` (6). **check:layout:** "squashed" now means the list's own box hides rows (a short list shown whole is fine). **check:office:** the report-builder wait looks inside the page.
- **`Erp::companyWide($permission)`:** the person's grant covers the company, whatever is chosen at the top. Used by `AccountingExportPage::canAccess`, `InsightsAiScreen` (`can_refresh`), `InsightsAiController` (refresh), `ListAiAlerts`. The `branchIds(...) === null` checks left are about what to show (company totals, form choices).
- **check:office** looks at everything for its run (`POST office-api/scope ''/''`) and puts the dev account's own place back at the end (the account is shared with the person testing by hand).
- **`Plain::limits`** writes nested values through `Plain::value` (recursive): an audit entry with nested arrays opened with "Array to string conversion" (found by check:office on the picker's own audit entries).

## New back office, part 43: the classic back office switched off (branch `office-classic-off`, base `office-addresses`)
- **Switch:** `config('erp.classic_back_office')` (env `ERP_CLASSIC_BACK_OFFICE`, default false). `App\Http\Middleware\ClassicOff` is the first middleware of the Filament panel: with the switch off, a GET/HEAD to `/admin…` redirects to `OfficeUrl::from(...)` (query kept, `tableSearch` → `q`); other methods pass (Livewire posts of a page left open fail on their own). `/` redirects to `/office/`. `phpunit.xml` sets it true, so the tests of the dormant classic pages still run.
- **Kept dormant, not deleted:** the Filament resources and pages (the new screens reuse their queries, permissions and forms), `EnforceLicense`, `RedirectToSetupWizard`, the `IndustrySwitcher` Livewire component, `UserPrefs::homeUrl`. Deleting them is a later clean-up, page by page.
- **New look:** `NotificationsController` + `shell/Bell.tsx`; `shell/IndustrySwitch.tsx` + `POST office-api/industry` + `me.industry`; `me.licence` + the licence redirect in `OfficeController::index` and App (licence first, then setup). Removed: `me.classic`, every `classic=` prop, PageHead/ProcList/ReferenceListPage `classic`, the classic item of the user menu and of My profile, `ClassicPage` (now `GoToNew`: `/office/a/…` navigates to `appPathFor`).
- **Scripts:** `check:layout` (`scripts/layout-check.mjs`) now checks the new look (2 looks × 2 sizes × 5 pages: sideways scroll, squashed list, menu reach, menu panels inside the window). `manual:screens` signs in at `/office/sign-in` and finds each picture's page through `office-routes.json`; new `sign-in.png` (old `admin-login.png` removed). `office-check` checks that old addresses open the new page and that nothing opens in a frame.
- **`erp:page-timings`:** GET `office-api/*` routes without parameters (files, exports and search-only calls skipped), each in its own savepoint (one failing query aborted the shared PostgreSQL transaction before); `--deep` opens `rows[0].id` of a list when a record route exists; `--errors`.
- **Tests:** `OfficeClassicOffTest` (4: redirects, bell, licence gate, industry switch).

## New back office, part 40: "Confirm it's you" (branch `office-confirm`, base `office-profile`)
- **Server:** `Office\ReconfirmController` (`office-api/confirm-its-you`): state; send a code (`SignInCode::send`, three in 10 minutes); confirm with the app code, the sent code (only after one was sent) or the password (only with neither an app nor a passkey); passkey options (the app's `AuthenticationOptions`, user verification required, kept apart from the sign-in challenge, used once) and answer (spatie's `FindPasskeyToAuthenticateAction`, the passkey must be the signed-in person's). Five tries a minute (`reconfirm:{id}`, as the current page); success = `ConfirmItsYou::confirmed` (mark + audit).
- **Client:** `form/ConfirmItsYou.tsx` is now a native form (`ConfirmForm`) inside the same dialog, so the seven pages that open it are unchanged; the dialog's button turns on once confirmed. `ConfirmItsYouPage` at `/office/confirm-its-you` (from `/admin/confirm-its-you`).
- **office-check:** the new page asks for the app code; the "page inside" step keeps `/office/a/confirm-its-you` (the classic page, still used by the classic look).
- **Tests:** `OfficeReconfirmTest` (4).
- **Done:** every back-office page is in the new look; signing in and the two-factor set-up and challenge pages stay as they are.

## New back office, part 34: Sales & distribution (branch `office-industries`, base `office-online`)
- **Server:** `App\Domain\Office\DistributionScreen` (vans with the van form; settlements and one settlement with its lines; routes with stops in order; visits; rep targets; rep performance through DistributionReports) and `Office\DistributionController` (van create / update, load, unload, settle; settlement count, submit, post, cancel and the PDF sheet; route save; archive / restore for vans and routes; target save; item and customer search). Routes `office-api/distribution/…`.
- **Client:** `VansPage`, `SettlementsPage`, `SettlementPage`, `SalesRoutesPage`, `VisitsPage`, `RepTargetsPage`, `RepPerformancePage`. Paths `/admin/{vans, van-settlements(/id), routes, visits, rep-targets, rep-performance}` → `/office/distribution/{vans, settlements(/id), routes, visits, targets, performance}`.
- **office-check:** opens the six from More (or a Distribution tab) where the module is on, and New van, New route and Set a target (nothing saved). Verified once with the module switched on for the dev HQ, then off again.
- **Tests:** `OfficeDistributionTest` (3).
- **Next:** Manufacturing (part 35), then Fashion and Electronics (part 36), and Today.

## New back office, part 36: Fashion and Electronics (branch `office-fashion`, base `office-manufacturing`)
- **Server:** `App\Domain\Office\FashionScreen` + `Office\FashionController` (styles with the size × colour grid from `FashionReports::matrix`, the style form with industry, save / generate / one price / archive; alterations with their next statuses, new / progress / hand over; sell-through and consignment through the `StyleReport` page, settle as a supplier bill) and `App\Domain\Office\ElectronicsScreen` + `Office\ElectronicsController` (repairs, one job with lines, log and next statuses, new / progress / lines / hand over, unit and supplier search; serial numbers with history, register numbers for stock on hand). Routes `office-api/fashion/…` and `office-api/electronics/…`.
- **Client:** `StylesPage`, `StylePage`, `StyleFormPage`, `AlterationsPage`, `SellThroughPage`, `RepairsPage`, `RepairPage`, `SerialsPage`, `SerialPage`. Paths `/admin/{styles(/id), alterations, fashion-report, repair-jobs(/id), serial-numbers(/id)}` → `/office/fashion/{styles(/new, /id, /id/edit), alterations, sell-through}` and `/office/electronics/{repairs(/id), serials(/id)}`.
- **office-check:** opens the five from Industries (or a Fashion / Electronics tab) where the module is on, the New alteration, New repair job and Register dialogs and the New style form (nothing saved).
- **Tests:** `OfficeFashionElectronicsTest` (4).
- **Next:** Today, the last page still on the old look.

## New back office, part 38: Departments, Tax and SSNIT rules, setup wizard (branch `office-last-pages`, base `main`)
- **Server:** `Office\HrSetupController` (departments list / save / archive; payroll rules read, verify through `HrService::verifyProfile`, export through `Exporter`) and `Office\SetupWizardController` (the wizard prefilled as the current one; finish as a multipart form: `OrgService::completeSetup`, then logo, icon and colour through `Branding`, a brand problem reported without undoing the setup). `office-api/me` now gives `setup` (`/office/setup-wizard`) while the company is not set up and the person may set it up. Routes `office-api/departments…`, `office-api/payroll-rules…`, `office-api/setup-wizard`.
- **Client:** `DepartmentsPage`, `PayrollRulesPage`, `SetupWizardPage`; the shell opens the wizard first when `me.setup` is given (the licence page stays reachable). Employees → Departments and Payroll → Tax and SSNIT rules now open the new pages. Paths `/admin/{departments, payroll-rules, setup-wizard}` → `/office/…`.
- **office-check:** Departments (and its New department dialog), Tax and SSNIT rules, the wizard's "already set up"; the "current page inside" step now uses **My profile** (your menu → My profile and settings).
- **Tests:** `OfficeLastPagesTest` (3).
- **Next:** My profile (part 39): details and photo, look, preferences, notifications, password, two-factor sign-in and passkeys — the last current page apart from the sign-in pages.

## New back office, part 35: Manufacturing (branch `office-manufacturing`, base `office-industries`)
- **Server:** `App\Domain\Office\ManufacturingScreen` (work orders with the new-order form, one order with materials / operations tables from `WorkOrderResource`, cost, time entries, checks and issue lines; BOMs with estimate, lines and operations, the BOM form; planning through the `ProductionPlanning` page; work centres with archive state) and `Office\ManufacturingController` (order create and release / output / inspect / issue / return / time / finish / cancel, job card PDF; BOM save, activate, revise, make, archive; planning raise one or all; work centre save and archive; product, unit and customer-order search). Routes `office-api/manufacturing/…`.
- **Client:** `MfgOrdersPage`, `MfgOrderPage`, `MfgParts` (table and New work order dialog), `BomsPage`, `BomPage`, `BomFormPage`, `PlanningPage`, `WorkCentresPage`. Paths `/admin/{work-orders(/id), boms(/create, /id, /id/edit), production-planning, work-centres}` → `/office/manufacturing/{orders(/id), boms(/new, /id, /id/edit), planning, centres}`. Names start `Mfg`/`Bom` so they do not clash with Maintenance's `WorkOrder*`.
- **Fix:** the `num()` helper in the Maintenance, Projects, Restaurant and Sensors screens trimmed zeros from whole numbers ("30" → "3"); it now trims only after a decimal point.
- **office-check:** opens the four from More (or a Manufacturing tab) where the module is on, New work order and New work centre dialogs and the New bill of materials form (nothing saved).
- **Tests:** `OfficeManufacturingTest` (3).
- **Next:** Fashion and Electronics (part 36), then Today.

## New back office, part 44: polish (branch `office-polish`, base `main`)
- **Renames:** Home → Business Portal (`HomePage` title, `LIST_TITLES.home`, TopLook tooltip, SideLook label `Portal` with aria-label/title "Business Portal" (owner: short label in the rail), `UserPrefs::homes` label, `Look` fallback tab, ProfilePage setting); panel `tiles` → "Action Centre" (`home/layout.ts`). Search has fixed entries (Business Portal, To-do) in `shell/Search.tsx`.
- **`form/SaveBar.tsx`:** the one save bar (31 form pages, `<SaveBar value={…}>`, `saveKey={false}` on the setup wizard). Sticky, flush: page containers set `--zx-pad-t/-x/-b` (ListParts, Home, Sale, Sales, Todo) and the bar takes them back with negative offsets/margins; `:not(:last-child)` keeps its distance when more follows (My profile). Ctrl+S presses the bar's last button (respects disabled/busy).
- **`unsaved.ts`:** one guard at a time (`setLeaveGuard`), `confirmLeave` used by `nav.navigate` and by Back (popstate: the page is pushed back, then asked), `beforeunload`. Dirty = the person typed/clicked/pasted in `main` since the values settled, and the values differ. Clean again when a non-GET request succeeds within 60 s of a save asked from the bar (`api.ts` `send()` reports every request). `shell/LeaveDialog.tsx`: Save and leave / Leave without saving / Stay.
- **Menu area:** `paths.areaOf` (menu page → PARENTS → own path); `atHome` = route `home` only.
- **Phones:** `useNarrow` in App forces SideLook under 760 px; SideLook panel `border-box`, `min(300px, 100vw − 96px)`; top row `minWidth: 0` on the search.
- **Top row:** TopLook grid `minmax(120px, 1fr) minmax(200px, 560px) auto` (the right column was a fixed share, so Create, the industry box, bell and name spilled over the search at 1280 px).
- **check:layout** adds 1280×720, 390×800 and `/office/customers/new`; fails when a save bar hangs above the window's bottom or top-row controls cover one another. **manual:screens** shows the light look in its own browser (the `me` answer's theme), whatever the dev account chose. **check:office:** Business Portal heading, Action Centre panel; `cancelForm()` answers the leave box; options picked from the open list only (`getByRole('listbox')`: the industry box's own options came first); a stop names its line.
- **Next (part 45, agreed):** branch selector beside the industry box — free; filters every list, report, Business Portal figure and To-do, and fills the branch on new documents; branches follow the chosen industry.

## New back office, part 39: My profile (branch `office-profile`, base `office-last-pages`)
- **Server:** `Office\ProfileController`: show; save (details, look, preferences — the whole set, so the new look's menu and Home are kept —, notifications, password with confirmation and the current password when the password or e-mail changes; `AccessService::updateOwnProfile`, audited; the session's password hash renewed); photo (multipart, through the same upload folder and `ProfilePhoto`); two-factor start / confirm / recovery-codes / disable through the panel's own `AppAuthentication` provider (secret and codes sealed with `encrypt()` for this person for 15 minutes; password and code checked; rate limits as Filament's actions; codes stored hashed; audited by the User model); passkeys options / store / remove through spatie's actions (options in the session, used once; audited by the Passkey model). Routes `office-api/profile…`.
- **Two-factor rule on the new back office:** `App\Http\Middleware\OfficeMfa` runs `EnsureMfaForLevel` on `/office/…` (redirect to the set-up page) and `office-api` (403 `mfa_setup` with the set-up address; `api.ts` opens it, path only, `/admin/…` only).
- **Client:** `ProfilePage` at `/office/profile` (from `/admin/profile`; your menu → My profile and settings). Passkeys use the SimpleWebAuthn file already shipped in `public/vendor`.
- **office-check:** My profile and its parts; the "page inside" step now uses "Confirm it's you" (a sign-in page, kept on the current look).
- **Recent pages:** the shell now records every rebuilt page with its title under its current-look address (`rememberPage`), not only the framed ones.
- **Tests:** `OfficeProfileTest` (5). Eight Office tests now give their signed-in staff two-factor (`withMfa`), as the new rule asks of people at their level.
- **Next:** "Confirm it's you" (part 40, owner 2026-11-26). Then only signing in and the two-factor set-up and challenge pages stay on the current look.

## New back office, part 41: Signing in (branch `office-signin`, base `office-confirm`)
- **Server:** `Office\SignInController` (`office-auth/state|sign-in|verify|choose|cancel`, open signed out, 30 a minute; `office-api/sign-out`): the current sign-in step for step (Filament `Login` + `App\Filament\Auth\Login`): e-mail or username; five tries a minute per address; `Timebox` around every failure; `canAccessPanel` before the challenge; the challenge kept in the session for 10 minutes; `MultiFactorChallenge` providers (app code with one-use codes, recovery codes, `SignInCode` sent before the challenge, choose / resend / by e-mail); its own rate limit; the password hash and access checked again before `Auth::login` (events: audit, new computer, support notice); session regenerated; back to the page asked for (only `/office/…`) or the person's home.
- **Two-factor set-up:** `/office/two-factor-setup` (`OfficeMfa` sends people there; the page, `office-api/two-factor-setup` and the profile's start / confirm stay open while the rule asks). `bootstrap/app.php` sends guests to `/office/sign-in`; `/office-signin` too.
- **Client:** `auth/SignIn.tsx` (`SignInApp`, `TwoFactorSetupApp`), started by `main.tsx` without the shell; passkey sign-in through the package's own routes (`/passkeys/authentication-options`, `/passkeys/authenticate`). Sign out = `office-api/sign-out`.
- **office-check:** signs in through the new page (password, then the app code).
- **Tests:** `OfficeSignInTest` (6); `OfficeShellTest` and `OfficeProfileTest` updated for the new addresses.
- **Next:** part 42, every address the server sends to the new look; part 43, the classic back office switched off (`/admin/login` and the classic panel stay until then).
- **For part 43:** the installation guide (chapters 1, 4, 5, 6, 7, 9, 10, 12, 19, and the sign-in screenshot `img/admin-login.png`) and the installers' last line still give `…/admin`; change them to `…/office` with the switch-off, and rebuild the screenshots.

## New back office, part 37: Today (branch `office-today`, base `office-fashion`)
- **Server:** `Office\TodayController::show` (`GET office-api/today[?yesterday=1]`): the same `OwnerToday` figures as the current page, payments as a list, and each attention item's new-look address (system health, review queue, expiry or batches) when the person may open it.
- **Client:** `TodayPage` at `/office/today` (from `/admin/today`, `?yesterday=1` kept): tabs Today / Yesterday, refreshes every minute.
- **Home screen:** `public/office.webmanifest` (start `/office/today`, scope `/office`) linked from `pos/office/index.html`, as `admin.webmanifest` is for the classic panel.
- **office-check:** opens Today from Insights and switches to Yesterday. The "current page inside" step now uses **Departments** (People → Employees → Departments), checking Recent and Favourites with it.
- **Tests:** `OfficeTodayTest` (2).
- **Still on the current pages (correcting part 36's note):** Departments and Tax and SSNIT rules (opened from Employees and Payroll, left as they were in part 21), My profile and the Setup wizard, plus the sign-in pages, which stay as they are.

## New back office: brand colours readable in light and dark (branch `office-contrast`, base `main`)
- **`pos/office/src/theme.ts`:** `themes(hex)` = Fluent's light/dark themes from the brand ramp, then `brandText` (every brand text token: Foreground1/2, Link, CompoundBrandForeground, Neutral*Brand*) set to the nearest ramp shade reaching `MIN_CONTRAST` 4.5:1 on `colorNeutralBackground1` (lighter in dark, darker in light; white/black if none), and `brandFill` (BrandBackground, CompoundBrandBackground/Stroke, BrandStroke1) set to the first shade reaching `MIN_CONTROL_CONTRAST` 3:1 against the page on which one text colour (`textOn`: white or black) reads 4.5:1 on the normal, hover and pressed shades. `contrast()` is WCAG's ratio.
- **`theme.test.ts`:** 13 brand colours (incl. navy, black, white, yellow, lime, pink) × light/dark: text tokens ≥ 4.5 on backgrounds 1–3; filled controls ≥ 3 and their text ≥ 4.5. The old theme failed all 13 in dark (navy links 2.9:1).

## Duplicates: warn, find, merge (branch `duplicates-merge`, base `lost-till-shifts`) — part 3 of 4
- **Migration** `2027_01_15_100001_merged_into`: `merged_into_id` (self FK, null on delete, indexed) on products, suppliers, customers, categories. Brands have no archive columns: a merged brand is deleted once nothing refers to it.
- **`App\Domain\Org\MergeService`:** `similar()` (phone = last 9 digits; e-mail; TIN normalised; barcode; name normalised without company words, or ≥90 % alike when ≥6 letters), `groups()` (union of same name / phone / e-mail / TIN per industry), `preview()` (moves + blockers), `merge()` (through `Recorder::save` per moved row so branch servers get snapshots; audit `{kind}.merged_from` on the kept one, `{kind}.merged` on the copy), `block()` for pages (`into`, `from`, `can`). Permission per kind: catalog.manage / suppliers.manage / customers.manage (anywhere).
- **Blockers:** product: different base unit, stock on hand ≠ 0 per store, a unit with barcodes the kept product lacks; supplier: balance ≠ 0, open POs (draft, pending approval, approved, partly received); customer: balance ≠ 0; all: same record, already merged, kept one archived, different industries.
- **Loyalty:** moved as `merge_out` / `merge_in` entries (the ledger takes one entry per document and type: one type dropped the second, found by the test). Moved points do not expire (not `earn`).
- **API** (`MergeController`, office-api, MFA group): `merge/{kind}/similar|groups|preview|candidates`, `POST merge/{kind}`. Pages: Customer, Supplier, Product show `merge` (notes + *Merge into…*); category and brand lists row *Merge into…* (`can_merge_record`); forms show `SimilarWarning`; new page `/office/duplicates` (Filament menu entry `PossibleDuplicates`, System group; `office-routes.json` regenerated).
- **Tests:** `MergeDuplicatesTest` (5: finding, customer merge with points and gift card and blockers, product merge with barcodes and stock blocker, category and brand, the office endpoints and page notes); check:office opens *Merge into…* on a product and the Possible duplicates page.
- **Next:** part 4, industry branding.

## Form next steps and back links (branch `form-next-steps`, base `main`)
- **`office/src/list/BackLink.tsx`:** the page back link (`data-back`, align-self/justify-self start, fit-content); 76 pages converted from `<Button appearance="transparent" icon={<ArrowLeftRegular />}>` and the outlined ones in bars. Not converted (not page links): Home's Move left menu item, Report builder's Back to the summary, Setup wizard's step Back.
- **Probed:** a throw-away script (office-check's sign-in) opened the 182 static `/office` routes and the first record of each list (41): all 44 back links within 24 px of the title's left. The owner's screenshot was of an older build (part 1 already aligned direct children); the shared component covers the nested ones.
- **`office/src/flash.ts`:** one-time message for the next page (sessionStorage). Adjustment, Transfer and Purchase order pages show it.
- **Forms:** AdjustmentFormPage (`save('post'|'submit')`, Post confirmed with `Ask`; Submit when the value is above `form.approval_limit`), TransferFormPage (`save(true)` → dispatch, confirmed), PurchaseOrderFormPage (`save(true)` → submit). A failed next step leaves the draft and a warning message on its page.
- **`SaveBar`:** `hint` beside the buttons; a default "Fill in the boxes marked * to save." when the last button is disabled (not when it reads "…"); Ctrl+S and the leave dialog's Save press `button[data-save]` first (never "Save and post").
- Not changed: direct purchases, cost runs, counts (their next step depends on a reason or a second person; their pages handle it).

## Industry branding (branch `industry-branding`, base `duplicates-merge`) — part 4 of 4
- **Migration** `2027_01_16_100001_industry_branding`: industries `trading_name`, `brand_color`, `brand_menu_color`, `brand_receipt_logo` (null = as the company); `brand_assets.industry_id` (FK, cascade, indexed), unique (tenant, kind, coalesce(industry)).
- **`Branding::forTenant($tenant, ?$industryId)`:** industry image of each kind first, then the company's; colour, menu colour, receipt logo fall back; `company` = trading name or company name, plus `legal_name`, `trading_name`, `industry_id`. Industry images are served at `/brand/{slug}/{kind}?i={industry}`. `logoDataUri(..., industryId)`, `industryOfBranch()`, `nameForBranch()`, `saveIndustry()`; `upload()`/`remove()` take an industry. Company-level image lookups now say `industry_id is null`.
- **Where it applies:** till bootstrap (`brand` of the device's branch's industry + `trading_name`); `PrintController::companyOf()` adds `industry_id`, `trading_name` (print layout and receipt copy: trading name as title, legal name beneath, industry logo); storefront (shop's branch); `ReceiptSender`, `NotificationRelay` (invoice, payment) `company` var = trading name; office `me` = `IndustryContext::selected()` brand (scope change reloads the page). Supplier-facing documents keep the legal name.
- **Office:** Branding page *Brand for* (shown with 2+ active industries), trading name, receipt logo *As the company / Printed / Not printed*; `CompanyScreen::branding(?industry)`, endpoints take `industry`.
- **Till:** `src/tradeName.ts` (`tradeName`, `legalBeneath`) on the screen receipt, ESC/POS receipt (legal name beneath), slips, dosage labels, sign-in side.
- **Tests:** `IndustryBrandingTest` (2), `escpos.test.ts` (trading name then legal name); branding, print, storefront, messages, receipts, invoice suites pass; check:office opens Branding and picks an industry.
- **The four parts of the 2026-11-28 plan are done.**

## Lost-till shifts (branch `lost-till-shifts`, base `pay-window-fixes`) — part 2 of 4
- **Migration** `2027_01_14_100001_shift_taken_over`: `shifts.taken_over_from_device_id` (FK devices, null on delete, indexed).
- **`ShiftService`:** `leftOpenFor($device)` = open shift on the same till whose device is not active, or silent (`last_seen_at` and `health_at` older than `LEFT_OPEN_SILENT_MINUTES` = 15); only when this device has no shift. `takeOver()` moves `device_id`, keeps the old one in `taken_over_from_device_id`, audit `shift.taken_over` (reason + approving manager). `resolve()` also finds a shift taken over from the device (old device's queued sales). `closeFromOffice()` accepts vault-session shifts and calls `CashControl::countedInOffice()` (session → counted, teller count = manager's, audit `vault.counted_in_office`).
- **API:** bootstrap `left_open` {id, opened_by, opened_at, sales, device}; `POST pos/shifts/take-over` {shift_id, reason, approval{username,pin}}, permission `cash.setup` at the till (a manager may approve their own; same as till settings).
- **Office:** `ShiftsScreen` close action on vault shifts too, `expected_now` null and `cash_vault` true for them (blind); `ShiftPage` dialog text for the vault case; `DevicesScreen` row `open_shift`; Devices list link and revoke-dialog warning; Till shifts *close it on the till or here*.
- **Till:** `Setup.tsx` `LeftOpen` before the open-shift form (offline: shown, Continue disabled until the connection is back); `api.takeOverShift`; after it, `load()` picks the shift up from bootstrap as usual.
- **Tests:** `LostTillShiftTest` (take-over with PIN checks, old device resolves, close; revoked offered at once, live device never; vault close in office then cashier receives), `e2e/left-open-shift.spec.ts` (continue with wrong then right PIN; open a new one instead).
- **Next:** part 3, duplicates.

## Payment window and small fixes (branch `pay-window-fixes`, base `main`) — part 1 of 4
- **Plan (owner 2026-11-28, all free, fixes first):** 1) this; 2) lost-till shifts (vault shifts closable from the back office, a re-added till takes over the open shift with a manager's approval, revoking offers to close the shift); 3) duplicates (merge into…, warn at create, Possible duplicates page; delete never-used, archive used); 4) industry branding (logo, dark logo, icon, colour, optional trading name; till and receipts, back office when the industry is chosen, printed documents, customer screens; legal name and TIN stay).
- **Probed:** `e2e/till-windows-fit.spec.ts` (from the momo spec's set-up) measures every payment method (with and without a customer: 5 and 7 ways) and the customer, calculator, return and drawer windows at 1366×768, 1280×650, 1024×600; the bottom buttons must be on screen and not covered (`elementFromPoint`). Before: at 1024×600 mobile money's Add and Back were below the window and *Report a problem* sat on it.
- **`Pay.tsx`:** `.pay-window` (flex column, fixed height `min(700px, 100dvh − 24px)`), `.pay-scroll` (payments, methods, form), `.pay-foot` (Back, Add via `form="pay-add"`, Complete sale). `.pay` stays as it was for the 11 other windows that share it.
- **`App.css`:** `.modal` z-index 30 (corner chips are 20); `.modal > .card` max-height and scroll; its last `.row` sticky at the bottom.
- **Office:** `ListParts` page `& > .fui-Button` align-self start; `DataTable`/`ReportTables` `.end .fui-Text` inherits the alignment (Fluent's Text sets `start`).
- **Server:** `DeviceHealth::record` sets `last_seen_at`; `DevicesScreen` health null for an inactive device. `DeviceHealthTest` covers both.
- **Found for part 2:** the open shift in the owner's screenshot is on a cash-control vault session: the back office hides *Close shift* (vault shifts close at Cash → Shifts and vaults) and that page waits for the teller's close, so it can never close.

## Desktop till receipts in the screen receipt's layout (branch `receipt-print-layout`, base `main`)
- **Found:** two receipt layouts. The screen receipt (`Receipt.tsx`, printed by the browser's print window) and the desktop till's silent ESC/POS print (`escpos.ts` via `hardware.printReceipt` → Tauri `print_raw`), used as soon as a receipt printer is chosen in the desktop till's settings. The ESC/POS layout was simpler (name line, "qty x price … total") and filled every line to exactly 48 characters; the client's printer wraps a completely full line, so every amount printed below its label. The company name at double width (24 characters) broke a 25-character name mid-word. Probed: the till's own bytes were exactly 48 per line, each amount beside its label.
- **`escpos.ts`:** `room` = width − 1 for columns and rules; `wrap()` and `wrapped()` (between words); company name double only when it fits `room / 2`, else bold and wrapped; item table on 80 mm (SN 3, Item, Qty 5, Price 8, Total 9; amounts without the currency, *Amounts in GHS*), names wrapping in the Item column; a unit too wide for Qty goes with the name; a row still too long falls back to name + "qty x price … total"; 58 mm keeps the two-line items.
- **Tests:** `escpos.test.ts` (10): no line reaches the width on 80 and 58 mm, each amount beside its label, long and short names, the carton unit and huge amounts.
- **To confirm on the client's printer:** print a sale after the update (the cause was the printer wrapping full lines; the layout now never fills one).

## Till: readability in dark checked; Esc closes its windows (branch `till-contrast`, base `main`)
- **`e2e/a11y-desktop.spec.ts`:** new test, run in dark and light with the brand on: axe (WCAG 2.2 AA, serious/critical) on Enrol, Sign in, Sell, Payment, Receipt, Drawer and Till settings. Before: dark only on the Receipt. All pass; the brand colour is only the 4 px line at the top (`App.css .app`), the till palette (`App.css :root` / dark) is fixed.
- **Esc:** 14 till dialogs without it now close on Esc (`onKeyDown`, `stopPropagation` so only the innermost closes; not while saving): CameraScan, Drawer, Electronics repairs, Fashion alterations, ManagerApproval, Restaurant move, RestaurantExtras bookings / waste recorded, ReturnScreen store credit, Sell credit approval, Services appointments, Slip, TillSettings manager approval, Van route. Found because the new test could not close the Drawer.
- **Docs:** teller card (Esc); installation guide chapter 7 "Finding a page" described the old side-menu search (now the Search box, Ctrl+K).

## Till new look, part 1b: favourite tiles per branch (branch `till-favourites`, base `till-new-look-1`)
- **Data:** `branches.till_favourites` (jsonb, ordered product ids; migration `2027_01_12_100001`), not `settings` (rewritten on every branch save with the company-setting overrides only).
- **Domain:** `OrgService::setTillFavourites` (permission `pos.settings` on the branch; active products the branch sells; max `MAX_FAVOURITES` 48; audited `branch.till_favourites_changed`).
- **Back office:** `TillFavouritesController` (`GET office-api/till-favourites[?branch]`, `GET …/products?branch&q` name/SKU/barcode, `POST …/{branch}`), branches = `Erp::branchIds('pos.settings')` (so the industry/branch picker narrows them too). Page `pages/TillFavouritesPage.tsx` (branch, SearchPicker, ordered list with up/down/remove, SaveBar). Menu entry: `App\Filament\Pages\TillFavourites` (Sales section; view `filament.pages.office-page`), `paths.ts`, `office-routes.json` regenerated.
- **Till:** `pos/catalog` sends `favourites` (in order, only products sold there); `catalogVersion` includes `branches`. `ProductTiles` puts a **Favourites** tab first and opens on it.
- **Save bar:** `usePageStyles().page` is a flex column (children do not shrink); `SaveBar` `marginTop: auto`, so it sits at the window's foot on short forms.
- **Tests:** `OfficeTillFavouritesTest` (3); till e2e favourites tab.

## Till new look, part 1: theme, tiles and the selling screen (branch `till-new-look-1`, base `main`)
- **Owner decisions (2026-11-28):** tiles + cart by default, with a setting for the old layout in the new look; tiles free; the company colour on Pay and each window's main button; order: 1 shell + selling, 2 payment and receipt, 3 drawer / shifts / cash-up, 4 returns and approvals, 5 sign-in, settings and the industry screens. **Next (part 1b):** choose each branch's favourite tiles in the back office.
- **Theme:** `src/ui/TillTheme.tsx` wraps the app (main.tsx) in Fluent's `FluentProvider` with `themes()` from `office/src/theme.ts` (one source for brand contrast), light/dark from `<html data-theme>` or the device; `applyBrand()` sends the company colour (`ui/brandEvent.ts`). `App.css .till-root` maps the till's CSS variables (--bg, --panel, --text, --muted, --line, --primary, --accent) to Fluent tokens, so every screen follows; status colours stay the till's.
- **Catalog:** `GET pos/catalog` sends `categories` (the categories of the products sold there); `catalogVersion` includes the categories table. Till stores them in the cached catalog.
- **Selling screen:** `screens/ProductTiles.tsx` (category TabList + tile grid, up to 60 per category, accessible names "Name, price[, stock]"); shown while the search box is empty and `prefs.layout === 'tiles'` (prefs.ts, Till settings → Selling screen). Layout: `.sell` flex column, `.work` two-column grid filling the height (the old grid left the panels half-height); `.pay-btn`.
- **Tests:** a11y e2e catalog has categories; new tests for tiles and the list layout; axe excludes Fluent's Tabster focus sentinels (`[data-tabster-dummy]`). E2E clicks on quick-cash amounts are scoped to the Payment window and cart checks to the Cart (a tile can show the same text). `PosSaleTest`: categories in the catalog and a rename refreshes it.
- **Size:** Fluent adds ~51 KB gzip to the till (vendor 14 → 65 KB); precache 709 → 904 KB.

## Till new look, part 2: payment and receipt (branch `till-new-look-2`, base `till-favourites`)
- **Pay.tsx:** `ICON` per way to pay (Fluent icons, aria-hidden, names unchanged), `.pay-totals` (due large, brand foreground), `.pay-methods` grid tiles (role tablist "Ways to pay"), `.quick-cash` group "Cash received: quick amounts".
- **Receipt.tsx:** `.receipt-paper` (receipt and kitchen ticket, printed as before) + `.done-panel` (region "Sale complete" / "Refund done", no-print): total, *Change to give* (`change_minor`), New sale (autofocus), print buttons, SendReceipt (grid). Print receipt is no longer a primary button (New sale is the one main action). Print CSS: `.till-root` white, no shadow on the receipt.
- **Tests:** a11y e2e mock computes `change_minor` from the tendered amounts; new test: quick GH₵ 60 → *Change to give* GH₵ 2.00, New sale focused. Axe passes on Payment and Receipt in light and dark.
- **Next:** part 3, drawer, shifts and cash-up.

## Till new look, part 3: drawer, shifts and cash-up (branch `till-new-look-3`, base `till-new-look-2`)
- **Drawer.tsx:** actions as `.pay-methods` tiles with icons (tab list unchanged, names unchanged); fields in `.drawer-fields` (two columns from 600 px); `.drawer` 860 px wide.
- **Setup.tsx CloseShift:** `close-shift` class: 900 px wide, other checks in columns, total counted large (brand), buttons sticky at the bottom.
- **scanner.ts:** keys timed by `KeyboardEvent.timeStamp` (when pressed) instead of when handled; `SCAN_GAP_MS` 35 → 50. Unit cases: 45 ms (slow till) is a scan, 80 ms (fast typist) is not. Handheld e2e types with no delay, as a scanner.
- **Local e2e flakes under full-suite load** (handheld scan count, the slow-server receipt without its GRA code): each passes alone and in CI (retries 1); both are the till's own safeguards (scan speed, 4 s sale wait) meeting a loaded test machine.
- **Next:** part 4, returns and approvals.

## Till new look, part 4: returns and approvals (branch `till-new-look-4`, base `till-new-look-3`)
- **Sell.tsx:** the customer chip / *Customer (F4)* moved from the top bar to `.cart-customer` at the top of the Cart region (names unchanged): the top bar wrapped to two rows when a customer was chosen.
- **ReturnScreen.tsx:** `return` class (820 px, full-width table), refund as `.pay-totals` large (same look as Due).
- Approval windows (ManagerApproval, supervisor credit approval) keep their layout; part 1's theme gives them the new colours and part 3 gave them Esc.
- **Next:** part 5, sign-in, till settings and the industry screens.

## Till new look, part 5a: sign-in (branch `till-new-look-5a`, base `till-new-look-4`)
- **`screens/SignInSide.tsx`** wraps `Login` (App.tsx): reads the cached `bootstrap` (company, branch, till, brand, timezone) and the cached logo (`cachedImage`, dark logo first); a till that never started shows the card alone. Region (`aside`) named after the company.
- **CSS:** `.signin-layout` (two columns, one on a narrow screen), `.signin-brand` on `--colorBrandBackground` with `--colorNeutralForegroundOnBrand` text, all at full strength (dimmed text failed axe).
- **Tests:** the daily-screens a11y test signs out and checks the sign-in with the company side, light and dark.
- Till settings, open shift and the lock screen keep their layout (already clear); they have the new colours since part 1.
- **Next:** part 5b, the industry screens (restaurant, pharmacy, fashion, electronics, services, van, handheld).

## Till new look, part 5b: the industry screens (branch `till-new-look-5b`, base `till-new-look-5a`)
- **Checked by screenshot (18 windows):** each industry test photographed every window it opens at 1366×768.
- **ProductTiles:** `hidden` (restaurant `service_charge.product_id`, fashion `alteration_product_id`) never shown; `styles`: one tile per fashion style (first variant stands for it; Sell's `add()` opens the StylePicker), named after the style, no stock note. E2E: fashion (one Kente dress tile, no Alteration), restaurant (no Service charge tile).
- **Prescription (`.rx`):** rows of fields share the width (`:has(> label)`), the patient line spreads out.
- **Handheld e2e:** the out-of-box scan is dispatched in the page as one burst (Playwright's keyboard sends each key on its own round trip, ~25 ms apart, more under load; the trace showed 176 ms for 7 keys).
- **Remaining local flakes under load:** offline-till "sign-in ran out" (the connection check timed out, the till went offline), a11y "prints by itself" (4 s sale wait); both are the till's safeguards, pass alone and in CI.
- **The till restyle is complete** (parts 1–5b).

## Training guides for the new back office; Ask for access in the new look (branch `training-guides`, base `main`)
- **Guides:** every "Section → Page" in `docs/training` checked by script against the owner's real menu (`office-api/menu` with all industries and branches), and button names against the new pages. Fixed: supervisor (Expense claims, Till sales, Set till PIN, Retry refused is on the till / Resolve in the review queue), accountant (Import data (CSV / Excel), Bank & cash reconciling), manager/owner (Business Portal, picker section, Insights tabs, Insights → Today), video scripts, stock controller (New purchase request), new-features checklist (search Ctrl+K, picker, unsaved changes). Manual chapters 7, 9, 13 and `docs/admin-manual.md`: Add a user, Register a device, Set till PIN, `/office`.
- **Ask for access:** `api.ts` `call()` sends `NO_ACCESS` on a refused read (403 on GET); `shell/NoAccessBar.tsx` (keyed by address, above every page) shows why, **Ask for access** (note optional) → `POST /access-request` (now answers JSON `{told}` when asked for JSON), and can be closed. Test in `AccessAndMenuTest`.
- **Not verified with a low-level account** (none seeded): a page that quietly reads something a role may not see would show the notice too ("or to part of it"); it can be closed.

## Count badges no longer cut (branch `badge-clipping`, base `main`)
- **Probed:** a throw-away script (office-check's sign-in) answered `/office-api/todo-count` and `/office-api/notifications/count` with 150 and measured each `.fui-CounterBadge` against every ancestor that clips (overflow not visible), in both looks at 1366 and 390 wide. Before: the Fluent Button cut 4–6 px off the right of the To-do and bell badges; the menu band (overflow-x auto) did not cut them.
- **Fix:** `overflow: visible` on the To-do button (TopLook `badgeHost`) and the bell's button. The side menu's To-do is a plain button and was whole. No other badge sits outside its box (searched for negative offsets).

## Branch branding (branch `branch-branding`, base `guide-new-look`)
- **Probed (owner's screenshots, production):** logos and colours already followed the chosen industry; the name stayed the group's. `OfficeController::me` used `Branding::forTenant(...)['company']` = trading name ?: tenant name; the classic `PanelBrand::industryCompany()` (owner 2026-10-22) used the industry's legal entity name and was never carried to the new back office. The till already used the branch's legal entity (`PosController` company name).
- **Migration** `2027_01_18_100001_branch_branding`: branches `trading_name`, `brand_color`, `brand_menu_color`, `brand_receipt_logo`; `brand_assets.branch_id` (FK cascade, indexed); unique (tenant, kind, coalesce(industry), coalesce(branch)) replaces the per-industry index.
- **`Branding::forTenant($tenant, ?$industry, ?$branch)`:** images branch → industry → company (`assetsFor()`), fields likewise; `company` = trading (branch, industry) ?: legal entity (branch's, else industry's) when a branch or industry is chosen ?: tenant; `legal_name` = that entity ?: tenant; `branch_id` returned. Images at `?b=` (branch) / `?i=` (industry). `nameForBranch()` uses it. `saveIndustry()` takes a Branch too (audit `brand.branch_saved`); `upload()`/`remove()` take a branch.
- **Callers:** till bootstrap (device branch), `companyOf` (`branch_id`, branch trading name first), print layout and receipt, storefront (shop branch), office `me` (`IndustryContext::selected()`, `BranchContext::selected()`; menu colour when either is chosen).
- **Office:** Branding page *Brand for* with Industries and Branches groups; level passed as `industry=` / `branch=`; inherited images shown faded; logo colour suggestion only for the company; receipt logo *As its industry / As the company*.
- **Tests:** `BranchBrandingTest` (3), `IndustryBrandingTest` updated (an industry without a trading name shows its legal entity).

## Customer screen, part 1 of 3 (branch `customer-display-1`, base `main`)
- **Found:** no customer display existed (the spec lists it); the desktop till opened one window.
- **`src/customerDisplay.ts`:** `publish(state)` over `BroadcastChannel('zx-customer-display')` + last state in localStorage (a screen opened mid-sale shows it); `subscribe()`; `isCustomerScreen()` (`?display=customer`); `displayBrand(boot)` (trading name via `tradeName`); `openCustomerWindow()` for the browser till (Window Management API `getScreenDetails` when allowed, else a popup to drag).
- **`screens/CustomerScreen.tsx` + `customerScreen.css`:** stages idle / sale / pay / done (done → idle after 20 s); logo from the till's image cache (offline); vmin-based sizes; stacked layout on portrait/small screens. `main.tsx` renders it instead of the till for `?display=customer`.
- **Publishing:** Sell (sale or idle; not while paying), Pay `onProgress` (total, paid = applied + change, due, change), Receipt (done: paid = paid_minor + change_minor, what was handed over).
- **Desktop (pos/src-tauri):** commands `list_monitors`, `open_customer_display(monitor)` (window "customer", no decorations, positioned on the monitor, full screen, not focused, only the till's server), `close_customer_display`; added to build.rs and capabilities/till.json. `cargo check` passes. App opens it once at start when `prefs.customerScreen`; Till settings opens/closes on save.
- **Prefs:** `customerScreen`, `customerMonitor`; Till settings fieldset *Customer screen*. Also fixed: `changes()` missed `layout` (Selling screen alone did not save).
- **Tests:** `e2e/customer-screen.spec.ts` (till + customer window in one browser: welcome with the branch's name, item and total, brand colour, part payment *To pay*, thank you with change and *Paid 100*, welcome again); `BranchBrandingTest` adds *starts a till with its branch's brand* (owner's yes, 2026-11-29). Screenshots checked at 1920×1080 and 800×480.
- **Not covered:** restaurant bill payments (BillView) do not publish yet.
- **Next:** part 2, idle slideshow and the branch's MoMo/GhQR merchant QR.

## Customer screen, part 2 of 3 (branch `customer-display-2`, base `customer-display-1`)
- **Migration** `2027_01_20_100001_display_images` (tenant, branch nullable = every branch, kind slide|momo_qr, caption, sort, is_active, base64 data, size, sha256, origin_node, version; FKs indexed). Model `DisplayImage`; replicated in the `org` group (`display_image`).
- **`App\Domain\Pos\DisplayImages`:** `of(branch)`, `forTill(branch)` (own slides first, then every branch's; own QR else every branch's; `slide_seconds` 8), `upload()` (6 MB in; `Branding::reencode` now public with `slide` 1920 JPEG on white and `qr` 1000 PNG; 900 KB stored; 12 slides max; one QR per place, replaced), `change()` (caption, shown, move up/down), `remove()` (emptied, so it replicates). Permission `pos.settings` at the branch, or anywhere for every branch. Audit `display.image_*`.
- **Public** `/display/{slug}/{id}?v=` (DisplayImageController, sandboxed, cacheable). **Office** `/office-api/customer-screen` (index, upload, change, remove); page `CustomerScreenPage.tsx`; menu Sales → Customer screen (`Filament/Pages/CustomerScreen`); `office-routes.json` regenerated.
- **Till:** bootstrap `display` → `boot.display` → `displayBrand().pictures`; CustomerScreen `Slideshow` (cached images, crossfade, reduced motion respected) when idle with slides; `MomoQr` in the pay stage when `method === 'momo'` and a QR exists and something is due (Pay's `onProgress` now sends the method).
- **Tests:** `CustomerScreenTest` (2), `e2e/customer-screen.spec.ts` + slides and QR test.
- **Next:** part 3, the pole display (2 lines, USB/serial) on the desktop till.

## Guide in the new look (branch `guide-new-look`, base `main`)
- **The switchover task of the 2026-11-18 decision:** the screenshot script already used the new back office (part 43); this rewrites the menu paths and retakes the pictures.
- **Menu paths:** taken from the real menu (`/office-api/menu`, saved to `.local-secrets/office-menu.json` by a throw-away script), mapped by `Look::TABS` (section → tab): System, Company, Messages → Setup; Catalog, Pricing & tax, Maintenance, Sensors → Stock; Cash, CRM, Projects, Service desk, Online → Sales; People & access, HR & payroll → People; Pharmacy, Grocery, Restaurant → Industries → (industry); Services pages → More. Renamed pages: Sales → Till sales, Till shifts, Review queue; Close the day under Sales; Budget vs actual under Finance → Reports; the Insights page's tabs as Insights → Insights → (tab); posting = Finance → Journals → Post now; reconciling = Finance → Bank & cash → Reconcile; Setup → Branding.
- **Guides:** 232 bold paths + plain and caption mentions in docs/manual and docs/training; Windows' own "Settings → System → …" left as is. **App:** 323 mentions in 244 files (server/app incl. the classic code that still feeds pages, views, tests, office and till sources).
- **Pictures:** `npm run manual:screens` retook 52; new `duplicates`, `till-favourites`; `import-check` (was a classic picture) now made by the script: a two-row file with an unknown unit, Check file (nothing saved). New section 9.6a (selling screen, favourites, list layout).
- **Tests:** parallel PHP tests need per-process databases this PC does not have (1238 failed at the database); the suite was run in one process.

## Customer screen, part 3 of 3: pole display (branch `customer-display-3`, base `customer-display-2`)
- **Rust `src-tauri/src/pole.rs`:** `frame(l1, l2)` = ESC @, FF, then each line ASCII-only (₵ → GHS, accents dropped), cut/padded to 20; `show(port, baud, …)` over `serialport` (already used by the scale). Tests: frame shape, ASCII and cutting. Config/Hardware `pole_port`, `pole_baud` (saved by `set_settings`); commands `pole_show` (no-op without a port), `pole_test`; build.rs, capabilities/till.json, autogenerated permission files.
- **TS `src/pole.ts`:** `poleLines(state)` per stage (idle name/Welcome; sale last item + TOTAL; pay TOTAL/TO PAY, or PAID/CHANGE once change is due; done CHANGE/Thank you), `spread()` never cuts the amount; `pole.test.ts`. `customerDisplay.publish()` sends to the pole on the desktop till (skips repeats; a failure never blocks a sale). Till settings: *Pole display (2 lines)* with port (not the scale's), speed and Test.
- **Tests:** cargo test (pole + scale), vitest 117, e2e run one worker at a time (see below).
- **Environment note (2026-12-01):** this PC's Vite dev server answered too slowly when several test browsers loaded the till at once, so every e2e test timed out in parallel, with or without this change (checked by stashing it); one worker at a time they pass. Also, the dev Redis (Memurai service) was stopped after a restart, making every page take seconds; started as a user process.
- **The customer display plan (3 parts) is complete.**

## Security updates (on `customer-display-1`, merged up to `-2` and `-3`)
- CI's `composer audit` and `npm run audit` failed on new advisories (2026-11-28). `composer update "filament/*" --with-dependencies` → Filament 5.12.3 (Livewire and other dependencies moved with it); `npm update cross-spawn` → 7.1.2.
- Filament 5.12 added `?Model $relatedRecord` to `getTooltip`, `getCharacterLimit`, `getCharacterLimitEnd`, `getCopyableState`: `App\Filament\Support\CleanTextColumn` updated (the only class extending a Filament component). `ListExportsTest` called `resetTable` directly; it now presses *Show all products*.
- Full PHP suite in one process: 1171 passed, 94 skipped, then the one fixed test passes. Till vitest 115, builds pass.

## Classic removal, part 1: the office's own menu (branch `office-own-menu`)
- `server/app/Office/MenuRegistry.php`: every menu page (181 rows): label (a closure where it depends on the person: Tickets / My requests), section, sort, registration order, icon, office path, classic path, class, badge, create, model label. Generated once from the classic registrations; edit by hand from now on.
- `Look::tabs()` / `quickCreate()` read the registry: a page shows when its class's `shouldRegisterNavigation()` and `canAccess()` allow (still the classic classes' rules, until part 3), sorted by sort (none = -1), then order; sections in the classic panel's order. `Look::homeUrl()` is `/office/`.
- The classic panel's own band, side menu, page icon and Shortcuts widget use `Look::classicTabs()` / `classicQuickCreate()` (the old builders), kept until part 6; `OfficeMenuRegistryTest` proves both menus match (owner, owner before setup, ten roles) and that every classic page is listed.
- Next: part 2, shared helpers out of `app/Filament/Support` (plan in memory/decisions).

## Classic removal, part 2: shared helpers out of `app/Filament/Support` (branch `office-shared-helpers`, on top of part 1)
- Moved whole to `App\Support\Ui`: `FinanceUi`, `ServiceUi`, `ProjectUi` (no Filament in them).
- Split: the plain part moved to a base class and the classic class extends it, keeping only what needs Filament:
  `App\Support\Erp` (user, actor, can, canForIndustry, canAnywhere, companyWide, branchIds; signs in with the `web` guard, as the panel did) ← classic `Erp` keeps `run`, `askToReconfirm`, `sentForApproval`;
  `App\Support\Ui\Fields` (unitLabel, stockOf, serialised, warehouses, bins, qty); `CrmUi` (canView, canManage, scope, branches, people); `QuickCreate::existing`; `LocalAvatars` (initials, svgDataUri); `PanelBrand` (all but `colors`).
- Outside `app/Filament`, only classic-only uses still name the classic helpers: the panel providers (PanelBrand colours, avatar provider), `ReconfirmTest` (`Erp::run`), `IndustryConfinementTest` (`Fields::productUnit`), and tests of ArchiveUi, CashCountForm, CleanTextColumn, TableExport; all go with part 4.
- Done by a script (split by method, then imports rewritten); pint run on every changed file.
- Next: part 3, the rules borrowed from classic Resource/Page classes (canAccess, canCreate, reportContent…) moved into the domain or the Office screens; the menu registry then stops asking the classic classes.

# 2026-12-03 — access checked on every request of the new back office

- Branch `office-access-check` (from main). `User::canUseBackOffice()`; `OfficeMfa` signs out an account that may no longer use the
  back office (switched off, or the support account turned off) on its next request. Test: `OfficeAccessCheckTest`.
- Same Laravel 13.45 lock as the idle sign-out PR (identical change, merges cleanly).
- Classic removal part 4 (branch `office-no-classic-screens`) continues; `HealthWatchTest`'s support switch check moves to this behaviour.

## Classic removal, part 4: classic screens removed (branch `office-no-classic-screens`, on top of part 3, PR 310)
- Deleted:
  - `app/Filament/Resources`, `Widgets` and `Vendor`;
  - every classic page except the four that part 5 replaces (ConfirmItsYou, SetupWizard, LicensePage, and Dashboard, which now only opens `/office/`);
  - `app/Filament/Support` (only Erp, LocalAvatars and PanelBrand remain);
  - `app/Livewire`, `App\Support\Dashboard\Panels` and `AccessService::updateOwnDashboard`;
  - `Look::classicTabs`, `classicQuickCreate`, `pageIcon` and `htmlClasses`;
  - the list macros and bindings in AppServiceProvider (CleanTextColumn, TableExport, asPerson, caps, Create/Edit authorisation);
  - the classic views (layout, widgets, pages, livewire, banners, progress overlay, connection notices);
  - `public/css/seslabs/new-look.css`, `public/js/seslabs/hscroll.js` and `public/admin.webmanifest`;
  - `VendorPanelProvider`.
- `AdminPanelProvider` is lean. It keeps the sign-in, profile, two-factor and passkey hooks, the tagline and `admin.css`, and it no longer discovers resources, pages or widgets.
- New, around every page:
  - `GET /office-api/frame` (`Office\FrameController`): the banners and `powered_by` (also in `office-auth/state`), and `can_let_support_connect`;
  - `POST /office-api/problems` (throttle 10/10 min);
  - `pos/office/src/connection.ts`: reach, stall limit, misses and failureText;
  - `shell/Frame.tsx`: FrameBanners, PoweredBy(Line), ConnectionNotices and ProgressCard;
  - `shell/ReportProblem.tsx` and `shell/Calculator.tsx`, with `calc.ts`.
  - `OfficeController::page()` injects the support and licence metas and the ZionEX loader into `#root`.
- Search: `App\Office\Search` (48 kinds) answers `/office-api/search`. `OfficeSearchTest` checks it against the frozen `tests/fixtures/office-search.json`. That file was compared live with the classic search for 9 roles × 13 searches before the classic pages went; refreeze it with `OFFICE_SEARCH_FREEZE=1`.
- `Route::fallback` → `ClassicOff@fallback`: a GET to a deleted `/admin/...` page opens its new page. `office-routes.mjs` keeps every mapped classic address, so a regenerated map does not shrink.
- The licence server loads `routes/vendor.php` and the sync API from AppServiceProvider (when `license.server.enabled`).
- Left for later:
  - `User::canAccessPanel`'s `vendor` branch is dead. PR 313 edits the lines beside it, so remove it in part 6.
  - `PharmacyPanelRules` stays because it is in the frozen rules fixture.
  - The `users.dashboard` column stays as data.
- Tests:
  - deleted: ListLinesTest and NoForbiddenLinksTest;
  - classic parts moved: BrandingTest, LogoLoaderTest, RemoteAccessTest, SupportConsoleTest, VendorLicensingTest and LicenseSyncTest (`license:sync-device`);
  - BackOfficeTest, SignInProtectionTest and FirstSignInTest still use the kept classic sign-in pages (part 5).
- Next: part 5 replaces the classic sign-in, setup wizard, ConfirmItsYou, the licence page and the last Filament/Livewire uses. Part 6 runs `composer remove`.

## Classic removal, part 5: sign-in, setup, Confirm it's you and the licence page (branch `office-no-classic-signin`, on top of part 4, PR 314)
- **Merged in:** `office-session-guards` (PR 312) and `office-access-check` (PR 313). Both touch files this part edits (`routes/web.php`, `SignOutWhenIdle`, `User`). Merge those two first, or close them as included here.
- **Deleted:**
  - all of `app/Filament`: Auth, Pages and Support;
  - `AdminPanelProvider`, with its line in `bootstrap/providers.php`;
  - `RedirectToSetupWizard` and `HomeLoginResponse`;
  - the views `filament/*`, `vendor/passkeys/livewire` and `access/idle`, and `public/css/seslabs/admin.css`;
  - `UserPrefs::homeUrl`;
  - `SignOutWhenIdle::isActivity` (Livewire refreshes);
  - the `erp.classic_back_office` switch, with `ERP_CLASSIC_BACK_OFFICE` in phpunit.xml.
- **New:**
  - `App\Security\AuthenticatorApp`: the authenticator app (secret, QR, codes, recovery codes). It does what Filament's AppAuthentication did, with the same cache keys and lock, so a code used just before the update cannot be used again after it.
  - `App\Security\TwoFactor`: which second steps a person has, starting the challenge, and the 5-tries limit.
  - `App\Notifications\BellNotice::send()`: a notice on the bell, stored in the shape Filament used, so old and new notices read alike. It replaced `Filament\Notifications\Notification` in 13 places.
- **Changed:**
  - `User` implements only `HasPasskeys`. `canAccessPanel` is gone (the vendor branch was dead since part 4); `canUseBackOffice()` is the check. `getFilamentAvatarUrl` is now `avatarUrl`.
  - `EnsureMfaForLevel` sends people to `/office/two-factor-setup`.
  - `EnforceLicense` keeps only `license:output`; the back office sends unlicensed servers to its licence page itself.
  - `ClassicOff` is just the route fallback for old `/admin/...` links.
  - The idle sign-out answers JSON 401 or sends people to `/office/sign-in`.
  - `ReleaseManifest::PROTECTED` lists `OfficeController.php` in place of the panel provider.
- **Tests:**
  - Rewritten against the new back office: BackOfficeTest, FirstSignInTest, SignInOptionsTest, SignInProtectionTest (idle rule with the input-age header), PasskeyTest, OfficeShellTest, PreferencesNotificationsTest and PlainErrorTest.
  - ReconfirmTest lost its two classic-page checks; OfficeReconfirmTest covers the new page.
  - OfficeReportsTest now fails if any `use Filament\`, `Livewire\` or `App\Filament\` comes back into `app/`.
  - The classic table-filter check went with the tables.
- **Next (part 6):** `composer remove filament/filament` (Livewire goes with it), drop `filament:upgrade` from composer.json's scripts, and the `livewire` skips in RouteLimitsTest. The bell's stored `format: 'filament'` stays, because it is data.

## Classic removal, part 6: Filament and Livewire uninstalled (branch `office-no-filament`, on top of part 5, PR 315)
- `composer remove filament/filament` dropped 20 packages: all of Filament, Livewire, blade-icons/heroicons, openspout, league/csv and the rest. The app used none of them directly. `bacon/bacon-qr-code` and `pragmarx/google2fa-qrcode` were already required directly; `dasprid/enum` and `composer/pcre` stay as their dependencies.
- `composer.json`: the `filament:upgrade` post-autoload script is gone.
- **Installers:** the Docker entrypoint, the Ubuntu install.sh and the Windows install.ps1 no longer run `filament:optimize`, which would now fail. Chapter 12's by-hand update says to leave it out.
- **Updates are safe:** `composer install` runs Laravel's post-autoload step, which deletes `bootstrap/cache/packages.php`, `services.php` and `config.php` before package discovery. A server's cached list of Filament providers cannot stop artisan.
- **Left on servers, harmless:** the published assets in `public/{css,js,fonts}/filament` and `bootstrap/cache/filament`. They are no longer gitignored or created. Removed on this dev machine.
- **Also:**
  - RouteLimitsTest has no Livewire skip.
  - The office dev proxy has no `/livewire`.
  - README and CLAUDE.md describe the layout without Filament. ERP-POS-MASTER-PROMPT.md still names Filament as the back-office UI; it is the owner's spec and was not edited.
- **Kept on purpose:**
  - The bell's stored `format: 'filament'` and the old notifications' `type`: data.
  - AuthenticatorApp's `filament:` cache keys: the one-time-code memory from before the update.
- The classic removal (6 parts) is complete.

## Classic removal, part 3 second half: the office's own report figures (branch `office-own-reports`, on top of part 3)
- `server/app/Office/Reports/<Page>Data.php` (traits) hold the figures and filters the new back office used from classic report pages: BatchesExpiry, GroceryMarkdowns, ScaleItems, StyleReport, ProductionPlanning, RestaurantReport, TemperatureLog, ShrinkReport, SlowStock, LicensePage. Generated once by a script (members the office calls plus what they need), hand-edited from now on.
- `server/app/Office/Reports/<Page>.php`: plain classes using those traits, same short names as the classic pages, so the office screens only changed their import. Chain kept: `BatchesExpiry` ← `GroceryMarkdowns` ← `PharmacyMarkdowns`; `$markdownsOnly` and the pharmacy `$module` are declared on the classes (a trait may not change a property its class inherits).
- The classic pages `use` the same traits; their Livewire properties with `#[Url]` stay declared on the page too (identical declaration, so PHP accepts it).
- `EstimatedCostsRules::summary()` (was the classic page's subheading); `MyApprovalsRules::items()` (Home counts, office links from `MenuRegistry`); the classic widget keeps its own copy until part 4.
- `OfficeReportsTest`: Home approvals equal the classic widget's (links mapped) for 9 roles; no file outside `app/Filament` imports classic pages or widgets except the part 4–5 list (EnforceLicense, RedirectToSetupWizard, AdminPanelProvider, Support/Dashboard/Panels).
- Next: part 4 (classic screens, views and tests removed).

## Classic removal, part 3: the office's own page rules (branch `office-own-rules`, on top of part 2)
- `server/app/Office/Rules/<Name>Rules.php` (190 classes, generated once by a script, edit by hand from now on): each classic page's rule methods (canAccess, canViewAny, canCreate, canEdit, canDelete, canView, shouldRegisterNavigation, getNavigationBadge, getEloquentQuery) and the helpers, constants and static properties they read; undeclared rules carry the classic framework's default (allow; resources: canAccess = canViewAny; the model's query). Inheritance kept: `SimpleCatalogRules` (abstract) ← Brand/Category/Uom/TaxRate/TaxGroup/PriceList/PricingRule; `BatchesExpiryRules` ← `GroceryMarkdownsRules` ← `PharmacyMarkdownsRules`.
- The classic classes hand those methods over (`return XRules::m(...)`; inside a chain `static::rules()::m(...)` so a subclass's settings apply); moved constants are aliases. Exception: `StockAdjustmentResource::voucher` keeps its classic copy (notifications); `StockAdjustmentRules::voucher` returns null on a refusal for the new back office.
- Outside `app/Filament` everything asks the rules classes; `MenuRegistry` rows name them (`class`). `IndustryScope` moved whole to `App\Support\Ui`.
- `OfficeRulesTest`: every rules class against its classic class (before the hand-over), 14 roles: all equal. `OfficeMenuRegistryTest` now finds classic pages by address and checks every row names a rules class.
- Still borrowed from classic pages (part 3, second half): report pages instantiated for their figures: BatchesExpiry/Grocery/PharmacyMarkdowns (BatchesScreen), EstimatedCosts, ScaleItems, StyleReport, ProductionPlanning, RestaurantReport, TemperatureLog, ShrinkReport, SlowStock, LicensePage (SystemScreen), the MyApprovals widget (HomeData). Classic-only and for parts 4–5: the panel's Dashboard widgets list (`Support/Dashboard/Panels.php`), the licence and setup-wizard redirects, the support banner link, the classic views.

## Office product pickers follow the industry in view (branch `office-pickers-industry`, from main)
- Found while moving the classic tests (classic removal part 4): the classic product picker used `IndustryContext::productScope`; 13 search pickers of the new back office and the recipe ingredient picker did not.
- Each now starts from `IndustryContext::productScope(Product::query())` (ingredients: inside its `whereHas`). Till favourites was already narrowed by the branch's industry.
- `OfficePickersIndustryTest`: Grocery in view, 7 pickers offer the grocery product and not the pharmacy one (all 7 failed before the change).

# 2026-12-03 — office session guards

- Branch `office-session-guards` (from main). `SignOutWhenIdle` and `TrackComputer` now run on `/office`, `/office/sign-in`, `office-auth` and both `office-api` groups (routes/web.php).
- The office sends `X-Zx-Input-Age` (seconds since the last click or key, from localStorage `zx-last-input`, pos/office/src/idle.ts) with every request. The middleware takes last use = max(session, now − age). On time-out it answers `office-api` calls with 401 `signed_out_idle` and redirects office pages to `/office/sign-in`. `me.idle_minutes` (15 for IT/support, otherwise null) starts the page's own timer, which calls `api.signOut()`.
- Tests: tests/Feature/OfficeSessionGuardsTest.php (3 of 4 failed before the change).
- Laravel 13.45 for the advisory that failed `composer audit` in CI.

## Stock count reasons (branch `office-count-reasons`, plan 2026-12-03 part 2)
- Migration `2027_01_22_100001_count_line_reasons`: `stock_count_lines.reason` (code), `reason_note` (500), `reason_by_name`, `reason_at`. Lines travel inside the count's sync snapshot, so no sync change.
- `StockCountLine::REASONS` (code => label) and `differs()`. `StockCountService::explain($actor, $count, $line, ?reason, ?note)` (stock.count or stock.count.approve; counting or submitted; "other" needs a note; empty reason clears; audit `stock_count.explained`, outbox). `unexplained($count)`; submit of a non-blind count and every post refuse with error code `reasons_missing`.
- `StockLedger::post` entries may carry their own `reason`; count posting gives each movement "Stock count N · Reason: note".
- Office: `POST /office-api/counts/{id}/explain` (`line_id`, `reason`, `note`). `CountsScreen::show` lines carry `id`, `reason`, `reason_label`, `note`, `reason_by`, `needs_reason`; the count carries `reasons`, `unexplained`, `reasons_at_submit`, `actions.explain`.
- `CountPage.tsx`: "Why" column, `Explain` dialog, `reasonsWanted()` warning, Submit/Approve disabled while reasons are missing.
- Import: `StockCountImporter` columns `reason` (code or label) and `note`; the count sheet gives them back.
- Tests: OfficeCountsTest (non-blind at submit, blind at approval, permissions), PurchasingWmsTest, MyDayCycleCountTest, DataExchangeTest; CountPage.test.ts.

## Filters panel and find by item (branch `office-filters-find`, plan 2026-12-03 part 1)
- `pos/office/src/list/FilterPanel.tsx`: `FilterPanel` (button + right OverlayDrawer, scrolling body, Clear all/Apply footer; prop `label` renames the button), `FilterPair`, `FilterHint`, `ItemFilter` (SearchPicker on `api.findProducts`, keeps `item` + `item_name` in the address so the chip names the item after a reload), `ItemFinder` (an "Item" button with only that field, for lists without a Filters panel).
- Popovers replaced in Sales, Shifts, Products, Stock, Movements, Invoices, Adjustments. `ItemFinder` added beside the search in Counts, Requests, Transfers, Purchase orders, Goods receipts, Direct purchases, Supplier bills, Customer orders, Returns.
- Server: `GET /office-api/find/products?q=` (`Office\FindController`, only for people with one of `FindController::ITEM_LISTS`; archived items included, listed last). `App\Domain\Office\ItemFilter::apply($q, $p)` (whereHas `lines.product_id`) in every document screen's `filtered()`; Returns passes `item` to the sales filter.
- `SalesScreen`: `item`, `batch` (stock_movements source_type `sale` → stock_batches.batch_no), `phone` (digits only, leading 0 dropped, walk-in or customer); sort `paid_by` (string_agg of the methods).
- `npm run check:layout` now opens each list's Filters/Item panel and fails if it or Apply is outside the window; its stock ledger address was wrong (`/office/movements`), now `/office/stock/movements`, plus invoices, adjustments, shifts, stock, counts. `LAYOUT_SHOTS=<folder>` saves a screenshot of each panel.
- Tests: OfficeSalesTest (item, phone, batch, paid-by sort, finder), OfficeItemFilterTest (12 lists), OfficeInvoicesTest, OfficeAdjustmentsTest.

## Prepared by vs posted by (branch `office-prepared-by`, plan 2026-12-03 part 4)
- `App\Domain\Inventory\Preparers`: derives who prepared each stock movement from its source document. `SOURCES` maps each source type to its table and the column naming the preparer:
  - adjustment `created_by_name`
  - count `started_by_name`, with each line's `counted_by_name` for that product taking precedence
  - transfer `created_by_name`
  - goods receipt `received_by_name`, with `direct_purchases.created_by_name` via `goods_receipt_id` taking precedence
  - supplier return `prepared_by_name`
  - work order `created_by_name`
  - van settlement `started_by_name`
  - sales are not mapped: the teller both rings and posts the sale.
- `Preparers::forMovements($rows)` (batch) returns only the movements whose preparer differs from `actor_name`. `(new Preparers)->of($m)` memoizes per document, for exports.
- Used in:
  - `StockScreen::movementRow($m, ?$preparedBy)` (`prepared_by`)
  - `ListExport::movements` ("Prepared by", "Posted by")
  - `ProductsScreen` recent movements
  - `StockChecks::largerThanUsual` (`by` = preparer, `posted_by`), shown on My day
  - `ElectronicsScreen` serial history
- Office: the Stock ledger has "Prepared by" and "Posted by" columns, and the person filter is labelled "Posted by". `whoDid(prepared, posted)` in ProductPage.tsx is used by the product page, My day and the serial page.
- Test: `tests/Feature/StockPreparedByTest.php`.
- Not changed:
  - Invoices and credit notes: one person raises and posts them in one step.
  - Automatic journals: posted by "Automatic posting", and the source document is linked.
  - Supplier bills, direct purchases, adjustments and requests already showed both names.

## Renamed-person hint in the new back office (branch `office-renamed-hint`, plan 2026-12-03 part 5; based on part 4's branch)
- Server: `People::renamed(['field' => [userId, nameThen], ...])` returns `field => today's name`, only for renamed accounts. Rows and documents send it as `renamed`; PHP sends an empty map as `[]`.
  - Lists: Access pages (IT activity), Returns, Insights AI, System (audit list and detail, problem reports), Devices (computers: key `user`), Restaurant, Expense claims, Pharmacy (`person()` removed), Sales (`teller` on the list, `cashier` on the detail), Shifts (`opened_by`, drawer `by`), Stock ledger (`by`), Requests, Counter (health checks), Distribution (visits `rep`).
  - Documents: customer orders, goods receipts, payroll runs, purchase orders, supplier bills, supplier returns (StockFloorScreen), van settlements, direct purchases.
  - Facts lists, keyed by label: adjustments and counts (`Submitted by`), requests (`Asked by`).
- Office: `list/Person.tsx` provides `renamedNow(row, field)`, `RenamedHint` (a PersonEdit icon with a tooltip, focusable) and `Person`.
  - `DataTable` adds the hint after a plain-text cell whose column key is in `renamed`.
  - Cells made of several parts place `<Person>` themselves: IT activity, returns, expense claims, drawer, problem reports and shifts.
  - Detail Facts use `<Person>`, and facts lists use `RenamedHint` by label.
- Only fields that keep the account id get the hint, matching the 37 classic columns. Fields that keep only a name (e.g. payroll `approved_by`, adjustment `created_by`) cannot be traced.
- Tests: `RenamedPeopleHintTest` (it needs `Once::flush()` after the rename because names are read once per request) and `list/Person.test.ts`.

## Report letterhead by branch (branch `office-branch-branding`, plan 2026-12-03 part 3)
- `App\Domain\Branding\Letterhead`:
  - `for(tenant, ?branch, ?industry)` gives the shown name (`Branding::forTenant` company: trading name, then the legal entity, then the group), the branch, address and phone (HQ's when company-wide), TIN and VAT, the raster logo, and `legal`/`legal_tin` for the foot.
  - `current(tenant)` reads the request's `branch` / `branch_id` (one uuid), then `industry`, then `BranchContext::selected()`, then `IndustryContext::selected()`, else the company.
- `Exporter::pdf(..., ?string $branchId = null)` and `file(..., ?string $branchId)`. New `pdfHtml()` (public, for tests). The export log gains `letterhead` (the name printed). In `exports/table.blade.php`, the head shows the branch, address, phone, TIN and VAT, and the fixed foot reads "legal · TIN · Ref · Powered by". `$intro['branch']` is no longer printed (the letterhead covers it).
- Branch passed explicitly by:
  - ShiftsController::report
  - CountsController::sheet
  - StockController stock sheet
  - DistributionController::sheet
  - ManufacturingController::card
  - ReturnsReportRules::slipPdf
  - StockAdjustmentRules
  - ReportService (a saved report's `branch_id`)
- Messages use `Branding::nameForBranch`: OrderSender, RfqService, PaymentAlerts, RefillReminders. The `SensorsScreen` temperature log's `company` is the sensor's branch.
- Printed documents (`print/*.blade.php`, `PrintController::companyOf`) already used the document's branch; unchanged.
- Tests: ReportLetterheadTest.

## Support console restored (branch `office-support-console`, plan 2026-12-03 part 6)
- `App\Domain\Licensing\Vendor\SupportConsole`:
  - `licences()`: not revoked and not replaced, sorted by state rank (fail, silent, warning, none, ok), then by oldest report.
  - `row()`: client, reference, state and label, the top 3 problems plus tills, backups, the number of open reports, access, version and the last report.
  - `detail()`: adds the checks, devices, reports and sent_at.
  - `summary()`: for the app, with the counts, the rows (without backups), a `details_url` per row and `console_url`.
- `LicenseSync::meta()` adds `support`. The app stores the whole meta on every pull, so no Rust change is needed.
- Office:
  - `GET /office-api/support-console` (q, show=attention) and `/support-console/{id}` (`SupportConsoleController`), both gated by `VendorLicensing::allowed`.
  - Menu: System, "Support console" (order 181, Look subgroup "Safety & support").
  - `SupportConsoleRules::canAccess` uses `VendorLicensing::allowed`. The badge counts clients that fail or are silent.
  - Page: `SupportConsolePage.tsx`, where `?licence=` opens the report dialog.
- SES Licensing app (`../SES-Licensing`, branch `support-console`):
  - `Meta.support` types, plus `supportFor` and `needsLook` in model.ts;
  - `HealthBadge` in ui.tsx;
  - Dashboard: a `ClientSystems` card;
  - Licences: a System column and a System line on the licence page;
  - tests: support.test.ts, a screen test, and a date-pinned reminder test (it failed after 2026-11-15).
- Tests:
  - `SupportConsolePageTest` (new);
  - `SupportConsoleTest` (the original, about the hourly report and states) is unchanged.

## Signing in starts the idle clock (branch `support-signin-idle`)
- `SignOutWhenIdle::started($request)` puts `erp.active_at` = now. `Office\SignInController::start()` (password and code) and `PasskeyLoginController` call it after `session()->regenerate()`.
- `pos/office/src/auth/SignIn.tsx` calls `trackInput()`, so typing on the sign-in page refreshes `zx-last-input`.
- Test: SignInProtectionTest "starts the idle clock at signing in…": an IT account signs in with the app code, and the first `/office-api/me` carries an input age of 3 hours. It failed (401) before the fix.

## Ubuntu installer empties its release folder first (branch `ubuntu-clean-release-extract`)
- `installer/ubuntu/install.sh` runs `rm -rf /tmp/${SLUG}-release` before `unzip -oq`. Before, files from earlier releases stayed in that folder and `rsync --delete` copied them into the server, because they were in the source. The Windows installer already emptied its `release-extract` folder first.
- Found when release BG1RIQGG0 (classic back office removed) failed at `php artisan optimize` (views) on a client server: the old `resources/views/filament/*` views came back.
- Chapter 13 has the recovery: empty the folder, then run the same install command again.

## AI empty-box hints, Powered by at the page end, sign-in card (branch `office-ai-defaults-footer`)
- `Settings::DEFINITIONS` may carry `empty_means => [setting, field]` (ai.cloud_model → model, ai.cloud_vision_model → vision, ai.cloud_url → url). `SettingsScreen::emptyMeans()` sends `empty_means: {setting, values: service => config('ai.cloud_services.*.field')}`; SettingsPage shows it as the Input placeholder, following the unsaved choice. Test in OfficeSettingsTest.
- `config/ai.php` Gemini model and vision: `gemini-3.8-flash` (checked on Google's model and deprecation pages 2026-12-04: 2.5-flash shut down 2026-12-01, routed to 3.5-flash-lite; 3.8-flash free tier, function calling, image input). Other services' defaults were not re-checked.
- `shell/Frame.tsx` `PoweredBy`: a `display: contents` box, appended to the scrolling page (main's child with overflow-y auto/scroll), moved back to the end when the page adds children (MutationObserver), and to the new page on navigation; falls back to under main. The footer has `marginTop: auto` so a short flex page puts it at the bottom. A React portal straight into the page failed (content loaded later was appended after it).
- `auth/SignIn.tsx` card: `gridTemplateColumns: minmax(0, 1fr)`.
- The live two-step "connection dropped" message (support account, 2026-12-04) is **not** explained yet: the live server runs BVHBSOOPQ (office bundle index-CBTrJaBn.js), which has the 2026-12-03 idle fix; locally the code step works and the message only appears when the request itself fails. Needs the browser's network error and the server's nginx/laravel logs.

## AI models re-checked; busy retry setting (branch `ai-models-busy-setting`)
- `config/ai.php` `cloud_services`: every default re-checked on the services' model and deprecation pages 2026-12-04 (see the table in manual ch. 15). New keys: `vision_fallback` (gateway passes it for the vision purpose, `fallback` otherwise) and `options` per model (OpenAI `gpt-6-luna` => `reasoning_effort: none`, needed for function calling on Chat Completions). Groq has no production vision model: `qwen/qwen3.8-27b` is preview. OpenRouter's free model endpoints were inferred from their provider lists (no explicit status). Mistral's free "Experiment" plan terms were not found on its pages.
- Setting `ai.busy_retry` (bool, technical, default true). `BusyRetry::send($send, $retry)`; ClaudeProvider and OpenAiCompatibleProvider take `retry`; off = one try and no lighter model.
- Owner screenshot after BJAYQRMKE: "No answer from the server" on Ask your business (the page's 60 s LIMIT in connection.ts; it keeps waiting only while /progress-status reports work, and Progress went stale after 20 s). `Progress::start(..., quiet:, counted:)`: `quiet` seconds without a tick still count as going (Copilot: 150), `counted: false` makes the ProgressCard show the label with an indeterminate bar. `Copilot::ask` starts it, ticks at each model turn, finishes in `finally`; `TIME_LIMIT` 150 s (app clock): no new turn after it, the tables found are returned with a notice. Server side has no 60 s cut on Ubuntu (Caddy has no read timeout; PHP's max_execution_time does not count network waits on Linux); Docker's nginx/PHP allow 300 s.
- Tests: AiBusyRetryTest (setting off, per-model options, every service listed completely).

## Ask your business as "ZionEX Business Intelligence" (branch `ask-business-intelligence`)
- Owner screenshot (prod, after BNSFOUZFL): *The Google Gemini AI service answered with an error: Function call is missing a thought_signature*. Reproduced with a synthetic tool against the live API: Gemini returns `tool_calls[i].extra_content.google.thought_signature`; sent back without it = 400, as returned = 200. `OpenAiCompatibleProvider` keeps it as `extra` on the call and sends it back as `extra_content`.
- Live probing also showed: gemini-3.8-flash free tier = 20 requests/day **per model** (`GenerateRequestsPerDayPerProjectPerModel-FreeTier`, reset midnight Pacific) and the model can hang to the 120 s timeout. Now: 429 or a timeout (cURL 28) goes to the lighter model once, without waiting (with *Ask a busy AI service again* on); per-call timeout 60 s (120 s with images). Docs do not publish free-tier numbers (only AI Studio, signed in).
- `AiUnavailable::$reason` (busy, limit, key, unreachable, error) set by Claude/Ollama/OpenAI-compatible providers; `Copilot::plain()` rewords them under `Copilot::name()` (brand name without "Suite" + " Business Intelligence"); reason-less (setup) messages unchanged. The gateway's usage log keeps the original.
- Live steps: `Copilot::READING` (tool → words); `Progress::tick` now writes at once when the label changes. AskPage polls `progress()` while busy.
- Suggestions: system prompt asks for a last line `Next: a | b | c`; `Copilot::suggestions()` strips and returns them (`suggestions` in the JSON).
- Page: `pos/office/src/pages/askChart.ts` (figure parsing, chart choice, TSV, CSV) reuses `home/charts` `HBars`/`TimeChart`.
- Tests: AskBusinessIntelligenceTest, AiBusyRetryTest (hang, limit → lighter), askChart.test.ts. Not verified live: a signature from gemini-3.8-flash sent to gemini-3.5-flash-lite after a mid-turn switch (main model was at its daily limit).

## Powered by in the header; busy AI retried (branch `office-header-powered-by`)
- `shell/Frame.tsx`: `PoweredBy` (page footer, portal into the scrolling page) removed and dropped from `App.tsx`; new `PoweredByMark` ("Powered by" + lettermark img, link to `brand.website`, title = `powered_by.text`, hidden under 760 px and when white-labelled). The img needs `aspectRatio: 536 / 160`: the lettermark SVG has only a viewBox, and in a shrink-to-fit box it was drawn 0 wide. `PoweredByLine` stays for the sign-in page.
- `TopLook`: `brandCol` (column, align end, justifySelf start) holds the home button and the mark. `SideLook`: `name` is a column with the name and the mark.
- `FrameController::poweredBy()` adds `product` (brand.name) for the img alt.
- `App\Domain\Ai\Providers\BusyRetry`: retries 500/502/503/504/529 after 2 s and 5 s (Retry-After up to 10 s), `Sleep` so tests fake it. Used by ClaudeProvider and OpenAiCompatibleProvider. OpenAiCompatibleProvider takes `fallback` (config `ai.cloud_services.*.fallback`, only Gemini: `gemini-3.5-flash-lite`), switches `$this->model` when still busy so the usage log records it; the body's model is sent per request (an arrow function had captured the first one). Services carry a `label` for messages. Tests: AiBusyRetryTest.
- Probed: both looks show the mark right-aligned under the name, link to the website, no `footer` element in the back office.

## Pinned bars flush, progress card padding (branch `pinned-bars-flush`)
- Owner screenshots after BLBSHAPZI: the Ask box hung 32 px above the window's bottom (hand-written `position: sticky; bottom: 0` inside the page's padded scroller; the same mistake as the save bar on 2026-11-26), and the progress card had no padding (`padding: "${…}"` in double quotes, so Griffel dropped it).
- `pos/office/src/shell/edgeBar.ts`: `edgeBottom` / `edgeTop` (negative margins equal to the page's `--zx-pad-*`); used by SaveBar, the Ask box and the Settings bar. Elements with `data-edge="bottom"` lift the progress card (Frame `ProgressCard`) above them. An unused sticky `foot` style in ProcurementParts was removed.
- `pos/codeRules.test.ts` (runs in `npm test`): no `${…}` inside quotes, no sticky bottom outside edgeBar in the back office. Shown to fail on the old Frame line.
- `scripts/layout-check.mjs`: measures every sticky bar at least 60 % of its page wide (tall spacer added for short pages; a bar in a column is measured against the column; scrolled so the column has started), instead of only the save bar. `/office/ask` and `/office/settings` added. The old build failed it on /office/ask (32 px), the fix passes.

## Entry checks (branch `entry-checks`)
- Owner 2026-12-04: "can the AI scrutinize entries… short falls, suspicious entries". The owner chose all four areas, a page plus the bell plus Ask, free, names masked, and a per-user off switch (always on for Owner and Superadmin).
- **Service:** `App\Domain\Analytics\EntryChecks` holds the rules (18 checks in 4 areas; thresholds in settings `checks.*`) and writes `entry_findings` (migration `2027_01_24_100001`, node-local like ai_alerts).
  - The fingerprint is unique per tenant; open findings get the latest figures; reviewed ones never change.
  - It also provides `review()` (checked needs a note; never by the person the finding is about; audit + outbox), `setAccess()` (`users.entry_checks_off`, Owner/Superadmin only, never on themselves), `canSee()`, `branchIds()` and `digest()` (bell + push, topic `checks`).
- **Command:** `erp:entry-checks` daily at 05:15 (`--days`, `--quiet-bell`).
- **AI:** `App\Domain\Ai\EntryCheckAdvisor` (feature `entry_checks` in the usage log; masker; the normal provider, not personal-local, by the owner's choice). Copilot tool `entry_checks`, gated by `canSee`, plus a quick question.
- **Office:** `EntryChecksScreen`, `EntryChecksController`, routes `office-api/entry-checks*`, menu "Check entries" (Insights, order 182), `EntryFindingRules`, and `pos/office/src/pages/EntryChecksPage.tsx`.
- **Tests:** `EntryChecksTest` (5).

## Editions, part 2a (branch `editions-2a`, stacked on `industry-walls-1f`)
- Owner 2026-12-06:
  - edition builds come next, and the till stays shared for now (see `industry-walls-1f`);
  - an edition copy **leaves other modules' code out**: upgrading is a new key plus the next update, not instant.
- **New:**
  - `config/editions.php`: the 8 products, with their name and industry; the add-ons; module names.
  - `App\Domain\Licensing\Edition`: `current()` reads the signed manifest (a development copy is the Suite),
    `keep()`, `moduleName()`.
- **`release:build`:**
  - new options `--edition` (default suite) and `--addons`;
  - drops module folders outside the edition;
  - the manifest gains `edition` and `modules`;
  - the office build gets `OFFICE_MODULES`;
  - the zip is named after the product (`zionex-pharmacy-<customer>-<build>.zip`).
- **`vite.office.config.ts`:** the `edition-modules` plugin turns other modules' `routes.ts` and `pages.tsx` into empty
  stubs when `OFFICE_MODULES` is set.
- **`LicenseManager`:** goes read-only when the licence lacks the copy's industry; warns when the licence has modules
  the copy does not contain. `config/editions.php` was added to `ReleaseManifest::PROTECTED`.
- **Proof:**
  - EditionsTest (3 tests) and LicensingTest pass;
  - a Pharmacy office bundle has none of the Restaurant, Manufacturing or Fashion screen text and keeps Pharmacy's
    (164 KB smaller);
  - a hand-assembled Pharmacy server copy:
    - booted with a loader that fails on any class of an absent module;
    - 848 routes (823 shared + 25 Pharmacy);
    - only Pharmacy's commands and schedules;
    - 153 menu items and 40 search kinds (the Suite has 183 and 48);
    - no leak.
  - Running the test suite inside that copy was **not** done: the copy borrowed the repo's `vendor` through a link, and
    Laravel's test base then could not build `ModuleRegistry`. A copy with its own `composer install` would be needed.
- **Next:**
  - 2b per-edition branding: name, logo, sign-in page, receipts, till name;
  - 2c installers and manuals per edition, and demo or practice data per edition;
  - then licences per product in SES Licensing (product and edition on the key).

# Editions 2b: per-edition product name (2026-12-06)

- `Edition::applyBrand()` (app/Domain/Licensing, guarded) runs first in `AppServiceProvider::boot()`: on an edition copy
  it replaces the default `brand.name` (ZionEX Suite) with the edition's name. A reseller's `BRAND_NAME` is left alone.
  Every product-name surface already reads `config('brand.name')`, so nothing else changed on the server.
- `release:build --edition --with-pos` passes `PRODUCT_NAME` to `build:server` (till) and `build:office`;
  `vite.config.ts` / `vite.office.config.ts` use it over `branding/product/brand.json`.
- Proved: EditionsTest (name, reseller name kept, Suite unchanged); artisan boot with a Pharmacy manifest printed
  "ZionEX Pharmacy · Powered by SES Labs" and "ZionEX Suite" without it; till build title and webmanifest name
  "ZionEX Pharmacy Till"; back-office title "ZionEX Pharmacy".
- Edition colours (owner request 2026-12-07):
  - `brand.json` "editions" holds each edition's accent, light and pale colours.
  - `pos/scripts/brand-editions.mjs` (`npm run brand:editions`) recolours the master artwork into
    `server/public/brand/<edition>/`. The output is committed, and the script has to be rerun after any artwork change.
  - `Edition::applyBrand()` points `brand.logo`, `logo_dark`, `mark`, `mark_flat`, `logo_mono` and `favicon` there.
  - The till build takes `PRODUCT_EDITION` and lays those icons over a temporary copy of `public/`.
  - The back office's icon is the till's `/pos/favicon.svg`, so it follows.
- Gotcha: several of these SVGs inlined on one page share the gradient id `zx-teal`, so the first one wins. Show them as
  `<img>`, not inline.
- Installer names, manuals and practice data per edition are part 2c.
- Next: 2c (installers, manual PDF and practice company per edition).

## Industry walls, part 1a (branch `industry-walls`)
- Owner 2026-12-06: ZionEX product line. There are single-industry editions of the Suite (one codebase, firmer walls), then a ZionEX Platform repo and ZionEX Zoe. Plan and reasons: `docs/decisions/2026-12-06-zionex-product-line.md`. How modules work: `server/modules/README.md`.
- **Framework:**
  - `App\Modules\Module` is the base class: `menu()`, `search()`, `syncChildren()`, `archiveTypes()`.
  - `App\Modules\ModuleParts` is a singleton. It finds `modules/*/Module.php` and merges their parts. `routes($group)` includes `modules/*/routes/<group>.php` inside the shared route group (office for now).
  - Composer autoload: `Modules\` maps to `modules/`.
- **Shared lists that now merge module parts:**
  - `MenuRegistry::items()`: shared plus modules, sorted by `order`. The frozen menu fixture is unchanged.
  - `Search::kinds()`: module kinds are inserted before the first shared kind whose rules class sorts after, so the classic order is kept.
  - `Replication::children()`
  - `ArchiveRules::types()`
  - the office-api route group in `routes/web.php`
- **Moved:** Manufacturing (18 files: services, 7 models, screen, 4 rules, planning report, controller, 2 tests) went to `modules/Manufacturing`. Its tests run from there: Pest `in('Feature', '../modules/*/tests')`, plus a phpunit `Modules` suite.
- **Wall test:** `tests/Unit/ModuleWallsTest.php` uses `tests/Support/ClassRefs.php` (nikic/php-parser name resolution). It was proven to fail on a shared file importing a module class, and on a module file missing an import.
- **Release:** `release:build` stamps `modules/` as well as `app/`. All installers copy the whole server folder and run composer after the copy, so nothing else changed.
- **Next:**
  - 1b: Logistics, Grocery, Distribution, Electronics.
  - 1c: Fashion, Services.
  - 1d: Restaurant.
  - 1e: Pharmacy.
  - 1f: back office and till screens.
  - The till sale flow (`SaleService`, `ReturnService`, `DayCloseService`, `PosController`) needs sale and return extension points. Those arrive with the first industry that uses them.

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

## Industry walls, part 1c (branch `industry-walls-1c`, stacked on `industry-walls-1b` / PR 334)
- **Moved:**
  - `modules/Fashion`: AlterationService, FashionReports, StyleService, Alteration, Style, screen, StyleReport(+Data),
    the Alteration/StyleReport/Style rules, both controllers, FashionTest, OfficeFashionTest, and the new AlterationSales.
  - `modules/Services`: the Appointment, LicenceKey, Membership and Pass services, ServiceSales, 6 models, screen,
    5 rules, both controllers, `Console/` (erp:appointment-reminders, erp:bill-memberships), ServicesTest,
    OfficeServicesTest.
- **Stayed shared, renamed:**
  - `App\Domain\Purchasing\ConsignmentService`: consignment is a product field, its page sits under Purchasing, and
    no module check gates it.
  - `App\Domain\Hr\CommissionService`: Distribution reps earn commission. The shared sale and return now call
    `record()` themselves, after the module steps.
  - `App\Domain\Messaging\SmsGateway`: Restaurant's SmsRelay uses it, which removed the Restaurant → Services link.
  - These rules stay shared: CommissionReportRules, StaffCalendarRules, ConsignmentToPayRules. Only the menu items
    moved to Services.
- **New connection points** (`App\Modules\Hooks`):
  - `saleLines()` → SaleLinePart: `[price, key, columns]` per cart line. The first part with a price prices the line
    after a markdown sticker. Columns are added to the sale_lines insert.
  - `returnSteps()`, `tillCatalog()` (keys fashion / services / electronics), `receipt()` (licence_keys),
    `productFields()` (pack), `mergeMoves()` (customer→Membership, category/brand→Style).
  - `commands()` are registered in `AppServiceProvider::boot`. `schedule(Schedule)` is called from routes/console.php.
  - `ServiceSales` and `AlterationSales` act as line part, sale step and (for Services) return step. They read
    appointment and alteration ids back from sale_lines.
- **Proof:**
  - Route table identical (986).
  - Search order identical to before the walls. Sync and archive entries all kept.
  - 8 rules class names updated in the fixture.
  - Targeted tests: 157 passed.
  - New test: the Services commands run and are scheduled through the module.
- **Next:**
  - 1d Restaurant: DiningSales in SaleService, SmsRelay to relays(), reservations schedule, PosController restaurant
    catalogue / realtime channel / order_number, PrintController, WebhookIntake delivery orders.
  - 1e Pharmacy: also BatchesScreen::KINDS, MergeService patient records and refill reminders.
  - 1f screens.

## Industry walls, part 1d (branch `industry-walls-1d`, from main after PRs 334 and 335)
- **Moved to `modules/Restaurant`:**
  - Domain: DeliveryOrders, DiningSales, DiningService, ReservationService, RestaurantSetup, WasteService, and
    `TillParts/` (RestaurantCatalog, OrderNumberOnReceipt, DiningChannel, ServiceCharge, ModifierGroupsField,
    KitchenStationChoices, ModifierGroupChoices, TableArchiveGuard).
  - Models: DiningOrder(+Item), DiningTable, KitchenStation, ModifierGroup, ModifierOption, Reservation.
  - Office: RestaurantScreen, RestaurantReport(+Data), 6 rules. Http: both controllers. `Console/ReservationRemindersCommand`.
  - Routes: `routes/api.php`, `office.php`, and the new `kds.php` group (kitchen screens; shared api.php keeps the
    group shell and calls `ModuleParts::routes('kds')`).
  - Tests: RestaurantTest, RestaurantExtrasTest (2 new tests), OfficeRestaurantTest.
- **Stayed shared:**
  - `App\Domain\Pos\SaleStock::entries()` (was DiningSales::stockEntries): recipes are a shared catalogue feature.
  - `App\Domain\Messaging\SmsRelay` (was Restaurant): it also sends Services' appointment messages and reads only
    the outbox event. Its `queueReminders()` moved to `ReservationService`. The outbox consumer name stays `sms`, so
    no message is lost or repeated on upgrade.
  - RecipeLine, the product `station` column and its check, sale `dining_order_id` / `tip_*` and line
    `dining_item_id` / `is_service_charge` columns.
- **New connection points:** `serviceCharge()`, `tenderUses()`, `tillChannels()`, `channelIntakes()`,
  `productChoices()`, archive guard (6th item of an archiveTypes entry). `SaleStep::check/settle` gained `array $lines`;
  findings keys `sale` and `tip_to` are read by SaleService. DiningSales is now a SaleStep and TenderUse (`spend`).
- **Proof:** route table identical (986); search, menu and sync lists identical to 1c; 6 rules FQCNs updated in the
  fixture; targeted tests 248 passed; new test proves a sale works with no modules installed (recipes still used up,
  deposit refused, no kitchen ticket).
- **Next:** 1e Pharmacy (SaleService prescription / NHIS / health readings, PharmacyRules in DayClose and Settings,
  PatientProfile in CustomersScreen and MergeService, RefillReminder merge, DrugInteraction in the till catalogue,
  BatchesScreen markdown kinds, PrintController, DemoRecordsCommand, CounterScreen health readings), then 1f screens.

## Industry walls, part 1e (branch `industry-walls-1e`, stacked on `industry-walls-1d`)
- **Moved to `modules/Pharmacy`:**
  - Domain: HealthReadings, InteractionStarter, NhisClaims, PharmacyReports, PharmacyRules (levels now
    `Settings::PHARMACY_LEVELS`), PharmacyService, PharmacySignoffs, RefillReminders.
  - New Domain classes: PharmacySales (SaleLinePart for the HIV note, SaleRule for prescriptions and health
    readings), NhisTender (TenderCheck), PharmacyDemo (DemoPart), and `TillParts/` (PharmacyCatalog, PatientFields,
    SignoffCheck, PatientRecordMerge, PatientRecordPart, IngredientsField, HealthCheckChoices).
  - Models: DrugInteraction, HealthReading, NhisClaim(+Line), PatientProfile, PharmacySignoff, Prescription,
    RefillReminder.
  - Office: PharmacyScreen, NhisClaimsScreen, HealthChecksScreen (split out of CounterScreen), PharmacyMarkdowns
    report, 9 rules. Http: PharmacyController, PharmacyClaimsController, HealthChecksController (split out of
    CounterController), PharmacyPrintController (extends PrintController; `allow`, `company`, `period`, `$authz` now
    protected).
  - Console: PharmacySignoffsCommand, RefillRemindersCommand (schedules moved from `routes/console.php`).
  - Routes: `office.php` (17 pharmacy + 5 health-checks), new `print.php` group (3 printouts; `routes/web.php` calls
    `ModuleParts::routes('print')` inside the print group).
  - Tests: PharmacyTest (2 new), OfficePharmacyTest, OfficePharmacyClaimsTest, RefillRemindersTest, HealthReadingsTest.
- **Shared tests** (PosSaleTest, OfficeCompanyTest, OfficeCustomersTest, IndustriesTest, DemoRecordsTest) now read the
  pharmacy tables with `DB::table` or the menu instead of naming module classes.
- **New connection points:** `saleRules()` (SaleRule with `lines()` before the lines are saved and `settle()` after),
  `tenderChecks()`, `tillCustomers()`, `dayCloseChecks()`, `mergeSteps()`, `customerParts()`, `markdownPages()`,
  `demoParts()`, route group `print`; a SaleLinePart may return a `note`.
- **Proof:** route table identical (986, moved routes differ only by controller class); search, menu, sync and
  archive lists identical to 1d; 9 rules FQCNs updated in the fixture; targeted tests 193 passed; new test proves a
  sale works with no modules installed (medicine sells as an item, no prescription filed, NHIS refused).
- **Next:** 1f back office and till screens, then edition builds.

## Industry walls, part 1f (branch `industry-walls-1f`, from main after PRs 336 and 337)
- **Back office:** 48 files (45 pages plus MfgParts, RestaurantParts, ServicesParts) moved from
  `pos/office/src/pages` to `pos/office/src/modules/<Name>/`. Each module has `routes.ts` (keys, addresses, classic
  equivalents, list titles, classic redirects) and `pages.tsx` (key → screen).
- **Shared:**
  - `moduleKit.ts` holds the types plus `APP` and `UUID`; `paths.ts` re-exports `APP`.
  - `paths.ts`:
    - globs `routes.ts`;
    - `Route` gains `{ page: 'module'; key; id }`;
    - `routeOf` tries the module pages last;
    - `adminEquivalent` and `appPathFor` use the module entries;
    - new `modulePage(key)`.
  - `App.tsx` globs `pages.tsx` and renders them with `<ModulePage key={key:id}>`; `listTitle` replaces
    `LIST_TITLES[route.page]` for module pages.
- **Wall:** `pos/codeRules.test.ts` fails when a shared file imports a module file, or one module imports another.
  Proven both ways (a shared import and a cross-module import each failed it). Covers `office/src/modules` and
  `src/modules`.
- **Proof:**
  - a temporary test compared the old and new `routeOf` / `adminEquivalent` for all 47 module addresses (with and
    without a trailing slash, plus near misses): identical;
  - `office-routes.json` test unchanged and passing;
  - tsc and all front-end tests pass (120 + 68);
  - office build OK;
  - every module list page opened in a real browser with its title and no page errors;
  - layout check passed (2 looks × 4 sizes × 13 pages).
- **Next (owner 2026-12-06):** edition builds. The till's industry code stays in `pos/src` for now: each till feature
  shows only when the server sends that module's data, so editions already behave correctly. The till split waits,
  ideally for a till rewrite. Moving the industry types and calls out of the office `api.ts` is also still to do.

# Editions 2c: guide, installer and first-run layout per edition (2026-12-07)

- **Guide:** `pos/scripts/manual.mjs --edition=<key>` (`npm run manual -- --edition=pharmacy`).
  - The name comes from `server/config/editions.php`; the cover logo and colour from `server/public/brand/<key>/` and
    `brand.json`.
  - Output: `docs/manual/ZionEX-<Name>-Installation-Guide.pdf` ("&" becomes "and"). Not in git.
  - Chapters mark industry-only sections `<!-- industry: <key> -->` … `<!-- /industry -->`; an edition's guide drops
    the other industries'. Only `08-modules.md` §8.2 is marked so far (grocery, pharmacy, restaurant, electronics,
    fashion, services). Add-on sections (storefront, distribution, manufacturing) stay in every edition's guide, since
    any edition can add them.
  - EditionsTest checks every marker is closed and names a real industry.
- **Windows installer:** `server-setup.iss` takes `/DEdition` and `/DDisplay`.
  - Icon `installer/windows/editions/<key>.ico` (written by `npm run brand:editions`).
  - File name `SESLabs-<key>-server-setup-<version>.exe`.
  - AppId, folder, Slug and Brand (task names) are unchanged, so a Suite setup upgrades an edition install in place.
  - CI (packaging.yml) builds the Pharmacy setup next to the Suite's. Inno Setup is not installed on the dev PC.
- **Wizard:** `SetupWizardController::show` suggests Head Office plus Branch A with the edition's industry when
  `Edition::current()['industry']` is set.
- **Ubuntu/Docker:** no product name in their output, so nothing changed. The zip's manifest carries the edition.
- **Practice company:** it copies only the modules the real company has on, and a module the copy does not contain
  cannot be switched on, so it already matches the edition.
- **Fixed in passing:**
  - the guide footer was in single quotes, so it printed `${brand.name}`;
  - the installer's FinishedLabel used Brand ("SES Labs") instead of Display.
- **Next:** licences per product in SES Licensing; then the ZionEX Platform repo.

# Licences per product (2026-12-07)

Branch `licences-per-product` (ERP) and the same branch in SES-Licensing.

- Payload fields `product` and `edition`, optional, written only when given (`LicenseIssuer`, `make_key` in
  `license.rs`). Old keys keep their bytes; old ERPs ignore the fields.
- Checks in `LicenseManager::compute()`: product ≠ `config('editions.product')` → read-only; edition key ≠ edition copy
  (and neither is the Suite) → read-only. Status gains `product` and `edition`.
- `config/editions.php` gains `product` and `products`. `LicenseSync::meta()` sends `products` and `editions`.
- `VendorLicensing::issue()` takes `edition` (else the replaced licence's, else `suite`) and adds the industry to a
  module list. `modules()` now lists all non-core modules (storefront and logistics were missing).
- `LicensePageData::covers()` first row "Licensed for".
- SES Licensing: Product select on the Issue screen (suggested by `editionFor(plan modules)`), Product on the licence,
  certificate and CSV; edition from server `meta.editions`, else the built-in list.
- Next: ZionEX Platform repo, then ZionEX Zoe (its key will carry `product: zoe`).

- 2026-12-10: church app renamed **ZionEX Zoe** (was Ecclesia); licence product key `zoe`. Repo `washeeb/zionex-zoe`,
  folder `../zionex-zoe`. Decision: `docs/decisions/2026-12-10-church-app-zoe.md`.

# Clear review items, stock card, counted words (2026-12-11)

Branch `clear-review-items`.

- `App\Support\Words` (server) and `pos/src/words.ts` (till and office): `count`, `verb`/`word`, `list`, `qty`, `fit`.
  `CountedWordsTest` and `pos/src/words.test.ts` fail on any new "word(s)" in code people read.
- `ReviewQueue::add(..., $group)` brings an open item of the same type and group up to date (occurrences, last_seen_at,
  details.occasions, last 20); `ReviewQueue::negativeStock()` is the one place that words a product below zero (sales
  and node sync both use it). New columns: `group_key`, `occurrences`, `last_seen_at` (migration
  `2027_01_25_100001_clear_review_items`, which also rewords old items; `reword()` is public for its test).
- `SaleService::priceDiffSummary()` words old-price lines; details carry product, sku, line, qty, unit, both prices.
- `App\Domain\Office\ReviewDetails` builds what an opened item shows (facts, table, links, occasions, count action);
  `ReviewQueuePage.tsx` shows it in a dialog. `POST /office-api/counts` takes `product_ids` (spot count).
- `StockScreen::movements` returns `card` (opening/in/out/closing) and per-row `balance` when one product is chosen
  (window SUM over the product's whole history in the warehouses covered), and `found` (products the search found
  with no movement to show: on hand, last moved). `MovementsPage.tsx` shows both.
- Message templates with `{count}`, `{lines}`, `{rows}` placeholders now read "payments: {count}" etc.; templates a
  company already edited are theirs and unchanged.

# Offline install (backup route), 2026-12-11

Done (branch offline-install):
- `release:build` runs `composer install --no-dev --optimize-autoloader` in the release copy (step 6), so the ZIP
  carries `vendor/`; `--without-libraries` (tests), `--composer=<path>` (a .phar runs with this PHP). Removes
  bootstrap/cache/*.php made on the build PC. Proven locally: 19.5 MB ZIP, `vendor/autoload.php`, no pestphp.
- Proven locally: with vendor/ present, `composer install --no-dev` succeeds with the network blocked (dead proxy)
  and an empty Composer cache.
- `install.ps1`: copies `vendor\` from the release (robocopy /MIR); `-OfflinePack <folder>` checks every file against
  `offline-pack.json` and fills the downloads folder, versions from the pack; `Get-Download` gives one clear message.
- `server-setup.iss`: passes `-OfflinePack` when `{src}\offline-pack\offline-pack.json` exists.
- `offline-pack.ps1`: PostgreSQL (fingerprint recorded), PHP (windows.php.net SHA-256), Caddy (SHA-512 list),
  Composer (getcomposer.org SHA-256). Defaults must stay in step with install.ps1's PgVersion/CaddyVersion.
- `install.sh`: rsyncs vendor/ from the release when present.
- Packaging job `windows-offline`: builds a release with vendor/, makes the pack, blocks the download hosts in the
  hosts file, installs with `-OfflinePack`, checks the sign-in page and a backup.

Next (plan in memory `platform-bundling-plan`): platform 0.6.0 (PR 6) → tag → Suite bundles the platform files and
gets the automatic update PR job (owner adds the read-only PLATFORM_READ_TOKEN secret).

# Platform kept in the Suite, 2026-12-11

Done (branch platform-bundle):
- `server/packages/zionex-platform-0.6.0.zip` (Composer artifact repository, `only` the platform) and
  `pos/packages/washeeb-zionex-{tokens,office-ui}-0.6.0.tgz` (`file:` dependencies), straight from the v0.6.0 release.
  `composer.lock` records the relative path and checksum. `npm ci` works with no npm login (no ~/.npmrc).
- `config/zionex.php`: `migrations => false`; `migrate --pretend` shows nothing to migrate.
- `App\Support\Words` delegates count/verb/list/fit/qty to `ZionEX\Platform\Support\Words` (qty passes stored
  strings through exactly; `$milli` divides by Qty::SCALE). `pos/src/words.ts` re-exports
  `@washeeb/zionex-office-ui/words`; till and office import paths unchanged. Both apps build; 124 + 68 tests pass.
- `.github/workflows/platform-update.yml` (Mondays 06:00 UTC and on demand) + `.github/scripts/platform-update.sh`
  (tested locally against 0.6.0: same files, lock unchanged). CI gained `workflow_dispatch` so the job can start the
  checks of the PR it opens.

Owner to do once: create a fine-grained GitHub token (repository washeeb/zionex-platform only, Contents: read-only)
and save it in this repository as the Actions secret `PLATFORM_READ_TOKEN`. Then Actions → Platform update → Run
workflow should say "Up to date."

# Licence server: releases and Zoe plans (2026-12-12)

- New synced entity `release` (`vendor_releases`: product, number, released_on, notes, is_published), model
  `App\Models\Vendor\VendorRelease`, `latest($product)` = newest published by version_compare.
- `vendor_plans.product` (default `zionex`), synced and validated against `config/editions.php` products.
- `LicenseSync::meta()` adds `product_features` (`VendorLicensing::PRODUCT_FEATURES`, Zoe's extras, kept in step with
  Zoe's `config/zoe.php`).
- Check-in: the report may carry `product`; `CheckinServer::answer` adds `latest` = {version, released_on, notes} or null
  (signed with the rest). Older Suite copies ignore it.
- Pairs with SES Licensing 1.3.0 (its PR 7: Zoe keys, plan product, Releases screen) and Zoe 12a-1 (its check-in reads
  `latest`). Neither is deployed: the licence server VPS is not bought yet.

# 2026-12-12 — The Suite on the Platform's backup engine

- Platform 0.7.1 (PR 349, opened by hand: GitHub refuses PRs from Actions while the repository setting "Allow GitHub
  Actions to create and approve pull requests" is off; the weekly job pushes its branch either way).
- `App\Domain\Backup\BackupService` keeps its public methods (`run`, `verify`, `drill`, `verifyLatest`, `restore`,
  `localDir`) and the destinations, but makes, reads, drills and restores through `ZionEX\Platform\Backup\BackupArchive`
  and `PgTools`; the engine's `BackupException` becomes the Suite's `DomainException`. `BackupCrypto` is removed.
- `tests/fixtures/suite-1.0-backup.synbak`: encrypted by the removed class; `HardeningTest` proves the platform opens it.
- Same-second backups get `-2`, `-3` (the bug CI found in Zoe).

# SyncLytics message credit, part B1: the licence server (2026-12-13)

Branch `message-credit`. Off by default (`MESSAGE_CREDIT=false`); needs SyncLytics' provider accounts in the licence
server's `.env` (see `.env.example`, guide 6.3).

- Tables: `vendor_message_credits` (synced entity `credit`, add-only) and `vendor_message_sends` (server only).
  `vendor_licenses.message_token` (encrypted) and `message_sender` (synced, editable).
- `MessageCredit`:
  - `add`: a paid invoice of the licence's customer, once per invoice and channel; otherwise a note is required. Credit
    is never taken below zero.
  - `grant`: adds `messages: {token, sms, whatsapp, sender}` to the signed check-in answer of an active licence that
    has credit.
  - `authorise` and `send`: `POST /api/license/messages/send` and `/balance`. A batch of up to 100 is refused whole
    when the credit is short; only messages that went are charged (SMS by parts, WhatsApp per message).
  - Sending uses `Gateways::sms` and `Gateways::whatsapp` with SyncLytics' keys from config. WhatsApp uses template
    params [client name, text].
- Sync `meta.message_credit`: `{enabled, balances}` for the app.
- Tests: three new tests in `LicenseSyncTest` (28/28).

Next:
- **B2 Zoe:** a "SyncLytics credit" choice for SMS and WhatsApp that keeps the check-in grant and calls the relay.
- **B3 SES Licensing:** add credit to a licence, set the approved sender, show balances.
- Bundle sizes, prices and SyncLytics' provider are the owner's to decide.

# Closing count in the till reports, and readable lists (2026-12-17)

Done (branch `closing-count`):
- `CashControl::breakdown()` turns note-by-note counts into rows; used by `ShiftRules::reportContent` (new sheet),
  `DayCloseService::cashCounts()` (Close the day: `closes`, `notes`, `notes_total`, `not_by_notes`) and nowhere else.
- Report builder dataset `shift_closes` (`ReportEngine`): tokens `SHIFT_COUNTED` / `SHIFT_OS` take the latest
  correction, then the manager's recount, then the teller's count; `TENANT_TZ` for the opened time.
- Blind rule everywhere: a shift with `vault_id` and no `checked_at` shows no notes, no per-till figures, and is left
  out of the dataset.
- Till: setting `pos.close_slip` (bootstrap `close_slip`), `pos/src/closeSlip.ts` (sections + ESC/POS),
  `screens/CloseSlip.tsx` (prints once, "again" button). Nothing about the connection on the slip.
- Layout: `pos/office/src/global.css` (and the Platform's `styles.css`, Platform 0.9.1): tables
  `table-layout: auto`, badges and buttons nowrap, dialog actions wrap. `keepMoneyTogether` in `home/format.ts`, used by
  `DataTable` string cells, the review queue, entry checks and expense claims.

Checks: server 1260/1260 (new: ClosingCountTest 5, OfficeVaultCountTest +1); pos 126 + 70; check:layout passed.
Platform 0.9.1 tagged (owner OK) and brought in here. Next: bring 0.9.1 into Zoe.

# Sales demo, part 1 (2026-12-17)

Plan (owner 2026-12-17; memory client-demo-plan): 1 skeleton (this) · 2 product ranges per industry (a `DemoRange`-style
hook in each module, walls kept) · 3 six months of trading · 4 books and people · 5 paid features (CRM, projects,
service desk, sensors, storefront orders, van routes, production) · 6 demo safety (banner, outgoing messages and real
payments muted, sign-in hints, nightly rebuild with dates rolled forward, hosted copy on a new SyncLytics server,
presenter's script).

Done: `config/demo.php` (layout and names), `App\Domain\Demo\DemoBuilder` (guards + build), `erp:demo-build`
(`--fresh`, `--licence`, `--key`; default key `../.local-secrets/license-dev.json` on the PC), `DemoBuildTest`.
PC copy: database `erp_demo` (the dev user cannot create databases: the owner creates it once), launch entry "demo"
on port 8030 with its own cookie and Redis prefix (launch.json stays uncommitted).
Not released and so left out: Logistics (empty placeholder); Retail & Wholesale is reserved (its features are in Core).

# Message bundles decided (2026-12-17)

- Provider Arkesel (fallback mNotify); bundle sizes and prices are in `docs/decisions/2026-12-17-message-bundles.md`
  and in guide 6.3.
- `.env.example` now gives `MESSAGE_CREDIT_SMS_PROVIDER=arkesel`. `MESSAGE_CREDIT` stays false.
- Still waiting on the VPS, SyncLytics' Arkesel account and keys, the approved SyncLytics sender name, and Meta's
  approval of the `client_message` template. Check Meta's Ghana rate card then.

# Slate surfaces and Platform 0.9.0 in the Suite (2026-12-17)

Branch `slate-surfaces`.
- Platform files 0.9.0, brought in with `.github/scripts/platform-update.sh 0.9.0`: the Composer zip and the npm tgz
  files. If `node_modules/@washeeb/*` still shows 0.7.1 after the update, delete those two folders and run
  `npm install` again; npm kept the old contents.
- `pos/office/src/theme.ts` now re-exports the Platform's theme (same exports). `theme.test.ts` keeps the Suite's
  contrast checks and adds a slate one.
- Slate colours before Fluent loads: `pos/office/index.html` and `pos/index.html` (#F8FAFC / #0F172A). The till's
  fallback variables in `pos/src/App.css` and the customer screen (`customerScreen.css`) use the same palette.
- `App\Domain\Backup\Destinations` is a thin wrapper over `ZionEX\Platform\Backup\Destinations`. It keeps
  `PAID`/`ADDON`/`allowed()` and turns `BackupException` into `DomainException`.
- Checks: pos 124 + 69 tests; `check:layout` passed (2 looks × 4 sizes × 14 pages); backup tests 9/9. Guide
  screenshots retaken and the PDF rebuilt.

# Sales demo, part 4: books and people (2026-12-18)

Done: `App\Domain\Demo\DemoBooks` (finance), `DemoPeople` (HR) and `DemoClock` (the clock and repeatable dice), called
from `DemoTrading`'s day loop: people → books → restock → tills → nightly posting (`AutoPoster`, as `erp:gl-post` does
live). `finish()` imports this month's statement unmatched and writes the budgets. The build reports anything left out.
Calendar: 1st bills · 3rd statement · 4/11/18/24 claims · 10th close · 14th PAYE and SSNIT · 25/27/28 payroll ·
28th VAT · Mondays banking and restock · Fridays suppliers. A month closes only when it ended over a month ago.
Sign-ins: `till.<branch>` (PIN 24xx, mornings) and `relief.<branch>` (PIN 26xx, afternoons);
branches with `straight` in `config/demo.php` (RSAHO, FAMALL, ELTML) work straight days, one on and one off.
Tests: `DemoBuildTest` builds the whole group for 3 days, and one branch each of two businesses for 7 weeks from a fixed date.
Pace: no slow query; a sale is about 90 small queries through the real till service, so six months is about an hour.
The payroll profile is left "not verified": an accountant must check the PAYE and SSNIT rates before a real payroll.
Next: part 5, the paid features (the factory's finished goods are bought in until production runs make them).

# Sales demo, part 5: the paid features (2026-12-18)

Hook: `App\Modules\Hooks\DemoLife` (`Module::demoLives()`), called once on the opening day with a `DemoScene`, which holds the
people, customers and an agenda. Use `on`, `every`, `weekly`, `story` (dated steps that share state) and `atTill` (the next
open shift of that branch). What falls before the opening day or after now does not happen, so work is left open by itself.
Shared parts: `DemoCustomers`, `DemoStockroom`, `DemoOnline`, `DemoCrm`, `DemoProjects`, `DemoCare`, in `App\Domain\Demo`.
Industry parts: `modules/<Name>/Domain/<Name>DemoLife.php`. `DemoCounter` rings up every sale.
A step the rules refuse is counted under "Left out" in the build's summary; the test fails when there is one.
Sign-ins: managers approve at the till with PIN 2701–2708 (order of `config/demo.php`); van reps `rep.<branch>`, PIN 28xx.
The factories make their own goods (`DemoScene::makes`), so those are no longer bought in.
Messages: `Messenger` never sends when `demo.enabled`; they are kept as "practice".
Prescriptions online: hook `App\Modules\Hooks\OnlineOrderCheck` (`Module::onlineOrderChecks()`), implemented by Pharmacy's
`OnlinePrescriptions`, table `online_prescriptions`; `OnlineOrderService::accept`.
Left open for the presenter: an online order with a prescription to check, freezer alarm, a count and a van settlement to post, a transfer on the road, quotations,
follow-up calls, tickets, a production run on the line, a campaign draft, the latest NHIS claim.
Bell notices are queued, and the demo copy has no queue worker: none show yet. Part 6: queued work runs at once in the demo, with
notices of the last day only (never six months of unread ones).
Next: part 6 (banner, nightly reset, mute payments and webhooks, warm screens, hosted copy, presenter's script).

# Sales demo, part 2: ranges (2026-12-18)

Done: hook `App\Modules\Hooks\DemoRange` (`Module::demoRanges()`, `ModuleParts::demoRanges()`), one per industry module
(`modules/*/Domain/*DemoRange.php`), `App\Domain\Demo\GeneralRange` for Retail & Wholesale (its module has no code yet),
`DemoRanges` (catalogue + prices + cartons + EAN-13 in the 20–29 in-store range + recipes) and `DemoStock` (opening
stock per branch, batches with one product in six near expiry, IMEI-like serials). Business codes in config/demo.php.
Owner authenticator: secret in `server/storage/app/demo-owner-authenticator.txt` (kept across `--fresh`), QR page
`demo-owner-authenticator.html` beside it; never printed.
PC copy: launch entry "demo" now runs `php -S` with `server/storage/app/demo-router.php` (artisan serve dropped the
demo's environment and served the development database; nothing was changed there). Rebuild: about a minute.
Next: part 3, six months of trading.

# Sales demo, part 6: ready to present (2026-12-18)

`App\Domain\Demo\DemoMode` (on every start of a demo copy): blocks outside calls except `demo.allow_hosts`, mail to memory, queue
runs at once, the notice on every screen, sign-ins for the sign-in page. `Tenant::isPractice()` is true for the demo.
`DemoSwap`: the demo in use lives in schema `demo_live`, the next one is built in `demo_next` and renamed; `public` keeps the
extension (and the first demo, until the first swap). `DemoPairings` carries tills paired after the build to the new demo.
`MomoProviders` plays payment requests out (a number ending in 00 is refused). `erp:demo-live` keeps the sensors reporting.
`routes/console.php`: a demo copy runs only its own short schedule, with `erp:demo-build --swap` at 01:00.
PC: `demo/start-demo.ps1`. Guides: `docs/demo/hosting.md`, `docs/demo/presenter-script.md`.
Next: the hosted copy (needs a SyncLytics server); then the Logistics and Retail & Wholesale modules.
Found while walking through the demo and fixed for every client: the quarantine store (`Warehouse::sellable()`, `mainFirst()`;
see `docs/decisions/2026-12-18-quarantine-store.md`) and the till's height under a notice (`.app:has(> .sell)` in `pos/src/App.css`).
Tips and voided dishes (`RestaurantDemoLife`) show in a demo built after this change.

# Sales demo, part 3: trading (2026-12-18)

Done: `App\Domain\Demo\DemoTrading` (called by `DemoBuilder` after the ranges). The whole build runs with the clock
set to the group's opening day (`--days` + 1 ago); trading walks from there to the real now, which `DemoBuilder`
reads before freezing the clock. One enrolled device on each branch's first till; shifts closed with
`counted_denoms`; today's shifts stay open. Restock: `DirectPurchases` (credit) and `GoodsReceiptService` (serials).
Pace: about 60 s for setup and ranges, then about 17 s a trading day for all 17 branches (6 months ≈ 55 min);
`--days=7` for a quick look. Test: 3 days at density 0.2.
Next: part 4, books and people.

# Logistics, part 1: deliveries, runs and the riders' cash (2026-12-18)

Module `server/modules/Logistics` (stage available, 0.1.0). Tables `delivery_zones`, `delivery_runs`, `delivery_jobs`.
`DeliveryService` (zones, create, deliver, fail, retry, cancel, show code) and `RunService` (plan, change, start, cancel, settle).
An online order is completed through `OnlineOrderService::handOver()`, which `fulfil()` uses too: stock and sale once.
Cash: payment method `rider` posts to account 1117 (`cash_riders`); settling moves it to `cash_office`.
Screens: `pos/office/src/modules/Logistics` (Dispatch, Deliveries, one delivery, Runs, Delivery zones).

Next: part 2, the rider's phone app (new device kind, works offline, photo, signature and place); part 3, zone fees and time
slots in the online shop, the tracking link and SMS/WhatsApp with the code; part 4, vehicles, fuel, papers, couriers, route
planning and reports. Then into the sales demo. Until part 3 nobody is sent their code: the office reads it out (Show the code).

# Logistics, part 2: the rider's phone (2026-12-18)

A module can now add a kind of device (`app/Modules/Hooks/DeviceKind.php`, `Module::deviceKinds()`); Logistics adds the rider's phone.
Server: `RiderPhone` (who may sign in), `RiderWork` (the day, start, deliver, fail), `RiderParts` (the same work from the phone's
queue), `RiderController`, `routes/rider.php`. Phone: `pos/src/riderWork.ts`, `pos/src/screens/Rider.tsx`.

Next: part 3 (zone fees, delivery times, tracking page, messages), then part 4 (vehicles, fuel, papers, couriers, route planning).

# Logistics, part 3: shop delivery, tracking and messages (2026-12-18)

Shared: `app/Modules/Hooks/ShopDelivery.php` (`Module::shopDelivery()`), used by `StorefrontController`; route group `public`.
Module: `HomeDelivery` (zones, fees, times), `Tracking` + `TrackingController` (`/track/{token}`), `CustomerMessages` (relay),
`DeliverySlot`. Setting `logistics.fee_sku`; templates `delivery_out`, `delivery_done`, `delivery_failed`.
The fee needs a "Delivery" product that does not track stock; the zones page warns when it is missing.

Next: part 4 (vehicles, papers, fuel, servicing, cost per km, outside couriers, route planning, reports), then Retail & Wholesale.

# Logistics, part 4: vehicles, couriers and stop order (2026-12-18)

Tables `delivery_vehicles`, `vehicle_papers`, `fuel_logs`, `delivery_couriers`; `delivery_runs` gained `courier_id`,
`courier_charge_minor` and `vehicle_id`, and `rider_id` may be empty (a courier has no sign-in).
`FleetService` (vehicles, papers, fuel, cost, reminders), `RoutePlanner` (stop order), `FleetScreen` + `FleetController`
(office), `RiderParts/FuelAdded` (queue event `rider_fuel`), `erp:vehicle-papers` (daily 06:20).
Seeing vehicles and couriers needs `logistics.dispatch`; changing them needs `logistics.setup`.

Logistics is complete. Next: Retail & Wholesale, then both modules into the sales demo.

# Page-rules snapshot: no hidden errors (2026-12-18)

`tests/Feature/OfficeRulesTest.php` asks each question in its own savepoint, finds each page's sample record by the table's
real key, and fails when any answer is an error. `tests/fixtures/office-rules.json` was re-frozen: 0 errors (was 43),
15 record answers added. Re-freeze after a deliberate rule change with `OFFICE_RULES_FREEZE=1`, as before.

# Straight-day staff (2026-12-18)

`employees.standard_day_hours` (null = payroll rules) and `overtime_paid` (default true). `Employee::dayHours($rules)` is
the one place that picks the hours; `PayrollService`, `PayrollCalculator` and `HrScreen::timesheets` use it. Nobody's pay
changes until someone sets them. The till's Straight day label (`pos.auto_shifts`, `pos.straight_day_hours`) is separate:
it names a long till session and does not touch pay.

# Retail & Wholesale, part 1: trade accounts and terms (2026-12-18)

Tables `trade_tiers`, `trade_accounts` (one per customer), `trade_deals`; `customer_order_lines` gained `list_price_minor` and
`terms_note`. In `modules/RetailWholesale`: `TradeService` (save, archive), `TradeTerms` (the prices), `TradeAccountMerge`,
`TradeScreen` + `TradeController` (office pages `/office/wholesale/accounts` and `/office/wholesale/terms`).

The core asks through a new module hook, `orderTerms()` (`App\Modules\Hooks\OrderTerms`): price list, discount per line, and why an
order may not be confirmed. `CustomerOrderService` is the only caller, so deliveries and invoices needed no change.

Permissions: `trade.view`, `trade.manage`, `trade.below_minimum`.

All modules are built now. A test about one that is not yet calls `planModule('retail_wholesale')` (`tests/Pest.php`).

Next: part 2 picking by bin, packing and back-orders · part 3 rebates and statements · part 4 the trade portal (paid licence
option, decided by the owner; everything else comes with the edition). Then both new modules into the sales demo.

# Retail & Wholesale part 2: picking, packing, back-orders (2026-12-18)

- Module `server/modules/RetailWholesale`: `PickList`/`PickListLine` (migration `2027_02_03_100001_wholesale_picking`),
  `Domain/PickService` (create → picked → pack → dispatch, cancel), `Office/PickScreen`, `Http/PickController`,
  `Http/PickPrintController` (`print/pick-list/{id}`, `…/labels`; view `print/package-labels`), menu 191 and 192.
- Core: `customer_order_lines.closed_qty`, `CustomerOrderLine::openMilli()`, `CustomerOrderService::closeRest/letGo`,
  order page action `close_rest`; `DeliveryService::deliver` takes `info.bins` and lets the rest go when
  `OrderTerms::backorders()` says no; `trade_accounts.backorders`. Numbers `PK`; replication group `warehouse`.
- Front end: `PickingPage`, `PickListPage`, `BackordersPage`; account form switch; order page "Let the rest go".
- Tests: `modules/RetailWholesale/tests/PickTest.php` (5). Next: part 3 (rebates and statements), then the paid portal,
  then both modules in the demo (switch bins on in the demo wholesale store; add part deliveries for back-orders).

# Sales demo: Logistics and Retail & Wholesale (2026-12-19)

`Modules\Logistics\Domain\LogisticsDemoLife` and `Modules\RetailWholesale\Domain\RetailWholesaleDemoLife`, registered
through `Module::demoLives()`. Riders: `'rider'` on a branch in `config/demo.php` (username `rider.<branch>`, PIN 29xx,
employed by `DemoPeople`); a business with logistics and no rider uses an outside courier. `DemoOnline` asks the shop's own
delivery hook (`ModuleParts::shopDelivery()`) for an area and time; such an order is completed by the rider, not by
`DemoOnline`. `DemoScene::lastWorkday()`: where unfinished work is left. Makola's store uses bins, so `DemoStockroom` counts
by bin. `DemoBuildTest` checks what is left for the presenter, and that rider cash agrees with the books.

# Forgot username / password and first-sign-in password (2026-12-19)

- **`App\Security\PasswordReset`:**
  - `mode` (setting `security.password_reset`: code|admin), `find`, `sendUsername`, `start`, `checkCode`,
    `checkSecond`, `choose`.
  - Session key `office.reset`, holding id, hash, until, tries and step code|second|new.
  - Refused in DemoMode.
- **`Office\PasswordResetController`:** `POST office-auth/forgot-username`, `forgot-password`, `forgot-password/code`,
  `forgot-password/second`, `forgot-password/new`.
- **`users.must_change_password`** (migration `2027_02_07_100001_password_reset`, which also seeds the templates
  `password_reset_code` and `signin_username`).
  - `SignInController::start` stops at `{change_password}` while the flag is set. `POST office-auth/new-password` saves
    the password, then signs the person in. `state` returns `change_password`.
  - `AccessService::setOwnPassword(user, password, action)` refuses the same password, clears the flag and rotates the
    remember token. Actions: `user.password_reset` / `user.password_chosen`.
  - `createUser` / `updateUser` take `must_change_password`. It is set only when someone else sets the password, and
    it travels with access-request approvals.
- **UI:** `pos/office/src/auth/SignIn.tsx` (the `Forgot` and `NewPassword` parts; the links are hidden in the demo);
  the toggle in `pages/UserForm.tsx`.
- **Tests:** `tests/Feature/PasswordResetTest.php` (6).

# Walk-through of the trade portal, Wholesale and Logistics (2026-12-19)

- `App\Http\Middleware\OutsidePage` marks every page for customers and suppliers; `IndustryContext::visibleIds()` then
  filters nothing. **Put it on every new public route** (`PortalTest` checks the known addresses).
- The portal keeps its own "where they were going" (`trade_portal_to.<tenant>`), never `url.intended`.
- `TradePortal::sold()` is the one answer to "what can this customer order": price list + the supplying branch's industry
  or shared products. Catalogue, groups and basket use it.
- `PickScreen::busiest()` and `LogisticsScreen::busiest()` choose the store or branch a page opens on.
- `pos/office/src/recent.ts`: `recentOf(userId)` before anything is kept; storage key `zx-recent:<user id>`.
- Demo: `start-demo.ps1 -Rebuild` builds the pages first; held wholesale orders are decided on, so they do not pile up.
- `HealthReadingsRules::branchIds()`: the pharmacy branches whose patients a person may see (page, form and menu item).

# Retail & Wholesale part 4: the trade portal (2026-12-19)

- **Licence:** add-on `trade_portal` is in `VendorLicensing::FEATURES` + `ADDON_FEATURES`, the `LicensePageData` labels
  and `config/demo.php`. SES Licensing 1.4.1 offers it (its PR 9, PR 10).
- **Core:**
  - `CustomerOrderService::placeForCustomer` holds the order when it is below the minimum or over credit; it never
    throws `below_terms`. `priceFor` prices the basket without saving.
  - `customer_orders.source` (`portal`).
  - `ReceivablesService::recordConfirmedPayment`: in the caller's transaction, no user.
  - `MomoCollections::requestForCustomer` / `customerStatus`. `apply()` records the payment on success when
    `customer_id` is set.
  - `momo_charges`: `device_id` is now nullable, plus `customer_id`, `invoice_ids` and `customer_payment_id`.
  - The MoMo requests list skips portal charges under "unused" and shows them as *Trade portal*.
  - New hook `Modules/Hooks/TodoPart` (`Module::todoParts()`), used by `TodoData`.
  - Three new templates: `trade_portal_code`, `trade_portal_invite`, `trade_portal_order`. The sign-in code is
    replaced by `······` in the message log after sending.
- **Module:**
  - Migration `2027_02_06_100001_trade_portal`: table `trade_portal_contacts` (replicated in the customers group) and
    `trade_accounts.portal_warehouse_id`.
  - `Domain/TradePortal`: sign-in, catalogue, basket, place, orders, statement, pay.
  - `Domain/PortalPeople`: staff add and take off people.
  - `Domain/PortalOrdersTodo`: held portal orders on the To-do of the rep, else of whoever may release.
  - `Http/PortalController`; `routes/public.php` (`/trade/{tenant slug}/…`, named `trade.*`); views
    `resources/views/trade/*`.
  - Office: `GET|POST wholesale/accounts/{id}/portal`, `POST wholesale/accounts/{id}/people/{person?}`, and
    `…/{person}/invite|remove`.
  - Merging customers moves portal people.
- **UI:** `pos/office/src/modules/RetailWholesale/PortalPeople.tsx`; a **Portal** button on Trade accounts rows.
- **Tests:** `modules/RetailWholesale/tests/PortalTest.php` (3).
- **Next:** rebuild the demo with Logistics and Retail & Wholesale (including portal people and a portal order), then
  update the PC copy.

# Retail & Wholesale part 3a: volume rebates (2026-12-19)

- Module: `TradeRebateScheme`, `TradeRebate` (migration `2027_02_04_100002_wholesale_rebates`), `Domain/RebateService`
  (saveScheme, earned, workOut, workOutDue, issue, cancel, progress), `Office/RebateScreen`, `Http/RebateController`,
  `Office/Rules/RebateRules`, `Console/RebatesCommand` (`erp:rebates`, 02:40), menu 193, page `ws-rebates`.
- Core (migration `2027_02_04_100001_part_credits_and_refunds`): `credit_notes.invoice_id` nullable, `kind`
  (credit|rebate), `held`; `customer_refunds`; `ReceivablesService::creditPart/accountCredit/refund/creditable`;
  `CustomerLedger::unallocatedCredits(withHeld, onlyHeld)/applyHeld/allocate`; `InvoiceService` uses held credit
  first; AutoPoster posts rebates to `sales_rebates` and refunds; FiscalService skips credit notes with no invoice.
  Numbers `RFD`, `RB`.
- Tests: `modules/RetailWholesale/tests/RebateTest.php` (5).
- `RebateService::progress()` is ready for part 3b (statements: monthly by e-mail/WhatsApp with rebate progress, a
  "Send statements now" button and a setting to switch the run off). Then part 4 (paid portal), then the demo.

# Retail & Wholesale part 3b: statements (2026-12-19)

- **Core:**
  - `Domain/Customers/StatementSender`: data, notes, pdf, link, send(later).
  - Hook `Modules/Hooks/StatementPart` through `Module::statementParts()` / `ModuleParts::statementParts()`.
  - Signed route `statement.pdf` (`/statement-pdf/{customer}?from&to`, 30 days).
  - `PrintController::statement` uses `StatementSender::data`.
  - Template `statement`, seeded for existing companies by the migration.
- **Module:**
  - Migration `2027_02_05_100001_trade_statements` adds `trade_accounts.statement_sent_for|statement_sent_at`.
  - `Domain/TradeStatements` (sendOne, sendAll, monthly; who may send: `receivables.view` plus `trade.manage` or `receivables.collect`).
  - `Domain/RebateNotes` (StatementPart).
  - `Console/StatementsCommand` (`erp:trade-statements`, 07:10, days 1–10).
  - `POST wholesale/statements`.
  - Setting `wholesale.monthly_statements` (on; group Wholesale, shown where the module is on).
  - UI: Send statements and row Statement on Trade accounts.
- **Tests:** `modules/RetailWholesale/tests/StatementTest.php` (3).
- **Next:** part 4 (the paid trade portal), then rebuild the demo with Logistics and Retail & Wholesale and update the PC copy.

# Supplier invoices: VAT, discounts, corrections (2026-12-19)

- **Core:**
  - `Domain/Purchasing/SupplierInvoiceMaths`: modes none/added/included, discounts, charges, `differences` (10 pesewas, or
    one per line), `suggest`. Used by `DirectPurchases` and `Payables/BillService` (`preview`, `differences`).
  - `Domain/Payables/PurchaseCorrections` + `purchase_corrections`: a correcting bill for the difference, the payment's
    difference, VAT, and the cost through `LandedCostService::forBill`. Approvers only; not on branch servers.
  - `SupplierPaymentService`: `discount_minor`, account 4830 *Discounts received*.
  - Migration `2027_02_08_100001`: columns on suppliers, purchases, bills, payments, landed costs; backfill of `tax_mode`.
- **Office:** `Domain/Office/InvoiceTotals` (both forms and Correct); `/work-out`, `/correct/work-out`, `/correct` under
  direct purchases and supplier bills; `check=total|vat` on the direct purchases list.
- **Front end:** `form/InvoiceTotals.tsx` (`useWorkedOut`, `InvoiceTotalsFields`, `CorrectPurchase`, `Corrections`).
- **Tests:** `SupplierInvoiceTest` (15), additions to `OfficeDirectPurchasesTest` and `OfficeSupplierBillsTest`;
  `office-check.mjs` fills in the totals and opens Correct.

# Resume note: clock-in devices (HR part 3), 2026-12-20

Branch `hr-clock-devices`.
- **Server**
  - Domain: `app/Domain/Clock/` (ClockService, Zkteco, Hikvision, ClockFile).
  - Models: ClockDevice and ClockScan.
  - Migration: `2027_02_10_100001_clock_devices`.
  - Device routes: `routes/clock.php` (loaded in `bootstrap/app.php`) and `api/v1/clock/hikvision/{token}`.
  - Office: ClockDevicesScreen, ClockDevicesController, ClockDevicesRules (menu order 185; Logistics and Wholesale moved up by 1).
  - Scheduled command: `erp:clock`.
  - Config: `config/clock.php` (`CLOCK_DEVICE_BRANDS`).
- **Front end:** `pos/office/src/pages/ClockDevicesPage.tsx`, plus the Clock-in number field on the employee form.
- **Tests:** `tests/Feature/ClockDevicesTest.php` simulates both brands and files.
- **SES Licensing** PR 11 adds `clock_devices`, waiting for the owner to merge.
- **Next:**
  - prove each brand on a real device, then add it to `CLOCK_DEVICE_BRANDS` at that site (and as the default once proven);
  - Hikvision partner-portal documents, once the owner's registration is approved;
  - part 4: Suprema, Anviz, Dahua and payslip sending.

## HR lists and payslips (part 1 of the HR and time plan, 2026-12-20)
- `PeopleFilter` (branch, department, type) is shared by every People list; `PayslipList` filters, sorts and groups one month's payslips for the screen, the export and the printouts; `PayslipPaper` chooses the paper.
- Front end: `list/PeopleFilters.tsx` (fields, panel, chips) and `pages/payslipPrint.ts`. `ExportMenu` has **Print** (`&print=1` serves the PDF inline).
- Payslip snapshots now keep `employment_type`; older payslips fall back to the employee record.
- Next: part 2, shifts, rota, public holidays, overtime approved by a manager, lateness rules, and filters and export for Timesheets. Then clock-in devices (paid option), then more brands and sending payslips.

## Details behind report figures (2026-12-20)
- Server: `App\Domain\Office\ReportDetail` is the one shape for every panel (cards, tables, previous / next, links, note); controllers send it with the `SendsReportDetail` trait as `…/detail?detail=month:2026-08` and `…/detail/export`. A table is cut at 200 rows on the screen, never in the file.
- A row of a `ReportTables` table opens a panel when it has `drill: {detail: '…'}`.
- Front end: `list/DetailsPanel.tsx` with `useDetail()` (the open figure lives in the address). To add a report: a `…Detail()` method in its screen class, the two routes, and `<DetailsPanel>` on the page.
- Percentages: write them with `percent()` (`home/format.ts`); `percent.test.ts` fails on a plain `{n} %`. Text from the server keeps an ordinary space and is joined on the screen by `keepMoneyTogether`.
- Next: part 2 of the HR and time plan (shifts, rota, holidays, overtime approval, lateness, Timesheets filters and export).

# HR part 2: shifts, rota, overtime (2026-12-20)

- Server: `app/Domain/Hr/{Timesheet,WorkPlan,WorkTimeService,Holidays}.php`, `app/Domain/Office/WorkTimeScreen.php`,
  `WorkTimeController`, migration `2027_02_09_100001`. Payroll reads `Timesheet`; `PayrollService::decideDeductions`.
- Screens: `TimesheetsPage`, `RotaPage`, `WorkingHoursPage`, the attendance panel on `PayrollRunPage`, `MyHrPage`.
- Tests: `WorkTimeTest` (night shifts, rota, holidays, approval once, weekly limit, deductions, branch scope).
- Next: part 3 clock-in devices (paid licence option, like Sensors): hub, Hikvision, ZKTeco and lookalikes, file import;
  `attendance_events.user_id` is NOT NULL, so staff without a sign-in need a way in. Part 4: Suprema, Anviz, Dahua,
  payslips by e-mail, WhatsApp or SMS notice.

# Resume note: demo clock-in devices, 2026-12-21

Branch `demo-clock-devices`.
- `DemoPeople::clocks()`: where the add-on is on, a Hikvision device sits at the last manufacturing branch and a ZKTeco device at the last retail_wholesale branch. Their staff without a sign-in get numbers 1001 and up.
- `DemoPeople::scans()`: in and out every working day through `ClockService::record`. Number 1099 is left unlinked for the last three days.
- `erp:demo-live` sends heartbeats, so the devices stay "Working".
- `config/clock.php`: in a demo copy (`ERP_DEMO`) both brands are on by default.
- `DemoBuildTest` checks the devices, the counted scans and the waiting number.

# Allowances and deductions (part 2 of the payroll items plan)

- `pay_items` (types) and `employee_pay_items` (who, how much, from and to), `App\Domain\Hr\PayItems`: `save()` needs `payroll.prepare`, `give()` needs `hr.manage`, `forMonth()` feeds `PayrollCalculator`. Migration `2027_02_16_100001` moves `employees.transport_allowance_minor` and `meal_allowance_minor` into rows and drops the columns; `down()` puts them back.
- Payslip `lines` of these carry `item`, `name` and `account`; `AutoPoster::payroll` posts deductions from them (`staff_deductions`, 2234, when no account was chosen).
- `HrScreen::payChanges()`: what differs from the payroll before it. Pages: `PayItemsPage`, `PayLines` (employee form).
- Permission `payroll.rules` (Accountant, Finance Manager, Owner): `PayrollProfileRules::canConfirm()`. The menu shows the rules only to people who cannot open Payroll.
- Tests: `PayItemsTest`, `PayrollCalculatorTest`.
- Next, all free: one-off pay (bonus, 13th month) with GRA's bonus rule; employee and pay import, dated salary changes; client-made entries for the fixed lists.

# Bonuses and 13th month pay (part 3 of the payroll items plan)

- `payroll_bonuses` (person, name, year, month, amount), `App\Domain\Hr\Bonuses`: `give()`, `change()`, `remove()` need `payroll.prepare` and a payroll that is not approved yet. `usedThisYear()` sums what other approved payrolls of the year taxed at the bonus rate; `changedSince()` stops approval of an outdated draft.
- `PayrollCalculator`: lines `BONUS` and `BONUS_TAX`; `paye_minor` includes the bonus tax. Payslips keep `bonus_minor`, `bonus_low_minor` (taxed at the bonus rate) and `bonus_room_minor` (the year's limit).
- Rules key `bonus` (`rate_bp`, `limit_bp`), added to every set of rules by migration `2027_02_18_100001`.
- Page `BonusesPage` (`/office/bonuses?month=2026-12`), `BonusController`, `HrScreen::bonuses()`. Demo: a 13th month in December, a sales bonus at the end of the other quarters.
- Tests: `BonusesTest`.
- Next, all free: employee and pay import with dated salary changes; client-made entries for the fixed lists.

# Demo: one-click till, payslips, duplicate tills (2026-12-24)

- `App\Domain\Demo\DemoTill`: one pending "Presenter till" per branch's first till (reissued code while waiting; a new one once paired). `POST /office-auth/demo-till` (404 unless `DemoMode::signIns()` is on: demo + this PC or ERP_DEMO_SHOW_SIGN_INS). Sign-in page: `DemoTill` in `pos/office/src/auth/SignIn.tsx`.
- Till: `pos/src/pairLink.ts` reads `#pair=CODE` once (removed from the address), enrols by itself; an already paired browser re-pairs only when the cached bootstrap says demo and nothing is queued.
- `DemoPairings::read()` carries only devices with `last_seen_at` (the build's own tills never call in).
- `DemoPeople`: employee e-mail = user's, else `first.last@demo.zionex.test`; every 7th without a sign-in has none.

# Your own lists (part 5, the last of the payroll items plan)

- `App\Domain\Org\OwnLists` holds every list (`LISTS`): permission, code length, flags (how an entry behaves) and the system's entries that cannot be hidden. The system's entries stay as constants; `list_entries` (migration `2027_02_21_100001`) keeps a company's own ones and the system's ones it hides.
- **Use it instead of the constants:** `label()` to show a record, `choices($list, $current)` to offer, `has()` to accept, `find()` for a file, `that($list, $flag)` for behaviour. Read once per request (`RequestMemo`, forgotten when an entry is saved).
- Changes need the list's permission company-wide, at head office. `list_entry` is in the `org` sync group, so branch servers and their tills get them; a till gets return reasons with its settings.
- Types of leave have their own table (`leave_types`) and go through `App\Domain\Hr\LeaveTypes`, on the same page.
- Page: `OwnListsPage` (`/office/own-lists?list=…`), also from **Leave → Types of leave**. Tests: `OwnListsTest`.
- To add another list: a constant, an entry in `LISTS` and `builtIn()`, and the helpers where it is used. The code length must fit the column (a test checks it).

# Payroll rules by date (part 1 of the payroll items plan)

- `HrBaseline::GHANA_CHANGES`: every change in the law since 2024 with its first month; `ensure()` adds the missing ones on top of the company's own figures, also on an update (migration `2027_02_14_100001`). A new law = a new entry, never an edit.
- `PayrollProfile::inForce($day)` replaces "the newest profile" everywhere; `usedBy()` locks a set once a payroll was approved with it. `PayrollRun::rulesChanged()` blocks approving a stale draft.
- `POST /office-api/payroll-rules` adds a set (`payroll.approve`); `?id=` reads, confirms or exports one set.
- Tests: `PayrollRulesByDateTest`, `PayrollCalculatorTest`.
- Next, all free: own allowances and deductions; one-off pay (bonus, 13th month) with GRA's bonus rule; employee and pay import, dated salary changes; client-made entries for the fixed lists.

# HR part 4: payslip sending, Suprema and Anviz (2026-12-24)

Done (branch hr-part4):
- `App\Domain\Hr\PayslipSender`: paid runs only; payroll.prepare or payroll.pay; dompdf → `print.payslip-pdf` → qpdf with a QPDFJob JSON file (`--job-json-file`; password never on the command line; the file is deleted with the unlocked copy). An @file of arguments did not work with Ubuntu's qpdf 11. Rows in `payslip_sends`; messages through `Messenger::queue` (now takes an attachment). Audit `payroll.payslips_sent` + outbox.
- Employee `payslip_password` (encrypted cast, hidden), set by `HrService::setPayslipPassword` (own record only).
- Routes: `POST office-api/payroll/{id}/send`, `GET office-api/payroll/{id}/sends`, `POST office-api/my-hr/payslip-password`.
- `App\Domain\Clock\Suprema`, `Anviz`, `Fetchers` (brand → fetcher; `clock:fetch` and the Test button use it).
- Tests: `PayslipSendingTest` (skips the PDF part when qpdf is missing; CI installs qpdf), `ClockMoreBrandsTest`.

Waiting on the owner: a real Suprema / Anviz device to switch the brands on; Dahua partner registration.
Unconfirmed from vendor documents: which BioStar 2 event codes are successful scans (0x1000-0x10FF, 0x1300-0x13FF assumed), and the meaning of Anviz `checktype` (in/out comes from the order of the day).
Dev: qpdf for local tests is in the main checkout's `server/storage/app/tools/qpdf/…/qpdf.exe` (git-ignored); point `ERP_QPDF` at it.

# Dated salaries and employee import (part 4 of the payroll items plan)

- `employee_salaries` (employee, `starts_on` = first of a month, amount, reason) replaces `employees.basic_salary_minor`. Migration `2027_02_20_100001` makes one row for each employee from the month they joined; `down()` puts today's salary back.
- `App\Domain\Hr\Salaries`: `on(ids, day)`, `of(employee, day)`, `set()`, `remove()`, `openMonth()` (first month that can change), `changedSince(run)`. `HrService::saveEmployee` still takes `basic_salary_minor`: a new person's holds from when they joined, a different one starts in the first open month.
- `EmployeesImporter` (`employees` in `ImportService::TYPES`). `Importer` has `available()` (not on a branch server) and `confidential()` (uploads wait in `imports/confidential`; deleted after import, or after two days by `erp:imports`). `GoLiveScreen::importRecord()` limits results to the kinds a person may import.
- Pages: `SalaryPanel` on the employee form; the Employees list has **Import from Excel**.
- Tests: `SalariesAndImportTest`.
- Next, free: client-made entries for the fixed lists (part 5).

# Sales demo without the DEMO bar (2026-12-25)

- `DemoMode::NOTICE` and its bar are removed everywhere. The till's bootstrap still says `company.demo: true`, because pairing again from a link is allowed only in the demo.
- A client's practice company keeps its own PRACTICE bar.

# Demo: till usernames in the sign-in list (2026-12-25)

- `SignIn.tsx` shows `at the till: <username>, PIN <pin>` for people with a till PIN. The server already sent the username; nothing else changed, and only a demo copy has the list.

# Payslip locking checked on every install route (2026-12-25)

- Locking moved from `PayslipSender` to `App\Support\PdfLock` (same qpdf job file), so the check and the real sending use the same code.
- `erp:payslip-lock-check` makes, locks and opens a test PDF. The Packaging workflow runs it in the Docker container as `www-data`, on Ubuntu, and on Windows online and offline. A change to `PdfLock.php` starts that workflow.
- `PdfLock` runs qpdf in its own 0700 folder under the system's temporary folder, with only `.pdf` and `.json` files. The Packaging workflow installs on Ubuntu 24.04 and 26.04.

# The till's idle lock survives a reload (2026-12-25)

- `pos/src/idle.ts` keeps who was signed in, the last touch, locked or not, and the wrong PINs in localStorage (`till.idle`). `IdleLock` starts from it; signing in clears it.
- Offline selling was tested in real Chrome 159 and Edge 159 with a real server stopped and started again: reload, browser closed and reopened, wrong and right PIN offline, network cut. Every sale reached the server once.
- Tests: `idle.test.ts`, and "a locked till stays locked…" in `e2e/offline-till.spec.ts`.
