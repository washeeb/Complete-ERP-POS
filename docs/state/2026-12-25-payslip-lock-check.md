# Payslip locking checked on every install route (2026-12-25)

- Locking moved from `PayslipSender` to `App\Support\PdfLock` (same qpdf job file), so the check and the real sending use the same code.
- `erp:payslip-lock-check` makes, locks and opens a test PDF. The Packaging workflow runs it in the Docker container as `www-data`, on Ubuntu, and on Windows online and offline. A change to `PdfLock.php` starts that workflow.
