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
