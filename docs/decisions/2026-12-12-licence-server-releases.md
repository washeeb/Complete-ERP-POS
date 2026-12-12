# Releases on the licence server (2026-12-12)

**Found:** ZionEX Zoe needed an in-app "update available" notice (owner, 2026-12-12), and Zoe keys had to be issued from
SES Licensing, which only knew ZionEX features and editions.

**Decided:**
- Releases are a synced record like plans, edited in SES Licensing and sent to the licence server, not a second admin
  screen on the server. **Why:** the owner already does all licence work offline in that app, and the sync is there.
- The check-in answer names the newest *published* release of the product the copy reports (default `zionex`), inside
  the signed answer. **Why:** the copy already trusts that signature, so a forged notice cannot point clients elsewhere;
  unpublished rows let the owner prepare notes before the ZIP is ready.
- The number field is `number`, not `version`, because `version` is the sync counter on every synced row.
- Zoe's extras reach the app through the sync `meta` (`product_features`), with a built-in copy in the app for when it
  has not synced. **Why:** one list on the server, as with ZionEX features and editions.
