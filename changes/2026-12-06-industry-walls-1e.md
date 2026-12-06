### Changed
- **Single-industry editions, part 1e:** Pharmacy now lives in its own module folder (`server/modules/Pharmacy`).
  This covers its services, models, screens (Pharmacy, NHIS claims, Health checks), reports, rules, controllers, routes
  (back office and printouts), tests, and the `erp:refill-reminders` and `erp:pharmacy-signoffs` commands with their
  schedules.
- **New connection points for the till sale and the rest of the ERP:**
  - sale rules checked after payment (prescriptions, the pharmacist's approval)
  - checks on a payment method (NHIS)
  - extra details in the till's customer list (allergies, NHIS card)
  - day-close checks (medicine sales still to sign off)
  - steps when merging duplicate customers (the patient record)
  - sections on the back office customer page (Patient)
  - markdown pages (near-expiry medicines)
  - sample records for demo companies
  - printout routes
- Health checks moved off the shared "counter" page into Pharmacy; Grocery's scale items stay shared.
- An edition without Pharmacy refuses an "NHIS" payment in plain words instead of failing.
- Nothing changes for users: the same pages, menus, search, till screens, printouts and receipts.
