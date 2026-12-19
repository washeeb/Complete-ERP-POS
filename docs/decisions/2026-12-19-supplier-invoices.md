## Supplier invoices: VAT, discounts, corrections (2026-12-19)

**Found:** a posted purchase was higher than its paper. The invoice's headings said "Excl. VAT", but its total was the
lines less a 5% discount: no VAT was charged. "Prices include VAT" had been ticked, so VAT was claimed that is not on the
paper, and there was no place for the discount. Leaving the box unticked would have been wrong too: it would have added VAT.

**Owner decisions:**
- Three VAT choices, with a suggestion to confirm; only VAT shown on the paper is claimed.
- Discounts on the whole invoice, per product, as free goods, and for paying early.
- Posting stops until the total agrees; someone who did not enter it may accept a difference with a reason.
- A **Correct** button for posted ones; quantities still go through a return to the supplier.

**How we built it, and why:**
- **The printed total decides, not the headings.** A heading says how prices are quoted, not whether VAT was charged.
- **Trade discounts lower the cost; early-payment discounts are income.** The first is the price of the goods; the second
  is a reward for how the bill is paid, known only later.
- **A correction is a new bill with the difference.** Posted documents are never edited. The cost difference goes to
  stock still held, and to cost of sales for what is sold.
- **Money really paid above the right total stays as supplier credit,** because it did leave the account.
- **Nobody raises what is owed on their own entry,** nor accepts a difference on it.
- **Old purchases are listed, not changed.** Only someone with the paper can tell what is right.
