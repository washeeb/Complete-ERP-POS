# Industry walls, part 1c: cart lines, returns and shared features (2026-12-06)

## Found
- Fashion and Services reach the till sale per line, not per sale. An alteration has its own price, and a pass session
  costs nothing. Who did a service, the pass used and the appointment are saved on the sale line.
- `ServiceSales::settle` also recorded **commissions**, which Distribution's van reps earn too. Moving it with Services
  would have silently stopped rep commission in an edition without Services.
- Consignment looked like Fashion, but it is a product field (consignor) with its page under Purchasing, and no module
  check gates it.
- Restaurant's booking SMS used Services' SMS gateway, a link from one industry into another.
- Two Services commands and their schedule lived in shared code. Laravel only auto-discovers `app/Console/Commands`.

## Decided
- **Per-line connection point (`SaleLinePart`):** a part returns an optional own price, a promotion-engine key and the
  sale-line columns it fills.
  - Shared code keeps the order: markdown sticker first, then the first module price, then the price list. This is the
    order the code had.
  - Modules read their ids back from the saved sale lines when they settle, so nothing module-shaped travels through
    the shared sale.
- **Commissions, consignment and the SMS gateway stay shared** (HR, Purchasing, Messaging). The shared sale and return
  record commissions after the module steps.
- **Module commands and schedules are module parts**, registered by the app service provider and routes/console.php.
  An edition without a module neither lists nor schedules its commands, so nothing fails at 01:30 calling a missing
  command.
- **Catalogue and receipt keys are left out when a module is absent.** The till already treats each one as optional
  (`?? null`, `?? []`).
