# 2026-12-03 — the new back office checks access on every request

**Found:** while moving the classic tests to the new back office (classic removal part 4), `HealthWatchTest` checks that switching the
SyncLytics support account off locks it out, through the classic panel's `canAccessPanel`. The classic panel asked that on every request.
The new back office asked it only at sign-in (`Office\SignInController`, the passkey sign-in). A probe proved the gap: with a support
session open, the company switched the support account off; `/office-api/me`, `/office-api/users` and `/office/sales` still answered
200, while `/admin/users` answered 403. The same held for an account switched off (`is_active` false). Production runs the new back
office only, so this was live.

**Decided:**
- `User::canUseBackOffice()` holds the rule (active, above L0, not the support account the company switched off). `canAccessPanel`
  uses it, so sign-in and every request apply the same rule.
- `OfficeMfa` checks it first on every request, signs the account out, records `auth.signed_out_no_access` and answers 401 to the
  app (which opens sign-in) or redirects the page to sign-in. `OfficeMfa` already guards the `/office` page and every business endpoint.
  A new middleware on the route lines would collide with the open idle sign-out PR, which edits the same lines.
- The few endpoints before the two-factor step (sign out, set up two-factor) are not covered: they only end the session or set up the
  account's own two-factor sign-in.
- A small PR from main, ahead of the classic removal, because production is affected. Free: it restores what the classic panel did.

**Proof:** `OfficeAccessCheckTest`: both tests fail without the change and pass with it.
