# Payslip locking checked on every install route

- **Found:** payslip locking was tested only on the development PC. The Docker image, Ubuntu and Windows each bring their own qpdf version, and older ones had already behaved differently (warnings, and argument files that are not read).
- **Decided:** a command that uses the same code as sending, run by the packaging tests on each route. It also gives support one line to run on a client's server.
- `qpdf --show-encryption` answers even with a wrong password, so the check uses `--check`, which refuses.
