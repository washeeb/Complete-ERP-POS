# Sales demo: one group, every industry, every paid feature (2026-12-17)

**Asked.** A demo with complete data for presenting to new clients: every industry with at least two branches, every
paid feature. Owner's answers: both a PC copy and a hosted copy (the hosted one on a new SyncLytics server, never on a
client's), one group with a business per industry, about six months of history rebuilt every night, sign-ins for the
owner, managers, till staff, accountant and HR, and plain names ("Demo Pharmacy") that can be changed.

**Decided, and why.**
- Built through the same services as the screens (installer, setup, industries, modules, access, licence), never by
  writing rows: the demo then shows exactly what a client gets, and breaks in a test when the product changes.
- Guarded twice: `ERP_DEMO=true` must be set, and a database holding any company the demo did not build is refused.
  `--fresh` (wipe and build again) can therefore never reach a client's or the development data.
- Its own database and launch entry, with its own session cookie and Redis prefix: on the same address as the
  development copy, sharing them would sign the developer out.
- Manufacturing is an industry of its own (one industry per branch), so it is an eighth business (a factory and a
  bakery). Sales & Distribution and the Online Storefront are add-ons inside industry branches.
- Logistics is still an empty placeholder: left out, so nothing unfinished is shown. Retail & Wholesale's module is
  also a placeholder (its features are in Core): the business is shown, its module reserved.
- Two-factor sign-in is not required in the demo (setting raised to the platform level): a presenter signs in as
  several people in one meeting, and the copy holds made-up data only. The shared password is shown on the demo's
  sign-in page (part 6), so it lives in `config/demo.php` and can be changed with `ERP_DEMO_PASSWORD`.
- The installation id survives `--fresh`, so a licence issued once for the hosted demo copy keeps working after each
  nightly rebuild.
