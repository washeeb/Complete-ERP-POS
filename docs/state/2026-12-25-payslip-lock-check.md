# Payslip locking checked on every install route (2026-12-25)

- Locking moved from `PayslipSender` to `App\Support\PdfLock` (same qpdf job file), so the check and the real sending use the same code.
- `erp:payslip-lock-check` makes, locks and opens a test PDF. The Packaging workflow runs it in the Docker container as `www-data`, on Ubuntu, and on Windows online and offline. A change to `PdfLock.php` starts that workflow.
- `PdfLock` runs qpdf in its own 0700 folder under the system's temporary folder, with only `.pdf` and `.json` files. The Packaging workflow installs on Ubuntu 24.04 and 26.04.
