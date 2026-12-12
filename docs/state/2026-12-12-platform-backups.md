# 2026-12-12 — The Suite on the Platform's backup engine

- Platform 0.7.1 (PR 349, opened by hand: GitHub refuses PRs from Actions while the repository setting "Allow GitHub
  Actions to create and approve pull requests" is off; the weekly job pushes its branch either way).
- `App\Domain\Backup\BackupService` keeps its public methods (`run`, `verify`, `drill`, `verifyLatest`, `restore`,
  `localDir`) and the destinations, but makes, reads, drills and restores through `ZionEX\Platform\Backup\BackupArchive`
  and `PgTools`; the engine's `BackupException` becomes the Suite's `DomainException`. `BackupCrypto` is removed.
- `tests/fixtures/suite-1.0-backup.synbak`: encrypted by the removed class; `HardeningTest` proves the platform opens it.
- Same-second backups get `-2`, `-3` (the bug CI found in Zoe).
