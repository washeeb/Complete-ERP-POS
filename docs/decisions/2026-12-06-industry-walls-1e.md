# Industry walls, part 1e: Pharmacy (2026-12-06)

## Found
- Pharmacy reached into more shared places than any other industry: the till sale (prescriptions, the pharmacist's
  approval, NHIS as a payment, health readings, the HIV note), day close (medicine sales to sign off), the customer
  page and customer merge (the patient record, refill reminders), the till's customer list and catalogue (allergies,
  NHIS cards, drug interactions), product saving (active ingredients), Batches (near-expiry markdowns), printouts
  (controlled-drug register, NHIS claims), the shared "counter" page (health checks) and the demo-records command.
- **Posted sale lines cannot be changed.** A database trigger refuses any update to a posted sale's lines. The first
  cut filed the prescription after the lines were saved and then stamped `prescription_id` on them; the demo-records
  run caught the refusal. The old code filed the prescription between saving the sale and saving its lines.
- The "counter" page mixed Pharmacy's health checks with Grocery's scale items.

## Decided
- **A sale rule has two steps:** `lines()` runs after the sale row is saved and before its lines, and returns columns
  for some lines (the prescription each medicine was sold on); `settle()` runs after the lines (health readings). The
  order of writes is the same as before the move, and the trigger stays as it is.
- **NHIS is a tender check**, not a sale rule: it adjusts the payments before they are checked. Without the module an
  "NHIS" payment is refused ("NHIS is not taken here."), or put up for review when it came from an offline till.
- **Health checks become their own Pharmacy page and controller**; Scale items stay on the shared counter page. The
  URLs and route names are unchanged.
- **Pharmacy printouts extend the shared PrintController**, so they keep exactly the same permission, company header
  and period checks; those three helpers became `protected`.
- **The pharmacy levels list moved to Settings** (`Settings::PHARMACY_LEVELS`), because the shared Settings page
  validates it and must not name a module class.
- **Shared tests keep their checks** and read the pharmacy tables directly (or the menu), rather than moving out of
  the shared suite; the module's own behaviour is tested in `modules/Pharmacy/tests`.
- Tables stay in `database/migrations` and ship in every edition, as decided in part 1a.
