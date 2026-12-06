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
