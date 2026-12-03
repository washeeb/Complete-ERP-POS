### Security
- **A switched-off account stayed in the new back office until it signed out.** The new back office checked at sign-in only whether an account may use it. When the company switched the SyncLytics support account off, an open support session kept working, and so did the open session of an account switched off. The classic back office checked on every request. Now the new back office does too: the next click signs such an account out and opens the sign-in page.
- **Laravel updated to 13.45** (security advisory GHSA-cq3g-fj94-c8p3), as in the idle sign-out change.
