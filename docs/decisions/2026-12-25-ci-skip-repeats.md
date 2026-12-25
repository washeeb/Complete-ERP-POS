# Checks skip what was already tested

- **Why:** the owner is considering a private repository, where the minutes are paid. In 30 days the Suite used 10,186 Linux and 889 Windows minutes (about $70 at GitHub's prices); a quarter of them ran again after a merge.
- **Decided:** skip the run after a merge only when the merged files are identical to the pull request's and both its jobs passed. When something else was merged in between, the combination was never tested, so everything runs. Replayed on 121 merges: 104 would have skipped, 17 would have run.
- **Documents:** `changes/`, `CHANGELOG.md` and `docs/`, except `docs/manual/`, which `EditionsTest` reads.
