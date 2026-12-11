### Changed
- **Review queue items say exactly what to deal with.** An offline sale at an old price names the product, the line of
  the receipt, the quantity and unit, the price charged and the price now (it used to say "1 line(s) sold at a price
  different from the current one"). A product below zero shows its code and the quantity in its unit ("-2 BOX", not
  "-2.000"). Expired batches sold offline name each product, batch and date. Items already in the queue are reworded
  by the update.
- **Open an item to act on it.** **Details** shows the lines in a table, each time it happened, links to the sale, the
  product and its stock ledger, and **Count it**, which starts a count of only that product in that warehouse.
- **Repeats are grouped.** A product that keeps going below zero in one warehouse is one open item that shows how many
  times it happened, not a new line for every sale.
  Entries already open from before this update are merged the same way: the newest stays open with the times added
  up, the others close saying where they went.
- **Stock ledger: stock card and empty searches.** With one product chosen the ledger shows on hand at the start and
  end, what came in and went out, and the balance after every line. A search for a product that has never moved now
  says so, with what it has on hand, instead of "No movements match".
- **No more "(s)" anywhere.** Every message, notice, printout and page says "1 line" or "3 lines", with the verb to
  match ("1 row has errors", "3 rows have errors"), on the server, the till and the back office. Tests stop "(s)"
  coming back.
