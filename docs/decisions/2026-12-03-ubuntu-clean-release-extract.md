## The Ubuntu installer empties its release folder before unpacking
- **Found:**
  - The first update after the classic back office was removed stopped at `php artisan optimize` (views): `Unable to locate a class or view for component [filament::icon]`.
  - The release itself had no such view, and the same step passed on a clean checkout.
  - The installer unpacks into `/tmp/<slug>-release` with `unzip -o`, which never removes anything, so every earlier release's files were still there.
  - `rsync --delete` mirrors that folder into the server, so the deleted views came back.
- **Decided:** empty the folder before unpacking, as the Windows installer already does. Keep `rsync --delete`; it was right once its source is right.
- **Why it never showed before:** releases rarely deleted files that something reads on its own. Compiling every view does: it compiles all the views in the folder, used or not.
