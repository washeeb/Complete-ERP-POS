# 2026-12-12 — The Suite on the Platform's backup engine

**Found:** the Platform's engine (0.7.0) is the Suite's own code moved out: the same SYNBAK1 format, archive layout and
restore drill. The Suite still had its copy, so a fix in one would not reach the other.

**Decided:**
- The Suite uses the engine and keeps only what is its own: the run list, destinations and the off-site add-on, keeping
  the newest N, and its messages (`erp:backup:key`). The public methods stay, so the commands, System screen, go-live
  and health checks are untouched.
- A fixture made with the removed `BackupCrypto` stays in the tests, so a future change to the engine can never make
  clients' existing backups unreadable without a test failing.
- Same-second names get `-2`, as in Zoe.

**Why:** one engine for every ZionEX app (owner, 2026-12-12: option 2 after Zoe's part 12).
