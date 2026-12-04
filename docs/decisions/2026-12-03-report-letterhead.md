## Whose name is on a report
- **Found:** printed documents (receipts, invoices, statements, orders) already used their branch's brand, but every PDF report went through one exporter that printed the group's name and logo. So a pharmacy's shift report read as the group's. A few messages to suppliers and customers also used the group's or the legal entity's name instead of the trading name.
- **Decided (owner's choice: branch brand plus a legal line):**
  - The top carries the brand of what the report is about: its trading name and logo, the branch, address, phone and TIN.
  - The legal name and TIN go in small print at the foot of every page, so it is always clear who stands behind the paper.
- **How the scope is found, most specific first:**
  1. A document's own branch (a shift, a count, an adjustment).
  2. Else the report's branch filter, or its industry filter.
  3. Else the branch or industry chosen at the top of the back office.
  4. Else the company.

  A report covering several branches carries the company, which is what it is about.
- **One place:** `Letterhead` beside `Branding`, used by the exporter, so every current and future report follows the rule without each screen doing it.
- The export log notes the name each PDF was printed under, so a printout can be traced to its scope.
- **Not changed:** Excel and CSV exports carry no letterhead (they are data); company-wide messages (daily summary) keep the group's name.
