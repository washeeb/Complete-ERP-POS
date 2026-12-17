# Slate surfaces and Platform 0.9.0 in the Suite (2026-12-17)

Branch `slate-surfaces`.
- Platform files 0.9.0, brought in with `.github/scripts/platform-update.sh 0.9.0`: the Composer zip and the npm tgz
  files. If `node_modules/@washeeb/*` still shows 0.7.1 after the update, delete those two folders and run
  `npm install` again; npm kept the old contents.
- `pos/office/src/theme.ts` now re-exports the Platform's theme (same exports). `theme.test.ts` keeps the Suite's
  contrast checks and adds a slate one.
- Slate colours before Fluent loads: `pos/office/index.html` and `pos/index.html` (#F8FAFC / #0F172A). The till's
  fallback variables in `pos/src/App.css` and the customer screen (`customerScreen.css`) use the same palette.
- `App\Domain\Backup\Destinations` is a thin wrapper over `ZionEX\Platform\Backup\Destinations`. It keeps
  `PAID`/`ADDON`/`allowed()` and turns `BackupException` into `DomainException`.
- Checks: pos 124 + 69 tests; `check:layout` passed (2 looks × 4 sizes × 14 pages); backup tests 9/9. Guide
  screenshots retaken and the PDF rebuilt.
