# The Suite takes the Platform's slate theme (2026-12-17)

**Found:** the Suite kept its own copy of the theme code. The owner chose slate surfaces for every ZionEX app on
2026-12-13, and Platform 0.9.0 has them.

**Decided:**
- **The Suite's theme module re-exports the Platform's.** Shared code lives in the Platform, so the next look change
  comes to both apps at once. The Suite's contrast tests stay to prove it for the Suite's own company colours.
- **Black only when a company chooses black as its colour.** The surfaces are slate either way. **Why:** the
  company's colour is theirs (owner 2026-12-13: keep it, check its contrast).
- **The till's own fallback colours and the customer screen move to the same slate.** Otherwise the screen would
  flash the old colours before the theme loads.
- **Backup copying now runs on the Platform engine** (it came from the Suite in 0.8.0). The Suite keeps its paid
  add-on rule and its error type, so nothing changes for users.
