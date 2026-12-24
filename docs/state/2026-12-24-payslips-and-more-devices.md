# HR part 4: payslip sending, Suprema and Anviz (2026-12-24)

Done (branch hr-part4):
- `App\Domain\Hr\PayslipSender`: paid runs only; payroll.prepare or payroll.pay; dompdf → `print.payslip-pdf` → qpdf with a QPDFJob JSON file (`--job-json-file`; password never on the command line; the file is deleted with the unlocked copy). An @file of arguments did not work with Ubuntu's qpdf 11. Rows in `payslip_sends`; messages through `Messenger::queue` (now takes an attachment). Audit `payroll.payslips_sent` + outbox.
- Employee `payslip_password` (encrypted cast, hidden), set by `HrService::setPayslipPassword` (own record only).
- Routes: `POST office-api/payroll/{id}/send`, `GET office-api/payroll/{id}/sends`, `POST office-api/my-hr/payslip-password`.
- `App\Domain\Clock\Suprema`, `Anviz`, `Fetchers` (brand → fetcher; `clock:fetch` and the Test button use it).
- Tests: `PayslipSendingTest` (skips the PDF part when qpdf is missing; CI installs qpdf), `ClockMoreBrandsTest`.

Waiting on the owner: a real Suprema / Anviz device to switch the brands on; Dahua partner registration.
Unconfirmed from vendor documents: which BioStar 2 event codes are successful scans (0x1000-0x10FF, 0x1300-0x13FF assumed), and the meaning of Anviz `checktype` (in/out comes from the order of the day).
Dev: qpdf for local tests is in the main checkout's `server/storage/app/tools/qpdf/…/qpdf.exe` (git-ignored); point `ERP_QPDF` at it.
