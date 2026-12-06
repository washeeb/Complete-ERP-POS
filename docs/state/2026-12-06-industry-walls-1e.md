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
