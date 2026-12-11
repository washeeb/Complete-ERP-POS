# The Suite uses ZionEX Platform, kept in its own repository

- The Suite now uses the shared ZionEX Platform for its counted wording ("1 line", "3 lines"), the same rules as
  every ZionEX product. Nothing changes on screen.
- The platform's package files are kept in this repository (`server/packages`, `pos/packages`): client servers,
  installers and CI never need access to the private platform repository, and installs stay offline-capable.
- The platform's own audit and outbox tables are switched off (`config/zionex.php`): the Suite has its own.
- A weekly **Platform update** job opens a pull request when a newer platform release exists, with its changes in the
  description and the checks started; merging it is the only step. It needs the `PLATFORM_READ_TOKEN` secret.
- Free (owner 2026-12-11).
