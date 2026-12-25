### Added
- **`php artisan erp:payslip-lock-check`** proves on a server that payslips sent by e-mail are locked: it locks a test PDF, checks that it opens with its password only, and deletes it. Every way of installing (Docker, Ubuntu, Windows, and the Windows offline pack) is tested with it before a release.
