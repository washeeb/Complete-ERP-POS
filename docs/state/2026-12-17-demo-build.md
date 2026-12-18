# Sales demo, part 1 (2026-12-17)

Plan (owner 2026-12-17; memory client-demo-plan): 1 skeleton (this) · 2 product ranges per industry (a `DemoRange`-style
hook in each module, walls kept) · 3 six months of trading · 4 books and people · 5 paid features (CRM, projects,
service desk, sensors, storefront orders, van routes, production) · 6 demo safety (banner, outgoing messages and real
payments muted, sign-in hints, nightly rebuild with dates rolled forward, hosted copy on a new SyncLytics server,
presenter's script).

Done: `config/demo.php` (layout and names), `App\Domain\Demo\DemoBuilder` (guards + build), `erp:demo-build`
(`--fresh`, `--licence`, `--key`; default key `../.local-secrets/license-dev.json` on the PC), `DemoBuildTest`.
PC copy: database `erp_demo` (the dev user cannot create databases: the owner creates it once), launch entry "demo"
on port 8030 with its own cookie and Redis prefix (launch.json stays uncommitted).
Not released and so left out: Logistics (empty placeholder); Retail & Wholesale is reserved (its features are in Core).
