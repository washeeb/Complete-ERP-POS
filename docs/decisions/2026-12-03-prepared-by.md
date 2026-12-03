# Who prepared a stock entry, not only who posted it (2026-12-03)

**Found:**
- The stock ledger's "By" was the movement's `actor_name`, that is, whoever posted it.
- For an adjustment above the approval limit, that is the approving manager. A loss typed by a storekeeper therefore read as the manager's, both in the ledger and in "Losses larger than usual".
- The same happens for counts (the poster is not the counter) and direct purchases (the poster is not whoever entered it).

**Decided:** derive the preparer at read time from the document the movement came from (`Preparers`). Do not store it on the movement.

**Why:**
- `stock_movements` is append-only: a database trigger refuses UPDATE, so a back-fill column is impossible without breaking the ledger's guarantee.
- Every document already records who made it, so reading it from there covers old and new movements alike and needs no migration.
- The lookup costs one query per source type per page.

**Not changed:**
- Invoices and credit notes are raised and posted by the same person in one step.
- Automatic journals are posted by "Automatic posting" and link to their source.
- Documents with an approval step already show both names (adjustments, supplier bills, direct purchases, requests).
