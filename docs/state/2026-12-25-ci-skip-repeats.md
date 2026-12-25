# Checks skip what was already tested (2026-12-25)

- `.github/scripts/ci-scope.sh` decides per run; job `scope` in `ci.yml` passes it to `server` and `pos`. A skipped job shows as *skipped*, not *passed*. **Actions → CI → Run workflow** always runs everything.
- A new pull request now has three checks (`scope`, `server`, `pos`).
