# 2026-12-03 — office session guards

- Branch `office-session-guards` (from main). `SignOutWhenIdle` and `TrackComputer` now run on `/office`, `/office/sign-in`, `office-auth` and both `office-api` groups (routes/web.php).
- The office sends `X-Zx-Input-Age` (seconds since the last click or key, from localStorage `zx-last-input`, pos/office/src/idle.ts) with every request. The middleware takes last use = max(session, now − age). On time-out it answers `office-api` calls with 401 `signed_out_idle` and redirects office pages to `/office/sign-in`. `me.idle_minutes` (15 for IT/support, otherwise null) starts the page's own timer, which calls `api.signOut()`.
- Tests: tests/Feature/OfficeSessionGuardsTest.php (3 of 4 failed before the change).
- Laravel 13.45 for the advisory that failed `composer audit` in CI.
