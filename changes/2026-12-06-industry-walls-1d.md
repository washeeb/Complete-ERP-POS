### Changed
- **Single-industry editions, part 1d:** Restaurant now lives in its own module folder (`server/modules/Restaurant`).
  This covers its services, models, screen, report, rules, controllers, routes (till, back office and kitchen
  screens), tests, and the `erp:reservation-reminders` command with its schedule.
- **New connection points for the till sale and the rest of the ERP:**
  - the service charge line
  - tenders a module handles itself (booking deposits)
  - the till's live-update channels
  - online orders a module takes in itself (delivery apps)
  - pick lists on the product form (kitchen stations, modifiers)
  - reasons a module's record cannot be archived yet (a table with an open bill)
  - a sale step now sees the sale's lines and can save columns on the sale (the bill it pays) and name who gets the tip
- **Stay shared:**
  - recipes: a dish, or anything made to order, uses up its ingredients when sold, in every edition
  - the booking-message relay, which Services' appointment messages use too
- An edition without Restaurant refuses a "deposit" payment in plain words instead of failing.
- Nothing changes for users: the same pages, menus, search, till screens, kitchen screens and receipts.
