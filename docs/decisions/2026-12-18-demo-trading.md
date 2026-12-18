# Sales demo trading: real services, real dates (2026-12-18)

- **Post through SaleService and ShiftService with the clock set, rather than writing rows and re-dating them** (as
  `erp:demo-scale` does): receipts, stock, the books, audit rows and outbox events then agree with each other and
  with their dates, and every report, check and chart reads them as it reads a client's.
- **"Today" is read before the clock is frozen.** The first version read it inside the frozen build and started
  trading before the staff were hired; the till refused them ("not set up to use this till").
- **Shop tills use the Teller role.** "Cashier" in ZionEX is the cash office (floats, vault, hand-over) and has no
  till access; part 1 had given it to the shop tills. The test now checks every till person can open their till.
- **A repeatable random sequence**, not `rand()`: the same demo every night, so a presenter's script stays true.
- **One branch is often short at close** (a planted finding, owner request for "complete data"): within the
  everyday odd cents elsewhere, it is what the shortage reports, entry checks and alerts should find.
- **Restocks are prepared by the manager and approved by the owner** when over the direct-purchase limit, as the
  approval rules require (nobody approves their own).
