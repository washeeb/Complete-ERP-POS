### Changed
- **The classic back office's screens are gone** (removing the classic back office, part 4 of 6). Everything they did around each page is now in the new back office:
  - the notices across the top: the licence, the practice company, support connected, and the owner still doing IT's work;
  - "Powered by" at the bottom, now also on the sign-in page;
  - **Report a problem** (under your name), with a pasted or chosen picture and *Let SyncLytics support connect*;
  - the calculator;
  - the connection notices: *Could not reach the server*, *No answer from the server* and *Connected again*;
  - the progress of long work such as imports;
  - the ZionEX loader while the back office opens.
- **The search box has its own search.** Each person finds the same records as before. A short number (*00*, *100%*) no longer empties the search for people who may see customers.
- An old link or bookmark to a classic page still opens its page in the new back office.

### Removed
- The **/vendor** licence screens on SyncLytics' licence server (owner 2026-12-03): the SES Licensing app does that work. The licence server keeps the printouts and the app's sync. PCs for the app are added and stopped with `php artisan license:sync-device`.
- The classic dashboard's panels. The new back office's Home has its own.
