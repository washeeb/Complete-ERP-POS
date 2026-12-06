### Changed
- **Single-industry editions, part 1c:** Fashion and Services now live in their own module folders
  (`server/modules/Fashion`, `server/modules/Services`). This covers their services, models, screens, rules,
  controllers, routes, tests, and the Services commands (`erp:appointment-reminders`, `erp:bill-memberships`) with
  their schedules.
- **New connection points for the till sale and the rest of the ERP:**
  - each cart line (alteration charges, prepaid-pass sessions, who did a service)
  - returns
  - the till's catalogue and receipt
  - product fields (prepaid packs)
  - merging duplicates (memberships, styles)
  - module commands and schedules
- **Stay shared, now in neutral places:**
  - consignment stock (Purchasing), which any shop can use
  - commissions (HR), which a van's rep earns too
  - the SMS gateway (Messaging), which Restaurant bookings use too

  An edition without Services therefore still pays a van rep's commission.
- Nothing changes for users: the same pages, menus, search, till screens and receipts.
