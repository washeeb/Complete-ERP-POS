# Support console: a summary in the app, the details on the licence server (2026-12-03)

**Found:** removing the /vendor screens also removed the support console. Health reports still arrived every hour and were kept on each licence, but nothing showed them.

**Decided (owner: "Both"):**
- **Summary in the SES Licensing app.** It travels in the sync `meta`, which the app already stores whole on every pull.
- **Details on the licence server.** They are on a new back-office page, *System → Support console*, open only to `VendorLicensing::allowed` users (staff on a licence server).

**Why:**
- The app is where licences are worked on, so a client who needs a call shows there.
- The full report (every check, till problems, problem-report lines) stays on the server that received it, rather than being copied into the app's vault.
- Putting the summary in `meta` needs no new endpoint and no change to the app's Rust sync. It is about 1 KB for every 10 clients.
- On a client's own server the page answers 403 and stays out of the menu: there are no licences to show.
