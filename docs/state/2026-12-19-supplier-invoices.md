# Supplier invoices: VAT, discounts, corrections (2026-12-19)

- **Core:**
  - `Domain/Purchasing/SupplierInvoiceMaths`: modes none/added/included, discounts, charges, `differences` (10 pesewas, or
    one per line), `suggest`. Used by `DirectPurchases` and `Payables/BillService` (`preview`, `differences`).
  - `Domain/Payables/PurchaseCorrections` + `purchase_corrections`: a correcting bill for the difference, the payment's
    difference, VAT, and the cost through `LandedCostService::forBill`. Approvers only; not on branch servers.
  - `SupplierPaymentService`: `discount_minor`, account 4830 *Discounts received*.
  - Migration `2027_02_08_100001`: columns on suppliers, purchases, bills, payments, landed costs; backfill of `tax_mode`.
- **Office:** `Domain/Office/InvoiceTotals` (both forms and Correct); `/work-out`, `/correct/work-out`, `/correct` under
  direct purchases and supplier bills; `check=total|vat` on the direct purchases list.
- **Front end:** `form/InvoiceTotals.tsx` (`useWorkedOut`, `InvoiceTotalsFields`, `CorrectPurchase`, `Corrections`).
- **Tests:** `SupplierInvoiceTest` (15), additions to `OfficeDirectPurchasesTest` and `OfficeSupplierBillsTest`;
  `office-check.mjs` fills in the totals and opens Correct.
