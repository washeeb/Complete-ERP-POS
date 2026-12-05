## Entry checks (branch `entry-checks`)
- Owner 2026-12-04: "can the AI scrutinize entries… short falls, suspicious entries". The owner chose all four areas, a page plus the bell plus Ask, free, names masked, and a per-user off switch (always on for Owner and Superadmin).
- **Service:** `App\Domain\Analytics\EntryChecks` holds the rules (18 checks in 4 areas; thresholds in settings `checks.*`) and writes `entry_findings` (migration `2027_01_24_100001`, node-local like ai_alerts).
  - The fingerprint is unique per tenant; open findings get the latest figures; reviewed ones never change.
  - It also provides `review()` (checked needs a note; never by the person the finding is about; audit + outbox), `setAccess()` (`users.entry_checks_off`, Owner/Superadmin only, never on themselves), `canSee()`, `branchIds()` and `digest()` (bell + push, topic `checks`).
- **Command:** `erp:entry-checks` daily at 05:15 (`--days`, `--quiet-bell`).
- **AI:** `App\Domain\Ai\EntryCheckAdvisor` (feature `entry_checks` in the usage log; masker; the normal provider, not personal-local, by the owner's choice). Copilot tool `entry_checks`, gated by `canSee`, plus a quick question.
- **Office:** `EntryChecksScreen`, `EntryChecksController`, routes `office-api/entry-checks*`, menu "Check entries" (Insights, order 182), `EntryFindingRules`, and `pos/office/src/pages/EntryChecksPage.tsx`.
- **Tests:** `EntryChecksTest` (5).
