## Stock count reasons (branch `office-count-reasons`, plan 2026-12-03 part 2)
- Migration `2027_01_22_100001_count_line_reasons`: `stock_count_lines.reason` (code), `reason_note` (500), `reason_by_name`, `reason_at`. Lines travel inside the count's sync snapshot, so no sync change.
- `StockCountLine::REASONS` (code => label) and `differs()`. `StockCountService::explain($actor, $count, $line, ?reason, ?note)` (stock.count or stock.count.approve; counting or submitted; "other" needs a note; empty reason clears; audit `stock_count.explained`, outbox). `unexplained($count)`; submit of a non-blind count and every post refuse with error code `reasons_missing`.
- `StockLedger::post` entries may carry their own `reason`; count posting gives each movement "Stock count N · Reason: note".
- Office: `POST /office-api/counts/{id}/explain` (`line_id`, `reason`, `note`). `CountsScreen::show` lines carry `id`, `reason`, `reason_label`, `note`, `reason_by`, `needs_reason`; the count carries `reasons`, `unexplained`, `reasons_at_submit`, `actions.explain`.
- `CountPage.tsx`: "Why" column, `Explain` dialog, `reasonsWanted()` warning, Submit/Approve disabled while reasons are missing.
- Import: `StockCountImporter` columns `reason` (code or label) and `note`; the count sheet gives them back.
- Tests: OfficeCountsTest (non-blind at submit, blind at approval, permissions), PurchasingWmsTest, MyDayCycleCountTest, DataExchangeTest; CountPage.test.ts.
