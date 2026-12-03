# 2026-12-03 — idle sign-out and computer ID in the new back office

**Found:** while moving the classic tests to the new back office, two classic-only safeguards came to light. They never ran in the new back office, which is the only one in production:
- `SignOutWhenIdle` (owner decision 2026-11-13: IT and support signed out after 15 idle minutes);
- `TrackComputer` (Setup → Computers, the audit log's computer).

**Decided:** apply both middlewares to the office routes, in a small PR from main ahead of the rest of the classic removal, because production is affected today.

**How idle is judged:** the new back office refreshes itself in the background (the to-do count every 30 s), so requests alone would keep the session alive forever. The page reports how long ago the person last clicked or typed. That moment is the last use, so the page's own refreshes keep nobody signed in. A request without the header (a page opened) counts as use, as before. Someone with the session could send a false age, but they could equally click, so this weakens nothing.
