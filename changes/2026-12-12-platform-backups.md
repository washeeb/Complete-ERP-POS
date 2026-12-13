### Changed
- **Backups are now made by the ZionEX Platform's backup engine**, shared with ZionEX Zoe. Nothing changes for users:
  the same encrypted file format (every backup already made still opens, proved by a test), the same System → Backups
  page, commands, destinations (USB drive, S3, Google Drive; off-site copies are still the paid add-on) and messages.
### Fixed
- **Two backups started in the same second** (one asked for while the nightly one was ending) no longer clash: the
  second is named `…-2.synbak` instead of failing.
