### Fixed
- **Page-rules test:** 43 of its saved answers were database errors rather than real answers, so it could not have noticed a
  change in who may open about 30 back-office pages (stock requests and transfers, suppliers, users, vans, work orders and
  others). They are now real answers, and 15 record checks (who may change, view or delete a tax group, unit, user or van)
  that were silently skipped are checked too. Tests only: nothing changes for clients.
