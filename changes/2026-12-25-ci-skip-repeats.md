### Changed
- **The automatic checks no longer repeat themselves** (for developers). After a merge they run again only when the files differ from the ones the pull request was tested with. Changes to documents alone skip the long server tests; the installation guide's chapters still get them.
