# 2026-12-03 — access checked on every request of the new back office

- Branch `office-access-check` (from main). `User::canUseBackOffice()`; `OfficeMfa` signs out an account that may no longer use the
  back office (switched off, or the support account turned off) on its next request. Test: `OfficeAccessCheckTest`.
- Same Laravel 13.45 lock as the idle sign-out PR (identical change, merges cleanly).
- Classic removal part 4 (branch `office-no-classic-screens`) continues; `HealthWatchTest`'s support switch check moves to this behaviour.
