### Added
- **Send payslips** (free): on a paid payroll, HR sends to everyone or the people ticked. Each person gets an e-mail with their payslip as a PDF locked with AES-256 by their own payslip password (or, until they set one, their date of birth as DDMMYYYY), and a WhatsApp or SMS that it is ready, without amounts. **Payslips sent** lists each person, whether each message went and why not (with no SMS provider yet, the message is kept and shows *Not sent (no provider set up)*).
- **My leave & payslips → Set payslip password**: kept encrypted, never shown to HR; only that it was set goes in the audit log.
- Message wording *Payslip sent to a member of staff* (e-mail, WhatsApp, SMS) under Messaging → Templates.
- **Clock-in devices: Suprema** (through the BioStar 2 server, 2.7.14 or newer) and **Anviz** (through CrossChex Cloud): this server asks for new scans every 5 minutes, and **Test** shows the answer. Both stay off (`CLOCK_DEVICE_BRANDS`) until proven on a real device. Dahua: files of scans until the partner programme gives its API.
### Changed
- The installers add **qpdf** (Docker image, Ubuntu packages, Windows download checked against qpdf's published SHA-256, and the Windows offline pack). Without it, payslips are not e-mailed and HR is told why (`ERP_QPDF`).
