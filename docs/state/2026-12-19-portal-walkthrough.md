# Walk-through of the trade portal, Wholesale and Logistics (2026-12-19)

- `App\Http\Middleware\OutsidePage` marks every page for customers and suppliers; `IndustryContext::visibleIds()` then
  filters nothing. **Put it on every new public route** (`PortalTest` checks the known addresses).
- The portal keeps its own "where they were going" (`trade_portal_to.<tenant>`), never `url.intended`.
- `TradePortal::sold()` is the one answer to "what can this customer order": price list + the supplying branch's industry
  or shared products. Catalogue, groups and basket use it.
- `PickScreen::busiest()` and `LogisticsScreen::busiest()` choose the store or branch a page opens on.
- `pos/office/src/recent.ts`: `recentOf(userId)` before anything is kept; storage key `zx-recent:<user id>`.
- Demo: `start-demo.ps1 -Rebuild` builds the pages first; held wholesale orders are decided on, so they do not pile up.
- `HealthReadingsRules::branchIds()`: the pharmacy branches whose patients a person may see (page, form and menu item).
