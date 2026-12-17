# Closing money count in the reports; lists that read properly (2026-12-17)

**Found.** The till saved the notes and coins counted at each close (`shifts.counted_denoms`, and `checked_denoms` for
a manager's vault recount), but no report showed them. The owner's screenshots of the review queue showed three
layout faults that every list and dialog shared: Fluent lays tables out with `table-layout: fixed` (equal columns, so
the summary was squeezed while Status and Resolution stood half empty); a badge's text wrapped inside its fixed
height and spilled over the outline; dialog buttons broke their words ("Open / the / sale") instead of moving to a
new row. A third: "GH₵" split from its amount at the end of a line, because the server writes a plain space.

**Decided (owner).** The count goes on the shift report, Close the day, the report builder, and an end-of-shift till
slip that is a setting (off until switched on). All free. The layout fix goes into every list and dialog, Suite and
Platform.

**How, and why.**
- One helper (`CashControl::breakdown`) for every place that lists notes, so they always come largest first and add up
  the same way.
- The blind count is kept: a personal vault waiting for the manager's count shows no notes, no per-till figure, and
  is left out of the report builder. Showing the teller's notes would hand the manager the answer.
- A corrected count is reported as corrected (latest correction, then the recount, then the teller's figure), as the
  shift list already does. The notes table says "(before the count was corrected)" because the notes are the
  original count.
- The slip leaves out anything about the till's connection (owner 2026-11-09: nothing about it on paper).
- The layout fix is global CSS rather than a change to each of ~120 lists: one rule cannot be forgotten on the next
  page. `table.fui-Table` (element + class) wins over Fluent's single-class atomic rule. The Platform `DataTable`
  also moved from `overflow-wrap: anywhere`, which shrinks a column's narrowest width to one letter, to `break-word`.
- Amounts: a no-break space is added when the text is shown, not in `Money::display`. The same text goes into SMS
  (a no-break space forces the costlier Unicode encoding), CSV and Excel, and edit forms that could save it back.
- Review queue: "Count TRAMADOL INJ (AMADEN) in PHA-W1" became "Count the stock", with the full wording as its tooltip
  and accessible name; the product's current name is a fact of its own when it was renamed after it was flagged.
