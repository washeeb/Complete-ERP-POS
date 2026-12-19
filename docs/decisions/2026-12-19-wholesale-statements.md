# Retail & Wholesale part 3b: statements (2026-12-19)

**Owner's answers:** statements go each month on the 1st to trade customers with a balance, by e-mail or a WhatsApp
link, showing the balance, what is overdue and rebate progress. There is also a "Send statements now" button and a
setting to switch the monthly run off. Free, in the edition.

- **A link, not an attachment, on WhatsApp/SMS.** It follows the purchase-order sender: a signed link to that customer
  and period only, valid 30 days. The PDF is made when opened, so it is never stale. E-mail carries the same link
  rather than a file, so one message wording serves all three channels.
- **The statement itself stays core** (any industry prints one). Modules add sentences through a `StatementPart` hook,
  so core never names the wholesale rebate code.
- **The monthly run is "first ten days, once each"** rather than exactly the 1st. A server that is off on the 1st still
  sends, and `statement_sent_for` keeps it to once a month. Bulk sends go through the message relay (`later`), so one
  slow provider does not hold up the page. Each customer is sent in its own savepoint, so one failure does not undo
  the rest.
- **Only customers with a balance** (owing or in credit) at the period's end; the button names those who could not be
  reached (no phone or e-mail).
- **The SMS leaves out the rebate sentence** to stay short; WhatsApp and e-mail carry it.
- **Who may send:** people who can see what customers owe and either manage trade accounts or collect payments. No new
  permission.
