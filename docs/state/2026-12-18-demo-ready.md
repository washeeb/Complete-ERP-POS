# Sales demo, part 6: ready to present (2026-12-18)

`App\Domain\Demo\DemoMode` (on every start of a demo copy): blocks outside calls except `demo.allow_hosts`, mail to memory, queue
runs at once, the notice on every screen, sign-ins for the sign-in page. `Tenant::isPractice()` is true for the demo.
`DemoSwap`: the demo in use lives in schema `demo_live`, the next one is built in `demo_next` and renamed; `public` keeps the
extension (and the first demo, until the first swap). `DemoPairings` carries tills paired after the build to the new demo.
`MomoProviders` plays payment requests out (a number ending in 00 is refused). `erp:demo-live` keeps the sensors reporting.
`routes/console.php`: a demo copy runs only its own short schedule, with `erp:demo-build --swap` at 01:00.
PC: `demo/start-demo.ps1`. Guides: `docs/demo/hosting.md`, `docs/demo/presenter-script.md`.
Next: the hosted copy (needs a SyncLytics server); then the Logistics and Retail & Wholesale modules.
Found while walking through the demo and fixed for every client: the quarantine store (`Warehouse::sellable()`, `mainFirst()`;
see `docs/decisions/2026-12-18-quarantine-store.md`) and the till's height under a notice (`.app:has(> .sell)` in `pos/src/App.css`).
Tips and voided dishes (`RestaurantDemoLife`) show in a demo built after this change.
