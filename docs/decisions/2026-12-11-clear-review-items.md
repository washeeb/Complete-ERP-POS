# Review items people can act on (2026-12-11)

**Found.** The review queue said "1 line(s) sold at a price different from the current one" (which line? which
product? what price?) and "TM INJECTION is at -2.000 in PHA-W1 after offline sale … — count it" (in what unit? and a
new line for every sale of the same product). The stock ledger answered a search for a product that never moved with
"No movements match", which looked as if the product were missing: the dev data had 1,967 stock rows at zero that had
never moved, and every one would look lost. "(s)" plurals were used in about 200 messages across the server, the
modules, the till and the back office.

**Decided.**
- Every review item names the thing to deal with in its summary (product, code, line, quantity with unit, both prices)
  and keeps the facts in `details`, so the back office can show a table and act (count, open the sale or product).
- Repeats of the same open situation are one item with a count and the time of the last one, never deleted or
  merged after resolution: resolving closes it, and the next time opens a new one. Old open duplicates stay as they
  were (resolving is a person's decision); only their wording is updated.
- One wording helper per side (`Words` on the server, `words.ts` in the browser) and a test on each side that fails on
  "(s)" in code people read. Message templates companies can edit keep their placeholders; only the default wording
  changed, so an edited template never reads "3 payments payment(s)".
- The stock card's balance is the running total over the product's whole history (a window function), so a date or
  type filter never changes what "balance after" means; the opening is everything before the first date chosen.

**Why.** An item that does not say what to look at gets resolved without checking, or not at all; the review queue
exists for the cases the system must not decide alone.

**Owner, 2026-12-11.** These improvements are free. The open below-zero items from before grouping are merged too
(migration `2027_01_25_100002`, `ReviewQueue::mergeRepeats()`): the newest stays open with the times added up and
every occasion; the others are closed by the system with "Merged into the newer item…", audited. The wording helper
moves into ZionEX Platform 0.5.0 so every product shares one copy.
