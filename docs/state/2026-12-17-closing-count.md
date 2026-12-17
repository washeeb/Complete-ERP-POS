# Closing count in the till reports, and readable lists (2026-12-17)

Done (branch `closing-count`):
- `CashControl::breakdown()` turns note-by-note counts into rows; used by `ShiftRules::reportContent` (new sheet),
  `DayCloseService::cashCounts()` (Close the day: `closes`, `notes`, `notes_total`, `not_by_notes`) and nowhere else.
- Report builder dataset `shift_closes` (`ReportEngine`): tokens `SHIFT_COUNTED` / `SHIFT_OS` take the latest
  correction, then the manager's recount, then the teller's count; `TENANT_TZ` for the opened time.
- Blind rule everywhere: a shift with `vault_id` and no `checked_at` shows no notes, no per-till figures, and is left
  out of the dataset.
- Till: setting `pos.close_slip` (bootstrap `close_slip`), `pos/src/closeSlip.ts` (sections + ESC/POS),
  `screens/CloseSlip.tsx` (prints once, "again" button). Nothing about the connection on the slip.
- Layout: `pos/office/src/global.css` (and the Platform's `styles.css`, Platform 0.9.1): tables
  `table-layout: auto`, badges and buttons nowrap, dialog actions wrap. `keepMoneyTogether` in `home/format.ts`, used by
  `DataTable` string cells, the review queue, entry checks and expense claims.

Checks: server 1260/1260 (new: ClosingCountTest 5, OfficeVaultCountTest +1); pos 126 + 70; check:layout passed.
Platform 0.9.1 tagged (owner OK) and brought in here. Next: bring 0.9.1 into Zoe.
