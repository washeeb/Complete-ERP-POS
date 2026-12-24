# Payslip sending and two more clock-in brands (2026-12-24)

**Found.** dompdf can only lock a PDF with RC4, which is broken. BioStar 2's local API (login → `bs-session-id`, `POST /api/events/search`) and Anviz CrossChex Cloud (`authorize.token`, `attendance.record/getrecord`) are documented publicly; Dahua's HTTP API is under NDA.

**Decided (owner, 2026-12-21).**
- Payslips: HR presses Send (all or ticked) on a paid payroll; e-mail with a PDF locked with AES-256 by qpdf; the notice by WhatsApp/SMS carries no amounts. Free.
- Password: each person sets their own; until then their date of birth (DDMMYYYY). Stored encrypted (qpdf needs it back), never shown; the e-mail names which password, never the password.
- No qpdf → no e-mail (never an unlocked payslip), and the sent list says why. Installers add qpdf on Docker, Ubuntu and Windows (Windows checks qpdf's published SHA-256).
- Suprema and Anviz now, off until proven on a real device (as Hikvision and ZKTeco). Dahua waits for the partner programme; files work meanwhile.

**Why.** Pay is private: a payslip forwarded by mistake or read on a shared mailbox cannot be opened, and a phone's lock screen shows no amounts. Asking the vendor server (BioStar 2, CrossChex Cloud) works with any of their terminals without touching each device.
