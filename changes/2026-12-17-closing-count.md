### Added
- **The closing money count in the till reports** (owner 2026-12-17, free). The notes and coins counted at a shift's
  close are on its shift report (screen, PDF, Excel), beside the manager's recount of a vault. **Close the day** lists
  each till's close and adds the day's notes and coins up for the bank bag. The report builder has **Till shift
  closes** (expected, counted, over / short, shortages and overs by teller, till or day). A vault still waiting for
  the manager's blind count stays out of all three until it is counted.
- **End-of-shift slip on the till** (setting *Print a slip when a shift closes*, off until switched on): sales by
  payment method, notes and coins, expected and over / short, the MoMo and card checks, and signature lines.

### Fixed
- **Lists and dialogs read properly.** Columns size to their content, so a long summary is no longer squeezed. Badges
  and buttons keep their words on one line, and dialog buttons that don't fit move to a second row. An amount never
  splits from its "GH₵". The review queue's dialog puts *Open the sale* and *Count the stock* on the left and *Close*
  and *Resolve* on the right, and says when a product was renamed after it was flagged.
