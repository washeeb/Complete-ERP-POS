### Fixed
- **Sales & Distribution: visits and orders a van recorded offline are now accepted when it syncs.** The van's till
  queued them correctly, but the server refused them as "malformed", so they never reached the back office (Visits
  page, rep performance, customer orders). Resending is still safe: nothing is counted twice.

### Changed
- **Single-industry editions, part 1b:** Sales & Distribution and Electronics now live in their own module folders
  (`server/modules/Distribution`, `server/modules/Electronics`), and Grocery's shelf-label relay and menu in
  `server/modules/Grocery`. Shared code reaches them only through connection points: the till sale (trade-ins), the
  till's offline work (visits, orders), the till's start-up data (the van's day), the relay loop (shelf labels), plus
  menus, search, sync, archiving and routes. Nothing changes for users: the same pages, menus, search and till screens.
- Near-expiry markdowns and waybills stay shared features (Grocery and Pharmacy both use markdowns; every stock
  document uses waybills); their code moved from `App\Domain\Grocery` and `App\Domain\Logistics` to `App\Domain\Inventory`.
