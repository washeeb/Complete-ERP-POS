# Industry walls, part 1a: how modules join shared code (2026-12-06)

## Found
- About 29 places in shared code name an industry's services directly (sale, return, day close, catalogue, settings, the till API, printouts). Shared lists also name industry models and rules: menu, search, sync children and archiving.
- Audit and outbox rows store a short type (`work_order`, from `class_basename`), not the class path. Moving classes to another namespace therefore leaves history and sync untouched.
- The release build packages the whole committed `server/` folder, and every installer mirrors it, then runs composer.

## Decided
- **Pull, not push:**
  - Shared code asks `ModuleParts` what the installed modules add. Each module answers through one `Module` class with plain methods.
  - There are no service-provider tricks or `class_exists` checks scattered through shared code.
  - An edition built without a module's folder simply gets nothing from it.
- **Walls by class reference, checked by parsing:**
  - The wall test resolves every class name with php-parser, the way PHP resolves it, across shared code and modules.
  - Text keys (permission names, setting keys, table names) are data and stay allowed.
  - Why parsing rather than Pest's arch plugin: it also covers route files and tests, and it checks that every class a module names exists.
- **Tables ship in every edition:**
  - Migrations stay in `database/migrations`.
  - An edition has empty tables for modules it does not use. Moving to the Suite or adding an add-on is then a new licence key plus a normal update, with no data move.
  - Shared code that names an industry's tables in text (sync, test-trading reset, accounts posting) keeps working.
- **Order kept exactly:**
  - Menu items keep their `order`.
  - Search inserts module kinds where the classic order put them. Today's order is alphabetical by rules class, except one old quirk (sales orders before sales), so a plain sort would have changed it.
- **Smallest module first:** Manufacturing had the fewest links (5 shared files), so it proves the framework before the till sale flow is touched. Pharmacy goes last, because it is live at a client.
