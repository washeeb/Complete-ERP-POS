# Demo: one-click till, payslips, duplicate tills (2026-12-24)

- `App\Domain\Demo\DemoTill`: one pending "Presenter till" per branch's first till (reissued code while waiting; a new one once paired). `POST /office-auth/demo-till` (404 unless `DemoMode::signIns()` is on: demo + this PC or ERP_DEMO_SHOW_SIGN_INS). Sign-in page: `DemoTill` in `pos/office/src/auth/SignIn.tsx`.
- Till: `pos/src/pairLink.ts` reads `#pair=CODE` once (removed from the address), enrols by itself; an already paired browser re-pairs only when the cached bootstrap says demo and nothing is queued.
- `DemoPairings::read()` carries only devices with `last_seen_at` (the build's own tills never call in).
- `DemoPeople`: employee e-mail = user's, else `first.last@demo.zionex.test`; every 7th without a sign-in has none.
