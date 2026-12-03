## The classic back office's screens removed (classic removal, part 4)
- **Found:** besides its pages, the classic panel did work around every page that the new back office did not do yet:
  - the licence, practice, support and owner-technical banners;
  - "Powered by";
  - Report a problem, the calculator and the connection notices;
  - the progress overlay and the page loader;
  - the global search.
  
  Tests of those lived on classic pages.
- **Decided:** move each to the new back office before deleting, and prove each the same way:
  - The banners and "Powered by" come from one endpoint (`/office-api/frame`), so the rules for showing them stay on the server.
  - The connection notices keep the classic wording and behaviour. One missed background refresh stays quiet; a failed click always says so; the page stops waiting after 60 s unless long work is reporting progress.
- **Search:** a new search class repeats the classic search's choices: which kinds, which columns, who may see them, the title and two details, and which page each result opens.
  - **Proved:** it was compared with the live classic search for 9 roles × 13 searches until both answered the same. The answers were then frozen, because the classic search is gone.
  - **One deliberate difference:** the classic customer search failed on a number too short for a phone number (*00*, *100%*), and for anyone who may see customers the whole search showed nothing. Its phone match also sat outside the list's own limits. The new search keeps the match inside them and finds the records.
- **Lost on purpose:**
  - The hint on a renamed person ("Account now named X") was in 37 classic list columns. The new back office's lists show the name as recorded; People → Users → Name history still lists every rename. A follow-up can add the hint to the new lists.
  - Sorting the sales list by *paid by* is not offered.
  - The classic dashboard's panels went: Home has its own figures.
- **/vendor screens dropped (owner 2026-12-03):** the SES Licensing desktop app issues and tracks licences. The licence server keeps:
  - the check-ins;
  - the printouts;
  - the app's sync, with devices handled by `license:sync-device`.

  The support console went with them. Health reports still arrive and are kept, but nothing shows them until a new reader is added.
- **Old links:** a deleted classic page's address opens its new page through a route fallback, as when the pages were only switched off. The address map keeps every classic address it ever had.
- **Kept until part 5:** the classic sign-in, profile, setup wizard, ConfirmItsYou and licence pages, with `admin.css`. They are still the only way through some sign-in steps.
