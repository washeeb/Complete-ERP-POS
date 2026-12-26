# Windows installer: what a trial installation found

- **Found** (trial of the sister product on a real PC, same installer code): a backup that fails stops the update after
  the web server was already stopped, while the message says nothing was changed. **Decided:** back up first; start the
  old version again when a run stops before the software is replaced. Not after that: new files with an old database
  could do harm.
- **Found:** `Expand-Archive` took 495 seconds for a release, Windows' `tar` 19 seconds for the same files (the PC was
  also busy in the first case). **Decided:** `tar` first, `Expand-Archive` where there is no `tar`.
- **Found:** `OPENSSL_CONF` for the whole computer stays behind after an uninstall and reaches other programs.
  **Decided:** only our own PHP gets it.
- **Found:** `RefreshDatabase` hides audit rows written outside a transaction. **Decided:** the test's own transaction no
  longer counts, for every test.
