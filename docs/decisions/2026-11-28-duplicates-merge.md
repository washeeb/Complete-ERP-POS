## Duplicates: merge without rewriting history
- **Posted documents never change** (the project's rule), so a merge does not re-point past sales, invoices, bills, payments, stock movements or ledger entries (31 tables refer to customers, 16 to suppliers, 61 to products). What is *current* moves; the copy is archived with `merged_into_id`, and each page links the two, so the history is one click away.
- **Money and stock are settled before, not moved by the merge:** moving a balance between two customers or stock between two products is a posting with its own document (payment, credit note, adjustment, transfer) that the accountant can see; the merge says what to do. Loyalty points, gift cards and memberships move because they are the customer's, not a posting of the business.
- **Warn, never block, at creation:** two genuinely different customers may share a name; the warning links the existing record. (Customers already cannot share a phone number.)
- **Possible duplicates** groups by normalised name (company words like Ltd, Company, Limited ignored), phone (last 9 digits), e-mail and TIN, within an industry.
- **Free** (owner, 2026-11-28).
