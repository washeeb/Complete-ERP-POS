# Payslip locking checked on every install route

- **Found:** payslip locking was tested only on the development PC. The Docker image, Ubuntu and Windows each bring their own qpdf version, and older ones had already behaved differently (warnings, and argument files that are not read).
- **Decided:** a command that uses the same code as sending, run by the packaging tests on each route. It also gives support one line to run on a client's server.
- `qpdf --show-encryption` answers even with a wrong password, so the check uses `--check`, which refuses.
- **Found by the check's first run on Ubuntu 26.04:** its AppArmor profile for `/usr/bin/qpdf` allows only `.pdf` and `.json` files under `/tmp`, `/var/tmp`, home and mounted folders. Locking failed under `/var/www`, `/opt` and `/srv`.
- **Decided:** work in a private temporary folder instead of changing the server's AppArmor rules: no security rule is loosened, nothing to install, the same on every system.
