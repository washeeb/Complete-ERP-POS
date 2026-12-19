# Trade portal (Retail & Wholesale part 4), 2026-12-19

**Owner decisions (2026-12-19):**
- **Paid:** a paid licence add-on, `trade_portal`.
- **Sign-in:** a 6-digit code by phone (WhatsApp/SMS) or e-mail, with no passwords. Several people per customer,
  added by staff.
- **Features:** order at their own prices; orders and deliveries with documents; statement and rebates; pay by MoMo
  through the existing Paystack/Hubtel connection, recorded by itself.
- **Orders:** confirmed at once within the minimum and credit; otherwise they wait for a manager.
- **Alerts:** their rep (bell and To-do), else the managers. The person gets a confirmation message.

**How we built it, and why:**
- **Server-made pages, not a second app.** The portal reuses the supplier portal's look, so it works on any phone
  browser with nothing to install, and every page checks the person on the server.
- **One number or address per customer.** A login always means exactly one customer, so nobody can see another
  customer's orders by picking the wrong one. Someone who buys for two shops gets a second number or address.
- **The same answers for unknown numbers.** A number nobody added gets the same "we sent a code" page and the same
  "code not right" answer, so the page cannot be used to find out who buys from the company.
- **The code is not kept.** Only a hash in the person's session, five tries, three codes per 10 minutes. The code is
  blanked in the message log. A practice company (or the sales demo) shows the code on screen, as its messages never
  leave.
- **Below the minimum: on hold, not refused.** At the office a below-minimum order is refused unless someone waives it.
  From the portal, the order is held with the reason, as the owner asked, and a manager releases it as they release
  a credit hold. The basket says so before it is sent.
- **The payment is recorded by the provider's confirmation.** No person is involved, so it is written in the charge's
  own transaction the moment the provider says it is paid. That holds also for a late payment the page had given up
  on. It cannot be recorded twice, because the charge keeps the payment it became.
- **To-do from a module.** Shared code may not name a module, so modules add To-do groups through a new hook, like
  statement lines.
- **Not done now:** a delivery's live tracking link inside the portal (Logistics has its own link by message), and
  card payments.
