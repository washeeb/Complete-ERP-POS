# Renamed-person hint in the new back office (2026-12-03)

**Found:** the classic screens had a hint on 37 person fields ("Account now named X"). The new back office showed only the recorded name; DECISIONS noted the hint as a follow-up. The owner asked to restore it.

**Decided:** one generic mechanism rather than a per-page field.
- The server sends `renamed` (field => today's name) on each row or document, filled only for renamed accounts.
- The office's `DataTable` puts the icon after any plain cell whose column key is in it.
- Composite cells and detail pages use `<Person>`.

**Why:**
- It keeps the owner's rule that renames are a hint and a history, not longer names.
- It adds nothing to rows without renames.
- A new list gets the hint by adding one `renamed` entry on the server.
- `People::renamedTo` reads all account names once per request, so a page costs one query.

**Not covered:** fields stored without the account's id. There is nothing to compare them with.
