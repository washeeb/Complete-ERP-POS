# Retail & Wholesale part 3b: statements (2026-12-19)

- **Core:**
  - `Domain/Customers/StatementSender`: data, notes, pdf, link, send(later).
  - Hook `Modules/Hooks/StatementPart` through `Module::statementParts()` / `ModuleParts::statementParts()`.
  - Signed route `statement.pdf` (`/statement-pdf/{customer}?from&to`, 30 days).
  - `PrintController::statement` uses `StatementSender::data`.
  - Template `statement`, seeded for existing companies by the migration.
- **Module:**
  - Migration `2027_02_05_100001_trade_statements` adds `trade_accounts.statement_sent_for|statement_sent_at`.
  - `Domain/TradeStatements` (sendOne, sendAll, monthly; who may send: `receivables.view` plus `trade.manage` or `receivables.collect`).
  - `Domain/RebateNotes` (StatementPart).
  - `Console/StatementsCommand` (`erp:trade-statements`, 07:10, days 1–10).
  - `POST wholesale/statements`.
  - Setting `wholesale.monthly_statements` (on; group Wholesale, shown where the module is on).
  - UI: Send statements and row Statement on Trade accounts.
- **Tests:** `modules/RetailWholesale/tests/StatementTest.php` (3).
- **Next:** part 4 (the paid trade portal), then rebuild the demo with Logistics and Retail & Wholesale and update the PC copy.
