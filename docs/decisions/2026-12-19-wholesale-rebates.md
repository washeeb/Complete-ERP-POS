# Retail & Wholesale part 3a: volume rebates (2026-12-19)

**Owner's answers:** free, in the edition. VAT is a choice for each company, defaulting to "lowers VAT", to be
confirmed by its accountant. Payouts: credit on the account, paid out, and goods on the next orders. A manager approves
what the system works out. Part 3 is split: 3a rebates, 3b statements.

- **Rebates are core credit notes, not module documents.** Only core writes the books and GRA E-VAT, and modules have no
  posting hook. Core gained what any industry can use: part credits (a later price cut), credit with no invoice, credit
  kept for the next invoices, and paying credit back. The module decides who gets what.
- **Lowering VAT = one part-credit per invoice of the period**, in proportion to what each invoice added, because GRA
  E-VAT takes a credit note only against a named invoice (`PARTIAL_REFUND`). The tax comes off in the invoice's own
  proportion; rounding goes to the last invoice (amount) and the first tax line (books).
- **Rebates reduce sales on their own account** (4150 *Rebates allowed to customers*, income, shown as a minus). IFRS 15
  treats volume rebates as less revenue, whether or not they touch VAT, so both VAT choices post there. Existing charts
  get it through `ChartTemplate::ensure` when the seeder runs on update.
- **Retrospective steps:** the highest step reached counts for everything bought in the period, the common trade
  practice and what customers expect. Base = invoice lines before tax on covered products, less non-rebate credit notes
  in proportion; till sales are not counted (trade customers buy on invoices).
- **Worked out at night, issued by a person.** Proposals are brought up to date until issued; an issued or cancelled
  one is never changed. The numbers are worked out again at issue in case an invoice was credited since. Issuing and
  paying out happen in one transaction, so a failed payout issues nothing.
- **Free goods = held credit**, used on the next invoices before anything else, rather than zero-priced lines. This
  keeps prices, VAT and margins true on the next invoice.
- **No new permission:** `trade.view` to see, `trade.manage` to set up and issue; paying out also needs
  `receivables.credit_note` and the person confirms it is them.
- **Part credits in the books and reports:** the auto-poster and the VAT return's zero-rated figure used to assume a
  credit note covers its whole invoice (always true until now); both now take the note's share.
- **Not built:** reversing an issued rebate (credit notes are never reversed in core; a manager can invoice it back).
