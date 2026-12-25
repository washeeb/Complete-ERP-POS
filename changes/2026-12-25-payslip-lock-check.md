### Added
- **`php artisan erp:payslip-lock-check`** proves on a server that payslips sent by e-mail are locked: it locks a test PDF, checks that it opens with its password only, and deletes it. Every way of installing (Docker, Ubuntu, Windows, and the Windows offline pack) is tested with it before a release.

### Fixed
- **Payslips can be locked on Ubuntu 26.04.** That version lets the locking program (qpdf) work only in temporary and home folders, so payslips could not be locked and e-mailed there. The locking now happens in a private temporary folder that is deleted afterwards. Ubuntu 24.04, Docker and Windows were not affected.
