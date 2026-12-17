### Added
- **Sales demo, part 1 of 6** (SyncLytics only, never on a client's installation): `php artisan erp:demo-build` builds
  "ZionEX Demo Group" in a database set aside for it (`ERP_DEMO=true`): eight businesses (Pharmacy, Restaurant,
  Grocery, Fashion, Electronics, Retail & Wholesale, Manufacturing, Services), each with two or three branches and its
  own books, the Online Storefront and Sales & Distribution add-ons, a licence with every module and paid option
  (CRM, Projects, Service desk, Sensors, Integrations, Remote access, Off-site backups), and sign-ins for the owner, a
  manager per business, a till person per branch (with PIN), an accountant and HR. Names: `config/demo.php`.
  `--fresh` wipes the demo database and builds it again.
