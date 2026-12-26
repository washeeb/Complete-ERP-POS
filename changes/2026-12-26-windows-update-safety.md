### Fixed
- **Windows servers: an update that could not be made left the system switched off.** The installer now makes the backup first, while everyone goes on working, and if the update stops before the new software goes in, the version you had is started again.
- **Windows servers: installing and updating is quicker.** Unpacking the release takes seconds instead of minutes.
- **Windows servers: the installer no longer changes a setting that other programs on the computer also read** (`OPENSSL_CONF`). The next update takes the old one back.
- **Prices to review: *Keep current prices* stopped with an error.** It works now, and the choice is written in the audit trail.
