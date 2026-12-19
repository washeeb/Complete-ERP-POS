# Retail & Wholesale part 3a: volume rebates (2026-12-19)

- Module: `TradeRebateScheme`, `TradeRebate` (migration `2027_02_04_100002_wholesale_rebates`), `Domain/RebateService`
  (saveScheme, earned, workOut, workOutDue, issue, cancel, progress), `Office/RebateScreen`, `Http/RebateController`,
  `Office/Rules/RebateRules`, `Console/RebatesCommand` (`erp:rebates`, 02:40), menu 193, page `ws-rebates`.
- Core (migration `2027_02_04_100001_part_credits_and_refunds`): `credit_notes.invoice_id` nullable, `kind`
  (credit|rebate), `held`; `customer_refunds`; `ReceivablesService::creditPart/accountCredit/refund/creditable`;
  `CustomerLedger::unallocatedCredits(withHeld, onlyHeld)/applyHeld/allocate`; `InvoiceService` uses held credit
  first; AutoPoster posts rebates to `sales_rebates` and refunds; FiscalService skips credit notes with no invoice.
  Numbers `RFD`, `RB`.
- Tests: `modules/RetailWholesale/tests/RebateTest.php` (5).
- `RebateService::progress()` is ready for part 3b (statements: monthly by e-mail/WhatsApp with rebate progress, a
  "Send statements now" button and a setting to switch the run off). Then part 4 (paid portal), then the demo.
