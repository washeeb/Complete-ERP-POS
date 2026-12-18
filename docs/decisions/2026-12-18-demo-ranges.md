# Sales demo ranges: each module brings its own (2026-12-18)

- **A hook per module, not one big list in shared code.** Shared code may not name a module's classes
  (`ModuleWallsTest`), and stations, modifier groups, styles, bills of materials and memberships only exist inside
  their module. `DemoRange` gives the products as data (built by the shared catalogue, so prices, units, barcodes and
  stock behave as for a client) and an `extras()` step for the module's own records.
- **Retail & Wholesale uses a shared general range** until its module exists (owner 2026-12-18: it is built after the
  demo), since its features live in Core.
- **Barcodes in the 20–29 range** (kept for a shop's own codes): scanning works at the demo till, and no demo product
  can carry a real product's barcode.
- **One product in six has a batch about 40 days from expiry**, so expiry lists, markdowns and the AI checks have
  something true to show, without making the demo look badly run.
- **Fixed authenticator for the demo owner** (owner's choice over a two-factor exemption): the owner rule of
  2026-11-13 stays untouched; the secret stays beside the demo and survives every rebuild.
- **The PC demo runs PHP's own web server**: `artisan serve` passes the child server only a few environment variables
  and drops any also set in `.env`, so `DB_DATABASE=erp_demo` was lost and the development database was served. Found
  by the sign-in page showing the development company's name; only read, nothing changed.
