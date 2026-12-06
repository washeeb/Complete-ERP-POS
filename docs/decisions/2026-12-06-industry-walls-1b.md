# Industry walls, part 1b: the till's connection points (2026-12-06)

## Found
- Electronics was the first industry inside the till sale: `SaleService` called `ElectronicsSales` to check trade-ins
  before payment and to put them into stock after the sale.
- Distribution reached the till three ways: offline visits and orders (`PosSyncService`), the van's day in the till's
  start-up data (`PosController`), and the till API routes.
- Grocery's shelf-label relay was run by name in `erp:relay`.
- Near-expiry markdowns started in Grocery, but Pharmacy uses the same service and pages. Waybills sat under
  Logistics, but transfers, goods receipts, supplier returns and deliveries all print them.
- **Bug:** the till queues offline `visit` and `order` events, but `PosSyncService::TYPES` never listed them, so the
  server refused them as malformed. The code that handled them could never run. Reproduced with a signed sync from a
  test till: both events came back "rejected".

## Decided
- **One small interface per connection point** (`App\Modules\Hooks`: SaleStep, TillEvent, TillStartPart, Relay), listed
  by each module's `Module` class and merged by `ModuleParts`. It is the same pull model as part 1a, with no events
  bus and no service-provider wiring.
  - Why interfaces rather than Laravel events: a sale step must return findings that the sale uses, such as the
    trade-in value checked against the tender. It must also run inside the sale's single transaction, in a known
    order. Events give neither guarantee.
- **The shared sale keeps its own safety check:** the "trade_in" tender must equal what the steps account for. In an
  edition without Electronics nothing accounts for it, so a till cannot slip in a trade-in payment with no item.
  The tender itself (labels, ledger account) was already shared.
- **A feature used by more than one industry stays shared,** even if it began in one: markdowns, waybills and serial
  numbers. Its code moved to a neutral namespace (`App\Domain\Inventory`), and the industry module adds only its menu
  item. Moving it into one industry would have forced Pharmacy to require Grocery.
- **The till start-up key is left out, not set to null,** when its module is absent. The till already tests it for
  truth (`boot.van &&`), so both mean "not a van".
- **The offline visit and order fix comes with the move:** module event types join the accepted list automatically,
  so a module cannot add a handler that sync then refuses.
