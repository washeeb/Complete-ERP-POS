# Industry walls, part 1d: Restaurant (2026-12-06)

## Found
- Restaurant reached into the shared till sale in six places: the service charge line, the bill being paid, the tip's
  waiter, the stock that leaves (recipes), closing the bill or sending a counter order to the kitchen, and booking
  deposits used as a tender.
- **Recipes are not Restaurant-only.** RecipeLine is part of the shared catalogue (product form, sync snapshot), and the
  stock deduction for a dish with a recipe sat inside DiningSales. Moving it with Restaurant would have made a bakery or
  made-to-order shop in another edition sell recipe items as themselves.
- **The "booking SMS" relay also sends Services' appointment messages.** It reads only the outbox event; only its
  reminder queueing read the Reservation table.
- The kitchen screen routes are a separate route group (the kitchen device itself, no person signed in), so the
  existing `api` and `office` includes did not cover them.
- Archiving a table checks for an open bill: a module-specific reason in the shared archive rules.

## Decided
- **Recipes stay shared** as `App\Domain\Pos\SaleStock::entries()`, called by the shared sale for every edition.
- **The SMS relay stays shared** in Messaging, with the same outbox consumer name (`sms`). Splitting it into two
  consumers would have started the new one "from now" and could drop messages queued just before an upgrade.
  Reservation reminder queueing moved into ReservationService.
- **DiningSales becomes a sale step.** Steps now see the sale's lines (check and settle) and may return `sale`
  columns and `tip_to`; shared code saves those without knowing what they mean. The tip check moved after the steps
  (same rule, same message).
- **Small, specific connection points instead of one broad one:** service charge, tender uses, till channels, channel
  intakes (delivery apps), product-form pick lists, archive guards. Each has one caller and an obvious "nothing
  installed" result.
- **Without the module, shared code refuses plainly:** a "deposit" payment ("Booking deposits are not taken here."),
  a delivery-app order ("Delivery app orders need the Restaurant module.", put up for review). The product form keeps
  empty `stations` and `modifier_groups` lists so the back office screen needs no change.
- Tables stay in `database/migrations` and ship in every edition, as decided in part 1a.
