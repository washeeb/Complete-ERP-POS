# Walking through the portal, Wholesale and Logistics, 2026-12-19

**Owner:** walk through the portal and the new pages, and fix what turns up.

**Found and decided:**
- **The search asked for a product column that does not exist.** Tests had only opened the catalogue without a search.
- **The industry filter followed the signed-in back-office person onto customer pages.** A grocery manager's browser hid
  the wholesale groups and the customer's own record. One mark on all such pages, rather than a fix in each query: the
  next public page needs one word, and a test names the pages that lack it.
- **An unknown number was told something different from a known one.** Where the code goes is now told from what was typed.
  The limit of three codes in ten minutes counts for both.
- **"Credit hold" for an order was wrong half the time.** An order also waits when it is too small. The order is *on hold*
  and the reason is beside it. *Credit hold* stays the word for a customer's account.
- **Pages open where the work is, unless a branch was chosen.** The first branch in the list is often one with nothing
  to do, which looks as if nothing is waiting anywhere.
- **Held orders still count towards a customer's limit.** Otherwise two held orders could be released past it.
- **Health readings followed the right, not the business.** Every branch manager holds `pharmacy.patients` for their own
  branch, so a grocery manager could read HIV results. Found through a stray menu item. Readings now follow the branch, as
  prescriptions do. Company-wide people still see all.
