# Platform kept in the Suite, 2026-12-11

Done (branch platform-bundle):
- `server/packages/zionex-platform-0.6.0.zip` (Composer artifact repository, `only` the platform) and
  `pos/packages/washeeb-zionex-{tokens,office-ui}-0.6.0.tgz` (`file:` dependencies), straight from the v0.6.0 release.
  `composer.lock` records the relative path and checksum. `npm ci` works with no npm login (no ~/.npmrc).
- `config/zionex.php`: `migrations => false`; `migrate --pretend` shows nothing to migrate.
- `App\Support\Words` delegates count/verb/list/fit/qty to `ZionEX\Platform\Support\Words` (qty passes stored
  strings through exactly; `$milli` divides by Qty::SCALE). `pos/src/words.ts` re-exports
  `@washeeb/zionex-office-ui/words`; till and office import paths unchanged. Both apps build; 124 + 68 tests pass.
- `.github/workflows/platform-update.yml` (Mondays 06:00 UTC and on demand) + `.github/scripts/platform-update.sh`
  (tested locally against 0.6.0: same files, lock unchanged). CI gained `workflow_dispatch` so the job can start the
  checks of the PR it opens.

Owner to do once: create a fine-grained GitHub token (repository washeeb/zionex-platform only, Contents: read-only)
and save it in this repository as the Actions secret `PLATFORM_READ_TOKEN`. Then Actions → Platform update → Run
workflow should say "Up to date."
