# Decision log

One line each: what — why. `[+]` = added beyond the spec.

## Phase 0 (2026-10-05)

- Owner answers: demo company (HQ=Wholesale, A=Grocery, B=Restaurant, C=Pharmacy); cloud HQ + branch nodes; single tenant, multi-tenant-ready schema; WooCommerce; Paystack + Hubtel MoMo test keys only; GRA E-VAT sandbox adapter; Claude API capped + Ollama fallback; neutral placeholder brand. Users/tills default: 15 users, 2 tills per branch.
- Monorepo `server/` (Laravel) + `pos/` (PWA); Tauri shell will live in `desktop/` (Phase 13) — one repo keeps API contracts and sync schemas versioned together.
- Laravel 13.34 / Filament 5.9 / Livewire 4.4 / Pest 4.7 — latest stable at scaffold time.
- PostgreSQL 17.11 installed from the EDB installer downloaded directly (signature verified) — `winget` download got HTTP 403.
- Dev uses Laravel Herd's PHP 8.4 (already installed); production nodes use FrankenPHP per spec.
- Queue/cache use the `database` driver in dev; Redis only where present (spec fallback).
- POS PWA precaches only the app shell; API responses are never cached by the service worker — sale data goes to IndexedDB (Phase 3), so stale cached prices can't be shown as live. [+]
- POS distinguishes "no network" from "network OK, server down" — different fixes for staff. [+]
- Reference build mined for: invariants table, permission matrix, offline grant/allocation contract, webhook signature rules (Shopify base64 HMAC-SHA256, Paystack HMAC-SHA512), outbox via `SKIP LOCKED`. These shape Phases 1–4.
- Offline auth follows the reference's stronger rule: enrolled device key + expiring signed grant, not a reusable cached password; a PIN only unlocks a grant. [+]
- Offline card/MoMo payments are recorded as *pending* unless a provider confirms; reconnect never re-charges. [+]
- Tests run against PostgreSQL (`erp_test`), not SQLite — SQLite can't prove locks or concurrency (lesson from reference build). [+]

## Phase 1 (2026-10-05)

- Base users migration rewritten to UUIDv7 before any real data existed (pre-release only; after go-live, schema changes are new migrations).
- Company + first owner are created by `php artisan erp:install`, not a public web page — no unauthenticated setup surface. [+]
- One `Recorder` service writes change + audit row + outbox event in one transaction; audit/outbox writes outside a transaction throw.
- Audit rows: HMAC-SHA256 chain per company, DB trigger blocks update/delete/truncate, secrets redacted, timestamps hashed at second precision (what the column round-trips).
- App DB role currently owns tables (could disable the trigger) → separate migration/runtime roles + off-server signed checkpoints in Phase 13.
- Authorization = level ceiling + role permission + scope path (company → legal entity → branch → warehouse → till) + numeric limits; missing scope never means global.
- Anti-escalation: no self-grant; granter must hold every permission of the role over that scope; role editors can only add permissions they hold company-wide; technical (IT) roles can hold only technical permissions. [+]
- Department and cost-centre scopes deferred to HR/Finance phases (no screens to protect yet).
- Seeder adds new permissions to default roles once; admin removals stick. Releasing a planned module = migration that flips `reserved` → `enabled`.
- Planned modules can only be *reserved* per branch, never "enabled" before they exist. Optional department modules mapped to phases: Storefront 4; Logistics, Assets, Projects, Helpdesk 12. Hospitality and Agriculture manifests deferred until scheduled.
- Two-factor per person (level ≥ setting, default L3) via our own middleware; Filament's switch is panel-wide. Authenticator app (TOTP + recovery codes) built in.
- Passkeys via spatie/laravel-passkeys 1.8 with overrides: user verification required, 32-byte challenges, inactive accounts refused, add/remove/sign-in audited. A passkey sign-in satisfies two-factor; merely owning one does not. [+]
- SimpleWebAuthn 13.3 browser build vendored in `server/public/vendor` (no CDN on admin pages).
- Profile edits and authenticator on/off go through audited services (Filament's default saves directly). [+]
- Till sign-in: username + PIN only on an enrolled device (device = second factor); 12-hour staff token bound to the device; revoking the device kills all its sessions; trivial PINs refused. [+]
- Device approval = admin registers it and gets a one-time, hashed, expiring enrolment code; the device enrols with code + public key.
- Setup wizard steps for tax profile, chart of accounts, hardware and sync arrive with those phases; users are added from the Users screen.
- Settings are code-declared definitions (label, help, range) with per-company values; the Settings page is generated from them. Only settings that something reads exist.
- API errors use `{"error","detail"}` with 401/403/422/423/429 mapping (from the reference build's convention).

## Phase 2 (2026-10-06)

- Catalog, price lists, tax and the stock ledger are **Core** (spec §6 lists them as core department modules). The *Retail & Wholesale* industry module moves to Phase 6, when wholesale customers, credit and B2B orders exist; tiered prices and multi-unit selling are already core.
- Money = integer minor units with a per-currency exponent (GHS 2, XOF 0); quantities = decimal(18,3) computed as integer thousandths; rounding half away from zero. The till runs an identical TypeScript copy, tested with the same cases. [+]
- Tax is configuration: rates (basis points) grouped into tax groups; per-line calculation, inclusive or exclusive lists, simple components (no tax-on-tax), proportional split with largest remainder. Ghana starter rates (VAT 15 / NHIL 2.5 / GETFund 2.5) are seeded **unverified**; an accountant check is recorded by name and cleared when the group's taxes change. COVID levy not seeded (believed abolished — accountant to confirm).
- Each sellable unit has its own price and barcodes; no derived carton prices. No fallback between price lists. Quantity tiers + scheduled (promotional) prices; dated beats open-ended within a tier.
- Starter data per company (units, tax, Retail/Wholesale lists) only fills empty collections — safe on every deploy. [+]
- Stock: append-only `stock_movements` (DB trigger) + `stock_levels` projection updated in the same transaction, rows locked in product-id order (no deadlocks between tills); `erp:stock-check` proves projection = ledger. Movements keep the entered unit/qty/factor as evidence.
- Negative stock: sales may go negative by default (shortfall flagged on the stock screen); setting can block it. Opening/adjustments never go negative. Opening balance once per product+warehouse; adjustments need a reason code. Approval of large adjustments arrives with counts (Phase 5).
- Base unit and unit factors are frozen once stock has moved (history would otherwise be reinterpreted).
- POS sale posting: till-generated UUIDv7 id is the idempotency key (same body → same result, changed body → 409); per-device receipt sequence `BRANCH-TILL-000123` kept on the till and floored by the server's last seen; server recomputes price (current), line totals, tax and totals and rejects any difference. Offline price-version acceptance arrives in Phase 3.
- Payments: cash (change), MoMo (network + transaction ID required) and standalone card (approval code); electronic tenders stored as `confirmed_by_cashier` until Paystack/Hubtel verification exists. Payments must equal the total.
- Shifts: one open shift per till (partial unique index); blind close — expected cash only shown after the count. Drops, pay-ins/outs and X/Z reports come with fuller POS work.
- Device enrolment by code only: first 4 characters stored as a lookup, whole code verified by hash. Device key = WebCrypto ECDSA P-256, non-extractable, kept in IndexedDB. [+]
- Till keeps unsent sales in IndexedDB with a "Send now" retry (safe because posting is idempotent); full offline selling is Phase 3.
- Receipt QR code deferred until something reads it (receipt lookup for returns); a QR with no consumer would be decoration.
- `origin_node` added to every table (Phase 1 rows backfilled with this node's id by migration).
- Sample data via `php artisan erp:demo-catalog --as=<email>` — runs as a named person so the audit log is truthful. [+]
- Filament display callbacks must name the value `$state` (values are injected by name); a regression test now checks rendered values on populated screens.

## Phase 3 (2026-10-07)

- Offline sign-in = signed offline grant issued at an online PIN sign-in (person + device + expiry, default 72 h, setting) with a PBKDF2-SHA256 (210k) PIN hash; the PIN unlocks the grant, no reusable password cached (reference-build rule). Grant signed with a key derived from APP_KEY.
- Offline sales are never refused for business reasons (old price, expired/revoked grant, clock skew, negative stock): recorded as they happened + review item. Refused only if not genuine (bad grant/signature) or internally inconsistent (arithmetic, missing shift). Online sales stay strict. [+]
- Till queue: ordered, FIFO; while anything is queued every action goes through the queue so the server sees work in order; sent in signed batches (device ECDSA key) every 15 s; items leave only on acknowledgement; "Retry refused" after a supervisor fixes the cause; signed "Export unsent sales" file importable in the Sync Center even for a revoked device. [+]
- Receipt series letter per device on a till (HQ-T01A-…): reinstalls/backup devices can never collide. Shifts are per device (index changed). Found while designing offline: the Phase 2 scheme would have collided on reinstall. [+]
- Catalog cached on the till with an ETag version (304 when unchanged); full snapshot rather than incremental deltas — enough for LAN-attached tills; incremental if a branch catalog outgrows it.
- Proxy 502/503/504 = server unreachable on the till (a reverse proxy in front of a stopped app server answers that way). Found in the browser test. [+]
- Node sync: every outbox event carries a full snapshot (row + owned children) and a sync group; receivers upsert idempotently (newer version wins), insert immutable rows once, move stock only for newly inserted movements. Node-local secrets (2FA, passkeys, remember tokens, enrolment codes) never travel; password/PIN hashes do (branch sign-in while HQ is down).
- Conflict policy "HQ wins" enforced at the source: branch servers refuse master-data writes (org, people, catalog, pricing) except node-local operational changes (PIN counters, own 2FA). So master data cannot conflict; sales/movements are append-only; negative stock after merge → review. Customers' field-level rule comes with CRM (Phase 6).
- Groups and direction fixed by role: down = org, people, catalog, pricing; up = sales (+devices, shifts), reviews; both = stock. Pull modes per group: auto / manual (staged, preview + accept/reject per group) / off (held, can be applied later). Pushes always send (sales must reach HQ). "Scheduled" = the every-minute scheduler; per-group schedules not added (no need found yet). Bandwidth/image skipping deferred until product images exist (Phase 4).
- Transport: HTTPS, HMAC-SHA256 per-pair secret, 5-min clock window, gzip both ways, batches of 500, cursors only move after acknowledgement; failed applies retried every sync and raised in the Review queue (auto-closed when they apply). USB sync files carry the same signature.
- Installer/seeder starter data and role catalog now publish outbox events (found by the two-node test: they bypassed the Recorder and never reached branches). [+]
- Tests run HQ and a branch server as two real PostgreSQL databases in one process (CI creates erp_test_node). [+]
- Playwright browser automation for the till not added yet (needs a browser download — owner to approve); offline flow verified manually in the in-app browser.
- "Online order during branch outage" (§4.3) moves to Phase 4 with the store connectors.


## Phase 4 (2026-10-08)

- Live updates: Laravel Reverb. The outbox is the only source: the relay (`erp:relay`, per-consumer cursors with SKIP LOCKED) turns committed events into broadcasts, store pushes and order intake. Nothing is broadcast from inside a transaction. [+]
- Live messages carry ids, not data (tills re-read through the permission-checked catalog API with ETag). Public shop channels carry public price/availability only. Private channels are tenant-checked; orders also need `orders.view`. [+]
- Live is a convenience, never a dependency: the till polls every 60 s when not live, the order list every 30 s, and shop pages render current figures on load. A failed broadcast is logged and skipped.
- Store connectors behind one interface (capabilities, credentials, push, verify webhook, normalise order, remote state). Built now: built-in shop, WooCommerce (REST v3), Shopify (GraphQL 2026-07), generic REST + HMAC webhooks. Marketplaces and delivery apps (Jumia, Glovo, Bolt Food, WhatsApp) are listed as planned and cannot be activated (spec: stubs, flag off).
- Connectors are tested with recorded request/response fixtures only (Http::fake). No real store accounts were created (spec rule). WooCommerce/Shopify credentials are the owner's to enter.
- Pushes are coalesced jobs (one pending per product and kind), skipped when nothing changed (hash), retried with exponential backoff and jitter, and dead-lettered after 8 attempts with a review item. Reconciliation every 15 min repairs price/stock drift.
- Webhooks: signature checked over the raw body, stored before processing (2 MB max), deduplicated by delivery id, processed by the relay. Invalid signatures are not stored.
- Availability offered online = on hand − active reservations − per-channel safety stock, floored at zero. Online orders reserve stock on arrival and issue it through the ledger only at hand-over. Oversold orders are accepted and flagged (never lost); store total ≠ items total is flagged. [+]
- Online orders and reservations live at head office (where the stores connect) and are not replicated to branch servers yet. The safety stock absorbs offline branch sales during an outage (§4.3 test). Branch-side order handling over sync is deferred until a branch needs it.
- Payment for online orders: pay at pickup (cash / MoMo / card recorded at hand-over) or already paid in the store. Gateway payments (Paystack/Hubtel) come with the payments work. Customers are not notified automatically yet (SMS/WhatsApp come later).
- Built-in shop = the Storefront module, released in this phase and enabled per branch. Turning it off closes the shop (404). It provides catalogue, live prices/availability, an order (cart), and pickup checkout. Prices are always server-side. CSRF, rate limits, a honeypot and a one-time order token protect checkout; the confirmation is a signed link. Shop texts live on the channel (nothing hard-coded); addresses are unique across companies. [+]
- Shopify order fulfilment status is not pushed yet (capability gap noted on the connector). WooCommerce order completion is pushed.
- Reverb key/secret are per installation (`reverb:install`) and never committed. The key is public (sent to tills and shops); the secret stays on the server. Production needs TLS on the socket (`REVERB_SCHEME=https`).
- Deferred omnichannel extras: click-and-collect slots, delivery zones/fees, buy-online-return-in-store, and per-branch shop pages for several branches in one shop.

## Phase 5 (2026-10-09)

Owner answers (2026-10-09):
- Valuation: **weighted average** per product per warehouse (FIFO possible later, before any sale is costed under it).
- PO approval: **tiered** default limits — Purchasing Officer ≤ GHS 5,000, Branch/Warehouse Manager ≤ GHS 20,000, Finance Manager/GM above; creator never approves own PO. Editable per person.
- Bins: **per-warehouse switch**, off by default (on for the HQ wholesale warehouse in demo data).
- Over-receipt: allowed up to **5%**; more needs a manager's approval on the GRN.

Design (Phase 5):
- Purchasing and the warehouse (WMS) are Core (spec §6 "installed with Core"). Their permissions are in Core 0.5.0 and their screens sit under Purchasing and Stock.
- Document numbers: one gap-free sequence per node and type (`PO-HQ-000001`, `GRN-B01-000007`), taken inside the document transaction. Server documents never collide across nodes; till receipts keep their per-device series. [+]
- Default approval limits travel with their permission. A limit key (e.g. `po_approve_minor`) is added to roles and existing grants only when its permission is first introduced, so later seeding never overwrites owner edits; this was tested as an upgrade. Purchasing Officer approval (≤ GHS 5,000) needs `purchasing.approve` at level 2, and `suppliers.manage` is level 2 too. [+]
- GRNs are created held and then posted: the first audited change is held → posted, so every GRN has an audit row and a snapshot with its lines. A delivery above tolerance stays held, puts nothing into stock, and raises a review item (`grn_held`). Without a purchase order, only a manager can receive. Handheld receipts carry a client UUID, so a resend never receives twice.
- Valuation is a weighted average per base unit, kept on `stock_levels.avg_cost_minor` (4 decimals) and moved by a shared projection that the ledger and sync both use. Stock below zero counts as zero when averaging. Incoming stock without a cost (count gains, put-away) leaves the average alone. Outgoing movements are stamped with the average (the basis for cost of goods sold in Phase 7). Each node computes its own average from the movements it has, so nodes may differ slightly when movements arrive in a different order; head office's figure is authoritative for finance. [+]
- Bins are switched on per warehouse (owner). With bins on:
  - every movement names a bin;
  - incoming stock with no bin goes to the receiving bin;
  - outgoing stock with no bin is taken in pick order (storage before receiving; whole cartons are not split across bins where possible).
  `erp:stock-check` now also proves bin levels equal their movements, and that a bin-managed warehouse equals the sum of its bins. That second check was added after a bug: switching bins on posted the placement into RECV without its "out of no bin" leg. It was found in the browser demo, fixed, tested, and the dev data corrected with append-only compensating movements. [+]
- Transfers: dispatch posts `transfer_out` at the sender's average cost; the goods are in transit (in neither warehouse) until receipt posts `transfer_in` at that cost. Differences are flagged (`transfer_short`), never absorbed. Only drafts can be cancelled.
- Counts:
  - expected quantities are frozen at the start, and posting books counted − expected as `count` movements;
  - uncounted lines are left alone;
  - blind by default;
  - the poster must differ from the submitter;
  - count movements may take stock below zero (they record reality).
- Reordering is min/max per warehouse. It counts on hand + open purchase orders + transfers in transit, and suggests whole purchase units of the preferred supplier (at least their minimum). Drafts are created per supplier and are never sent automatically.
- The handheld is a mode of the same PWA, chosen by the device kind returned at enrolment, under its own API (`/api/v1/wms`) and token ability (`handheld`). It works online against its branch's server over the LAN; no offline queue for warehouse work yet. Hardware scanners act as keyboards (scan, then Enter); camera scanning is deferred. [+]
- Head office relays the two-way sync groups (stock, purchasing, warehouse): events applied from one branch server are published again at HQ and served to every other branch server, but never back to their origin. This fixes transfers between two branch servers, and it lets HQ's online-store stock sync and live updates see branch sales. Sales documents still flow up only. [+]
- Deferred: requisitions/RFQs, 3-way match and supplier invoices (with Finance, Phase 7), returns to supplier, supplier scorecards and portal, landed costs, FEFO/batches/expiry (Pharmacy/Grocery, Phase 9), pick/pack/ship waves, ABC analysis, and printing PO PDFs and bin labels.

## Phase 6 (2026-10-10)

Owner answers (2026-10-10):
- Credit limit / overdue: **hold for approval**. Orders over the limit go on credit hold and a manager with the override right releases them within their limit; on the till, a credit sale over the limit needs a supervisor PIN.
- Wholesale invoices are raised **when goods are delivered** (posting a delivery note creates its invoice).
- Loyalty default **1 % back**: 1 point per GHS 1, 100 points = GHS 1, redeem from 500, expire after 12 months (built in 6b).
- Customers sync to **all branches**: field-level last-writer-wins with a conflict log; credit limits set at HQ only.
- Phase 6 ships as two PRs: 6a, customers, order-to-cash, receivables and credit on the till (the done-when); 6b, promotions, loyalty and gift cards. The engine for 6b must behave the same in PHP and the offline till.

Design (Phase 6a):
- **Receivables sub-ledger.** `customer_ledger` is append-only (DB trigger); + means the customer owes more, − means less.
  - Entries come from invoices, till credit sales, payments, credit notes and opening balances.
  - `customer_balances` is a projection, moved in the same transaction.
  - `receivable_allocations` records which documents a payment or credit note settles.
  - Unique per (document, type), so posting twice is impossible. Sync sends entries and allocations as raw batches, applied idempotently. Finance (Phase 7) will post from here. [+]
- **Settlement:** payments settle the oldest items first (or chosen invoices). Leftover credit is applied automatically when a new invoice or till credit sale arrives. Invoices never change; a credit note clears what is open and leaves any paid amount as account credit. Partial credit notes and refunds of account credit are deferred.
- **Credit check:**
  - exposure = balance + undelivered order value + the new amount;
  - overdue debt or a manual hold also triggers a hold.
  - An override limit is measured against the amount over the limit (all of it when there is no credit account, a hold or overdue debt). A supervisor's GHS 1,000 thus approves a sale that is GHS 230 over, not one GHS 1,550 over.
  - Default override limits:

    | Role | Limit |
    |---|---|
    | Supervisor | GHS 1,000 |
    | Branch Manager | GHS 20,000 |
    | Finance / GM / Owner | Unlimited |

  - The releaser must not be the creator. [+]
- **One document from quote to order:** `quote_number` while a quotation, `number` once confirmed, so the quote → order link needs no join table. Prices are resolved from the customer's price list when the quote is saved; manual price changes on quotes wait for discount rules (6b).
- **Delivery and invoicing:** one invoice per delivery, using the order's tax rates on the quantity delivered. A delivery cannot take stock below zero (it is not an offline sale).
- **Till credit sales:**
  - The sale's `customer_id` is part of its idempotency hash.
  - The `account` tender posts a `pos_sale` ledger entry, due after the customer's terms.
  - Supervisor approval is a reusable `SupervisorApproval` (username + PIN, same lockout, permission + limit, not the cashier). It is only sent online and never stored in the offline queue.
  - Offline credit sales follow the Phase 3 rule: kept, then flagged. [+]
- **Customer sync** is field-level last-writer-wins. Each field stamp holds `at` (time|node) and `base` (the stamp the editor had seen); a conflict is logged only when an edit was not built on the other side's change. This gives a real conflict log without vector clocks. HQ ignores incoming credit fields, and branch servers refuse to change them. [+]
- **Fresh installs:** the first owner's grant now takes the owner role's default limits. Before this, a new owner had no PO-approval or credit-override limit; existing installs got them through the upgrade path. This was found by the screens test. [+]
- **A4 documents** are Blade pages (print or "Save as PDF") under `/print/*`. They need a signed-in back-office user, check permissions per document, and check the tenant explicitly. Server-side PDF and emailing come with notifications later.
- **Filament note:** search callbacks must name their argument `$search`; a `$s` slipped through tests that fill fields by id and was found in the browser demo.

## Phase 6b (2026-10-11)

Owner answers (2026-10-11):
- **Promotions:** the **best single promotion per item**; basket offers (spend X) and coupons apply on top.
- **Manual discounts and price overrides (default limits):** cashier 0 %, supervisor 10 %, branch manager 25 %; above your own limit → supervisor PIN.
- **Returns:** **30 days with the receipt**, refunded to the original tender (account sales credited to the account); without a receipt, store credit only, with a supervisor PIN.
- **Gift cards and store credit:** expire **12 months after last use**.

Design:
- **One engine, two languages.** `App\Domain\Pricing\PromotionEngine` (PHP) and `pos/src/promotions.ts` (TypeScript) implement the same integer algorithm; `spec/vectors/promotions.json` is run by both test suites, so a change to one that is not made to the other fails CI. Order: best item promotion per line (percent, amount off, buy X get Y, bundle / mix & match) → manual line discount → best spend-X offer → one coupon → sale discount. Group savings (buy X get Y, bundles) are spread over every unit in the group by price, so "best per item" compares like with like. Rounding: largest remainder, never floats.
- **The server is the judge online, the till's figures stand offline.** An online sale is recomputed with the promotions active at its branch and time; a different total is refused (`totals_mismatch`, the till refreshes). An offline sale keeps the till's totals when they are plausible (never above list price) and raises `offline_price` for review — the customer already paid.
- **Manual discounts use the existing limits.** `pos.discount` with the `discount_bp` limit (supervisor 10 %, branch manager 25 %, GM/owner 100 %). Over your own limit a supervisor approves with their PIN; offline, the PIN is checked against the supervisor's offline sign-in on that till and recorded as `discount_approved_offline_by` (over their limit → `discount_over_limit` review item).
- **Loyalty and stored value are append-only ledgers** with balance projections and the same DB trigger as stock and customer ledgers. 1 point = 1 pesewa when spent; 1 point earned per GHS 1 on cash, MoMo, card and account (not on points, gift cards or store credit). Both sync in the `customers` group as batches and are relayed between branches; overdrawing offline is kept and flagged (`points_overdrawn`, `stored_value_overdrawn`), never refused after the fact.
- **Returns are sales of kind `return`** with negative amounts and `original_sale_id`, so stock, shift cash, tax and reports need no second code path. The value refunded is what the customer actually paid for each line (after promotions), refunded to the original tenders in order; points earned on the returned value are taken back. Returns need the server (they must see the original sale); offline returns are deferred.
- **Expiry** runs only at head office (`erp:expire-balances`, daily 02:30) and posts `expire` ledger rows, which then sync like any other entry.
- **Deferred:** selling gift cards at the till (back office only for now), offline returns, partial credit notes / refunds of account credit, sales reps and commissions.

## Phase 7a (2026-10-12)

Owner answers (2026-10-12):
- **Chart of accounts:** the Ghana SME template (IFRS for SMEs layout); financial year **January–December**.
- **Opening balances:** the accountant enters them (opening trial balance, open customer and supplier items, stock at cost) on the go-live date.
- **Supplier bills:** **3-way match** (order price, goods received, bill); a difference above **2 % or GHS 50, whichever is smaller**, waits for a finance manager.
- **Month-end:** **monthly lock**; finance closes each month once checks pass; only the **GM/owner reopens**, with a reason; late documents post to the next open month.

Design:
- **Finance lives at head office.** Accounts, months, journals and payables do not replicate; branch servers keep feeding the sub-ledgers (sales, stock, customers) as before and HQ posts them.
- **Automatic posting is a catch-up job, exactly once.** `AutoPoster` (every 5 minutes, `erp:gl-post`, and "Post now") takes every source row not yet in `gl_postings` (primary key = source type + id), so rows that sync late or out of order are simply picked up on the next run. High-volume sources (till sales and returns, stock movements, points) are summarised per branch and day — one entry, many sources linked; documents (invoices, credit notes, payments, bills, gift-card sales, shift over/short) get one entry each.
- **The ledger is enforced by the database too:** journal tables are append-only (trigger), an entry must balance and have two lines (deferred constraint trigger, checked at commit) and may only go into an open month (trigger). Mistakes are reversed by an equal and opposite entry.
- **Control accounts belong to their sub-ledgers** (customers, suppliers, stock, gift cards/store credit, loyalty points): journals may not touch them, so `erp:gl-check` can prove each equals its sub-ledger. This is the Phase 7 done-when check, also shown under Finance → Reports → Ledger check and required before a month can close.
- **Stock at cost:** the stock sub-ledger is the sum of movement values (quantity × the cost stamped on each movement; bin put-aways excluded). Incoming stock without a cost of its own (returns, count gains) is now stamped at the current average, and a goods-received reversal takes goods out at the cost they came in at, so goods-received-not-billed clears exactly. Weighted-average rounding can make on-hand × average differ by pesewas from the sub-ledger; the ledger follows the movements. Landed costs are added on top (see *Landed costs in the stock sub-ledger*, 2026-11-05).
- **Purchases:** goods received post Dr Stock / Cr Goods received not billed at the receipt cost; the bill clears that at the same value and puts any price difference to Purchase price differences. Recoverable input tax (per tax rate, `input_recoverable`, default yes — accountant to confirm) goes to input tax accounts; non-recoverable tax is a cost.
- **Till sales:** revenue net of tax; each tax code to its own payable account; each tender to its own account (cash in tills, MoMo, card settlements, customer accounts, loyalty points, gift cards). Points are a cost when earned (1 point = 1 pesewa) and a debt until spent or expired; expired gift-card balances are income.
- **Cost centres:** every line carries the branch. Departments come later.
- **Years:** no closing entries; reports start income and expense accounts at zero each year and show earlier years' profit in retained earnings.
- **Segregation:** accountants enter bills and journals; finance managers close months, approve price differences and pay suppliers; only the GM/owner reopens a month; IT admin has none of this.
- **Deferred to 7b:** bank and MoMo statement import and reconciliation, expenses/petty cash, budgets, fixed assets and depreciation, multi-currency revaluation, VAT return and tax reports, supplier credit notes / returns to supplier, GRA E-VAT.

## Phase 7b (2026-10-13)

Owner answers (2026-10-13):
- **Statements:** **CSV import now, bank APIs later** — each bank/MoMo account remembers its column mapping; `bank_accounts.feed` marks the source so an API feed can later produce the same statement lines.
- **Depreciation:** **straight-line, monthly**; default classes Furniture 60, Equipment and computers 36, Motor vehicles 60 months (editable).
- **Budgets:** **branch × income/expense account × month** of the financial year.
- **Expenses:** **claims with receipt photo and a petty cash float per branch**; branch manager approves up to GHS 500 (limit `expense_approve_minor`), finance above; never your own.

Design:
- **Reconciliation** matches statement lines to unmatched ledger lines on the bank's account, many-to-many when the totals agree (one deposit for several days' takings; one day's MoMo sales against many wallet credits). Suggestions are 1:1 (same amount, ±5 days, unique both ways). Lines with nothing behind them (charges, interest, fees) are posted from the statement and matched in one step; ledger lines older than the first imported statement (e.g. the opening balance) are cleared as "on an earlier statement". Re-importing a file skips lines already in (hash of date, amount, text, balance and position among identical lines). The reconciliation shows ledger − outstanding + unrecorded = what the statement should show, against the statement's own balance column.
- **Money moved** between own accounts (till cash banked, petty cash topped up, MoMo swept) is a document posted by the automatic poster; each side keeps its own branch.
- **Expense claims post when paid** (Dr the expense, Cr petty cash or the account paid from); an approved but unpaid claim is not accrued. Receipt photos are private files served only to the claimant, approvers, payers and finance.
- **Fixed assets:** registering does not post the cost (it is already in the books through a bill or the opening balances). Depreciation is calculated for every month that has ended (and the disposal month) at the start of each posting run — one entry per month; each month charges (cost − residual) ÷ life, the last month takes the rounding. Assets brought over with depreciation in the opening balances start from the month they were registered. Disposal takes cost and depreciation off and posts the gain or loss.
- **VAT return** figures come from the ledger (output and input tax per tax code) with sales split into taxed and untaxed from the document lines; the accountant verifies against the GRA return before filing.
- **New purposes in the chart** (petty cash, accumulated depreciation, depreciation, disposal gain/loss, bank charges) reach existing companies through a one-time migration backfill (`ChartTemplate::ensure`), which never renames or moves anything.
- **Deferred:** direct bank/MoMo API feeds, supplier credit notes and returns to suppliers, foreign-currency revaluation, GRA E-VAT fiscal adapter (planned with the integrations phase), petty cash counts.

## Phase 8 (2026-10-14)

Owner answers (2026-10-14):
- **Pay:** **monthly**, net pay by **bank, MoMo or cash** (signed pay sheet for cash; CSV list for bank/MoMo bulk payment).
- **Pay items:** **transport and meal allowances, overtime, staff loans and salary advances, provident fund (Tier 3) and welfare dues** (besides SSNIT and PAYE).
- **Attendance:** **clock in/out on the till with the staff PIN** (works offline); managers correct with a reason. Biometric devices later.
- **Leave:** **Ghana statutory defaults** — annual 15 working days, sick (doctor's note), maternity 12 weeks (60 working days), paternity 5 days, unpaid; approved by the line manager.

Design:
- **Statutory profile, not code:** PAYE bands (monthly widths, basis points), SSNIT rates and Tier 1/2 split, Tier 3 relief cap, junior-staff overtime rates and the standard day live in `payroll_profiles.rules` (seeded GH-2024: 0 % on the first GHS 490, then 5, 10, 17.5, 25, 30, 35 %; SSNIT 5.5 % + 13 %, Tier 1 13.5 %, Tier 2 5 %). Payroll shows "NOT YET CHECKED" until someone with payroll.approve confirms the rules (recorded with their name). Changing rules is a new confirmation, audited.
- **Calculator is pure integer maths** (`PayrollCalculator`), unit-tested on hand-worked figures. Tier 2 is computed as the remainder of the 18.5 % so the split always adds up. Qualifying junior staff overtime is taxed separately (5 % up to 50 % of basic, 10 % above) and kept out of PAYE income; otherwise overtime is ordinary taxable pay. Allowances are taxable. Unpaid leave and days outside employment are docked at basic ÷ working days (Mon–Fri). Loan repayments never take net pay below zero.
- **Run lifecycle:** draft (recalculable from employees, timesheets, approved unpaid leave and outstanding loans) → approved by someone other than the preparer (payslips locked; loan repayments recorded; the automatic poster books wages, employer SSNIT, PAYE, SSNIT Tier 1, Tier 2, Tier 3, welfare, staff loans and salaries payable) → paid (clears salaries payable from the bank and cash accounts chosen). Statutory remittances (GRA, SSNIT, trustees) are paid with supplier payments or journals for now.
- **Attendance events are append-only** (DB trigger); corrections add a manual event or a voiding event, each with a reason. Clock-ins are by user (the person's sign-in); employees link to users, so branch servers need no HR data. Offline clocking is verified against the person's offline sign-in on that till and queued as a `clock` event signed by the device; branch-server events flow up in the `attendance` sync group. Overtime = time beyond the standard day per day; a clock-in without a clock-out counts nothing and is shown to the manager.
- **Privacy:** pay and bank details only with hr.manage / payroll permissions; hr.view sees people without pay; payslips are visible to the person (self-service page) and payroll staff; leave documents and receipts are private files.
- **Segregation:** HR manager hires, prepares payroll and gives advances; finance manager (or GM) approves payroll and confirms the rules; finance pays. Nobody approves their own leave or payroll.
- **Deferred:** biometric/geofenced clocking, shift rosters, public holidays in working-day counts, casual daily-rate pay, statutory returns (SSNIT C-form, GRA PAYE schedule) as files, performance and recruitment, mid-year profile changes by date within a run.

## Licensing and anti-piracy (2026-10-15)

Owner answers (2026-10-15):
- **Activation:** an **offline signed key plus a daily online check-in** with a Synclytics licence server.
- **Expiry:** warn 30 days before, **14-day grace**, then **read-only — no printing, nothing output at all**.
- **Key limits:** branches, tills/devices, active users, modules (industry modules; Finance and HR as licensed features).
- **Protection:** hidden watermarks, tamper detection, per-customer build stamping (not ionCube for now).

Design:
- **Ed25519 over canonical JSON** (sodium): licence keys `SYN1-<payload>.<sig>`, check-in answers, release manifests. The production public keys are in `config/license.php` (code, not `.env`, so they cannot be swapped). The development key is honoured only in development builds (no signed release manifest).
- **One choke point:** the Recorder (every change goes through it) refuses when the licence is read-only. Installing, activating, joining a branch server to HQ and applying sync are exempt (they only move what was already recorded, or bring the licence itself). Printing and downloads have their own middleware. The till sync endpoint answers 423 for the whole batch, so tills keep their queue instead of marking sales refused. Never delete or hide data.
- **Feature licensing in the Authorizer:** permissions of unlicensed features (finance.*, payables.*, banking.*, … / hr.*, payroll.*, …) are never granted, so menus, screens and services all follow from one rule.
- **Binding:** installation id (random, per database) + machine fingerprint (OS machine id + PostgreSQL system identifier). A mismatched installation id is read-only at once; a changed machine gets the grace period to re-activate (hardware is replaced legitimately). Branch servers take the licence from HQ by sync (`org` group) and check expiry, revocation and tampering, but not binding or check-in.
- **Check-in:** HQ daily (`license:checkin`, 03:15): the report includes counts, build id and tamper state. The signed answer can revoke or hand over a renewal (`--replaces`). Not reaching the server: warning after `checkin_days` (30), read-only after another grace period. A forged answer is ignored.
- **Tamper detection:** `release:build` signs the hashes of the licensing-enforcing files. In a release, a changed, missing or added guarded file → read-only + reported. Honest limit: someone with the source can remove checks; the layers raise the cost and leave evidence.
- **Watermarks:** licence short id + build id, as visible micro-text and zero-width characters (U+200B/U+200C between U+2060 marks) in printed documents. Also a meta tag, the till receipt "Ref" line, a build stamp in the till bundle (`data-build`), and a stamp in every PHP file of a release. `license:trace` decodes them.
- **Deferred:** a vendor web console for the licence server (artisan commands for now), ionCube encoding, hardware dongles.

## Phase 9a — Grocery and batch/expiry (2026-10-16)

Owner answers (2026-10-16):
- **Scales:** label scales print EAN-13 with the **weight in the barcode** (prefix · 5-digit PLU · grams · check digit; prefix 21 by default).
- **Near expiry:** **FEFO + suggested markdowns** a manager applies (default 30 % at ≤ 7 days, 50 % at ≤ 3 days); expired batches cannot be sold and are written off as shrink.
- **Pharmacy (9b):** pharmacist approves prescription-only sales (PIN), prescriptions recorded, controlled-drug register, warnings from a local table.
- **Restaurant (9c):** both table service and counter service, kitchen screens.
- Phase 9 is delivered in three parts: 9a Grocery (with batch/expiry in the core stock ledger), 9b Pharmacy, 9c Restaurant.

Design:
- **Batches live in the core stock ledger** (Pharmacy needs them too): a product flag `track_batches`; every movement of such a product names a batch; `stock_batch_levels` is a projection checked by `erp:stock-check`. A batch id is a UUID v5 of (company, product, batch number), so head office and branch servers agree without coordination; batches sync in the `stock` group.
- **Which batch:** stock going out without a batch is taken earliest expiry first. Sales and deliveries never use expired batches online — refused with `expired_stock`. An offline sale already happened, so it is kept and flagged `expired_sold`. Overselling lands negative on the newest batch.
  - Stock coming in without a batch joins the newest batch. Receipts and opening stock must name theirs, and an expired batch is refused at receiving.
  - Transfers carry the batches that were sent; returns go back to the batch they were sold from; GRN reversals take the batch received.
  - Moves between bins carry no batch (they do not change what a warehouse holds).
  - Turning tracking on for a product with stock posts a value-neutral `batch_assign` pair into batch OPENING, excluded from the ledger like put-aways.
- **Markdowns are stickers, not price changes:** applying a markdown creates an EAN-13 code (prefix 29) tied to one batch with its own price. The till charges that price, the stock comes off that batch, and the line stays out of promotions (engine product id `markdown:<id>` in both engines). Markdowns sync down in the `pricing` group; a withdrawn or expired sticker is refused online.
- **Scale labels are read on the till only** (the server receives an ordinary weighed line); PLUs are unique per company.
- **Shrink** = negative adjustments and count shortages at cost, by reason (new reason "Spoilage").
- **ESL hook:** a separate outbox consumer (`esl`) posts shelf prices to the configured gateway on product/price changes. A failing gateway keeps its own cursor and retries without holding up tills or online stores.
- **Grocery is a per-branch module** (module 0.1.0, permission `grocery.markdowns`): tills get scale and sticker settings only where it is enabled. Batch tracking itself is core.
- **Known limits:** bins and batches are tracked separately (which batch sits in which bin is not recorded); counts adjust totals (gains join the newest batch, shortages FEFO).

## Phase 9b — Pharmacy (2026-10-17)

Owner answer (2026-10-16): a **pharmacist approves every prescription-only sale with their PIN**. Prescriptions are recorded, there is a controlled-drug register, and warnings come from a local table.

Design:
- **Medicines are products** with a schedule (`otc`, `pom`, `controlled`) and drug fields. A medicine must track batches (`batch_required`), so FEFO, expiry refusal and the register come from the 9a batch ledger.
- **The rule lives in `SaleService`, per branch.** It applies when the Pharmacy module is on at the till's branch and a line is POM or controlled. Online sales without the patient or prescription are refused (`prescription_required`).
  - Approval is a supervisor-style PIN check of `pharmacy.dispense` at the branch. The cashier may be the pharmacist, so no "someone else" rule applies.
  - If the cashier holds `pharmacy.dispense`, no PIN is needed.
  - Offline, the till checks the pharmacist's PIN against their offline sign-in and sends `pharmacist_offline_by`. The server re-checks the permission. Anything missing becomes a `pharmacy_unapproved` review item; the sale is never refused.
  - An offline sale without a patient creates no prescription (there is no one to file it under); the review item records it.
- **A prescription is an immutable document** (RX number per node), created in the sale's transaction. It has an audit row and the outbox event `prescription.dispensed`, syncs up in the `sales` group, and is linked from its sale lines (`sale_lines.prescription_id`). It stores the warnings the pharmacist saw.
- **Warnings: same rule on the till (`pos/src/pharmacy.ts`) and server (`PharmacyService::warnings`).**
  - An allergy is any active ingredient or generic name that matches the patient's allergies; it is always major.
  - An interaction is any pair of different products whose ingredients match a table row, in either order.
  - Ingredients are lower-cased. Table pairs are stored sorted, one row per pair.
  - The table is local (`source` = `local`), so a licensed data provider can fill it later. It syncs down in the `pricing` group. Rules are never deleted.
- **Health data is need-to-know:** allergies and NHIS numbers reach only tills signed in by holders of `pharmacy.patients` or `pharmacy.dispense`. Patient profiles sync in the `customers` group.
- **Controlled-drug register = a query, not a second ledger.** It reads `stock_movements` of controlled products joined to sales, prescriptions and patients, with a running balance. It cannot drift from the stock, and the ledger is already append-only. The NHIS claims export likewise reads prescription lines of patients with an NHIS number.
- **Roles:** Pharmacist (level 4: dispense, patients, manage) and Pharmacy Technician (level 2: till, patients, receiving). The GM gets `pharmacy.manage` and `pharmacy.patients`; a Branch Manager gets `pharmacy.patients`.
- **Deferred:** an NHIS e-claims API (CSV for now), a commercial interaction database, dose and age checks, label printing for dispensed medicines, refills or partial dispensing of one prescription.

## Phase 9c — Restaurant (2026-10-18)

Owner answers (2026-10-17):
- **Service:** both table service and counter service.
- **Kitchen:** kitchen screens, with a ticket printer where there is no screen.
- **Money:** tips plus an optional service charge; tips paid out through payroll.
- **Recipes:** ingredients deducted when the bill is paid.
- **Also wanted:** reservations, delivery-aggregator orders, a kitchen waste log and bar tabs. Bar tabs are in 9c. The other three follow in **9d**.

Design:
- **Bills live on the server.** A dining order is shared by tills, waiter tablets and kitchen screens. Its id and item ids are generated on the device, so retries are idempotent.
  - At most one open bill per table (a partial unique index).
  - Changes go through the Recorder (audit row + outbox; `dining_order` syncs up in the `sales` group, items as its children). A live notice goes on `tenant.{id}.dining.{branch}`.
  - Without the server there is no shared table state, so table service needs the server. A **branch server on the LAN** keeps it working when the internet is down. Counter sales stay offline-capable.
- **Items** are sent when the waiter presses Send.
  - Each goes straight to its station, or is **held** until its course is called.
  - Statuses: held → fired → ready → served, or void.
  - Voiding something the kitchen has needs `restaurant.void` or a supervisor PIN, plus a reason. Paid items cannot be voided (refund instead).
- **Paying reuses the till sale.** A sale carries `dining_order_id`, and its lines carry `dining_item_id`.
  - The server checks that each dish is paid **whole**, once, with exactly its **charged extras**. Splitting a bill = several sales over different items. Splitting evenly = several tenders on one sale, so the tax receipt stays one document.
  - When nothing unpaid is left, the bill closes and the table is free.
  - Online conflicts are refused (`bill_changed`). Offline they are kept and flagged (`dining_conflict`).
- **Modifiers:** a charged choice is a **product**. It becomes its own sale line (with the dish's item id), so price lists, tax and promotions need no new rules. Free choices are a kitchen note (`sale_lines.note`).
- **Service charge = one line of a configured non-stock product** (`restaurant.service_charge_sku`), so the tax comes from its tax group.
  - The rate (`restaurant.service_charge_bp`) applies to the bill after discounts: gross on tax-inclusive lists, net otherwise.
  - The line stays outside promotions. The server recomputes it and refuses a different figure online.
  - The till adds it for table and tab bills; the cashier may remove it.
- **Tips** = `sales.tip_minor` paid on top of the total (payments add up to total + tip). The tip goes to the bill's waiter, or the cashier for counter sales.
  - In the books: credited to **2260 Tips owed to staff** (new system account `tips_payable`, back-filled for existing companies by migration).
  - Payroll adds the month's tips as a taxable **TIPS** earning. The payroll entry debits Tips owed instead of salaries for that part.
- **Recipes:** `recipe_lines` per dish (quantity per base unit, in the ingredient's unit). When the sale posts, a dish with a recipe moves its ingredients instead of itself; other lines move as before. Returns do not restore ingredients, and voids never touched them.
- **Counter orders:** an online sale at a restaurant branch with station products creates a closed `counter` order (fired items, linked to the sale), so the kitchen screens show it. The receipt prints its order number.
  - An offline sale does not create one later (it would reach the kitchen hours late). The till prints a kitchen ticket at the time instead.
- **Kitchen screens** authenticate as the device (kind `kds`, device token); nobody signs in. They poll every 4 s (`throttle:kds`), so they work without the websocket server. A station marked "print tickets" makes its device print each new dish (printer fallback).
- **Set-up data** (stations, tables, modifier groups, recipes) is head-office master data in the `catalog` group.
- **Roles:**
  - Waiter / Bartender (level 2): `restaurant.serve`.
  - Kitchen Staff (level 1): attendance and leave only.
  - Supervisor: serve and void.
  - Branch Manager and GM: also `restaurant.manage`.
- **Deferred to 9d:** reservations, the delivery-aggregator hook (Bolt Food / Glovo / Chowdeck), the kitchen waste log.
- **Deferred further:** merging and transferring items between bills, a graphical floor-plan editor (grid positions for now), recipe costing reports.

## Phase 9d — Restaurant extras (2026-10-19)

Owner answers (2026-10-18):
- **Bookings:** an optional deposit and an SMS reminder.
- **Delivery apps:** a webhook hook plus manual entry at the till.
- **Kitchen waste:** logged by kitchen staff; a manager approves above a limit.

Design:
- **Bookings** are documents (`reservations`, RES numbers). They sync in the `customers` group, both ways and relayed, since bookings are made at the branch or at head office.
  - A table cannot be double-booked: overlapping `starts_at` + `duration` on the same table is refused (`table_booked`).
  - The floor shows a booking from `restaurant.hold_minutes` before its time, and late after 15 minutes. Releasing the table is a person's decision (No-show), never automatic.
  - Seating opens the bill on the table, linked both ways.
- **Deposits** are money at the till, recorded in their own append-only table (`deposit_movements`: taken, refunded, forfeited):
  - they count in the shift's expected cash;
  - they post to the books via a new AutoPoster kind (Dr money / Cr 2330 Customer deposits; refund reversed; forfeit Dr deposits / Cr 4800 Other income).
  - Using the deposit on the bill is a till tender `deposit`, so it appears on the receipt and closes the liability through the normal sales posting.
  - Partial use is allowed; the rest stays held (refund or use later).
  - Refunds need `restaurant.void` or a supervisor PIN. Keeping a deposit needs `restaurant.manage` and a reason.
  - The new system keys `customer_deposits`, `other_income` and `aggregator_receivable` are back-filled by migration.
- **SMS** is a hook, not a provider: an outbox consumer `sms` posts `{to, message, reference}` to `restaurant.sms_webhook_url`. A failing gateway is retried without blocking anything else.
  - `erp:reservation-reminders` (every 5 minutes) marks due bookings `reminder_sent_at` and publishes `reservation.reminder`. Bookings made less than an hour ago are not reminded, and changing the time resets the reminder.
  - Messages are transactional (only for the guest's own booking). Nothing is sent without the gateway address and a phone number.
- **Delivery apps** reuse the sales-channel webhook pipeline (signature check, store once, relay, review on failure) with a `DeliveryConnector`.
  - It accepts orders in the documented signed format, the same as the REST channel. Today these platforms give merchant API access through partners, so a bridge maps their payload to ours. No product or stock is pushed.
  - Orders become `delivery` bills (platform + order number unique per company) whose items are fired at once.
  - The same bill can be keyed in at the till.
  - Hand-over is a till sale paid by tender `aggregator` → 1240 Due from delivery apps. The platform's payout and commission are booked when reconciling the bank.
  - No service charge or tip on delivery bills.
- **Kitchen waste** goes through the stock ledger as `adjustment` with reason "Kitchen waste: …", so Stock → Shrink, the books (5200 Stock losses) and `erp:stock-check` all agree. A dish expands into its recipe.
  - It is valued at average cost. Above `restaurant.waste_approval_minor` (GHS 50 default), a holder of `restaurant.void` approves with their PIN.
  - Kitchen staff have no till access. On the kitchen screen, they identify with username and PIN for each entry; a wrong PIN counts towards the lockout.
  - New permission `restaurant.waste` (level 1).
- **Deferred:**
  - real Bolt Food, Glovo and Chowdeck credentials (only with the owner's keys);
  - booking deposits taken online;
  - a booking widget on the online shop;
  - automatic commission split on delivery payouts.

## Phase 10 — Industry modules wave 2 (owner answers 2026-10-19)
- **Order of delivery,** one PR each: Electronics, Fashion, Services & Packages, Distribution, Manufacturing.
- **Manufacturing:** actual costing (materials issued plus work-centre rates).
- **Services:** both prepaid packs and recurring invoiced memberships.
- **Distribution:** a phone app with each van as a warehouse.
- **Defaults stated to the owner:**
  - Fashion: a size × colour matrix of products under a style.
  - Electronics: serials scanned at receipt and sale; 12-month warranty by default, per product.

## Phase 10a — Electronics (2026-10-20)
- **Serials live in the stock ledger.** Ledger entries for `track_serials` products carry `serials`; `SerialRegistry` keeps `serial_numbers` in the same transaction, and `stock_movement_serials` links each unit to the movements that moved it (its history).
  - A unit's id is a UUID v5 of company + product + number, so nodes agree. Changes ride along with the movement batch in sync, and the newer version wins.
  - Numbers are normalised: upper case, without spaces or dashes.
  - Serials cannot be combined with batches, and need stock tracking. Units are whole numbers.
- **Where numbers are required:** receipts, opening stock, adjustments, transfers, till sales, returns and trade-ins. These are refused online without them.
  - Elsewhere (counts, B2B deliveries, online orders, offline sales typed without a number) the stock moves anyway and the gap is reported. Offline sales add review `serial_problem`.
  - `SerialRegistry::check()` compares numbered units in stock with the quantity on hand, per warehouse. It is shown as a count on the Serial numbers page and is kept out of `StockLedger::check()`, since gaps are legitimate until they are registered.
- **Warranty** = product `warranty_months` from the sale date, stored on the unit when it is sold. A repair job opened with a number we sold inherits "in warranty".
- **Repairs reuse the till.** Parts and labour are priced from the default price list and paid as ordinary sale lines tagged `repair_job_id`, so the stock, tax and the books need no special handling.
  - Warranty or no-charge jobs are handed over: parts are written off by stock adjustment "Warranty repair JOB-…".
  - Status moves along a fixed graph and is logged in the job. A job can go to the supplier (RMA) and come back.
  - Jobs sync up in the `sales` group, with their lines as children.
- **Trade-ins** are a tender (`trade_in`) plus a stock receipt of type `trade_in` at the value given, recorded in `trade_ins`.
  - Both post to 1180 Trade-ins awaiting stock (clearing), which nets to zero. Inventory rises by the value, and the sale counts as fully paid.
  - Acceptance needs `electronics.trade_in` or a supervisor's PIN. The trade-in cannot exceed what is due.
- **Deferred:**
  - subscriptions and licence keys (with Services & Packages, 10c);
  - a serial picker for B2B deliveries;
  - bin-level serial locations;
  - warranty claims costed against suppliers.

## Phase 10b — Fashion & Boutique (2026-10-21)
- **A style is a parent; each size × colour is an ordinary product** (`products.style_id`, `size`, `colour`).
  - The till, stock ledger, promotions, price lists, barcodes and reports work unchanged; the style only groups the variants for the matrix views and the till picker.
  - SKU `CODE-COLOUR-SIZE`, plus an internal EAN-13 starting with prefix 20 (in-store use).
  - Generation is idempotent and keeps shared fields in line. Sizes or colours that already have products cannot be dropped, because products are never deleted.
  - Styles are head-office master data (`catalog` group).
- **Prices:** the style price seeds new variants on the default list. "One price for all" replaces only each variant's default-list, base-unit, undated row, leaving other lists and tiers alone.
- **Consignment = product attribute + share,** owned by a supplier.
  - Stock comes in by adjustment at cost 0, so cost of goods sold is 0 and the consignor's share becomes the cost when settled.
  - Each sale or return line of such a product writes `consignment_sales` (share = net × bp, rounded half up; returns negative) in the sale's transaction.
  - Settlement raises one supplier bill per consignor and branch (expense line to cost of sales) through `BillService`, so approval, payment and the books follow Payables. The rows are marked with the bill, so nothing is settled twice.
- **Alterations** are paid like markdown stickers: a line of the configured non-stock alteration product at the job's agreed charge, kept out of promotions (`alteration:<id>`), validated online (open, same branch, the alteration product).
  - Free jobs are handed over without a sale.
  - Jobs are documents (ALT numbers) in the `sales` group.
- **Sell-through** = sold ÷ (sold + on hand) for a period, by style and season, from sale lines and stock levels (no stored aggregates).
- **Deferred:**
  - a lookbook on the online shop (styles with size/colour selectors);
  - consignment stock statements as PDFs;
  - garment measurements on customers.

## Phase 10c — Services & Packages (2026-10-22)
- **Owner answer (2026-10-19):** both prepaid packs and recurring invoiced memberships. Defaults chosen without further questions (recorded here):
- **A service is an ordinary product with a duration** (`service_minutes`, no stock). Appointments are documents (APT numbers) with a staff member (`employees.takes_appointments`) and a time; overlapping open appointments for one person are refused under a row lock on the employee. Online booking from the web shop is deferred.
- **Prepaid sessions are passes** (`service_passes` with items `{label, product_ids, sessions|null}`; append-only `service_pass_uses`, +1 used / −1 given back).
  - A pack product (`products.pack`) sold to a customer issues one pass per unit; a membership issues one pass per billing period (valid for that period, no carry-over).
  - Using a session is a till line at price 0 with engine id `pass:<id>` (outside promotions); the remaining count is re-checked under a lock in the sale transaction.
  - **Revenue at sale** (packs) and at invoice (memberships); sessions used are free lines. Deferring pack revenue (liability until used) was not chosen, to keep the books simple for small businesses; it can be added later. The pass's value per session (net ÷ sessions) is kept as the commission base.
  - A pack with sessions used cannot be returned at the till; a manager voids the pass and refunds what is fair.
- **Memberships are invoiced, not sold at the till:** one invoice per period on its first day (Receivables), through the shared `InvoiceService`; billing runs at head office only (nightly, catching up missed periods; at most 24 per run per membership). Pause stops billing; resume bills from today; cancel runs to the end of the invoiced period.
- **Commission = line net × rate** (product rate beats the person's), recorded per line in `commissions` in the sale's transaction, negative on returns (the return line keeps the original line's staff member). Payroll adds the month's commission as a taxable earning; employees without a basic salary are included in months they earned commission. Commission is booked with salaries (no separate account).
- **Licence keys** (deferred from 10a): per product and branch, handed out FIFO with `SKIP LOCKED`; online a product out of keys stops the sale, offline it becomes a review item with a back-office "hand out keys still owed". Keys are stored as text (not encrypted with the node's APP_KEY, which other nodes do not share), hidden from serialisation, shown only to `services.licence_keys` and on the receipt; uniqueness by SHA-256 fingerprint.
- **SMS for appointments** reuse the restaurant relay (outbox consumer `sms`); the Services gateway setting falls back to the restaurant one.
- **Deferred:** online booking, deposits on appointments, deferred revenue for packs, resource booking (rooms, chairs), recurring appointments.

## Installation guide and till hosting (2026-10-22)
- **Owner request:** a complete PDF installation manual for every scenario, kept up to date as the phases progress, written for a lay person with the reason for each step.
  - Source: Markdown chapters in `docs/manual/NN-*.md`; built into `docs/manual/Synclytics-ERP-POS-Installation-Guide.pdf` by `pos/scripts/manual.mjs` (marked + Playwright's Chromium; no new system tools). Screenshots from the local dev server by `pos/scripts/manual-screens.mjs` (dev credentials read from `.local-secrets`, never printed; the installation code is masked).
  - **Rule:** every phase updates the affected chapters and rebuilds the PDF (CLAUDE.md end-of-task list).
  - It documents what works **today** (manual installs on Windows and Ubuntu); Phase 13 installers will replace the manual steps and the guide will change with them.
- **The server serves the till at `/pos/`** (Vite mode `server`, base `/pos/`, output `server/public/pos`, git-ignored; `release:build --with-pos` builds into the release). Same origin as the API, so no proxy or second web server; the service worker is scoped to `/pos/`.
- **Windows hosting today** is PHP's built-in server started by Task Scheduler (one request at a time — fine for about 1–4 devices); Ubuntu (Nginx + PHP-FPM) is the recommended production host. **LAN tills without HTTPS** are made offline-capable with the browser's "treat insecure origin as secure" flag for the server address; internet-facing servers must use HTTPS (Let's Encrypt).

## Phase 10d — Data import & export, stock adjustments (2026-10-23)
- **Owner request (2026-10-08):** CSV and PDF export of everything viewable; stock adjustments with additions and subtractions; product and related data by CSV upload; the stock standing before a stock take as CSV/PDF, and stock updated from a CSV. Distribution moves to 10e and Manufacturing to 10f.
- **Export = what is on screen.** One header action group added to every Filament table (`Table::configureUsing` + `pushHeaderActions`; tables that set header actions now push them) exports the visible columns with the current search, filters and sort, all pages, using the displayed values. Report pages (custom Blade) export by rendering the page in its Livewire context and reading its HTML tables — no second copy of each report's logic. CSV: UTF-8 BOM, RFC 4180, formula-injection guard; PDF: dompdf (pure PHP, remote fetching off, DejaVu Sans for ₵), 5,000 rows per table. Exports are audited and blocked when the licence forbids output.
- **Imports run through the domain services** (CatalogService, CustomerService, SupplierService, InventoryService, StockAdjustmentService, StockCountService), so permissions, validation, audit and sync are the same as on screen. **Check** = the same run inside a transaction that is rolled back, so it finds exactly what an import would refuse. Each row is a savepoint; default all-or-nothing, option to skip bad rows. Empty cells mean "unchanged". Results and errors are kept in `data_imports` (with the uploaded file in private storage).
- **Stock adjustment documents** complement (not replace) the single-product "Opening stock / adjustment": header reason with per-line override, modes add / remove / set (set is computed against stock on hand when posting, under a lock). Control: value at average cost above `stock.adjustment_approval_minor` needs `stock.adjust.approve` and a different person from the submitter; smaller ones can be posted by whoever may adjust stock. Posted adjustments are immutable; they sync in the `warehouse` group with their lines.
- **Two stock-take routes:** stock counts (frozen expectations, blind, approval) with count sheets and CSV import of counted quantities (empty = not counted); and the stock-sheet round trip into a set-to adjustment (unchanged rows skipped) for quick corrections.
- **Deferred:** Excel (.xlsx) files (CSV covers Excel and Sheets without a new dependency); scheduled exports by e-mail; importing employees, chart-of-accounts and opening journal lines; PDF versions of the existing print documents (browser "Save as PDF" remains).

## Phase 10e — Sales & Distribution (2026-10-24)
- **Owner answers (2026-10-23):** fully offline phone app; credit within the customer's limit; van loading plus a daily settlement; all four extras — routes and visit plans, rep targets and commission, orders for delivery, returns and empties.
- **A van is a warehouse with its own till** (`warehouses.is_van`, `vehicle_reg`, `rep_user_id`, `home_warehouse_id`). The rep's phone is an ordinary POS device on that till, so offline selling, receipts, credit checks, returns, shifts and cash counts are the till's — nothing new to keep consistent. Loading/unloading are stock transfers dispatched and received at once.
- **Settlement:** snapshot of the van's ledger quantities at start; counts and unload quantities per product; submit, then `distribution.settle` by someone else posts the differences as `count` movements on the van and unloads by transfer. Cash is not re-counted: it comes from the van till's closed shift(s) for the day.
- **Visits and orders** are idempotent records keyed by the phone's id, sent directly or through the offline queue (new sync event types). Orders become customer orders at the van's home warehouse and go through the normal confirm (credit hold over the limit).
- **Commission:** on a van till, lines without a staff member earn the cashier's employee commission (not on containers); reported against monthly targets.
- **Containers:** a container product is sold at its deposit and bought back at the same price (a minus-quantity line, stock comes back). Deposits are booked as sales of containers rather than a deposit liability — simpler for small distributors; revisit with the accountant if needed. Deposit lines are added by the till from the product's container and containers-per-unit, rounded up to whole containers.
- **Released modules** now switch on where branches had reserved them (one migration covering all industry modules released so far).
- **Deferred:** route optimisation and maps, van-to-van transfers, proof of delivery with signatures, offline returns with receipts.

## Container deposits — both options (2026-10-26)
- **Owner:** keep both. Setting `distribution.deposits_as_liability` (default off = sales, as in 10e). On: container lines' net goes to 2340 *Container deposits held* instead of till sales, and container stock sold/returned moves against 1330 *Returnable containers with customers* instead of cost of sales. Read at posting time, so it should be switched at the start of a month.

## Phase 10f — Manufacturing (2026-10-26)
- **Owner answer (2026-10-19):** actual cost. Other choices made without a further round of questions (industry defaults, revisit on request):
- **BOMs** are versioned by revision; one in use per product; in use = immutable. Routing is stored on the BOM (JSON operations) so a BOM syncs as one snapshot with its lines.
- **Work orders copy the BOM at release** (materials per unit incl. expected loss; operations with the work centre's rate at that time), so later BOM or rate changes do not touch running orders.
- **Actual costing via WIP:** materials (ledger value at average cost), labour (minutes × rate) and by-products (at their average cost, credited) collect in 1340 WIP; good output is valued at WIP ÷ good units still expected, so the planned quantity absorbs the whole cost; scrap is a normal loss carried by good units; what remains at finish (late time, unreturned materials, rounding) goes to 5600. No revaluation of stock already sold.
- **Backflush** per material and per operation (default on); production issues are strict (never negative stock). Returns go back at the order's own issue cost so WIP clears exactly.
- **Quality checks** hold good output (no stock movement) until a `manufacturing.qc` holder passes (stock) or fails (scrap, reason required).
- **Labour** is charged at work-centre rates to 5500 (a credit offsetting wages already expensed) — no link to payroll hours.
- **MRP** is a suggestion screen (no auto-ordering), per warehouse, using low-level codes; buy suggestions are exported rather than turned into purchase orders (purchase orders need a supplier choice).
- **Deferred:** serial-numbered components/outputs, standard costing, finite scheduling, subcontracting, shop-floor tablet screen, PO creation from MRP.

## Only plain values in the cache (2026-10-15)
- Laravel 13's `cache.serializable_classes = false` turns cached objects into `__PHP_Incomplete_Class` on file, database and Redis stores. Store scalars and arrays only (heartbeats are Unix timestamps). Tests that touch the cache use the file store, since the array store never serializes.

## HTTP/3 on Ubuntu servers (2026-10-15)
- **443/udp open** so Caddy's HTTP/3 (on by default) is used. Ghana to Contabo EU measured 150–230 ms with some loss; QUIC saves handshake round trips and avoids TCP head-of-line stalls. Contabo has no African region; a server nearer the shops is the next lever if needed.

## A stock row from the start (2026-10-19)
- Every stock-tracked product gets a stock row at 0 in each store of its industry (shared products: every store) when it is saved, when a store is created, when sync brings a product, after test trading is cleared, and once for existing data (migration). `ZeroStock::ensure` only inserts (`ON CONFLICT DO NOTHING`).
- "Stock has moved" (base unit and unit sizes locked) is now `Product::hasMoved()` from the movements, no longer "has a stock row".

## No double posting (2026-10-19)
- Three layers: the button that started a request cannot be clicked until it finishes (Livewire's `data-loading`, one CSS rule for the whole back office); forms that stay on the page clear after posting (imports, timesheets, bank reconciliation; Filament create pages already redirect and modals close); and imports keep the file's SHA-256 so the same file into the same type (and the same stock count or adjustment) is refused unless *Import it again* is ticked. Till sales were already idempotent (sale id and device sequence).

## Moving and deleting catalogue lists (2026-10-19)
- Moving products saves each product like an edit (`CatalogService::moveProducts`): audited, synced, nothing else changes. Merging duplicates = move all, then delete the empty one.
- Delete only when unused (`deleteSimple`): products, sub-categories, styles and promotions for categories; products and styles for brands; product units for units. Foreign keys stay `restrict`, so anything missed is refused too. A `*.deleted` outbox event lets branch servers delete it as well, unless something there still uses it (`Replication::DELETABLE`).

## Editing keeps one record; adding from where you are (2026-10-19)
- Every edit screen's uniqueness checks exclude the record itself (checked: SKU, codes, phone, coupons, bins…). The product barcode check now also allows a barcode to move between units of the *same* product; a changed base unit renames the base `product_uoms` row instead of adding a second one.
- Inline creation (`App\Filament\Support\QuickCreate`) calls the same domain services as each record's own screen, so permissions, validation and the audit log are identical; the "+" only shows to people allowed to create that kind of record. Tax groups are not created inline (they need their rates).

## Correcting a base unit (2026-10-19)
- After stock has moved the base unit may be **renamed, never converted**: the base `product_uoms` row keeps its id (prices, barcodes and stock follow) and only its unit changes; documents keep the unit code they printed. Refused when the product already has that unit as a pack size, or when stock is in fractions the new unit cannot hold. Converting (1 pack = 10 pieces) stays a new unit under *Other units*.

## Till details, calculator and waybills (2026-10-19)
- **Owner answers:** calculator on the till (F1, *Use as amount* on payment), a change breakdown, and in the back office; sale comment, walk-in name/phone, industry extras and a per-branch "ask before payment" setting; waybills for deliveries, transfers, returns to suppliers and goods from suppliers.
- **Walk-ins stay walk-ins:** their name and phone sit on the sale (`walk_in_name`, `walk_in_phone`, normalised to +233); *Save as customer* creates a customer without changing the posted sale. Industry details are a whitelisted `extras` JSON (age, sex, weight, pregnancy, guests, next visit), validated on the server.
- **The calculator never uses eval:** a small parser (till and back office alike); percent works like a shop calculator (`200 + 10%` = 220).
- **One waybill document for all four flows** (`waybills`, `WB`), with the goods copied from the source as sent. Proof of delivery by the office (signed copy / photo) or by the receiver through a random 40-character link in the QR code (no sign-in, throttled, valid only while the goods are on the way, cleared once used). Permissions follow what is carried: deliveries `sales.deliver`, transfers `stock.transfer`, returns `stock.expiry`, inbound `stock.receive`.

## Top search covers the whole back office (2026-10-19)
- Every main list declares its searchable columns and result details (`App\Filament\Support\GlobalSearch` trait); Filament only offers results from lists the person may open. A result opens the record's page, else its list searched for it, so lists without a page are still reachable.
- Customer phone search normalises 024… to +233… like the stored numbers.

## Licence generator (2026-10-18)
- **Owner answers:** a vendor panel in this codebase (`/vendor`), only on the licence server; the signing key lives there (password + authenticator to use it); plans + add-ons with per-licence overrides; billing and payments, renewal reminders, a usage and health dashboard from the check-ins, and a licence certificate.
- **Left out of client builds, not just switched off:** `release:build` deletes the panel, its screens, prints and routes; the panel provider is registered only when `LICENSE_SERVER=true` and the class exists. The licensing domain (`app/Domain/Licensing/Vendor`) stays because installations share the code that verifies keys.
- **A licence is never edited:** renew and change package issue a new signed key for the same installation (`replaces` / `superseded_by`), delivered at the next check-in as before; status (active / expiring / grace / expired / revoked / replaced) is worked out from the dates, never stored.
- **Access:** owners (level 6) of the licence server, plus e-mails in `LICENSE_VENDOR_STAFF`; no new permission in the client catalogue. Sudo-style password confirmation on issue, renew and revoke. Every action is in the audit log.
- **Payment details** for invoices come from `LICENSE_PAYMENT_DETAILS`, not the repository.
- `vendor_licenses.customer` (the name signed into the key) predates the customer table, so the relation is `client()`.

## Pharmacy sale rules are a choice (2026-10-18)
- **Owner answers:** four levels (approve / details / patient / free) per kind (POM, controlled); company default with branch overrides; after-sale check as a choice (sign-off, daily summary, nothing); quantity cap; major warnings need a pharmacist; controlled can be locked strict; report of unapproved sales. Default stays the strict rule, so nothing changes until someone chooses otherwise.
- **The strictest medicine in the sale decides**, computed the same way on the till (`pharmacy.ts saleLevel`) and the server (`PharmacyRules::saleLevel`); the server stays the judge (a till with old rules is caught by `pharmacist_needed`). A till without rules from the server assumes strict.
- **Branch overrides are generic:** `branches.settings` (jsonb) holds values only for settings marked `'branch' => true`; `Settings::forBranch` falls back to the company. Values are validated with the same `Settings::valid` as company settings.
- **"Unapproved" is derived, not stored:** a posted sale with a POM/controlled line whose prescription has no pharmacist. Sign-offs are their own rows (`pharmacy_signoffs`, one per sale), so the report needs no extra flag on sales.

## Medicine schedule in bulk (2026-10-18)
- `drug_schedule` in the products file accepts the code or common words (POM, prescription, Rx, CD, controlled, OTC, none) so a pharmacist's own spreadsheet works; anything else is refused rather than guessed.
- Giving a schedule switches on batches and expiry (required for medicines) instead of refusing the row.

## Minimum stock for every product (2026-10-18)
- **Owner answers:** default 5 of the **buying unit**, maximum twice the minimum, own figures per product and store, smart levels "suggest, I accept" by default with "update automatically" as an option, slow movers excluded as an option, low-stock alerts, min/max in the products file, low badge on the till.
- **The default is worked out, not stored** (`ReorderLevels::forWarehouse`): no 2,000 × stores rows to create, keep in step with new products, or rewrite when the setting changes. Only own figures and smart levels are rows (`reorder_rules.source` own | smart | default); "back to the default" marks the row instead of deleting it, so it replicates like any change.
- **Buying unit** = the preferred (else cheapest) active supplier's unit, else the biggest purchasable unit, else the base unit.
- **At the minimum counts as low** (was strictly below), so "minimum 5" reorders when 5 are left.
- **Smart levels reuse the demand forecast** (weekday, payday, holidays, lead time, 95 % safety stock). Only changes of 20 % or more are suggested, so the list stays short; suggestions are a working table rebuilt each Monday. Automatic mode never overrides an own figure; accepting a suggestion does (the person chose it).
- **Slow mover** = older than 180 days and no sale in that store in 180 days; it only drops the default, never an own figure.

## Expired stock: disposals and returns to suppliers (2026-10-18)
- **Owner answers:** settlement by credit note, replacement, refund or nothing; every disposal and return approved by a second person (not only above a value); near expiry gets an alert and dashboard list, a "stop selling N days before" setting, the supplier's return window and markdowns; disposal evidence is a setting (reason / method + witness (default) / + certificate). [+] controlled drugs always need a witness.
- **A disposal is a stock adjustment of kind `disposal`**, not a new document: it reuses the adjustment's approval, voucher, ledger and posting (`stock_adjustment` counter account). `StockAdjustmentService::post` asks `stock.adjust.approve` and a different person for it whatever the value; preparing needs only `stock.expiry` (L2, new), so a pharmacist or storekeeper prepares and a manager approves.
- **A return to a supplier is its own document** (`supplier_returns`, `RTS`), because it has a counterparty and a settlement. Movement type `supplier_return` (strict, at average cost) into a new asset account `1350 Goods returned to suppliers (awaiting credit)`; AutoPoster kind `supplier_returns` clears it to payables (credit note, replacement — with a supplier-ledger debit note when sent) or to stock losses (nothing); kind `supplier_refunds` clears it when the refund is recorded, the shortfall to stock losses. Booking stays with AutoPoster so it posts once, at head office, like every other source.
- **Whole batches only:** the screen ticks batches and takes their whole quantity; partial quantities go through a normal adjustment. Batches of one store per document.
- **Supplier of a batch** is the latest goods receipt line with that batch number; the return window (`suppliers.return_days_before_expiry`) is days before expiry.
- **Stop selling before expiry** works in `StockBatches::fefo` for sales and deliveries: batches inside the window count as expired; offline sales still never refuse.
- **The one-person "Write off" button on Batches & expiry is gone**; that page links to Expiry & returns.

## Clearing test trading before go-live (2026-10-17)
- **A guarded exception to append-only, before go-live only** (`TestTradingReset`, `erp:clear-test-trading`): refused when the go-live plan is `live` or branch servers are paired; dry run unless `--apply` with the exact company name; a backup first. The user triggers on the trading tables (append-only guards) are switched off for the one transaction (`SET CONSTRAINTS ALL IMMEDIATE` first, so waiting balance checks run) and on again; the app's database user owns its tables, so this needs no superuser.
- **Scope, chosen by the owner:** all trading (`TestTradingReset::TABLES`), deleted children first from the foreign-key graph; optional links between trading rows are cleared first (transfers and requests point at each other); rows of kept tables pointing at trading rows are set to null, and a required one stops the clean-up. Trading document numbers restart; customer, staff, asset and SKU numbers do not.
- **The audit log is never touched:** it keeps the test period, and `company.test_trading_cleared` records the counts.

## Opening balances per batch (2026-10-17)
- An opening balance is allowed once per product and warehouse, and for a batch-tracked product once per batch: earlier opening movements of other batches do not count as history; any other movement type, or the same batch, does.

## Creating and updating products are separate imports (2026-10-17)
- **`products` creates, `products_update` updates** (`ProductsUpdateImporter` extends `ProductsImporter`, mode create/update). Create refuses an existing SKU and, unless "allow same name", an existing name in the same industry (spaces and case ignored). Update requires a known SKU and never creates, so re-importing is idempotent.
- **Duplicate clean-up is a command, not a button:** `erp:merge-duplicate-products` (dry run unless `--apply`). Copies are matched by name, industry and base unit, and by import run (from the `product.created` audit rows with reason "CSV import" and `data_imports.completed_at`), so same-name products within one file are kept. Later copies give their barcodes to the kept product (same unit); unused copies are deleted (with a `product.deleted` audit row), used ones switched off; with branch servers paired, copies are only switched off so every node keeps the same products.

## Stock sheet by batch; product location (2026-10-17)
- **"Set" for a batch is turned into an increase or decrease** of the difference with the batch's holding at import time (the adjustment service keeps refusing "set" on batch products, because a batch figure frozen until posting would be wrong). The line note records the count; stock moving between import and posting is the usual risk of a quick correction (a stock count is the tool for that).
- **Expiry corrections apply at import** (`InventoryService::correctBatchExpiry`, audited `stock_batch.expiry_corrected`): the expiry is batch master data, not a stock movement.
- **`products.location`** is free text for shops without bins; bins stay the warehouse feature (counts per bin, put-away), shown on the sheet for reference only.

## Closing and correcting shifts from the back office (2026-10-16)
- **A shift belongs to the device that opened it**; a till re-enrolled after a reinstall is a new device and cannot close the old one, so `ShiftService::closeFromOffice` closes it like a till would (expected, count, over/short; posted by AutoPoster as usual). Vault shifts are refused: the cash chain decides those.
- **Counts are corrected, never edited:** `shift_count_corrections` keeps before/after, reason and person; each posts the difference once (`gl_postings` source `shift_correction`) between `cash_till` and `cash_over_short`. Lists show the latest corrected figure with the original on hover.
- **Permission `cash.setup`** at the shift's branch (Branch Manager and above), not the teller's own.

## Names then and now; receipt copies (2026-10-16)
- **Snapshots stay; renames are a hint and a history, not longer names** (owner: an account renamed five times must not make every record long). `asPerson()` (TextColumn/TextEntry) on the 31 person columns that keep the account id adds an icon and a tooltip with today's name (`People::renamedTo`); prints show the snapshot only. `People::history` reads the `user.updated` audit rows (name, username) for the user's **Name history**.
- **Receipt copies are marked and audited:** a duplicate receipt is a classic refund-fraud tool, so the copy says COPY with the reprinting person and time, and `sale.receipt_reprinted` is logged on each view.
- **Till: direct print is the default button**; a browser cannot print without its dialog, so direct printing needs the desktop app (or Chrome `--kiosk-printing`).

## Named computers (2026-10-16)
- **A lasting browser ID instead of MAC/hostname** (impossible from a browser): `TrackComputer` (persistent panel middleware) sets an encrypted, HttpOnly `ses_computer` cookie (5 years) and keeps `computers` (per tenant, at most one write per computer per 5 minutes, telemetry like `devices.last_seen_at`). Naming is audited (`computer.named`). The key goes into `audit_events.client`, so "which computer" survives renaming.
- **Desktop app in the back office:** a Tauri initialization script sets an unencrypted `ses_client` cookie with name/MAC/LAN address (excluded from cookie encryption), since Livewire requests cannot carry the till's header.
- **Location is a link, not a lookup:** the system never sends addresses to a third party; the administrator opens ipinfo.io for one address when needed.
- **Migration order matters:** the `client` column (`2026_11_06_100003`) runs before migrations that write audit rows (`2026_11_07_100001` pharmacy units), or an update straight to this release would stop.

## Which computer did what; pharmacy roles (2026-10-16)
- **Trust only a proxy on this machine** (`trustProxies(at: 127.0.0.1, ::1)`): Caddy forwards the visitor's address; a request straight from elsewhere cannot fake it.
- **`audit_events.client` (jsonb, not hashed, like `ip`)** from `ClientInfo`: browser and system from the User-Agent; computer name, MAC and LAN address only from the desktop till's `X-SES-Client` header (Tauri `client_info`). Validated and shown as "what the computer reports", not proof. Browsers cannot reveal MAC or hostname, so none is attempted.
- **Back-office sign-ins** (Laravel `Login`, `Logout`, `Failed` on the web guard) are audit rows `auth.*`; tills already had `pos.login`. Devices keep `last_ip` and `last_client`.
- **Clinic roles are not dispensers:** only pharmacist roles hold `pharmacy.dispense` (Ghana: dispensing of POM by a pharmacist). Doctors, PAs, nurses, midwives and lab technicians get `pharmacy.patients`.

## SKUs without the "SKU" prefix (2026-10-15)
- **Shared products: plain numbers from `CatalogService::SHARED_SKU_FROM` + 1 (100001)**, series `SHARED` in `document_sequences`. Six digits without a leading zero, so Excel keeps them intact. Industry products keep `<CODE>-000123`.
- **System SKUs follow a move** (`CatalogService::systemSku`): moving to another industry re-numbers a system-given SKU in the new series. This relaxes "the SKU never changes" for system codes only; receipts keep the SKU they printed (sale lines store it), stock and prices are by product id. Typed codes from an old system never change.
- **Backfill as a migration** (`2026_11_08_100001`): `SKU-000123` → `100123` when shared and free, else the next number of the product's series; the old `SKU` sequence becomes `SHARED`. Through `Recorder` (audit + outbox) so branch servers follow.

## Import industry, other AI services, receipt credit (2026-10-15)
- **Industry imports ask, never guess:** `Importer::industryScoped()` (products). The page shows *For which industry?* (defaulting to the industry chosen at the top, else empty) and refuses Check/Import without it; the domain refuses new products without a choice once licensed industries exist (calls from code pass `industry`). An `industry` column (name, code, module key or a name prefix; "shared") overrides per row and is the only way an import moves an existing product. `CatalogService::moveToIndustry` + a products bulk action repair earlier imports; SKUs never change.
- **Other AI services through one OpenAI-compatible provider** (`OpenAiCompatibleProvider`, presets in `config/ai.php`): Gemini (OpenAI endpoint), Groq, OpenRouter, Mistral, OpenAI, or a custom `/v1` address. Key in `.env` like Claude's. Cost logged as 0 (free plans, unknown prices), so the budget gate stays Claude's; masking follows `isCloud()`. PDFs are read by Claude only.
- **Receipt credit** (`Branding::receiptCredit`): two short lines (fit 58 mm) from `config('brand.*')`, so a reseller's own vendor and phone show instead; empty with white label.

## Back-office clarity styles (2026-10-15)
- **A static stylesheet** (`public/css/seslabs/admin.css`, linked by a HEAD_END render hook with a file-time version) instead of a compiled Filament theme: no build step on servers, and it rides on Filament's own classes (`fi-active`) and colour variables (`--primary-*`), so the brand colour follows Company → Branding.
- **Covers** the active sidebar item, its group heading, active tabs and every native file input (`::file-selector-button`).

## Imports in batches (2026-10-15)
- **Why:** `AuditLog::record` locks the tenant's chain head (`lockForUpdate`) until commit, so one transaction around a whole import serialised every other write in the company (sales from tills, settings, the audit line every export writes) for the import's length. Requests then waited past Caddy's 300 s; PHP's `max_execution_time` does not count time spent waiting, so nothing stopped them.
- **Now:** `ImportService::BATCH` (50) rows per transaction (a few seconds of lock). Check: each batch undone. Import, all or nothing: a full check pass first, then the import pass; rows that fail only in the second pass (data changed in between) are reported, not imported. With *skip rows with errors* a single pass.
- **One transaction stays** for importers whose rows build one document (`inBatches() = false`: opening balances, stock adjustments).

## Stock left on the till (2026-10-15)
- **Setting `pos.show_stock`, off by default**, sent in the till's bootstrap. Off now also hides the search list's "in stock" figure, so the choice is the shop's.
- **Worked out on the till** (`stock.ts`): the catalog's `on_hand` for the till's warehouse, less the cart and queued (unsent or refused) sales, in base units through each unit's factor. Sent sales are already in the server's figure, which the till re-reads on every `stock.changed` event; offline it counts only this till's sales. No new API or polling.

## Industry units (2026-10-15)
- **`IndustryUnits::UNITS` per module**, added by `ModuleService::setStatus` when the module is enabled and once by migration `2026_11_07_100001` for tenants already running it. Starter data like `TenantBaseline`, but added to a non-empty list: only codes and names the tenant does not have, so renamed or deleted-and-recreated units are respected. Written through `Recorder` as the system actor (audit + outbox, reaches branch servers).
- **Imports match units by code or name** (`Importer::unitId`): code, name, singular of a plural, then a name starting with what was typed (3+ letters, `Cont.` → Container).

## Imports: time limit and barcodes through Excel (2026-10-15)
- **Imports run up to 30 minutes per request** (`set_time_limit(1800)`, as the go-live and backup pages). Measured about 40 ms a row; PHP-FPM's 30 s stopped lists over roughly 700 rows. Caddy's 300 s read timeout still caps one request (some 7,000 rows); a queued import is the next step if larger files are needed.
- **Excel is the default download** for templates and current data: `XlsxWriter` writes digit strings of 12+ digits, and any with a leading zero, as text.
- **CSV cells** `0…` and 12+ digit numbers are written `="…"` (Excel keeps them as text); `CsvFile::unformula` reads them back everywhere.
- **Restoring zeros only with proof:** a 7- or 11-digit code becomes EAN-8 / UPC-A only when the padded code's GS1 check digit is right. A 12-digit code stays as it is (a valid UPC-A, which is also how scanners send it). Shortened scientific numbers are refused, never guessed.

## Desktop till start-up and build PC recovery (2026-10-15)
- **Start on the local set-up page, not the server.** The page checks `<server>/up` (no-cors, 8 s) and opens the till when it answers. `till.json` gains `verified` (the server answered at least once); a verified server opens even when unreachable, so offline selling is unchanged. A never-verified one stays on the set-up page. *Use this address anyway* saves without the check, for a server not yet switched on.
- **Uninstall keeps settings** (Tauri's default; `%APPDATA%\app.seslabs.till` and `%LOCALAPPDATA%\app.seslabs.till`). Kept on purpose: the WebView folder holds unsent offline sales. The manual says how to clear both.
- **`Cargo.lock` committed** so local and CI builds of the till use the same Rust libraries.
- **Client pack stays out of git** (client names, prices, payment details). Its generator moved from a temporary folder to `client-pack/generator/`, backed up with `.local-secrets/` (two copies). The build-PC guide lists what cannot be downloaded again.

## Only what the business runs is offered (2026-10-14)
- **Same rule as the menus:** `ModuleService::enabledAnywhere`, which follows the industry chosen at the top, decides industry roles (`RoleCatalog::MODULE_ROLES`), settings sections, message templates and device kinds (`Device::kindsFor`, checked again in `DeviceService`). HR roles follow the licence (`FEATURE_ROLES`).
- **Hidden, never deleted:** a role already held stays visible; hidden settings keep their values (the save skips fields that were not shown); templates stay stored and come back with the module.
- **The kiosk kind is withdrawn** until self-checkout is built (feature flags stay off until built). The key remains in `Device::KINDS` for labels only.

## Shared server option (2026-10-14)
- **Separate copies, not several companies in one copy.** The app can hold several companies, but one copy shares one licence (limits are per installation), one backup and restore, one update and one database. One client's restore or fault would then reach the others. Each copy has its own `installation_id`, so licences stay separate even on one machine.
- **Isolation by Unix user:** each copy runs PHP, cron and Reverb as its own system user, with `.env` readable only by that group and private storage closed to others. Code stays world-readable because it is not secret. Caddy reaches each pool through a socket owned by `caddy`, and is not added to the copies' groups, so it cannot read their `.env`.
- **The standard copy is unchanged** (www-data, PHP's default pool, port 8080, database `erp`), so existing servers update as before; only the Caddyfile is split into an importing main file and a site file.
- **Domain required** for a shared copy: each client needs its own name for its certificate and for its tills.
- **Sizing:** about 3 small clients per 12 GB server, with `pm = ondemand` so idle clients cost little memory; the slow-pages list tells when a client should move out.

## Applying the speed suggestions (2026-10-13)
- **"Background workers":** the app has no Laravel queue jobs (store pushes, messages and webhooks run in the `erp:relay` loop; posting and reports on the scheduler), so no worker was missing. The real lag was posting every 5 minutes; it is now every minute. Laravel's queue stays unused.
- **Slow pages are measured where they happen:** a terminable middleware (a singleton, so `terminate()` sees `handle()`'s numbers) counts queries with one `DB::listen` per process and writes after the answer is sent. Paths only (route URI, or the Livewire screen name), never query strings, so no searches or personal data are logged. Threshold `ERP_SLOW_REQUEST_MS`.
- **The OPcache check runs only from the web server:** the CLI has OPcache off on purpose, so `erp:health` skips it.
- **Updates = re-running the installer**, which already did everything except the backup; that is now its first step on an existing installation. No separate update script to maintain.
- **Remaining till lint warnings are deliberate:** data-loading effects (`set-state-in-effect`) and date reads in an event handler or on render.

## Speed and clean-up (2026-10-13)
- **Where the time went:** on a warm page, the database work per back-office page is small (6–15 queries, measured with a probe). The cost was PHP setup (no OPcache on Windows, no Filament component cache) and, as data grows, sequential scans: PostgreSQL does not index foreign keys, and `tenant_id`, used by every global scope, was unindexed on 61 tables.
- **Indexes are found, not listed:** the migration creates an index for every single-column foreign key that no index starts with. `DatabaseIndexesTest` fails on any future one, so new migrations must add `->index()` (or a composite starting with the column).
- **OPcache `validate_timestamps=1, revalidate_freq=60`** rather than 0. Updates are done by hand (Chapter 12.4) without always restarting PHP, so a cache that never checks files would serve old code after an update. One check a minute costs almost nothing.
- **Lazy-loading probe:** a full test run with `preventLazyLoading` logging found only 7 places (fixed). No blanket `Model::shouldBeStrict()`, because single-record lazy loads in actions are harmless and strict mode would break them.
- **Not changed:** per-request memoisation of the industry and module checks (1–2 queries a page, not worth the stale-state risk in tests); response caching of back-office pages (per-user permissions make it unsafe).

## Industry menus, refused saves, system SKUs (2026-10-13)
- **One switch for module screens:** `ModuleService::enabledAnywhere` narrows to the chosen industry's branches. Every module screen and field already asks it, so the menus, product form sections and reports follow the industry switcher together. Pharmacy screens now ask it too.
- **`Halt` stops quietly everywhere:** a `Livewire\on('exception')` hook swallows Filament's `Halt` after `Erp::run` has shown *Not saved*. That covers custom-page methods, which Filament does not wrap, without touching each page.
- **SKUs are generated** (owner: "All SKUs should be auto generated to avoid duplicated"). The format is industry code + six digits, from `document_sequences` (node `catalog`), skipping codes already taken; products are HQ master data, so one sequence is enough.
  - An SKU never changes after creation.
  - Exceptions: imports keep codes from a previous system (their prices and stock rows match on them), fashion variants keep their style-size-colour SKUs, and tests may pass fixed SKUs to the service.

## Separate books per company (2026-10-13)
- **Default = separate books per industry** (owner, 2026-10-13: "make separate books per industry the default option"). Setting `finance.separate_books` is on by default.
  - `IndustryService::ensureCompany` creates the industry's legal entity on first use, named "{company} – {industry}", plus a primary entity if none exists.
  - `Settings::set` calls `applyBooksChoice` when the setting is switched.
  - Running installations got the setting stored as off (a migration, not a seeder), so nobody's books split mid-year without a decision. A single-industry client may prefer *off* to avoid an empty head office company; the first-setup guide says so.
- **The choice per industry is its legal entity.** With none, the industry is a profit centre in one set of books. With one, its branches move to that company: `branches.legal_entity_id` follows the industry, so receipts, E-VAT and books all change together. No separate setting can disagree with it.
- **A journal line's company = its branch's legal entity, else the primary**, stamped at posting like the industry.
  - Lines from before any entity existed count as the primary's (report filters and the backfill).
  - A manual line without a branch may name its company.
- **Intercompany is automatic and pairwise.** `GeneralLedger::post` nets each entity's lines. Unbalanced entities are paired debtor-to-creditor on one control account (`intercompany`, 1250), with `party_type = legal_entity`, so the account cannot be posted by hand. Each pair's two sides cancel in the consolidated view, and `GlCheck` proves both per-entry-per-entity balance and pair agreement.
- **Transfer receipts credit the sender's in-transit** (AutoPoster), which turns a cross-company transfer into intercompany automatically and fixes in-transit drifting between industries.
- **Fiscal periods, numbering and the chart of accounts stay shared** across the group (one database, one accountant). E-VAT sends the selling company's TIN; the GRA API key must be authorised for each TIN, and separate keys per company are left until a client needs them.
- **Changing an industry's company mid-year** is allowed but documented as a start-of-year step; opening balances move by journal.

## Industries, part C: accounts by industry (2026-10-13)
- **Owner answers:**
  - profit centres first (one set of books, one TIN), separate books per industry later as their own phase;
  - head office costs unshared by default, with sharing by sales as an option;
  - stock moved between industries shows in each industry's books at cost.
- **Industry is stamped on the journal line** (`industry_id`, from the branch at posting time) instead of joined through the branch.
  - Posted history never moves when a branch changes industry, and an allocation line can carry an industry without a branch.
  - The one-time backfill lifts the append-only trigger for a single UPDATE that only adds the tag; no amount, account or date changes.
- **Sharing basis = the month's income per industry** in the ledger (not till receipts), so invoices and online sales count too.
  - Largest-remainder rounding makes the shares sum exactly.
  - It is a separate journal kind, `allocation`, tagged `ho_share:YYYY-MM`, so it is excluded from its own basis and posted once a month. It is reversible like a manual journal.
- **Balance sheet by industry is indicative only.** Cash, receivables, payables and in-transit balances are often company-level, so the page says it does not balance on its own.
- **Separate legal entities** (own TIN, VAT return, due-to/due-from) remain open; `industries.legal_entity_id` is already in place for them.

## Industries, part B: stock requests (2026-10-13)
- **A request is the only way across industries.** `TransferService::saveDraft` refuses branches of two different industries unless an approved `StockRequest` is passed. It also refuses any line whose product belongs to a third industry on either side, so separate catalogues hold even through head office. Company-level branches trade freely.
- **Both sides approve, in order:** the asking side first (a holder of `stock.request.approve` at the asking warehouse, not the requester: maker-checker), then the supplier. Rejection is open to the supplier at any stage, and to the asking side's approver at its own stage.
- **Requests use the asker's catalogue**; the supplier maps each line to its own product when sending.
  - Transfer lines carry `to_product_id`. Receipt posts the mapped product, one base unit for one base unit (the item is the same; only the catalogue entry differs), at the sender's average cost.
  - Batches are recreated on the receiving product with the same number and expiry (`StockBatches::ensure`).
  - Serial-numbered items are not mapped. Within an industry they go by a normal transfer that names the serials.
- **At cost only for now.** Separate books (due-to/due-from between industries) come with part C.
- **Sending = creating and dispatching the transfer** in one step, so a request never sits as a forgotten draft; receiving the transfer closes the request.

## Industries, part A (2026-10-12)
- **Owner answers:**
  - one industry per branch; an industry has many branches; head office or a central warehouse may be company-level;
  - fully separate catalogues;
  - books chosen per installation (part C);
  - cross-industry transfers at cost, with both sides approving (part B).
- **Structure:**
  - `industries` sits between the tenant and its branches (`branches.industry_id`, nullable = company-level).
  - It is created implicitly when an industry module is first switched on for a branch (`IndustryService::ensureFor`), so the setup wizard and existing flows need no new step.
  - "Industry module" means `kind: industry` and not `addon` (Distribution is an add-on).
- **Access:** the new scope `industry` sits between legal entity and branch in the scope path, so industry managers are ordinary grants. `branchIds()` expands an industry grant to its branches.
- **The switcher narrows, never widens:**
  - the session choice intersects with what the person may see, inside `Erp::branchIds` (the one function about 40 screens already use);
  - options are only industries the person reaches;
  - an invalid stored choice falls back to all.
- **Catalogue separation by an `industry_id` on products and price lists**, null = shared:
  - existing data stays sold everywhere until moved, so there is no forced data migration;
  - tills receive their branch industry's items plus shared ones;
  - customers and suppliers stay company-wide (a customer can shop in both industries).
- **Only purchased and installed modules show** (owner, 2026-10-12):
  - "purchased" = in the licence (`LicenseManager::allowsModule`); `ModuleService::licensed()` feeds the wizard, the Modules screen and the industry module picker;
  - "installed" = enabled at a branch; `Industry::inUse()` (licensed and installed) feeds the switcher and dashboards, `Industry::licensed()` the branch, product, price-list and access pickers;
  - `ModuleService::enabledAnywhere` also requires the licence, so every module screen gated on it disappears after a downgrade, with no data deleted;
  - a licence without a module list (development, before activation) covers every module.

## Cash control: vaults and the Teller → Cashier → Income Controller chain (2026-10-12)
- **Owner answers:**
  - a vault is a cash tray with its own float, one per till per shift (shifts configurable, default Morning/Afternoon);
  - blind counts at every step;
  - the Cashier does not sell;
  - differences are flagged, explained and approved, and a shortage can be charged to staff;
  - the Income Controller records and reconciles the bank deposit;
  - cash chain first, industries after.
- **Optional per company** (setting `cash.vaults`, off by default): a one-PC shop keeps the simple "count at close". Off, nothing changes; on, a till opens only on an issued vault.
- **Blind recount, not a hidden comparison:** a count that differs from the previous person's is not accepted the first time. The counter is asked to recount without seeing either figure, and the second count stands.
  - The vault's recount is remembered in the row (`cashier_recounts`). The handover's is held by the Income Control page, a deliberate simplification: the controller is the last step.
  - The teller's close never reveals the expected figure on a vault (so cash cannot be adjusted before the Cashier counts it), offline included.
- **Accountability follows the verified count:**
  - the teller's difference is the Cashier's count minus the system's expected cash (the teller's own count is kept for the reconciliation);
  - the Cashier's difference is the Income Controller's count minus what the Cashier declared.
- **Money in the books moves in steps** (`cash_movements`, append-only, one GL entry each):
  - office → till (float) → *Cash with cashiers* → office → bank;
  - differences park in *Cash differences awaiting approval* until decided, so an undecided difference is visible on the balance sheet.
  - A staff charge reuses staff loans (kind `shortage`, paid from the differences account), so payroll recovers it with no new mechanism.
- **Roles:**
  - the old "Cashier" (sells) is renamed **Teller** by migration (key and name), so existing grants and tests keep their meaning;
  - the new **Cashier** and **Income Controller** have no `pos.access` (segregation of duties);
  - branch managers set up vaults but do not handle the chain.

## Granting roles vs the licence (2026-10-12)
- **The grant rule:** "the granter must hold every permission of the role" is checked against the granter's roles, ignoring licence switches (`Authorizer::holds`).
- **Use is separate:** what anyone can actually use stays licence-filtered (`allows`). A role granted while HR is unlicensed gives HR rights only once HR is licensed.
- **Why:** built-in roles carry cross-cutting permissions (e.g. "request leave" in nearly every role). Without this, granting most roles was impossible on any licence without HR.

## Licence signing key (2026-10-12)
- **Owner:** "create the real key now" (rather than a test-only route) when the first test PC needed a licence.
- **Key and storage:**
  - Key `syn-2026-1` (Ed25519); public half committed in `config/license.php`.
  - Private half in the git-ignored `.local-secrets/` on the development PC, with an offline copy (USB in a safe) to be made by the owner.
  - It moves to the licence server when that is set up.
- **Development keys** remain accepted only in non-release builds (`LICENSE_DEV_PUBLIC_KEY`), as before.

## Ubuntu server: Caddy + HTTPS always (2026-10-12)
- **Owner:** "do the same for the Ubuntu installer".
- **Caddy replaces nginx and certbot on Ubuntu too.**
  - One web server and one Caddyfile shape on both platforms, so one guide and one set of CI checks.
  - It gives a local certificate authority for servers without a domain, with short-lived certificates renewed automatically (nginx would have needed our own openssl CA plus a renewal timer), and Let's Encrypt with renewal built in.
  - Installed from Caddy's signed apt repository, not a downloaded binary.
- **PHP stays PHP-FPM over its unix socket.** The `caddy` user joins `www-data` for socket access.
- **Admin API off.** Changes are applied with `systemctl restart caddy`. The packaged `reload` needs the admin endpoint, and leaving that on localhost would let any local account reconfigure the web server.
- **The script switches on `ufw`** (SSH on the port `sshd -T` reports, plus 80 and 443). Before, the script opened nothing, but Reverb listened on 0.0.0.0:8080; it is now loopback-only.
- **Updates retire nginx** only when it served nothing but our site. Otherwise the script stops rather than take ports another site uses.
- **The Docker image keeps nginx inside the container** and expects the host's HTTPS proxy in front; it is unchanged.

## Windows server: Caddy + PHP FastCGI + HTTPS (2026-10-12)
- **Owner:** yes to replacing `php artisan serve` over http before the penetration test, so the firm is not paid to report something we already know.
- **Caddy over IIS or nginx for Windows.**
  - It is one checksum-verified binary with no Windows features to enable.
  - It provides automatic HTTPS: Let's Encrypt for an internet name, and its own local certificate authority on a shop network.
  - nginx's Windows build is not meant for production; IIS needs features installed and its own certificate handling.
- **PHP runs as php-cgi FastCGI workers:**
  - 4 by default, `-Workers`;
  - each on 127.0.0.1:900x, load-balanced least-connections;
  - each in a cmd loop with `PHP_FCGI_MAX_REQUESTS=0`, because Windows php-cgi cannot manage its own children and otherwise exits after 500 requests.
- **HTTPS on the shop network is required, not optional.** Browsers only give the till its signing key, offline PIN check, service worker and install on a secure origin. Until now each device needed a Chrome flag; now each device trusts the server's certificate authority once.
  - Hardening: names on the certificate authority say which server it belongs to, and its key folder is readable by Administrators and SYSTEM only.
  - Uninstall removes it from the trusted list.
  - The certificate covers the IP address and the computer name at install time; a new address means re-running the installer and re-trusting.
- **Minimal attack surface:**
  - Only 80 and 443 are open. Port 80 redirects, and serves only `/ca.crt` on a shop network.
  - Caddy's admin API is off; the `Server` header is removed.
  - Hidden paths give 404.
  - Reverb and PHP listen on loopback.
- **Live updates go through the same origin** (`/app` proxied to Reverb), so no extra port is open. The server publishes to Reverb on loopback over http (`REVERB_PUBLISH_*`), so PHP never has to trust the local certificate authority. The bootstrap hands out only the public client address.
- **Updates migrate in place:** re-running the installer moves an http install to https and retires the old task and firewall rule. Devices then need the one-time trust (4.9).

## Penetration test pack (2026-10-12)
- **Owner answers:**
  - environment: a test machine at the SyncLytics office (not hosted);
  - test type: grey box (test sign-ins, no source code);
  - firms: quotes from Ghana-based and international firms;
  - testers: certified testers required.
- **We prepare, the owner contracts.** The firm must be independent, so we do not test ourselves in its place. We make its paid days count instead:
  - a precise scope;
  - one sign-in per role, because role-to-role and company-to-company access are the highest-value targets in multi-tenant business software;
  - a ready test machine.
- **The test copy is built by a command, not by hand:**
  - It refuses any installation that already has a company, so it can never run where real data is.
  - It is one database transaction: a wrong licence key leaves the installation empty and the command can be re-run.
  - It creates a second company only so that isolation can be attacked.
  - Secrets go to one private file (0600), never the screen, ready for an encrypted hand-over.
- **Severity drives the pilot:** Critical and High findings block it until they are retested, with deadlines of 72 hours and 14 days. Medium needs a dated plan. Every fix starts with a test that performs the attack, as in the rest of the codebase.

## Product name and branding (2026-10-31)
- **Company names (owner, 2026-10-12):** inside the product (licence messages, installer and till Publisher and copyright, guide cover) the publisher stays **SyncLytics** (`BRAND_VENDOR`). Contracts, proposals and invoices use the legal name **SyncLytics Enterprise Systems**, never "SyncLytics Ltd".
- **Product and publisher are separate (2026-10-09 owner clarification):** the owner wanted a product name that is not the company name, not to hide the company. Industry practice (Microsoft Teams / Microsoft Corporation, QuickBooks / Intuit) is the product name on the product and the company as publisher and licensor. So **SES Labs** is on every screen, receipt, icon and "Powered by"; **SyncLytics** is the publisher: licence messages ("Contact SyncLytics to renew"), Windows "Publisher" and copyright for the desktop till and the server installer, and "Published by" on the guide cover. It is one setting (`BRAND_VENDOR`, `brand.json` `company`), so a white-label reseller can replace it. The company's own Synclytics logos are not product artwork and stay out of the repo.
- **Owner answers:** the product must not carry the company name. After a first proposal (Ervanta, from the owner's shortlist) the owner chose **SES Labs**, tagline **"Engineering Solutions. Empowering Businesses."** (2026-10-31). A trademark and domain check is the owner's. Branding: **licence-controlled white-label** — client brand first with "Powered by SES Labs", removable by the licence feature `white_label`. Folder, service and package names use the space-free `SESLabs` / `seslabs` / `ses-labs`.
- **The name is one setting** (`config/brand.php`, `BRAND_NAME`/`BRAND_VENDOR`/`BRAND_WEBSITE`) and one artwork folder (`branding/product`) driving every generated asset (`npm run brand`), so a later rename is cheap. Installers take the name as a parameter (`/DBrand`, `-Brand`, `SLUG`). Protocol and data identifiers are deliberately unbranded or kept: webhook headers became neutral `X-Webhook-*`; the till's IndexedDB name stays `synclytics-till` (renaming strands offline queues), `.synbak`/`SYNBAK1` and `SYN1-`/`SYNREQ-` are formats; old till export files are still accepted; backups are found by their `.synbak` extension, not a name prefix, and pruned newest-first by the date stamp in the name (an alphabetical sort would have deleted the newest backup right after a rename).
- **Client brand assets live in the database** (`brand_assets`, base64, re-encoded to ≤ 1200 px / 512 px icon, ≤ 700 KB) instead of files, so they replicate to branch servers (sync group `org`) and are in every backup with no file sync; removal empties the row (replicates as a change). Served by `/brand/{slug}/{kind}?v=<sha>` (public — they print on receipts; immutable cache; `nosniff`; SVG under a `default-src 'none'; sandbox` policy). SVGs are cleaned on upload (no DOCTYPE/entities, scripts, foreignObject, event handlers, outside or javascript references, @import); rasters are decoded and re-encoded (metadata dropped) with GD.
- **Where the brand shows:** Filament brand logo/dark logo/favicon/primary colour per signed-in company (closures; a light plate behind the normal logo in dark mode when there is no dark logo; monogram + name until there is a logo); the sign-in page shows the client brand only on a single-company server; tills get `brand` in the bootstrap (icon, accent bar, receipt logo — rasterised in the till with Floyd–Steinberg dithering to ≤ 384 dots and sent as ESC/POS `GS v 0`, cached in IndexedDB for offline); prints embed the logo as a data URI (no network), Dompdf exports raster logos only; the online shop uses the logo (light/dark), icon and the colour as its accent only when it keeps 4.5:1 contrast. Brand colour must be `#RRGGBB`; text colour on it is chosen by WCAG contrast.
- **White-label is explicit:** `features: null` (all features) does not remove "Powered by"; only a licence that lists `white_label` does.

## Phase 14 — Pilot and launch (2026-10-30)
- **Owner answers:** migration from Excel/CSV, QuickBooks, another till system, or starting fresh — all four; training: cashier quick card, role guides, practice mode, video scripts — all four; cut-over: all three styles available, parallel run the default; pilot: all three styles available, one shop with support on call the default.
- **Migration reuses the import engine** (check first, all-or-nothing, audit) instead of a separate tool: QuickBooks/other-POS support is a column-alias preset plus row tidying (`ImportSources`), so a new source system is a table entry, not code. Balances go through the sub-ledger services (customer/supplier openings, loyalty "opening" entries, stored values with `*_opening` documents) and are posted against `opening_equity`, which must end at zero — that tie-out is the go-live test. The opening trial balance is one journal (`Importer::finish` hook), loadable once (reverse to reload); control-account lines are skipped rather than refused so a QuickBooks trial balance loads as exported.
- **The go-live plan is data, not settings** (`go_live_plans`, one per company): the checklist is computed from the data each time (it cannot drift), with hand ticks only for what the system cannot see (devices tested, staff trained). Going live needs a backup taken that day; open required steps need a recorded reason. Rolling back records the decision; restoring the go-live backup stays a technician's action (Chapter 12.3), after exporting what happened since.
- **Parallel run:** our day totals are computed from posted sales in the company's time zone; a day is clean within 1.00 or with an explanation; three clean days turn the step green.
- **Practice company = a separate tenant** (`tenants.is_practice`, `practice_of`) on the same server rather than a "training mode" flag on sales: its books, stock and numbering can never mix with the real ones, and every screen works unchanged. Copied: branches/tills, enabled modules, settings (except E-VAT, AI, messaging, channels, licence), products, prices, main-store stock at average cost; customers are made up. Staff logins copy the password hash, PIN hash and two-step secret (same person, same credentials; e-mail `+practice` because e-mail is unique); grants are copied by role key and branch code. One guard each in `FiscalService::mode` (off), `Messenger::deliver` (status `practice`), `WebhookDispatcher` (no deliveries) and `ChannelSync` (no pushes). One active practice company per company; archiving deactivates its logins (ledgers are never deleted).
- **Problem reports need no permission** (they change no business data; IT Admin can report too); reading and closing need the technical `support.view`. Reports are e-mailed directly (not through customer messaging), so a practice company's reports still reach support. Context = page, browser, versions and the server's last error lines from the past day (shortened) — no request bodies.
- **Pilot report:** the scheduler checks every 15 minutes and sends once a day at the plan's time, during the parallel run and the first 60 days live. New permission `golive.manage` (Owner, General Manager); Core 0.14.0; `config('erp.version')` 0.25.0; env `ERP_SUPPORT_EMAIL`.
- **Training material** is Markdown in `docs/training`, built to PDFs like the installation guide; the cashier card is a two-column single sheet. Video scripts rather than videos (the owner records them in the practice company).

## Phase 13 — Hardening (2026-10-29)
- **Owner answers:** backups to all four destinations (USB/second drive, S3-compatible, Google Drive, SFTP); Windows installer, Docker Compose and an Ubuntu script; build the desktop till now; all three E-VAT modes for the developer to choose.
- **Backups are built in, not scripts:** one encrypted file (pg_dump custom format + .env + private files + manifest with row counts) per run; passphrase in `.env` and on paper; destinations are node-local with encrypted credentials; S3 by our own SigV4 signing (verified against AWS's published example) instead of the AWS SDK; SFTP with phpseclib; Google Drive by REST with the client's own OAuth app. The restore drill uses separate `psql` sessions and a scratch database so the live connection is never touched; without CREATEDB it reports "not run" rather than failing.
- **E-VAT** is a pluggable adapter; the GRA payload follows the usual E-VAT structure but must be confirmed in GRA's sandbox (GRA gives the spec to onboarded taxpayers). Realtime tries inline with a short timeout so the receipt can carry the code; otherwise the relay sends it.
- **Installers automate the manual chapters** (same steps, same choices), so the guide stays the reference; Windows keeps `artisan serve` + Task Scheduler (as Chapter 4) rather than a new web server; PostgreSQL from EDB's binaries ZIP registered as a service (no installer UI).
- **Desktop till = a window on the server's till** plus hardware commands; navigation is restricted to the configured server, so the bridge cannot be reached from other sites. ESC/POS is generated in the PWA (tested in Vitest) and sent raw.
- **Security headers** without a full CSP for the back office (Filament/Livewire inline scripts); frame-ancestors/object-src/base-uri/form-action locked.

## Phase 12 — Reporting, notifications, integrations (2026-10-28)
- **Owner answers:** build all four SMS options (Hubtel, Arkesel, mNotify, generic webhook) for the client to choose; any SMTP server for e-mail; WhatsApp Business built but off until keys; public API with scoped keys plus QuickBooks, Xero and Sage exports.
- **Provider credentials** are per server, encrypted with that server's key and never synced or shown; templates (wording) are company data synced from head office. E-mail credentials stay in `.env` (Laravel mail), like other secrets.
- **One message log** for every channel, retried with back-off; "not configured" is logged rather than dropped so the business sees what would have gone out.
- **Customer messages a business might not want sent automatically start off** (invoice e-mail, payment SMS); receipts are only sent on request; booking/appointment messages keep their existing behaviour.
- **Approvals in the bell** go to holders of the approving permission for that branch, never the submitter.
- **Report builder over fixed datasets** (SQL in code, never from users), each behind its permission; branch grants filtered; scheduled reports run as their owner.
- **Excel without a library:** a small writer/reader (zip + XML) instead of a large dependency.
- **API keys act as a person** (service user) on top of scopes, so the API never exceeds back-office access and reuses RBAC; tokens are Sanctum (hashed), shown once; webhooks carry one event id across retries and an HMAC signature with a timestamp.
- **Accounting exports** are journal-line files (one journal per entry) for an accountant using another program; accounts are matched by code.

## Phase 11 — Insights and AI (2026-10-27)
- **Owner answers:** no cloud AI for now; if cloud is used, names masked and personal data local; copilot for managers and up; all four extras.
- **Classical first:** forecasts, stock health, customer, pricing, cash-flow and loss-prevention analytics are plain arithmetic on the node — work offline, cost nothing, need no model. Alerts are node-local (recomputed where they run), not synced.
- **Forecast model:** deliberately simple and explainable (weighted recent level × weekday × payday × holiday), shrunk towards neutral factors, rather than a black box; 12 weeks of history.
- **Loss prevention:** each cashier compared with the others excluding themselves; a flag needs ≥3 events, ≥2× peers and z ≥ 2, so one refund never flags anyone. The score is "look here", not proof — wording on screen says so. Till line voids and no-sale drawer opens are not captured yet.
- **AI governance:** one gateway; provider off/ollama/claude (default off); Claude needs a key in `.env` and a budget > 0 (default 0); every call logged with the masked prompt; the AI reads through fixed read-only report functions (never SQL) with the person's own permissions; it never posts — invoice scans pre-fill a form, descriptions are drafts.
- **Privacy:** masking of names (from tool results), phones and e-mails both ways; with "personal data local" on, a cloud conversation that needs customer/staff details continues on the local model, or shows the tables without AI wording.
- **Local models:** defaults `qwen2.5:7b` (tools) and `qwen2.5vl:7b` (invoice photos); PDFs only with Claude.
- **Company-wide figures** (cash, cash flow, customers, margins, supplier balances) need a company-wide grant; branch grants see their branches' sales and stock only.

## Themes (2026-10-24)
- **Owner request:** System, Dark and Light for the whole app.
- Back office: Filament's built-in switcher (profile menu; per browser). Custom pages use `currentColor` mixes instead of fixed black borders so they read in both.
- Till app (all screens: till, handheld, kitchen): `<html data-theme>` with light tokens on `:root`, dark tokens under `[data-theme=dark]` and `prefers-color-scheme: dark` unless `[data-theme=light]`; choice in `localStorage`, applied before first paint; picker at the bottom left. The leftover Vite starter stylesheet was replaced with a small base.
- Online shop: the same three choices in the footer (per visitor's browser).
- Printed documents, receipts and PDFs stay black on white.

## Moving products and folded line details (2026-10-19)
- **Moving products changes one field only.** `moveProducts` sets the category, brand or tax group and saves through the recorder (audit + outbox), instead of a full `saveProduct`. A full re-save re-checked every rule, so one product made before a newer rule (e.g. a medicine without batches) stopped the whole move. Ids are collected first and loaded in chunks of 200: paging a query by offset while moving its rows out of it skips rows.
- **Optional line fields fold away.** `Fields::more()` puts a line's optional extras under a collapsed *More details* section that opens by itself when one of them holds a value. Serial / IMEI is shown only when the chosen product is serial-numbered (`Fields::serialised`), or when serials are already filled. Fields that are needed (product, change, quantity, batch number) stay in view.
- **No development phase names in the app.** Help text describes what a field does for the user, never a build phase.
- **Till sign-ins renew while used.** `EnsureDeviceToken` pushes a till or handheld token's expiry to 12 hours from now on each use (written at most every 15 minutes). Before, 12 hours from sign-in signed cashiers out during long trading days (7:00-22:00). An idle till still ends after 12 hours.
- **An ended sign-in is named, not treated as offline.** A 401 without an error code becomes `signed_out` on the till; a missing session no longer falls into the offline queue's "no offline sign-in" error. The payment screen asks the same cashier for username and PIN (`signInAgain`; another person is refused, since the shift and cart are theirs), saves the new session and offline sign-in, and completes the same sale with the same receipt number.

## Close shift: mobile money and card (2026-10-19)
- **Owner request:** count MoMo too, not only cash. At the close the cashier types what each MoMo merchant wallet (MTN, Telecel, AT) and the card terminal show; empty = not checked. Stored on the shift as `expected_other` / `counted_other` (`{"momo:mtn": minor, "card": minor}`).
- **Blind like the cash:** the till does not show the system's MoMo or card figures before the count. They are shown in the result, on a vault as well, because MoMo and card are not in the tray the cashier counts next.
- **Expected** = MoMo / card on the shift's posted sales and returns (refunds are negative payments), account payments taken at the till and booking deposits (taken minus refunded). A MoMo payment without a network counts as MTN.
- **Not posted to the books:** a cash difference is posted to cash over/short, but a MoMo difference is often timing (a late confirmation) or a fake confirmation SMS. It is shown on Till shifts and the shift report for the MoMo reconciliation to decide.

## Till drawer, vouchers and coupons (2026-10-20)
- **Owner decisions:** the cashier records expenses paid from the drawer, a supervisor approves by PIN above `pos.payout_approval_minor` (default GHS 100); each pay-out is also an expense claim (status paid, paid from *Cash on hand – tills*, approved by the supervisor or "within the till pay-out limit"), so Expenses, budgets and the books are complete. Paper vouchers are counted at close. Cash drops, pay-ins, no-sale logging and a cash-limit alert added.
- **`till_drawer_events`** is append-only (database trigger) and replicated up with sales. Kinds: payout, payin, drop, no_sale, limit_alert. Ids come from the till so offline events replay safely (`drawer` sync type). Expected cash at close = float + cash takings + pay-ins − pay-outs − drops.
- **Pay-out categories** are active operating-expense accounts (6000–6999) that are not control accounts and have no system role (so not salaries, depreciation, cash over/short, loyalty…). Rename or add expense accounts in the chart to change them.
- **Cash drops go to the safe** (*Cash on hand – office and safe*), also with vaults: the vault chain then carries only what stayed in the tray, so the cashier's and income controller's counts are not distorted. Pay-ins come from the safe.
- **A drop always needs a supervisor** (someone else takes the cash); the cashier cannot approve their own pay-out or drop. Offline, the supervisor's PIN is checked on the till against their offline sign-in and the approver's id travels with the event.
- **Cash limit** (`pos.drawer_cash_limit_minor`, 0 = off): the till keeps its own running figure (float + cash takings + drawer movements) and shows a bar; the first time over the limit (until the next drop) supervisors at the branch are notified in the back office.
- **Receipt photos** are reduced on the till (longest side 1280 px, JPEG) and stored privately with expense receipts.
- **Vouchers at close:** the value of gift cards and store credit taken as payment (the paper voucher / credit note is kept with the tray) and the number of sales with a coupon code. Gift cards are sold in the back office, so the till's close has no "sold" line.
- **Not built yet:** expense claims created on a branch server stay there (single-server installs are unaffected); to do before a client with branch servers uses pay-outs: create the claim at head office when the drawer event arrives.
- **Clearing test trading** (`erp:clear-test-trading`) now also clears till drawer events and expense claims (a test pay-out is an expense claim; left behind, it would be posted again once the books are cleared), and expense claim numbers start again.

## Stock Controller role (2026-10-20)
- **Owner request:** someone who works on products and stock without other top-level features. Level 3 (the lowest level that may hold `catalog.manage` and `stock.adjust`). Holds catalog view/manage, stock view, adjust, count, expiry, receive, transfer, request, purchasing view (to receive against orders) and leave requests. Not prices (`pricing.manage` needs level 4), not approvals (adjustments above the limit, counts, disposals stay with a second person), no selling, finance, people or settings. `pos.access` can be added per company if the stock controller also sells. The role catalog sync creates it in existing companies on the next update.
- **Scope (superseded 2026-11-03, see below):** products, categories and brands are company-wide master data, so `catalog.manage` is checked at company level; the Stock Controller role must be granted for the whole company (a branch-only grant gives stock rights at that branch but not the catalogue). Price lists stay visible read-only with `catalog.view`.
- **Named Stock Controller** (owner, 2026-10-20); the older Storekeeper role (receive, count, transfer; no product editing or adjustments) stays as it is.

## Stock lines: one row, numbered, with their effect (2026-10-20)
- **Owner request:** number the lines, show available stock, hide batch and unit cost, and put the extras behind a drop-down at the end of the line.
- `Fields::detailsToggle()` is a *Details* button at the end of the line that flips a non-saved `more` flag in the browser (`alpineClickHandler`), and `Fields::more()` shows the extras with `visibleJs`: no server round trip, and fields stay in the form (and are saved) while folded away. It opens by itself for batch-tracked products (`openForBatches`) and, on edit, for lines that hold extras.
- `Fields::available()` reads `stock_levels` (and `stock_batch_levels` when a batch number is typed) for the store on the document, converted to the line's unit. Adjustments also show *After* (red below zero) and *Value* (change in base units × average cost, or the cost typed for an increase) and the total against `stock.adjustment_approval_minor`, the same figure the service uses to require approval.
- `Fields::duplicateWarning()` warns (does not refuse) when the same product, and batch where relevant, is on two lines; two batches of one product are legitimate.
- Applied to transfers (available at the sending store), stock requests (both stores), purchase orders (in stock at the receiving store) and customer orders (available at the supplying store). Stock counts get line numbers but no stock figures: counts stay blind. Returns to suppliers are prepared from the batch list, which already shows each batch's quantity.

## Drawer slip (2026-10-20)
- Built at the owner's request after the drawer release. One content definition (`pos/src/slip.ts`) feeds both the ESC/POS print (desktop till, `print_raw`, no drawer kick) and the on-screen slip, which a browser prints alone (`body.printing-slip` hides the app). Printed once by itself, then *Print another copy*. The reference is the last 8 characters of the drawer event id, so a slip can be matched to Sales → Till drawer. Opening the drawer without a sale prints nothing.

## Stock Controller release 1: levels, bins, purchase requests (2026-10-20)
- **Owner answers:** build all four groups (dashboard + cycle counting; reorder levels + purchase requests; labels + photos; reports + smart checks), in four releases; costs visible read-only (already so: no permission hides cost); the role manages bins; labels on A4 sheets by default, label printer as an option.
- **Narrow permissions instead of wider roles:** `stock.levels` (reorder rules, suggested levels, min/max in the products file), `stock.bins` (create and edit bins; switching a store to bins stays `warehouse.manage`), `purchasing.request`. Each check accepts the new permission *or* the old one (`Authorizer::allowsAny`, `Fields::warehouses([...])`), so existing roles keep working; the role catalog sync attaches the new permissions to the Stock Controller on update.
- **Purchase requests** (`purchase_requests`, PRQ, replicated with purchasing, cleared with test trading): requested → ordered (draft PO via `PurchaseOrderService::saveDraft`) / rejected / cancelled. The requester cannot order. Line cost on the draft: supplier's last price for the unit, else the store's average cost × unit factor, else 0, with a note on the PO to check prices.
- **Low-stock alert** goes to `purchasing.manage` and `stock.levels` holders, each person once (`Notifier::toPermission` takes several permissions).

## Changing a product's unit (2026-10-20)
- **Owner request:** change Pack to Tablet, Strip of 10 to single tablets; convert by pack size, correct a wrong label, many products at once.
- **The ledger is not rewritten** (`stock_movements` is immutable and sale lines keep their factor): `UnitChangeService::convert` posts `unit_conversion` movements per store, batch and bin — out in the old base at average cost, then in the new base at cost ÷ pack size — so on-hand = Σ movements (`StockLedger::check` stays clean) and the stock value is unchanged (`unit_conversion` posts to stock adjustments and nets to zero, apart from rounding of the cost per new unit).
- **Units:** the new unit becomes the base (factor 1); every other unit's factor × pack size, so the old unit stays sellable with its prices and barcodes; the new unit gets min-qty-1 prices = old ÷ pack size where it had none; reorder levels × pack size. The product is published so branch servers receive the new units.
- **Guards:** refused while the product is on an open document (orders, transfers, counts, adjustments, stock and purchase requests, customer orders, supplier returns); for serial-numbered products; for batch-tracked stock in a store with bins.
- **Known effect:** sales quantities in reports and smart reorder levels before the change are in the old unit; values are unaffected.
- **Relabel** reuses `correctBaseUnit`, first removing an unused copy of the new unit on the product (no barcodes, prices or document lines).
- **Units of measure:** the code is editable (unique, letters and digits). `mergeUom` moves product unit rows and base units to the target (refused for products holding both); the duplicate stays with `merged_into_id` (stock history refers to it), is hidden from unit pickers, and imports resolve it to the target.

## Remote access and support (2026-10-20)
- **Owner decisions:** all device kinds (Windows, Android handhelds, the server for support only, browsers with consent); one SyncLytics central relay (remote.synclyticsenterprisesystems.com, MeshCentral, Apache-2.0); consent options unattended / outside trading hours (default) / ask; session recording and training library, support access grants, Report a problem upgrade, device health and remote fixes. **Remote access is a paid add-on for the client and free for SyncLytics** (owner, 2026-10-20).
- **Licence:** feature `remote_access` in `VendorLicensing::ADDON_FEATURES`: never implied by "all features" (`LicenseManager::hasAddon` needs it named); a plan with all features plus the add-on is expanded to the standard features plus the add-on.
- **Two ways in:** the company's staff need the add-on and `remote.view` / `remote.control` (technical, so IT Admin can hold them) at the device's branch; SyncLytics support needs an active `support_access_grants` row (time-limited or until a problem report closes; withdrawable; e-mail to support on grant and withdrawal; a banner for every signed-in user). Grants are given with `support.access.grant` (owner, general manager).
- **Consent:** `remote.consent` and `remote.trading_hours` per branch; outside the hours unattended, inside the person at the device accepts; unreadable hours count as always trading (ask).
- **Screenshots:** the till draws its own screen with html-to-image (no permission prompt, ~1280 px JPEG; the cashier can leave it out); the back office takes a pasted or attached image. Stored privately (`support-screenshots/`), attached to the e-mail, served only to the reporter and `support.view`.
- **Phases:** 1A this; 1B device health and remote fixes; 2 the relay (agent in the desktop-till installer, View/Control buttons, vendor console, banner, recording, browser screen share); 3 Android agent and server console.
- **Phase 1B, health and fixes:** the till posts a snapshot to `pos/health` every 20 connection ticks (5 minutes) while signed in; the server keeps only whitelisted keys, shortened, on `devices.health` / `health_at`. Problems are derived on read (`DeviceHealth::problems`): offline only counts within the branch's trading hours (`RemoteAccess::trading`). `erp:device-health` runs every 15 minutes and notifies `admin.devices.manage` once a day per device and problem (cache key per day). Fixes (`device_commands`: reload, sync_now, refresh_catalog, clear_cache, collect_logs) need the add-on and `remote.control`; they are handed over in the next health answer (pending → sent) and the till posts the result (done / failed). Clearing the cache empties Dexie's `cache` table and the service-worker caches only — never the queue or the device identity.

## 18-point request of 2026-10-22: plan and release 1
- **Owner answers:** Superadmin = SyncLytics support account (always MFA, audited, shown to the owner); sign-in method per user set by the admin (username or e-mail; password + app, password + code by WhatsApp/e-mail, or password only for low-risk staff; Superadmin always MFA); UPPERCASE names and codes; dosage on a separate label per medicine (and the receipt); payment alerts per MoMo/card payment plus a daily summary, WhatsApp/SMS/e-mail optional with a minimum amount; automatic shifts from the shift templates (default Morning 07:00–15:00, Afternoon 14:00–23:00, straight day 10 h+, at most 1 h overlap, no till sign-in before 07:00 or after 23:00 unless granted; a closed till reopens only with a manager's PIN and reason); purchase orders from Excel/CSV, AI-read PDF/photo and copy of a past order; quick wins first.
- **Progress:** no queue worker on client servers, so long work runs in the request and reports to `App\Support\Progress` in the **file** cache (a database cache write inside the import's transaction would stay invisible); the back office starts asking `progress-status` once a Livewire request has run for ~1 s and shows a card; a figure not refreshed for 20 s is ignored.
- **Post → view:** `ReloadsAfterAction` on every document view page remembers status/version/updated_at at mount and, after a successful action that changed them, opens the view page again (a download or print changes nothing and stays; an action that already redirects keeps its target).
- **Capitals** are applied in the services (so imports and quick-create follow) via `App\Support\Caps`; the form fields show capitals as typed (`TextInput::caps()`). Existing names were converted once by migration `names_in_capitals` (owner, 2026-10-22): only rows that change, `updated_at` moved so tills refresh; not audited per row.
- **Suppliers** are company-wide master data, so `suppliers.manage` held at any branch may add and edit them (`allowsAnywhere`); empty codes take the next `SUP` number.
- **Release 2 (purchasing):** imports and pro-formas always end in a **draft** — the normal submit/approve controls stay in force. Matching order: the supplier's own code, SKU, barcode, exact name (names are in capitals), then a name at least 85% alike among this supplier's products, then all products; anything weaker is listed, not guessed. A line without a cost and without a known supplier price is left out rather than priced at zero. The AI pro-forma reuses the invoice scanner's supplier matching (TIN, then name) and records an `ai_documents` row of kind `proforma`.
- **Sending orders:** only approved (or partly received) orders are sent. The PDF is made with Dompdf from the same print view (a `pdf` mode without flex layout) and kept on the private disk; e-mail attaches it; WhatsApp gets a 30-day **signed** link (`purchase-order.pdf`) that serves only that file and stops for cancelled orders. WhatsApp by the system needs a WhatsApp Business provider and template `purchase_order`; without one, *WhatsApp from this computer* opens wa.me with the text (the person presses send — nothing goes out unseen). Each send updates `sent_at/via/to/by` and is audited (`purchase_order.sent`).
- **What to order changes** live on the page (not saved) until the drafts are made; a changed level is saved at once through `ReorderService::saveRule` (same permission check). A new supplier with no price needs the cost typed.
- **Release 3 (sign-in):** username sign-in maps a username to its e-mail only when exactly one account has it (a username used in two companies on one server must use the e-mail). `users.signin_method` (default / app / code / password) is set by `admin.users.manage` and audited with the user; *password only* is refused above L3 (`User::PASSWORD_ONLY_MAX_LEVEL`), and if a password-only person is later promoted the company rule applies again. The code is a Filament MFA provider (`App\Security\SignInCode`): hash and expiry in the session, three sends per 10 minutes, WhatsApp through the provider's template `signin_code` straight to the gateway (not through the message log, so the code is never stored), else e-mail; audited as `auth.code_sent` with where it went.
- **Changes not saved (2026-10-24):** Filament's own alert on both panels (every create / edit page) and on the pages whose form lives in `$data` (Settings, Modules, set-up wizard); other data-entry pages include `filament/partials/unsaved-changes` with the properties to watch, and reset it after saving or after loading other values. Filter fields (report dates, warehouse choices) are not watched — they lose nothing. The till and handheld use `beforeunload` plus a confirm on their own buttons; queued work is never at risk (it is stored), only what is on screen.
- **Long pages (2026-10-24):** Settings stays generated from Settings::DEFINITIONS, now as collapsed groups plus a word search (fields hidden by the search are left out of the save, so they keep their values) rather than tabs, which would hide matches in other tabs. Lists get a window-high scroll frame with sticky headings in CSS for every Filament table and table repeater, instead of per-page changes.
- **Paid or free (owner 2026-11-02):** new features are paid by default and the owner decides each one. Interface stage 1a (new look, profile photos) and 1b (dashboards) are **free**; CRM, Projects & job costing, Service desk & maintenance, and IoT sensors are **paid** licence options, hidden until licensed. Oheneba Ventures' licence includes the paid options as a founding-client benefit (new key when the first paid module ships).
- **Dashboards, preferences, notifications, integrations (interface stage 1b, 2026-11-02; owner: Integrations paid, the rest free):**
  - Dashboard = `App\Filament\Pages\Dashboard` over `App\Support\Dashboard\Panels` (catalogue: widget, title, default size; `ROLE_DEFAULTS` per role key, first match by catalogue order; `users.dashboard` = the person's ordered `{key,size}` list, null = role's). Visibility is always each widget's own `canView()` at render, so a saved dashboard never widens access. Widths: 12-column grid (`SPANS`), set through a public `$columnSpan` on each widget (`Widget::make(['columnSpan' => …])`). Panels read the same tables and branch scope (`Erp::branchIds`) as the pages behind them; nothing is stored. Saved through `AccessService::updateOwnDashboard` (audited).
  - Preferences `users.ui_prefs` (`UserPrefs`: allowed values only): home via `Panel::homeUrl` + a bound `LoginResponse` (and the passkey controller), rows via `Table::configureUsing(paginated(ROWS)->defaultPaginationPageOption)`, dates via `Table`/`Schema` default formats (the 27 fixed `'j M Y'` / `'j M Y H:i'` formats became defaults so they follow it), theme applied once per computer when it changes (`zx.theme` in localStorage) so Filament's switcher keeps working, density = `html.zx-compact`.
  - Notifications `users.notify_prefs` (`NotifyPrefs`): topics with the channels their senders really use; `Notifier::toPermission(..., topic:)` filters the bell (all 16 call sites tagged), `DailySummary` and `PaymentAlerts` filter each channel; `security` cannot be turned off. The company's own channel switches still apply first.
  - Integrations: add-on `integrations` in `VendorLicensing::FEATURES` + `ADDON_FEATURES` (never in "all features"), page `IntegrationsPage` (`hasAddon` + `admin.settings.manage`/`messaging.manage`); `IntegrationsOverview` reads what each connection already records (messages, fiscal_submissions, momo_charges, channel_jobs, api_clients/webhooks, sync_peers, backup_destinations, ai_requests); read only.
- **Brand-driven theme (owner 2026-11-02):** one variable `--zx-menu` drives the band, the side menu and page banners: `tenants.brand_menu_color` when set (Branding page; `saveSettings(..., $menuColor = false)` — false leaves it, so the set-up wizard's call does not clear it), else `color-mix(--primary-800 42%, #0b1526)`, a dark shade of the brand colour that follows the logo. The override is printed after the stylesheet with `:root.zx-new` so it beats the default in light and dark mode. Accents stay Filament's `--primary-*` (the brand colour).
- **Side look and profile redesign (owner design, 2026-11-02):** side look renders its own menu (`layout/sidenav`, SIDEBAR_NAV_START) from `Look::tabs()` — areas with `Look::TAB_ICONS` opening to their pages — and hides Filament's groups; the menu runs full height (sticky, `margin-top:-4rem`, z above the top bar, top bar padded by `--sidebar-width`). Banner icon via PAGE_HEADER_HEADING_BEFORE (`Look::pageIcon()` = the active menu item's icon; the photo on the profile). Profile `content()` is one schema grid: `View` nav (3/12) + form, 2FA and passkeys (`Livewire::make(PasskeysComponent::class)`, so the PAGE_END hook is gone) (9/12); the look picker is a `ViewField` entangled with `data.ui_look`; the strength meter reads `$wire.data.password` client-side only.
- **Catalogue from any scope, prices company-wide (owner 2026-11-03):** a branch's stock people keep the shared product list up to date: `catalog.*` is checked with `allowsAnywhere` (pages, `SimpleCatalogResource`, `CatalogService::require`, `UnitChangeService`, `StyleService`); `pricing.manage` (prices on products, price lists, tax) stays company-wide, and the product form hides prices without it. Supersedes the 2026-10 "Stock Controller for the whole company" rule.
- **New/Edit buttons follow the resource's rules (2026-11-02):** Filament 5 actions have no automatic authorization, so `CreateAction` / `EditAction` are configured app-wide (`AppServiceProvider`) to `authorize()` with the page resource's `canCreate()` / `canEdit($record)` — the checks the create and edit pages enforce. Only on resource pages (`Filament\Resources\Pages\Page`); relation managers and custom pages keep their own rules. Found by the link crawl once the new menu changed the order it walks pages.
- **NetSuite layout, tabs by default (owner 2026-11-02):** `Look::DEFAULT = 'top'` (setting `ui.look` default). Header order by CSS only (search `order:-1`, flex-grow) so Filament's top bar is not forked. Band: Recent = the page finder (`zx-find` window event), Favourites = `users.ui_favourites` (≤ 20, paths under `/admin` only — a favourite can never point elsewhere; toggled by POST `ui.favourite` through `AccessService::toggleOwnFavourite`, audited), Home = the panel URL (removed from the tabs; other ungrouped pages become an *Overview* section of the first tab). Tabs open on hover after 150 ms (immediately once one is open), close 250 ms after leaving. The side look is a different design (dark rail, filled active pill, `sidebarCollapsibleOnDesktop` only for it). Profile in aside sections; the passkeys view uses its own `.zx-pk-*` classes because Filament 5 ships only the utility classes it uses.
- **New look (interface stage 1a, 2026-11-02):** `users.ui_look` (null = the company's `ui.look`, now default `top`) chosen by `App\Support\Look`; classes on `<html>` set in the head (`zx-new zx-top|zx-side` / `zx-classic`), so there is no flash and all new styles are scoped to `html.zx-new` in `public/css/seslabs/new-look.css` — the classic look is untouched. Top tabs use Filament's `topNavigation()` (so phones keep the sidebar and the menu search) with Filament's own top groups hidden and our band (`layout/tabbar`, TOPBAR_AFTER) folding the 20 menu groups into 8 tabs (`Look::TABS`; unknown groups go to *More*) built from `Filament::getNavigation()`, so access rules are exactly the side menu's. "+ New" is every resource with a create page that `canAccess()` and `canCreate()` for the person. Recent pages for *Find a page* live in the browser only (localStorage), a convenience.
- **Profile photos:** re-encoded by GD to a 256-pixel centre-cropped JPEG (`ProfilePhoto`), which drops EXIF/GPS and anything hidden in the file; uploads accepted only from `avatar-uploads/` (the profile page's own folder) so a crafted path cannot pick up another private file; served by `user.photo` to the same tenant, versioned by file name for long browser caching; audited as `user.photo_changed`. Not replicated to branch servers (the file stays where it was uploaded; elsewhere the initials show).
- **Initials avatars:** `LocalAvatars` draws an SVG data URI (colour from the name, white letters) instead of Filament's default ui-avatars.com URL, which sent every signed-in person's name to a third party on every page.
- **Guide screenshots (2026-11-02):** the script finds the sign-in box by `autocomplete=username` (not its type, which changed) and hides the installation code by its content (`SYNREQ-…` in any box) — it refuses to take the licence picture if the code is not found, so a page change can never leak it again. `BladeDirectivesTest` fails on a directive glued to a word (`awarded@if`), which Blade prints instead of running.
- **Spend analytics (2026-11-01, procurement stage 5):** read on demand from posted `supplier_bills` / lines (net, by bill date), nothing stored; a line's order comes from `purchase_order_line_id` or its goods received line's; category = the product's category for goods, else the account; department from the bill line, else the order line. "Saved by quotes" = per awarded quote line, (average of the other quotes for that RFQ line − the awarded price) × quantity: an honest baseline that needs no "list price". The page reuses `ExportsPage`.
- **Invoice reading, stage 5 (2026-11-01):** the existing `InvoiceScanner` (AI pre-fills, a person creates) gains `order_number` (matched loosely: digits only, so "123" finds PO-HQ-000123), service lines on orders (`BillService::billableOrderLines`), and `checks()` shown above the form. No new table: a portal invoice travels as `?invoice=` or inside the scan's `form.supplier_invoice_id`, and is marked entered after the bill is created.
- **Services and non-stock buying (2026-11-01, procurement stage 4):** a request / order line with `account_id` and no product (`product_id`, `product_uom_id`, `sku`, `factor` made nullable). Not received through goods received notes (they post stock movements and goods-received-not-invoiced): `PurchaseOrderService::confirmDelivered` raises `received_qty` (audited `purchase_order.delivery_confirmed`), and `BillService` takes a line by `purchase_order_line_id` (2-way match, quantity ≤ confirmed − billed, order price for the tolerance). So the expense is booked when the bill posts, as before for expense bills; no accrual between delivery and bill. Departments (HR) are the cost centre: `department_id` on request / order / bill lines and on `journal_lines` (`GeneralLedger` keeps it in the line key). Stock lines keep the branch as their only dimension.
- **Budget check (2026-11-01, stage 4):** `BudgetCheck` per expense account at the order's branch for the financial year of today (`GeneralLedger::period`): budget (all 12 months of `budget_amounts`) − spent (journal lines of the year) − committed (service lines on orders pending / approved / received, quantity not yet billed × order price, the order itself left out) − this order. No budget = over. Setting `purchasing.budget_check` off / warn / approval; checked and recorded at submit (`over_budget`, `budget_note`), enforced at approve with the new permission `purchasing.approve_over_budget`. Stock lines are not checked (balance sheet).
- **Contracts and blanket orders (2026-11-01, stage 4):** `purchase_agreements` + lines (product unit, or account + description); activated by `purchasing.approve` other than the maker. `AgreementService::priceFor` gives the agreed line: on the order's agreement, else any agreement with the supplier in force today (cheapest) for that unit; the order line keeps `agreement_line_id`. A typed price above it is refused (a lower one is kept). Usage counts lines of orders not cancelled (closed short: what came), so caps hold across drafts too; `assertWithinCaps` runs on every save of the lines. End notices go out with the daily supplier document check (`erp:supplier-documents`).
- **Requests for quotation (2026-11-01, procurement stage 3):** `rfqs` + `rfq_lines` + `rfq_suppliers` (one row per supplier asked, with a 40-character secret token for its link `/q/{token}`) + `rfq_quote_lines`. Sealed: `Rfq::isUnsealed()` (closed by the buyer, or the closing time has passed) gates `RfqService::compare` and the prices on screen; the audit rows for quotes record who and how many lines, never a price. A supplier's quote is recorded by a system actor named "*person* (*supplier*)"; one typed in by a buyer is "Entered by …". Score out of 100 = price 50 (per line lowest ÷ theirs × share of the quantity offered, a line not offered scores 0) + delivery 20 ((fastest+1) ÷ (theirs+1)) + credit 10 (theirs ÷ longest) + past performance 20 (`SupplierScorecard`, new = 50). Award is per line; one draft PO per supplier through `PurchaseOrderService::saveDraft` (so supplier controls, pack rules and approval still apply), `purchase_orders.rfq_id` links back; a line not given to the lowest unit price, or an expired offer, needs `award_note`. A purchase request asked on goes `quoting` → `ordered` (award) or back to `requested` (cancel). RFQs and the portal live on the head-office server where suppliers reach it: not in a replication group (the purchase orders they make replicate as usual).
- **Supplier portal (2026-11-01, stage 3):** a link per supplier (`suppliers.portal_token`, 40 random characters, written straight to the row and `$hidden`, so it never enters the audit trail or a sync snapshot; *new link* replaces it). No accounts or passwords for suppliers: a capability link fits suppliers who answer from a phone, and it is revoked by a new link or a block. 404 unless `purchasing.supplier_portal` is on (off by default) and the supplier is not blocked; routes throttled. The supplier sees approved orders from six months, open bills (`SupplierLedger::openItems`), payments from 12 months with WHT certificates, and their portal invoices. Invoice files go to the private disk (`supplier-invoices/`), served to staff by `supplier-invoice/{id}` (payables or purchasing); a duplicate invoice number (portal or bill, case ignored) is refused. Portal invoices are not bills: accounts enters the bill as usual (matching stays in one place) and marks the upload *entered* or turns it back with the reason the supplier sees. `TestTradingReset` now resolves line tables through a parent without `tenant_id` (quote lines → quote → RFQ).
- **Landed costs (2026-11-01, stage 2c):** a separate document (`landed_costs` + charges + lines) with a clearing account (`landed_clearing`, 1360, added to the chart template so `ChartTemplate::ensure` creates it on existing installs), as in SAP/Odoo, rather than a stock movement: movement value is qty × cost, so a zero-quantity movement cannot carry value, and the ledger check compares quantities only. Per GRN line, the share for min(received, on hand) raises `stock_levels.avg_cost_minor`; the rest goes to COGS. Largest-remainder split; negative totals spread then negated. Permission `payables.manage`.
- **Withholding tax (2026-11-01, stage 2b):** `supplier_payments.amount_minor` stays what the payment settles; `wht_minor` is kept back, so cash out = amount − wht (`cashMinor()`); the auto-poster credits the bank with the cash and `wht_payable` (2240, keyed by migration) with the tax. The base is each settled bill's share before tax (`net/total`), anything unallocated as it is; rates and threshold are settings (Act 896 s.116 defaults, accountant to confirm). Exemption = a `wht_exemption` supplier document in date. Off by default.
- **Supplier onboarding (2026-11-01, procurement stage 2a):** `SupplierOnboarding` holds the rules; the switch `purchasing.supplier_approval` is off by default (a one-person business has no second person) and gates approval, required documents and the bank check; blocking works regardless. Existing suppliers were backfilled `approved` by the migration. The bank check finds who last changed the details from `audit_events` (`supplier.bank_changed`), so the same person cannot verify them. `SupplierScorecard` is computed on read from POs, GRNs, returns (expiry reasons excluded) and bills; weights 40/30/20/10, renormalised over the measures that have data.
- **ZionEX, visible names only (2026-11-01):** owner chose to rename what people see and keep technical names (install folders, services, tasks, certificate CNs, `app.seslabs.till` + *SES Labs Till* as the desktop till's Windows identity) so no install moves and no till reinstalls. `config/brand.php` and `config/app.php` treat an `.env` value of `SES Labs` as ZionEX; a reseller's own `BRAND_NAME` still wins. `brand.json` pins `tillProductName`/`tillIdentifier`; `brand.mjs` honours them. SES Labs stays as the maker: `brand.division` gives "ZionEX · Powered by SES Labs" (receipts, prints, shop) and "Powered by SES Labs" beside the logo (`Branding::poweredByShort`); a reseller has no division unless `BRAND_DIVISION` is set.
- **Receipt footer lines (2026-10-31):** `pos/src/footer.ts footerLines` splits the footer on newlines and after `.`/`!`/`?` followed by a capital (so "Tel. 024" stays whole); the same rule in `print/receipt.blade.php`. The setting may carry `'rows'` to edit as a Textarea in ManageSettings.
- **Personal vaults (2026-10-30):** `vaults.holder_id` (a personal vault has no `shift_template_id`; `till_id` only for *own till*), `vault_covers` (one loan per vault per day), `shifts.vault_id` + `checked_*`. Kept apart from the cashier chain (`cash.vaults`, `VaultSession`): when that is on, personal vaults are off. Light flow posts a shift's over/short only once a manager has counted (`AutoPoster` waits for `checked_at`); teller flow sets `checked_*` at the close. Selling rights are checked per till (`TellerVaults::canSellAt`), since tellers are usually scoped to one till. Two drawers on one till needs two open shifts per device and is a separate change. Staff cards: `users.badge_hash` = sha256 of `SLB1-` + 20 chars; the PIN is always still needed; the till keeps the card hash beside the offline grant (stripped before the signature check).
- **Idle lock (2026-10-30):** `pos.idle_lock_minutes` (default 5) locks rather than signs out, so the sale on screen survives; unlocked by the offline grant's PIN hash, so it works offline.
- **Handover without a PIN; no saved PINs (2026-10-30):** the automatic-shift "once per shift" rule (`AutoShifts::beforeOpen`, `till_closed`) counts only shifts the same person opened (`opened_by`), so a handover between tellers (one shift per person) needs no manager. Every PIN on the till is `type="text"` masked with `-webkit-text-security` and `autoComplete="off"` (usernames too): with no password field, Chromium/WebView2 never offers to save or fill credentials on a shared till, the likely cause of a teller signed in under another's name. `screens/SignedIn.tsx` shows the signed-in person above every manager PIN.
- **Buying in packs (2026-10-29):** `products.buying_uom_id` (a uom, as the product form identifies units) must be one of the product's units marked purchasable; backfilled to the largest purchasable non-base unit. `supplier_products.order_multiple` (0 = any) beside `min_order_qty`, both enforced in `PurchaseOrderService::priceLines` (refuse, with the next valid quantity) and applied when suggesting (`ReorderService`). Buying factor order: supplier's pack > usual buying unit > largest purchasable. `Gs1::parse` reads AIs 01/10/17/21 (FNC1 or bracketed; day 00 = month end) and only fills the receive form for the person to check. Base-unit stock is unchanged.
- **Till settings on the till (2026-10-29):** hardware settings stay in the desktop app's config file (per computer, offline-safe); screen choices in the till's local storage. The server only approves and records: `POST pos/settings` checks a manager's PIN for `pos.settings` (min level 4, technical so IT Admin has it) and writes `device.settings_changed` with [before, after] per setting; the till then saves locally. `printer::usable()` refuses file-only printers both in the UI and in `print_raw`/`set_settings`. Receipt width follows the paper (`EscPos(width)`: 48 or 32). The window is shown on the first finished load of a non-local page, or by `show_window` from the set-up page when its form is needed (10 s fallback). Customer-facing display: not in this change.
- **Till updates at sign-in (2026-10-29):** vite-plugin-pwa stays `registerType: 'prompt'` (never reloads mid-sale) but registers from `swUpdate.ts` (`injectRegister: false`) with an update check every 30 minutes; `Login` calls `updateSW(true)` (SKIP_WAITING + reload) when a new version is waiting and no one is typing. The sign-in screen is the only place without a cart, a payment or a count in progress.
- **One shift per person (2026-10-28):** from the first client: two tellers on one till each sold in the other's shift. Shifts stay per device (the drawer belongs to the till); `pos.shift_per_person` (default on) makes the sale check `shift.opened_by === seller` online (`shift_other_person`, refused) and offline (flag, review item), and the till's `Handover` stage closes the other person's shift (blind count, closed by the person now signed in) before *Open shift*. The local shift note now carries `openedById/openedByName` so offline the till knows whose shift it is. Off for shared tills (restaurants).
- **Stock apart from the catalog (2026-10-28):** found from the first client's slow-request log (`pos/catalog` slow 176 times in 3 days, 5 s average). `catalogVersion()` no longer includes stock; `PosController::stock()` sends on-hand, next expiry and low-stock minimum per tracked product with its own ETag (stock levels, batch levels, reorder rules of the till's store). The till calls it after a posted sale, on `.stock.changed` (debounced 1 s) and with the 60 s poll; `.catalog.changed` still refreshes the catalog. Workers: Ubuntu `www` pool `pm.max_children` = memory / 2 / 80 MB within 8–32 (also for shared-server copies), Windows `-Workers 8`.
- **Refunds at the close (2026-10-28):** found on the first client's data: a drawer and MoMo phone over by exactly one return's refund (keyed, never paid out). `takings()` now splits sales and returns (by `sales.kind`): `lines` are sales, `refunds` the returns' refunds as positive amounts, `total_minor` sales less refunds. Expected cash and the MoMo check are unchanged.
- **Shift takings (2026-10-27):** `ShiftService::takings()` sums the payments of the shift's posted sales by method (MoMo per network), returns netted, without the float, pay-ins or customer-account payments, so its total is what the shift sold; *Expected cash* is unchanged because it is the drawer check. Sent with the closed shift only when the expected cash is revealed (a blind vault count would otherwise give the cash away).
- **Unsent-sales copies, open shifts, menu scroll (2026-10-27):** the desktop till's `save_unsent` command writes the signed queue export to Documents\SES Labs Till\Unsent sales (fixed folder, the till cannot choose the path; 64 MB cap; newest 48 kept) every 15 minutes while items wait; a browser till cannot write files, so it keeps the button only. A shift is "left open" when it began on an earlier local day and over 12 hours ago (night shifts cross midnight), on the till by the PC's calendar and in the back office by the branch time zone. The menu list scrolls itself to the active item (`sesMenuToActive`) because `.fi-sidebar-nav` no longer scrolls. Report measures renamed to *Sales including/excluding tax*: the keys are unchanged, so saved reports keep working.
- **No-sale drawer approval (2026-10-27):** a separate permission `pos.no_sale` (min level 4, managers by default) rather than reusing `pos.drawer` (supervisors), because the client asked for a higher authority than pay-outs. Setting `pos.no_sale_approval` defaults on for every company (stricter cash control; a company may switch it off). Offline grants carry no permissions, so the server checks `pos.no_sale` on replay and records the event anyway (the drawer did open) with a `drawer_unapproved` review item.
- **MFA reset and licensed users (2026-10-27):** `AccessService::resetMfa` clears `app_authentication_secret`, recovery codes and the remember token, deletes the person's sessions, and writes `user.mfa_reset` with the reason. A human actor needs `admin.users.manage`, the same company, a level at or above the person's, and not themselves; the owner has nobody above, so `erp:mfa-reset` runs it as a `cli` system actor: server access is the trust boundary, as for `erp:support-account`. `User::licensedCount()` (active, below Platform, not in a practice tenant) is the one count for the limit, the Licence page and the check-in report: practice logins are training copies of real staff.
- **Suggested levels speed (2026-10-26):** `SuggestedLevels::allRows` attaches `ReorderLevels::buyingUnits()` for every listed product to each row, and the columns pass it to `inBuyingUnit()` (as Reorder levels does through its page memo).
- **Page speed (2026-10-25):** measured on the first client's server with `erp:page-timings --page=`. Insights' time was PHP, not SQL: `DemandForecaster` builds one shared calendar (date, ISO weekday, payday, holiday, eve) per start and length, memoised in a static capped at 50 entries for long-running workers; `predict()` keeps its signature. `SalesHistory::daily` adds a plain `occurred_at` range one day wider each side so the index applies; the local-day test stays exact. The health check "Changes not yet synced" now counts outbox events past each active HQ peer's `last_pushed_seq` in the groups we send, older than 30 minutes (`published_at` is never set: sync uses seq cursors). GoLive memoises the plan and reconciliation per render (cleared in `rendering()`, so actions see fresh data); `GlCheck::run` accepts sub-ledgers already computed. Pages with few, fast reads that still take about 1 s in `page-timings` are code loading at the command line, where PHP's code cache is normally off; the browser figures are in System → Health → Slow pages.
- **Desktop till start-up (2026-10-24):** the window is created hidden and shown on the first finished page load (with a 4-second fallback so it can never stay hidden); the local set-up page renders only a status line until it knows set-up is needed. The till's index.html carries an inline theme script and background (the server's CSP sets no script-src, so this is allowed).
- **NHIS (2026-10-24):** the NHIS part of a sale is a till tender (`nhis`) posted to *Due from NHIS*, like a delivery app's: the patient pays the rest in any way. The amount is capped by the server at the medicines' NHIS price per base unit (each line at most its own total) for a patient whose card is on record and valid on the sale day; offline it is flagged instead of refused. Claims are a separate document (`nhis_claims` + one `nhis_claim_lines` row per sale payment, unique), so posted sales stay untouched; settling posts money in and the shortfall to an expense (*NHIS claims not paid*), because vetting cuts are a cost, not a debt to chase. Off by default per branch.
- **Interaction starter list (2026-10-24):** shipped as data in code (`InteractionStarter`), added only on request and only for pairs not already present (`source` = starter), so a pharmacist's edits are never overwritten. Limited to well-established interactions with plain what-to-do notes; it says it is not a complete reference.
- **Markdowns everywhere (2026-10-24):** the markdown stickers and their settings are not grocery-specific (any business with expiry dates); the till receives them at every branch, scale-label prefixes only where Grocery is on.
- **One scroll (2026-10-24, replaces the window-high frame):** clients found two vertical scrollbars confusing, and the inner one was useless without the page's. Lists scroll with the page; the problem the frame solved (side-to-side bar only at the bottom of a long list) is solved by `public/js/seslabs/hscroll.js`: a fixed copy of the bar at the bottom of the window, shown only while the list is on screen and its own bar is below the window, kept in step both ways. Timers, not animation frames (those do not run in hidden tabs). Applies to every Filament table and table repeater.
- **Speed (2026-10-24):** measured, not guessed: `erp:page-timings` renders every page through the HTTP kernel inside a rolled-back transaction and counts queries; `erp:demo-scale` makes client-sized data on test systems. Fixes go where the repetition starts, for every page at once: `Authorizer` loads all permission rows in one query and memoises branches for scope paths; `EnabledModules` (request-scoped) reads switched-on modules once; `RequestMemo` (request-scoped, keyed by company) for values a list needs per row (currency, account purposes, a page's buying units and stock). Request-scoped, never static, so queue jobs and the next request start fresh; model events forget them when the underlying rows change in the same request.
- **Access review (2026-10-24):** read-only report built from the active role assignments (as the Authorizer reads them: role and permission levels within the person's ceiling), not a stored snapshot. Risks are pairs of permission sets (holding one from each), chosen for fraud a small business meets; where the system already blocks the worst case (approving one's own purchase order, bill or expense claim; granting oneself a role) the wording says so instead of overstating it. The owner role is shown but never flagged. Gated on `audit.view`, so an auditor can read it and IT gets nothing business-related.
- **WhatsApp orders (2026-10-24):** messages arrive by Meta's Cloud API webhook, routed by the WhatsApp provider's id in the address and accepted only with Meta's HMAC-SHA256 signature over the raw body using the app secret (no secret = nothing accepted); the verify token is generated, not chosen. Staff do the reading and pricing — the message is not parsed into lines, because lists and prescription photos are too varied to guess safely. A confirmed one becomes an ordinary online order on a per-branch *WhatsApp* channel (made the first time, orders-only: nothing is pushed to it), so stock holding, ready, hand-over and cancel are the existing ones. Replies are plain text, which Meta allows within 24 hours of the customer's message; they go through `Messenger` so they are logged and retried. Photos are fetched after Meta has its answer (`defer`), with an every-minute catch-up, because Ubuntu and Windows installs run no queue worker; stored on the private disk, shown only to people who handle online orders.
- **Move before buying (2026-10-24):** spare = on hand above the other store's own maximum (never below it), whole base units, from the single store with most to spare; same industry only (cross-industry requests need two approvals). Moves become ordinary stock requests so the sending store stays in control.
- **Deposits and the bank (2026-10-24):** the day's deposit is a money transfer (till cash → bank) so it posts like any other and the existing reconciliation matches it; status is read from the ledger match, else an open statement line of the same amount within 5 days, else missing once the statement covers 3 days past the deposit. With cash control the handover deposit is the record (no double posting).
- **Owner's phone view (2026-10-24):** a Filament page laid out for phones rather than a separate app; the admin panel's web manifest starts at /admin/today so it installs to the home screen. Health checks cached 5 minutes there.
- **End-of-day close (2026-10-23):** a record per branch and day with the checks as they stood, not a lock: late sales and offline tills must still post, so closing never blocks trading and can be repeated after fixing something (audited as `day.closed_again`). Only red checks (open till, no backup, cash not received with cash control) need a written reason; amber ones are reminders. Cash banked requires the slip number so the bank statement can be matched.
- **Lists built in code are paged (2026-10-23):** `PagedRecords` gives array-backed Filament tables real pagination with selection kept by key across pages (Filament's `resolveSelectedRecordsUsing` resolves ticked keys against the full list, also for "select all"). Rows are computed once per request; resources already paginate through their queries.
- **Offline handhelds (2026-10-23):** handheld actions use the till's signed device queue (`pos/sync`, offline grants) rather than a second mechanism, so attribution is the person on the grant even when they sign out before the network returns. Idempotency is per action id in `handheld_ops` (stored answer replayed for a repeat), plus the services' own guards (receipt client id, transfer status, count status). Counts started offline use the handheld's id as the count id so offline count lines can refer to it. Bin contents stay online-only (they change constantly); the scan catalogue is cached per warehouse and refreshed every 30 minutes.
- **Edit where the value is (2026-10-23):** on list pages with values the user changes in place (What to order), each changeable value carries its own pencil and small form, instead of one wide form behind a button in the last column; undo lives in those forms. Use this pattern for future "adjust before acting" lists.
- **Till bundle split (2026-10-23):** React, storage (Dexie/uuid), live updates (Pusher/Echo) and other libraries in separate long-cached files; device-specific screens (handheld, kitchen) and html-to-image loaded on demand. Precache still holds every file, so offline start-up is unchanged.
- **Same behaviour on test and client installs (2026-10-23):** a client-reported improvement that is a setting becomes the default for everyone (stock left on the till), and sample data covers every industry's features (medicines with batches and expiry), so a test company shows what clients see. Settings a client chose stay theirs.
- **Custom MoMo gateway (2026-10-23):** one documented contract (charges / check / otp / signed callback) instead of building every remaining provider into the product: each client's provider becomes a small service outside the product, and the product's own rules (paid only when the gateway confirms it, one sale per payment, https only, secret of 24+ characters) stay the same for all.
- **Website copiers (2026-10-23):** blocked by user-agent at the web server and in the app (same list), crawling slowed by a per-IP limit for visitors not signed in (120 pages a minute; tills, API and signed-in people exempt), noindex/noarchive everywhere. Honest limit stated in the manual: a disguised copier still gets only the sign-in page and the minified till shell — the code, data and keys are server-side and the till is useless without an enrolled device and a licence. No JavaScript obfuscation: it slows the tills and protects nothing that matters.
- **GRA E-VAT v8.2 (2026-10-23):** the adapter now follows GRA's published VSDC API (Postman "GRA E-VAT API VER 8.2", 2025-08) instead of the provisional shape. Returns and B2B credit notes are both sent as PARTIAL_REFUND on the original document (GRA's /note endpoint for credit notes is documented without examples; a partial refund is the same tax effect and is fully specified). Only the levy letters A (NHIL), B (GETFund), C (COVID), D (CST), E (tourism) are mapped from tax codes; any other tax counts as VAT. Credentials stay in `.env` (secret, per server) with an optional per-TIN map for separate books. 401/403 keep documents waiting (configuration), ERROR/400/422 are refusals for a person.
- **Support console (2026-10-23):** built into the existing licence server rather than a separate monitoring service: every installation already trusts it and reports to it, and the licence id + installation id pair already proves who is reporting (a report from another installation is refused). Health goes in its own hourly report (latest one kept on the licence, no history) instead of the daily check-in, so the check-in stays small and audited and a failing backup shows within the hour. Only system state is sent (checks, till problems, problem-report numbers and first line, support-access level); the owner can switch it off. "Not reporting" after 3 hours catches a dead server, internet or scheduler — the one thing a server cannot report about itself.
- **Mobile money payment requests (2026-10-23):** through an aggregator (Paystack or Hubtel), not each network's own API, because one merchant account covers MTN, Telecel and AT and settles to the bank. The provider's confirmation is the truth: Paystack callbacks are accepted only with a valid HMAC-SHA512 signature, Hubtel callbacks (unsigned) only trigger Hubtel's status check, and the till's polling also asks the provider (at most every 5 s). The till makes the request id (UUIDv7), so a retried request never prompts the phone twice; a paid request is tied to one sale inside the sale's transaction. Typed IDs stay possible for offline sales even in "request only", because a till must never stop selling when the internet is down. Keys are encrypted per server and never synced; the setting stays "typed ID" until the owner changes it.
- **Refill reminders (2026-10-23):** the run-out date comes from the quantity sold and a per-medicine daily use in base units (not from the free-text directions, which are not reliable to parse), clamped to 3–365 days. Reminders are made by a scheduled scan of posted sales on head office (or a single server), not at the till, so branch-server sales count once they sync and nothing is sent twice; one message per customer per day lists every medicine due. Only customers with SMS or WhatsApp consent are texted; others are kept as "No phone or consent" so staff can ask at the next visit. Off by default.
- **Remote support relay (2026-10-23, phase 2):** MeshCentral (Apache 2.0, self-hosted) on its own VPS, one device group per client, rather than a paid service or a relay inside each client's server: agents only connect out (no router changes at the shop), one relay serves every client, and it can be moved to any provider with the same script. The ERP does not embed or proxy the relay: it decides who may connect (the same `RemoteAccess` rules as remote fixes), writes the audit row and shows the consent rule, then opens the device on the relay by computer name, where the technician signs in with two-factor and the session is recorded. The relay address is an environment key (`REMOTE_RELAY_URL`, set by support per install); the client's agent link is a setting. Without the address nothing changes for a client.
- **Handhelds (2026-10-23, "what fits all"):** keyboard-wedge output with an Enter (or Tab) suffix is the one interface every brand offers, so the system needs no vendor SDK or app: Zebra DataWedge, Honeywell, Sunmi, Urovo, Newland and Datalogic are configured, not integrated. Scans outside the scan box are recognised by timing (each key within 35 ms, at least 4 characters, ending Enter/Tab; modifier keys ignored), and on the till never while a window (payment…) is open. Camera scanning uses the browser's BarcodeDetector (Chrome on Android), so nothing is sent off the device and no library is shipped; it is offered only where the browser supports it.
- **Safety review (2026-10-23):** already sound — weekly restore drill into a scratch database (CREATEDB granted by every installer), signed supplier PDF links, per-user label jobs, upload paths confined to their folders, sign-in codes hashed and rate-limited, notification text sanitised by Filament. Fixed: nobody was told when a health check failed → `erp:health-watch` hourly, watched checks only, once a day per check per server (cache), bell + e-mail to `admin.settings.manage` holders in every company; load (5-minute average per processor, warning above 0.8, failure above 1.5) and memory (available < 15 % warning, < 5 % failure) on Linux; the company may switch the support account off (`security.support_account`, checked in `canAccessPanel`).
- **Daily summary:** built on read from the day's data in the company's time zone (no stored report), sent once a day after `summary.time` by `erp:daily-summary` every 5 minutes (cache key per company and day); e-mail and WhatsApp through the relay. Net sales include returns (negative totals). Permission `reports.daily_summary` (Owner, General Manager).
- **Printing never waits for the network (owner 2026-10-23):** `submitSale` gives the server 4 s (`SALE_WAIT_MS`); on a timeout it treats the server like an outage — the sale goes to the signed offline queue with the same id and receipt number and the receipt prints from local data. If the slow request did reach the server, the queued copy is a replay (same id and payload hash) and is accepted without a second sale. Sales carrying a supervisor's PIN (credit, discount, pharmacist, trade-in) still wait, because PINs never go into the queue. Every API call has a 20 s limit (`AbortSignal.timeout`). The desktop till prints the receipt on the receipt screen's first render (`pos.auto_print_receipt`, default on); browsers keep the manual button (a print window cannot open by itself).
- **Stock insights (Stock Controller release 4):** rules on the ledger, no AI model needed and nothing stored: "larger than usual" = a loss line in the last 30 days ≥ max(GHS 100, 3 × the store's median loss line over the 180 days before); "again and again" = ≥ 3 loss lines for a product in 30 days; duplicates = active products with the same name (spaces and case ignored) in the same industry. Slow stock = positive stock with no sale in the store for the period (never sold: no movement in since the period start); the suggested store is where the product sold most in the last 90 days; *Move* goes through `TransferService::saveDraft` (its own permission and industry rules). Pages validate the chosen store against the person's stores.
- **Labels (Stock Controller release 3):** printed from a browser page sized in millimetres (`@page` A4 with computed margins for the sheet presets, or the label size for label printers, one label per page), so any printer works without drivers of our own; the job (products and options) is kept in the cache for an hour for the person who prepared it (`print.labels/{token}`), so long selections do not go in the address. Bars come from picqer/php-barcode-generator (EAN-13 when the code is a valid one, else Code 128), stretched to the label width (`preserveAspectRatio="none"`), digits printed under them. In-store barcodes: prefix (2 digits, default 20, the GS1 in-store range) + 10-digit running number + check digit, added to the base unit like any barcode (sync, audit, uniqueness as usual).
- **Adjustment photos:** stored privately (`stock-photos/` on the local disk), path accepted only from that folder; served by `stock-photo/{line}` to `stock.view` / `stock.adjust` / `stock.adjust.approve` at the branch; the "required" setting is checked at submit and post (not on drafts), for remove lines whose reason is damaged, expired, spoilage or theft. Photos stay on the server they were taken on (not replicated to branch servers).
- **Cycle counting (Stock Controller release 2):** computed on the fly per store, nothing stored but the count itself (note `Cycle count YYYY-MM-DD` marks today's). ABC by value moved out (sales, transfers out, negative adjustments) × average cost over 90 days: A < 80% cumulative, B < 95%, C the rest; intervals 30/60/120 days from the last posted count with that product counted; "often wrong" = a difference in two of the last three posted counts, interval halved. Only products with stock are proposed (zero stock is checked by sales and receipts). *My day* reads only, scoped to the stores the person may see (`stock.view`), and starts the count through `StockCountService::start` (permission `stock.count`, blind).
- **No access, with the reason (owner 2026-10-22):** `Authorizer::allows/allowsAnywhere` record each refusal for the request (`AccessReason`); `errors/403` shows the exception's own message when it says something, else the last refused permission (its label from the module catalogue) and where, plus up to three people with `admin.roles.manage`; *Ask for access* (`access.request`, throttled 5 per 10 min) notifies them and is audited. Nothing is granted automatically. `NoForbiddenLinksTest` (run with `CRAWL=1`; CI job `links` on every pull request, in parallel) signs in as every role, company-wide and at a branch, and opens every link the menu and dashboard show; a second case loads the sample data and follows one link of every pattern on each page — each page in its own savepoint so a failing query inside a page is reported and does not poison the run.
- **Trading name:** the till's `company.name` is the branch's legal entity, else its industry's, else the primary one (`company.group_name` keeps the tenant); the back office shows the industry's legal entity when the person works in exactly one industry (chosen or the only one they can use).
- **Release 4 (dosage, alerts, shifts):** dosage is a product field (usual directions) copied onto the till line and stored on `sale_lines.dosage` (capitals), outside the sale's idempotency hash; labels are built on the till (ESC/POS per label with a cut, or the print window), not on the server, so they work offline. Payment alerts run after the sale commits (`DB::afterCommit`), never fail a sale, and hand e-mail/SMS/WhatsApp to the relay (`Messenger::later`, queued rows) so a till's sync never waits for a provider; the daily summary runs every 5 minutes and sends once per company per day after `alerts.summary_at` (cache key). Automatic shifts are enforced on the server when a till opens a shift online (name by the latest-starting template that has begun; trading hours per branch; one opening per shift per day; a manager's PIN via `SupervisorApproval` with `pos.shift.grant`, recorded on the shift and audited as `shift.opened_granted`); offline openings are named but not blocked. Sign-in itself is not blocked, so a teller can always close and count after hours.
- **Batch corrections:** only the expiry date is corrected in place (`InventoryService::correctBatch`, reason required, audited `stock_batch.corrected`). A batch's id is a UUIDv5 of its number (`StockBatches::idFor`) on every node, so a number is never renamed: a wrong number is fixed by a correction adjustment (remove from the wrong batch, add to the right one), which keeps the ledger true and lets later deliveries of that batch join it.
- **Superadmin = SyncLytics support (L7, owner 2026-10-22):** role `superadmin` (all permissions) hidden from every pick list; L7 is never grantable or editable from the back office (`assertLevelGrantable`), only by `erp:support-account` (system actor, audited). Always `requiresMfa`; excluded from the licence's user count; each sign-in notifies holders of `support.access.grant`.
- **Expiry at the till:** the catalogue carries `expires_on` = earliest dated batch with stock at the till's store (the batch FEFO sells next); amber within 90 days, red once past.

## Pricing rules (2026-11-02)
- Owner request: a client sells at cost × 1.40; other clients price differently. Rules, not a fixed formula: multiply, markup, margin or cost + amount; company, category (inherited down the tree) or product; per price list. Free (owner).
- Cost = the latest posted delivery per base unit plus its landed-cost share (owner choice: latest cost with freight), not the average: prices should follow what the next restock costs. Average cost of the stock only before any delivery.
- Result is the shelf price with tax inside by default, before tax as an option (owner); converted to the list's own tax treatment with the product's tax group.
- On a cost change: rises at once, drops for approval by default (owner), with "always at once" and "always for approval" per rule. Never selling below a new cost matters more than a manager seeing every rise; lowering prices is a commercial decision.
- Only the standard price (min qty 1, no dates) is touched: bulk breaks and promotions stay hand-made.
- Set at head office only (like price lists); branch-node deliveries are caught by the hourly run there, since synced documents do not pass through posting. Repeated runs are idempotent and do not repeat messages.
- Latest delivery: posted_at, then the UUIDv7 id (time-ordered) when two share a second.

## CRM (interface stage 2, 2026-11-03)
- Paid add-on `crm` (owner: stage 2 paid; Oheneba's licence includes it): named on the licence like Integrations, not part of "all features", so existing licences do not get it unasked.
- Built on what exists: customers (and their consents), Quotes & orders, the message log and its providers. A deal makes its quotation; confirming the order (or releasing its credit hold) wins the deal at the order's value — no double entry.
- Leads are separate from customers until converted, so the customer list stays people who bought; converting links to an existing customer with the same phone instead of a duplicate.
- Records belong to a branch; a person works those of the branches they hold the CRM rights for. Owners of leads/deals and people given follow-ups must hold `crm.manage` for that branch.
- Four rights (view, manage, campaigns, setup); campaigns separate because they reach many customers at once. Marketing gets campaigns; converting a lead also needs `customers.manage`.
- Campaigns go only to people who agreed to that channel (Ghana Data Protection Act; WhatsApp and SMS rules), each address once; WhatsApp needs a Meta-approved template name. E-mails carry a signed unsubscribe link whose page asks before acting (mail scanners open links). Messages are queued in the message log (retries, practice companies never send).
- Kept at head office (or a cloud/standalone server), like customers' accounts: no sync to branch servers in this stage.
- Pipeline drag-and-drop uses the browser's own drag and drop (no extra library); on phones the stage is changed on the deal.

## Projects and job costing (interface stage 3, 2026-11-03)
- Paid add-on `projects`, named on the licence (owner: stage 3 paid). Replaces the planned "Projects & Tasks" module; branch reservations of it are deleted.
- Billing per project (owner): fixed price by milestones, time and materials, or internal. Milestones cannot exceed the agreed price.
- Costs collected automatically (owner: all four): stock issued/returned (own movement types, returns at what the project paid), supplier bill / PO service lines and expense claims charged to a project (expenses when paid, bills when posted), approved time at the person's cost rate. One append-only `project_costs` row per source (unique), so nothing is counted twice.
- Time (owner): weekly timesheets with a timer; a manager approves (never their own); only approved time is costed or billed. Timer rounds to the nearest minute.
- Books (owner: project as a dimension): every journal line can carry the project. Billed projects hold stock, bought-in and expense costs in Project work in progress until invoiced — T&M: the costs on the invoice; milestones: all costs to date at each milestone — or finished, then Project costs; income to Project and service income. Internal projects post straight to Project costs. Staff time stays a management cost (salaries are already expensed through payroll) to avoid counting pay twice.
- Invoices for time, milestones and bought-in costs use a per-project service product (not stock-tracked) so the normal invoice, tax and receivables apply; materials invoice as their own products. Amounts are before tax.
- Hourly cost and billing rates per person (company-wide), project rate fills a missing billing rate; seen only with projects.manage.

## Service desk and maintenance (interface stage 4, 2026-11-03)
- One paid add-on `service` for both (owner: stage 4 paid). Replaces the planned modules Helpdesk and Assets & Maintenance; their reservations are deleted.
- Tickets from customers by WhatsApp, e-mail and a web form, from staff for customers, and from staff for themselves (owner: all three). WhatsApp reuses the existing intake: staff turn an entry into a ticket, and a customer with an open WhatsApp ticket (busy in the last week) has later messages added to it rather than new order entries. E-mail via the provider's inbound forwarding (no mailbox polling): a secret key in the address names the company; a reply is matched by the ticket number in the subject and the same sender. The web form has a hidden robot trap and a rate limit; links to rate are signed and the rating page asks before it records.
- Deadlines (owner: with alerts): answer and fix by priority, around the clock (shops open long hours; working-hours calendars can come later), clock stopped while waiting for the customer, warning at 75 % to the person, escalation to managers once when missed, resolved tickets close after N days (setting).
- Maintenance (owner: own register, planned maintenance, breakdowns and repairs, customers' equipment): plans by days and/or meter open one work order at a time with lead days; parts by stock movement at cost; labour valued at the person's project cost rate or a company rate; outside technicians via supplier bill lines; downtime from the breakdown to done.
- Books: own equipment parts → Repairs and maintenance; customers' equipment under warranty or contract → Warranty and after-sales costs; chargeable customer jobs → cost of sales and invoiced (parts at the customer's price list, labour typed, before tax as a service).
- IoT (owner: yes): `Maintenance::breakdown(tenant, asset, title)` opens one urgent breakdown per asset (further alarms append) for stage 5's sensors.
- Settings of a paid add-on show only when the licence has it.

## Sensors / IoT (interface stage 5, 2026-11-03)
- Paid add-on `iot` (owner: stage 5 paid).
- Connections (owner: all three, open by default): any device posting to its own secret address (40-character token in the URL, rate-limited; GET allowed for devices that can only call a link); a recommended / supplied model (to be confirmed by the owner); SensorPush and Tuya clouds read every 5 minutes (credentials encrypted; Tuya requests signed as documented).
- Measures (owner: all): fridges, cold rooms (2–8 °C), freezers (−25 to −15 °C), rooms (15–25 °C, 30–65 %), power, doors; defaults editable per sensor.
- Alarms (owner: bell + WhatsApp/SMS to those on duty, breakdown work order, silent sensors): only after the sensor's delay out of range (door openings are not alarms), checked again every minute without waiting for the next reading; reminders every 15 minutes until acknowledged; managers after 30 minutes; WhatsApp when a provider and approved template exist, else SMS; each person's channel choice respected. Fridges, cold rooms and freezers linked to equipment open one urgent breakdown work order (repeats add to it).
- Records (owner: log with signed checks): every reading kept (unique per sensor and time; future times taken as now), a daily summary for fast logs and charts, signed checks, alarms closed only with what was done; the monthly log printed from the browser (no PDF library).

## Back-office desktop app (2026-11-03)
- Owner asked for an installable back office, "maybe Oracle / Java". Chosen (owner): a **Tauri shell** like the till, showing the server's back office — not a Java rewrite (hundreds of pages to rebuild and keep in step, Oracle Java's per-employee commercial licence, a 100+ MB runtime, nothing gained since the logic and data live on the server). Free (owner).
- Separate app from the till (`desktop/`, own identifier and config file) so office PCs do not get the till's hardware commands and tills keep their own start-up.
- Only the chosen server opens in the window; other links go to the default browser. Downloads are saved to Downloads with a free name and opened. The computer details cookie is the till's, so the audit log already understands it.
- No self-update yet: it needs a signed update feed on a server SyncLytics runs (same gap as the licence server); updates are installed over the old version, like the till.

## One line per row in lists; quieter connection notices (2026-11-03)
- Owner: lists should be clean — totals only, details on hover, names on one line. Done once for every list by binding a `TextColumn` subclass in the container (Filament builds columns with `app()`), not by editing ~100 columns: descriptions go into the tooltip, wrapping is off, long text is cut with the whole of it on hover. View pages and prints keep the full detail.
- "Could not reach the server" kept popping up in browsers and the desktop app: Filament shows it for any failed fetch, including the bell's 30-second refresh on a shaky line (its failure handler has no exception for the bell) and for unrelated statuses (403, 404, 422). Replaced by our own handler: a background refresh must fail twice in a row before anyone is told, once, with "Connected again" after; a click that failed is always told; leaving the page is not a failure; each status gets its own words.

## Shift report: grand total first, branch in the heading (2026-11-04)
- Owner: the shift report must show the shift's grand total, and the branch (it showed only the company). Redesigned as one page led by key figures; the grand total is every payment method less returns refunded, the same figure as *Sales total* on Till shifts and on the till's close screen.
- Built on the shared PDF exporter (an optional summary, total rows, signature lines) rather than a separate template, so the company heading, watermark reference, page numbers and the export audit stay the same as every other PDF.


## IotTest clock pinned at mid-day (2026-11-05)
- The alarm test moves the clock on about 49 minutes and expects one `iot_days` row, so it failed when started shortly before midnight. Pinned to today at 12:00 for the whole file. Today rather than a fixed date, because the test licence is issued relative to now.
- The pin is the first line of `beforeEach`, not the top of the test: moving the clock back after set-up puts the users created there in the future and the alarm test's notification check fails. Product code unchanged: one day row per day is correct.

## SES Licensing: offline generator and sync (2026-11-04)
- Owner: a separate desktop app issues licences offline and syncs both ways with the licence server, the server being master. The ERP keeps only the verifying side and the sync API; the app has its own private repository and is never shipped.
- Same key format and package rules as `VendorLicensing`, pinned both ways by test vectors (`LicenseSyncVectorTest` here, `license.rs` there), so the ERP accepts its keys unchanged.
- Device trust: a one-time code (hash stored, 15 minutes) registers an Ed25519 public key; every request is signed, with time and nonce. Chosen over a shared HMAC secret so the server holds nothing that can impersonate the device. Replies are not signed: TLS covers them, and the app checks each pulled key's signature itself.
- A change feed (`vendor_sync_changes`) gives pulls a cursor instead of comparing `updated_at`, which can repeat and miss rows. An advisory lock keeps its numbers in commit order.
- Merging is field by field against the last copy both sides had, done in the app; the server only compares versions. Only the same field changed to two values is shown to the person. Revocation and "replaced by" always win.
- Invoices and payments sync (owner, 2026-11-05). They are posted documents, so a push adds one and never edits one, through `VendorBilling`; only voiding changes an invoice. SES-Billing's own invoices are not part of this: the app still only reads `billing.json`.
- The app numbers invoices `SES-YYYY-NNNN` so it can issue offline without taking a number from the server's gap-free `SYN-` series. Two copies offline can clash; the second renumbers itself on sync, and the log records it.
- App updates go through the licence server, not GitHub: the repository is private, so its releases cannot be fetched without a token in the app. Links go only to registered devices; the installer is verified with a key whose private half stays off the server.
- Routes are at `api/license/sync/*` beside the existing `api/license/checkin` (the master prompt's `api/v1` was not what the check-in uses).
- A pulled key is not re-signed or altered, and the check-in server still needs its own key file to sign answers.
- The check-in address goes in a key only when ticked per licence, off by default: a key naming a server that is not live would make the installation read-only after 30 + 14 days.

## Landed costs in the stock sub-ledger (2026-11-05)
- A landed cost's stock share has no stock movement (see *Landed costs*, 2026-11-01), so the stock sub-ledger is now the sum of movement values **plus `landed_costs.to_stock_minor`**. That is the same figure `AutoPoster::landed_costs` debits to inventory. Goods sold later go out at the raised average, so their movements carry the share back out: the sum of movements falls below what came in by exactly what the landed costs added, and the two parts together reach zero when the stock is gone.
- **Across servers:** the snapshot of a landed cost now carries its charges and lines. It moves the average with no movement, so nothing else would tell another server. On arrival `ReplicationApplier` inserts each line once and adds `avg_after − avg_before` to the average there: the per-piece amount, not `to_stock_minor` over local stock, so a piece costs the same on every server while stock is out of step, and a difference, not the sender's figure, so a delivery only this server has seen is kept. Landed costs replicated before this have no lines on the other servers and were not backfilled.
- Read from the header `landed_costs`, not `landed_cost_lines`: the header is what the auto-poster posts from, and it has `tenant_id`.
- `StockCostRuns::booksHold` (added the same day, PR 141) is the same figure per store and product: same movement filter and rounding, plus the landed share. It uses the lines because it needs the product; their total equals the header by construction. A cost run moves stock out at `booksHold`, so it carries the landed share out in movements while the share stays in the sub-ledger's second term; the two cancel and the sub-ledger lands on on hand × new cost.
- No backfill: the figure is computed on read. Go-live reconciliation's *stock value* uses the same `GlCheck::subLedgers`, so it follows.

## Cost runs: cost from the selling price (2026-11-05)
- Owner: a client's products were loaded with no cost, so stock value is unknown; use their 1.4 to work out cost, as a feature for any client, on selected or all products. Free (owner).
- Answers: 1.4 = price ÷ 1.4 (a percentage-of-price form also offered). Tax default **shelf price** (owner, and for that client), with "remove tax first" as an option. Past sales: one catch-up entry. Existing costs skipped by default, replacing is an option. Two people by default, one person as a setting. Books: Opening balances (to clear) at the go-live date by default; the accountant may choose the account.
- It is the retail method (IAS 2): an estimate standing in for cost, so the accountant should agree the factor.
- **Stays a ledger:** a pair of movements per batch and bin (out at what the books hold, in at the new cost), as a unit change does; nothing is edited, the average follows by itself, and a run on a level leaves the sub-ledger at on hand × cost. Whole pesewas per unit, so one unit carries the rounding and the books end exact.
- **Top-up:** a delivery on no-cost stock sets the average for all of it while the books hold only the delivery, so "already has a cost" would leave the value short. The run tops the books up without touching the cost, only where stock really came in at no cost.
- **Catch-up** is one journal per branch, not edited sales: posted sales are immutable. Reports per sale keep showing no cost for those; the accounts carry the correction.
- **Selling prices and pricing rules are not triggered:** the cost came from the price, so following it would go round in a circle.
- **Undo** skips products whose cost has moved since (a real delivery): undoing would throw a real cost away.
- A run prepared by someone scoped to some branches is fixed to those stores, so the approver posts the same run. Runs are head office only.
- Serial-numbered and consignment products are skipped, not estimated; zero-stock products get no average (a delivery sets it), only their catch-up.

## Direct purchases (2026-11-05)
- Owner asked for a stock adjustment reason "consignment with cost" for goods that never pass through purchase orders; the sample was a supplier invoice paid by MoMo. An adjustment cannot carry the supplier, VAT or payment and books to Stock losses, so owner chose both: a Direct purchase form (opened from Stock adjustments too) that makes the usual documents, and a costed reason for stock with no paperwork. Free (owner).
- Reuses goods received, bills and payments instead of a parallel path, so reports, the supplier's account, input tax and the real-cost comparison on cost runs all see it. Those services take `authorised: true` because the document carries its own approval: a branch manager may approve one without holding payables rights.
- Owner's answers: VAT inclusive or exclusive per invoice, tax per line; stock staff enter, manager approves above a limit (default GHS 500), not their own; selling prices entered with a margin check, applied at posting (a warning, not a block); clearing account for costed stock (3310, equity, beside Opening balances).
- Withholding tax is not kept back on a direct payment: the sum paid is the one on the invoice.
- **Consignment at an agreed cost per unit** (`products.consignment_cost_minor`), alongside the existing share of the price. A product is one or the other: consigned stock comes in at no cost, so sharing a product with own stock would break the weighted average. Refused rather than splitting stock by owner. Tax is not added on consignment: the bill at settlement carries the agreed cost.
- Settling consignment was only under Fashion; *Consignment to pay* opens it to every industry.
- No reversal of a posted direct purchase: as with a delivery, a return to the supplier puts it right.
- Serial-numbered products are refused here: each number is entered on Goods received.

## Errors say what happened (2026-11-05)
- Owner: errors must tell exactly what happened; a supplier's code is always automatic. "Something went wrong on the server" hid a fault only the server log could name.
- `PlainError` turns a failure into plain words: the field or rule, or the exception and where in the program. Never raw database text, which holds people's data and the query; the reference finds the full error in the log. Shown to signed-in back-office users only; the sign-in page and the API say nothing more than before.
- Tests run inside a transaction, so "numbers are taken inside the document transaction" could never fail under test; `DocumentNumbers::$outerTransactions` makes it fail there as in production, for every number in the system.

## Owner's list of 2026-11-06
- All free (owner). Stage 1 first: printing and the drawer were failing at the till.
- **Till permissions:** Tauri refuses a remote page any app command not named in a capability, and we named none. Local set-up page: every command. The server-hosted till: only those `pos/src` calls, and a test keeps that list honest. The back office: back to set-up only.
- **PDF limit from measurement:** 2,000 rows crashed at 512 MB; 1,000 took 27 s and 470 MB; 800 keeps a margin on a 512 MB server. Refused with what to do, not truncated, on screen lists; scheduled reports keep their note.
- **Price list as a table page**, not a report builder: filters and Export already exist on every list. Cost and margin need `pricing.manage`.
- **Bulk batches:** existing stock goes to OPENING with no expiry (owner chose not to add an expiry sheet); products already on are untouched.
- **Answers for the next stages:** every return needs a manager's PIN by default (Off / Allow / Require, value limit optional). Back-office refund chosen per return. Blood pressure: fee plus a reading on the patient. Medicines rule, reasons, return slip and returns report all wanted.
- **Back-office returns stay ordinary returns:** a document for the two-person step, then a sale of kind return on the receipt, so returnable quantities, points, consignment, tax and reports need nothing new. Till, device, shift and sequence became nullable; everything that reads them treats a missing till as "back office". Money refunds name their account on the payment, so the books credit that account and no shift counts it.
- **Quarantine is a store, not a status:** stock keeps its value and batch, tills only sell from their own store, and disposal, returns to suppliers and transfers already work on a store. Reorder figures that add up all stores will count it until it leaves; accepted for now.
- **One permission for the till PIN** (`pos.return.no_receipt`, relabelled) rather than a second one, so nobody who approved returns loses that on update.
- **Health checks:** a product with `reading_kind`, so the fee, tax, reports and receipts need nothing new. Flags are screening prompts on common limits, shown as advice; the pharmacist should agree them. Back-office access needs `pharmacy.patients`, because these are health records. A bad reading never refuses a sale: it may arrive from an offline till hours later. Immutable: taken again, not edited.

## Expiry sheet (2026-11-07)
- Stock in OPENING has no date: no warnings, and earliest-expiry-first sells it after everything dated, so old stock would sit unseen. Owner first chose no sheet, then asked for it once that was explained.
- An importer, so Check, errors and the audit come with it. Moves use `batch_assign` inside the warehouse, as switching batches on does: no value or quantity changes, so no stock adjustments to approve, one per row otherwise.
- A date with no batch number dates batch OPENING itself, which is per product, so it applies in every store; a batch number keeps stores apart.

## Returned medicines go back on sale by default (2026-11-07)
- Owner reversed the first choice: a returned medicine goes back on sale, and quarantine for medicines is an option (`returns.medicines_to_quarantine`, off). Damaged and expired goods still go to quarantine whatever the setting: that is the reason given for the return, not a rule about medicines.

## Licence page in plain words (2026-11-07)
- The owner found the page unclear. The licence keeps short codes; `LicensePage::covers()` turns them into names for reading only. Paid add-ons get their own row, because "Finance and HR" wrongly described them.
- `retail_wholesale` can be on a licence while its module is still planned, so the page says *not available yet* rather than implying it works. A supermarket runs on Grocery.
- A new shop takes its first stock from the opening stock sheet, not a stock count: a count starts with no lines where nothing is on hand, and stock it adds has no cost. Guide 6.1 and `docs/grocery.md`.

## Second shift on the same day needs a manager (2026-11-07)
- A cashier closed her morning shift, signed in again two minutes later and opened an empty one; the next cashier then had to close it on handover. The rule only matched the same shift name and only ran with automatic shift names.
- `AutoShifts::beforeOpen`: any shift the person closed on this till since the start of the local day needs a manager PIN and reason (`till_closed`), with or without shift names. Taking over from someone else stays free. Offline opening is unchanged and is reviewed as before.

## Industry codes given by the system (2026-11-07)
- Owner expected the code to be automatic, as supplier codes are. `IndustryService::nextCode`: the first six letters or digits of the name, with a number replacing the last characters if taken. It is fixed after saving because it starts new SKUs; existing SKUs never change anyway. Branches that switch on a module still create their industry by themselves.

## Staff confined to their industry; no accidental shared products (2026-11-07)
- Owner: "All industries" only for people who control several industries; items were being created in all industries by mistake. Cause: the Industry field was optional, an empty value meant shared, and someone with no switcher had no chosen industry, so their forms and lists covered everything.
- `IndustryContext::selected()` now returns the only industry of someone without a company-wide grant. The switcher no longer depends on security level. Warehouse, till and legal-entity grants count towards a person's industries; a legal-entity grant no longer means every industry.
- `CatalogService::saveProduct` decides the industry, so forms, files and every other caller get the same rule. A new product needs one; "shared" is an explicit value (`IndustryContext::SHARED`) for company-wide people. A system actor keeps the old behaviour for demo data.
- Owner options: `catalog.shared_products` deliberate (default) or never; `access.company_wide` managers (default) or owner and support. Managers means level 4 and above, plus the read-only auditor, who looks at the whole company by nature.
- Existing company-wide staff are listed, not changed: the system cannot know their branch, and removing access on install could stop tills. `AccessService::$limitCompanyWide` is off in tests because the `staff()` helper grants company-wide for brevity.
- "Move all" is a product action, not a migration: which industry is right depends on the client. Suggestions use stock on hand and 12 months of sales; products used in several industries get no suggestion.
- Price lists keep their optional industry: an empty one is the normal list for the company, and it does not put items on the wrong till.

## Codes given by the system (2026-11-07)
- Owner: branch codes and every similar code automatic, "once and for all". `App\Support\Codes`:
  - `fromName`: one word keeps its start; several words share the length (PHAOSU); `glue` keeps words apart for price lists and tax groups, whose code names a file column (`price_staff_price`). A taken code gets a number at the end.
  - `numbered`: a series after the highest used (T03, V01, PHAOSU-W2). Gaps are not reused, so a code never comes back.
  - `after`: a suggestion only, for typed codes.
- Services make the code when none is given and keep a saved code even if another is sent, because codes start receipt numbers, SKUs and file columns. Forms show the field read-only. Imports, tests and sync can still pass a code. The licence app's sync still requires one: SES Licensing sends its own.
- Owner chose to keep typed: account numbers (the accountant's plan), bins (the shelf label), table numbers, units, bank and card numbers. The form suggests the next table, bin or account number in the type or heading.
- Industry codes use the same rule ("Bakery Two" → BAKTWO, not BAKER2). Existing codes are untouched.

## ZionEX Suite; pinned list headings; menus inside the window (2026-11-07)
- Menu panels were placed left or right by where the tab sat when the page loaded, and could open off-screen. Now they are measured each time they open and on resize, and shifted just enough to fit (`place()` in `layout/tabbar.blade.php`).
- Pinned headings need a scrolling box: each list scrolls inside `.fi-ta-content-ctn`, sized to the window, so headings, the sideways scrollbar and the page controls stay in view without JavaScript. The first column (after the tick box) is sticky. The header becomes a slim sticky bar once the page is scrolled (`html.zx-slim`), with hysteresis so shrinking never bounces the page. Phones and print keep the old flow.
- Rows per page: Filament already keeps it for the session; `localStorage` keeps it per list on each computer, as the owner chose. A stored value is applied by the same select, so access rules are untouched.
- Name (owner: everywhere): `brand.name` is ZionEX Suite, and older `.env` values ("SES Labs", "ZionEX") show it too. `brand.slug` (`zionex`) keeps release and backup file names stable, and `brand.json` `slug` keeps the guide PDF name. The till becomes ZionEX Till and the office app ZionEX Suite. Their identifiers do not change, so settings stay. Windows treats a new name as a new app, so an NSIS hook (`installer-hooks.nsh`) silently runs the old uninstaller first (its app data is kept). The unsent-sales folder is now Documents\ZionEX Till; older files stay in the old folder and are still loaded with Import till file.

## Opening stock by barcode or name (2026-11-07)
- A new shop's stock sheet lists products before they have SKUs, many without barcodes. `StockRows::productOrName` uses the SKU, then the barcode, then the exact name (spaces and case ignored) among the warehouse's industry and shared products. Two products with that name are refused, never guessed. Only the opening stock file matches by name; adjustments and counts still need an SKU or barcode.
- An empty or zero quantity is skipped, so one sheet can list every product and be uploaded after the count. A product left out can be loaded later the same way.

## Barcodes unique per industry (2026-11-07)
- Six supermarket products were refused because the pharmacy had products with the same pack barcode. The owner chose separate products per industry (own name, price and stock) over one shared product.
- `barcodes.industry_id` is the product's industry (null = shared), backfilled by migration. The unique index is `(tenant_id, code, COALESCE(industry_id, zero))`. The service also refuses a code that is on a shared product, or on any product when the new one is shared, because a shared product sells everywhere.
- Lookups take the industry from where the scan happens: the warehouse's branch for stock files and supplier orders, the handheld's branch for WMS (its offline catalogue is now limited to that industry and shared products), and the till's branch, whose catalogue was already limited. With no industry (head office) a code on several products is ambiguous, and the file asks for the SKU.
- `moveToIndustry` and a changed industry on save move the barcodes with the product, in the same transaction, refusing a code already used in the new industry.

## Large imports in the background (2026-11-07)
- A supermarket's 2,467 products failed with "Something went wrong on the server". Import checks the whole file and then imports it, two passes of about 2 minutes each on the client's server, and Caddy gives a request 5 minutes (`read_timeout 300s`). The progress card froze because it kept the last figure when the server stopped reporting.
- Files over `ImportService::$backgroundFrom` (500 rows) are saved as a `queued` DataImport and run by `erp:imports`, the same `run()` updating that record. It is scheduled every minute with its own cache lock (one at a time) and also started straight after the upload where PHP-FPM can finish the response first (`fastcgi_finish_request`). No queue worker is needed, so Ubuntu, Windows and Docker installs work unchanged. The person gets a database notification. A `running` import untouched for 3 hours is marked failed. Smaller files stay instant.
- The same file (hash) cannot be queued twice while waiting or running. The page polls every 2 s while its import is waiting or running.
- Time left: seconds only under a minute (`Progress::timeLeft`, and the same in the progress card).
- Installer (Ubuntu): the cron file is moved aside before the backup and code swap, and the script waits up to 15 minutes for `schedule:run` / `erp:*` processes of that copy's user. An EXIT trap puts it back if the update stops, and step 8 writes it again. Windows already stopped its scheduled tasks during an update.

## Import after a check (2026-11-07)
- The owner checked 2,467 products in the background and then had no way on: the page clears the file when it is queued, and the only signal was a bell entry. `ImportService::importChecked` imports from `stored_path` with the same options and column matching (now kept in `options._mapping` for every run). It refuses a file already imported, one no longer on disk, and rows with errors unless the person chooses to skip them. Large files go to the background again.
- `?show=<import id>` opens a result; the bell notification links there. `followBackground` (the page's 2 s poll) shows a persistent message when the run ends.

## Desktop reconnect screen (2026-11-07)
- The owner saw Edge's "can't reach this page" inside ZionEX Suite. WebView2 shows its own error page for a failed navigation, and no page script runs there. So the app listens to WebView2 `NavigationCompleted` (webview2-com): a failure with a network status (timeout, unreachable, cannot connect, disconnected, name not resolved, reset, invalid response), or HTTP 502/504 from Caddy, opens the local page in reconnect mode with the address to return to. Downloads and cancelled navigations are not failures. A page that goes offline mid-use (`offline` event) goes there too.
- Owner choices: return automatically (checks back off 5, 10, 15, 30 s, and run at once on `online` or when the window is shown again); support contact after 5 minutes; never show the server URL or IP. The return address must be on the saved server, otherwise the app goes back to `/admin`.
- Support contact comes from the server (`<meta name="zx-support">`: brand vendor, phone, e-mail), so a reseller's clients see the reseller. The app keeps it (`remember_support`) for when the server is out of reach, and falls back to SyncLytics'.

## Off-site backups as a paid add-on (2026-11-07)
- Owner: paid for new clients only; cloud and remote destinations only; Oheneba gets it on its key (founding client). Off-site copies already existed (S3-compatible, Google Drive, SFTP, folder), so this gates them rather than building them.
- `offsite_backup` is in `VendorLicensing::ADDON_FEATURES`: named on the licence, never implied by "all features". `Destinations::allowed()` is checked when a destination is saved (Backups page) and before each copy (`BackupService::run`, which records "not copied" so the run shows partial). The low-level `Destinations` calls stay ungated for tests and restores.
- Grandfathering: migration `2026_12_22_100001` marks existing s3/gdrive/sftp destinations `grandfathered`. They keep copying and can be edited, but not switched to another paid type. A restore from any destination is never blocked.

## ZionEX artwork (2026-11-07)
- Four rounds with the owner: his concepts (slanted Z, orange), three tech directions, three ERP directions in navy and teal (liked Hubtel's friendliness), six versions of the Modules mark, then twelve typefaces. Chosen: Modules with a teal diagonal (C), the name in Sora Bold, navy and teal. Every round is kept in `branding/concepts/`.
- The artwork is generated: `make-artwork.py` draws the mark and lock-ups; `wordmark.json` holds the lettering as shapes, made once from Sora (OFL) by `make-wordmark.py` with fonttools. No font is shipped or needed. `npm run brand` now also makes the ZionEX Suite desktop icons and calls the till's Tauri tool directly.
- One-colour versions draw the spare modules as outlines, because without tints the grid would otherwise read as an "I".

## Side-menu layout fix and the layout check (2026-11-08)
- The owner's recording: in the side-menu look, lists showed about two rows and the slim title bar sat mid-page. `stick()` in look-head measured `nav[aria-label="Main menu"]`, which is also the side menu (full height). It now keeps only bars across the top (shorter than a quarter of the window, starting near the top) and caps the result at 160 px. The side look starts at 4rem before the script runs, and `.zx-pnav-wrap` and `[data-zx-part]` use `--zx-stick` instead of a fixed 7.5rem.
- Prevention: `pos/scripts/layout-check.mjs` checks 3 looks × 2 sizes × 5 pages against the running dev server. Run against the old code, it reported 18 problems, all in the side look; it passes on the fix. It needs a signed-in browser and the dev data, so it runs on the development PC (rule in CLAUDE.md), not in CI.
- Old icons on the desktop and taskbar: the exe had the new icon, but Windows cached the old one. A `NSIS_HOOK_POSTINSTALL` sends `SHChangeNotify(SHCNE_ASSOCCHANGED)` and runs `ie4uinit -show`. A taskbar pin to the earlier "ZionEX Back Office" has to be pinned again by the person.

## Archiving industries, legal entities and branches (2026-11-08)
- The owner asked to archive ones created by mistake, unused, or closed, so they are not assigned by mistake. They are archived, never deleted: sales, stock, books and audit point at them. Archived means not active, so every list that already offered only active ones leaves them out. The pickers that offered every branch or company now offer those in use, plus the one already on the record being edited (marked archived), so an old record still shows its branch.
- Archiving is the only way to take one out of use: it needs a reason, is checked and audited, and can be restored. The free *Active* / *In use* switches are removed, and saving a form no longer changes it. Rows already switched off are marked archived by the migration.
- It refuses while something depends on the record. A branch with tills still enrolled is refused because a till may hold sales it has not sent yet: revoke each device once it has synced. A branch takes its stores and tills with it, and restore turns back on only those it switched off (`archived_children`). Restore checks the licence branch limit and refuses a branch whose industry or company is still archived.
- Archived branches do not count towards the licence limit (licence page, branch creation, licence check-in). Free: housekeeping, not a licence option.
- History filters (e.g. sales by branch) still list archived branches, since past sales are reported by them.

## ZionEX loader (2026-11-08)
- The owner asked for a loading animation like the one in their recording (dots that regroup), using the logo, wherever it applies. It is the Modules mark: a wave across the nine modules, with the Z's diagonal lighting as one. It is CSS inside the SVG, so there are no scripts or libraries; it is inlined so each page's theme colours it; it stops moving for people who ask for less motion; and it has no ids, so it can appear on a page more than once.
- One source, `branding/product/loader.svg`, copied by `npm run brand:loader` to the server, the till and the two desktop opening pages, so they cannot drift apart. A test checks the server copy matches.
- Back office: shown while the next page opens, only after 0.5 s, so quick pages never flash it. It uses the browser's Navigation API (Edge, Chrome, WebView2), which tells a real page change from a download or from the page changing its own address; other browsers fall back to links and forms. It never blocks clicks and goes away after 15 s if the server sent a file instead of a page. Filament's own small spinners on buttons and tables stay: they mark one control, not the page.

## Progress card and background imports (2026-11-08)
- The owner's recording: during a background import the lower-right progress card kept popping up with other figures than the page and "About 2 s left. Please keep this page open". Cause: the card shows when any request of the page takes over 0.9 s and reads the person's progress figure. The page's 2-second refresh was sometimes slow while the server was busy with the import, so the card showed the import's figure and worked out the time left from when that refresh started.
- Fix: progress records whether the work runs in the background. The card leaves background work to its own page and shows only work the page is waiting on. The time left is worked out once, on the server, from when the work started, so the page and the card can never disagree.

## Till enrolment and the computer-name header (2026-11-08)
- A new supermarket till could not enrol: "Cannot reach the server" with working internet. The till's every request carries `X-SES-Client` (the computer's name, network card, address). A header may only carry Latin-1 characters, so a name with a character such as *’* makes `fetch` throw before anything is sent, and the till reported it as a network failure. The header is now ASCII with JSON `\u` escapes (the server's `json_decode` reads them back unchanged), and the message adds the browser's reason in brackets so the next unexplained failure shows its cause.
- The PC's name turned out to be plain (DESKTOP-…), and Edge on the same PC reached the server (401 for a test code), so the failure was inside the app. The app runs on the PC's own WebView2, which updates separately from Edge and can be years old where updates are off (that PC still runs Windows 11 22H2). Every till request set its time limit with `AbortSignal.timeout`, missing before Chromium 103: the call threw before sending. `timeoutSignal` uses it where it exists and a timer otherwise. The bracketed reason will confirm it, or show whatever else it is.
- The till web app comes from the server, so this ships with the server release; no new till installer is needed.

## Archive everywhere (2026-11-09)
- The owner: archive anything that cannot be deleted for record keeping, so it does not get in the way (prompted by a revoked till device). One mechanism for all: `ArchiveRules` lists each kind with its label, permission, what its switch means and what must happen first; `ArchiveService` does the reason, the checks, the audit row and the outbox event; `ArchiveUi::apply` adds the status column, the *In use* filter (default) and the buttons to a list.
- Switches: where *Active* / *In use* only meant in use, Archive replaces it (restore switches it back on). Where the switch has its own meaning (a product *for sale*, a promotion *running*, a plan *offered*), it stays; archiving turns it off and restoring leaves it off, because it may have been off on purpose. Records without a switch (devices, employees, departments, roles, equipment, sales channels) are left out of their pickers by `archived_at`. The `Archivable` concern keeps an archived record switched off whatever a form or import sends.
- Documents are not archived: they are cancelled or voided, and hiding them would weaken the books and audit trail.
- The checks protect what history and money depend on: stock, balances, open shifts, enrolled devices (unsent sales), open orders and jobs, the only owner, standard roles, accounts the system posts to or a sub-ledger owns.
- The migration marks rows already switched off as archived only where the switch meant "in use" (a product not for sale is not archived).
- A branch takes only its stores and tills that were in use, marking them archived with the branch reason; restoring brings back exactly those.

## What tills and receipts show (2026-11-09)
- The owner: receipts showed "Recorded on this till while offline — sent to the server automatically", and the till showed "Digital receipt: available once this sale reaches the server". Such details are not for customers or tellers; sensitive information stays in the back office.
- Paper (till receipt on screen and ESC/POS, server receipt, drawer slips, the print layout for invoices, statements and orders): no connection state and no visible licence reference. This changes the 2026-10-15 decision: the reference stays hidden as zero-width characters in the company name on server-printed documents (`license:trace` still reads it), and the till no longer receives it at all, so till receipts carry none. Back-office exports keep the visible `Ref`; only staff read them.
- Till screens: plain words without "server", queue counts, error codes or the audit log. The licence status sent to the till is only whether selling is blocked, with one plain line; warnings about the end date stay in the back office.
- The browser's technical reason for a failed request (added on 2026-11-08 to find the enrolment problem, which turned out to be an out-of-date Windows) is kept apart and shown only on the enrol screen, which an administrator uses.

## Every industry independent (2026-11-09)
- The owner: the supermarket's categories and users showed in the pharmacy, and the other way round; "make sure every industry is independent". Owner decisions: customers separate per industry; suppliers separate, with sharing allowed; existing categories split by their products; an industry's users list shows only its staff, company-wide people only under All industries.
- How: records that belong to an industry carry `industry_id` (null = shared on purpose) and a global scope (`BelongsToIndustry`) that applies `IndustryContext::visibleIds()` to every query: the chosen industry, else the person's own industries, else nothing (company-wide people under All, head-office tills, background work); a till uses its branch's industry. A global scope rather than list-by-list filters, so pick lists, global search, widgets and the till cannot leak. Code and duplicate checks that must see every industry use `withoutIndustryScope()` (customer, supplier and style codes stay unique company-wide); a customer's phone is unique within its industry, a brand's and category's name within its industry.
- Lists of branch-bound records that ignored the industry now filter by the branches of the industries in view; lists that belong to a product, customer or supplier follow it; journal entries show when they have lines in the industry. Records without a branch show only under All industries.
- Company-level set-up stays shared on purpose: tax rates and groups, units, roles, departments, accounts and bank accounts, message templates, CRM stages. They are the company's, and splitting them would duplicate the books' structure.
- Backfill (migration): categories and brands by their products, copied when used by both; customers by where they bought (receipts and invoices), else their home branch, else the first industry; suppliers by the products they supply and their orders (both = shared, none = first industry); promotions by their products and categories; styles to fashion, choice groups to restaurant; campaigns shared.
- Customers created by code without an industry get their home branch's industry, else the industry in view or the person's only one, else none (shared: integrations and the like). Forms require the choice from people who cover several industries, tills use their branch's, and imports ask on the page.

## Archive dialog button and new windows in the desktop apps (2026-11-09)
- Archive did nothing (owner's recording). `modalSubmitAction(fn (Action $a, …))`: Filament passes the dialog's own button only to a parameter named `$action`; a differently named parameter typed `Action` received the row action itself, which became the dialog's button and only reopened the dialog. Tests called the action directly, so they passed. A test now checks the dialog's button. No other dialog in the code had this.
- Print preview / Print copy did nothing (owner's screenshot, in ZionEX Suite). The buttons are links that open a new tab; WebView2 under Tauri (wry) cancels new-window requests unless the app handles them. `on_new_window`: the server's own pages open with WebView2's own pop-up window (`Allow`: same profile, so signed in, and `window.print()` works); other sites open in the normal browser in Suite, and are refused on a till (it has no browser and should not open one). This covers every such link (receipts, statements, orders, invoices, certificates, exports opened in a tab).

## Print in the desktop apps: same window (2026-11-09, second fix)
- Suite 1.0.7 still did nothing (owner: version 1.0.7, works in a browser, nothing at all in the app). Reproduced by running the app with WebView2's remote debugging port and driving it with Playwright: `window.open` reached `on_new_window`, a click on the `<a target="_blank">` did not. tauri-plugin-opener injects a click handler that opens target-_blank links through the plugin (`open_js_links_on_click`, on by default); the server's own URLs are not allowed to open outside, so the click was swallowed before the new-window request. The till app has no opener plugin.
- Fix: the plugin's link handling is off; `on_new_window` decides. The server's pages now open in the same window (the main window navigates, the pop-up is denied) instead of Windows' own pop-up, so nothing depends on WebView2's pop-up windows. Print pages show Back when there is a page to return to and Close in a browser tab.
- The earlier note (1.0.7) put it down to WebView2 dropping new windows; that was only half of it. Verified this time in the real app.

## Owner's list of 2026-11-09
- Receipts: no "Software by SyncLytics"; the maker's number and website on one line, just above "ZionEX Suite · Powered by SES Labs" (white label: neither).
- Menus: related pages under small headings inside a section, by the label in the menu (`Look::SUBGROUPS`). By label rather than by each page's sort number, so the grouping lives in one place; a page not listed stays at the end of its section (under "Other"), so nothing drops out of the menu. A tab with one section (Purchasing, Finance) shows its groups as columns. The classic look keeps Filament's own menu.
- Pinned bars: the top bar and the tab band were both pinned to the very top, so the band covered the bar once scrolled. The band now pins under the bar (`--zx-topbar-h`, measured), so search, industry and the menus stay in view.
- Flicker: reproduced by scrolling a short page in small steps. When the header turned slim (scrollY 60) the browser's scroll anchoring moved the scroll to 8 to keep the content still; with smooth scrolling that crossed the switch-back point. The height the header loses now stays as margin under it: scrolling is continuous (60 → 72 → 84, and back to 0 without a jump).
- Cost runs on chosen products were working: the chosen products already had a cost, which a run leaves alone unless told to replace it. The preview now says why there is nothing to do, and *Replace their costs too* (draft runs) switches that on and works the run out again, audited.

## Pricing per industry; plain words (2026-11-09)
- The owner: a user with Price Manager for the supermarket branch could not see the price screens. On 2026-11-03 pricing and tax set-up were kept to company-wide grants (one shop then). With independent industries (own products and price lists), the owner chose: a price manager for a branch or industry prices their own industry. `Authorizer::industryIds` counts industry grants, branch grants (the branch's industry) and legal-entity grants (its industries); warehouse and till grants do not reach an industry. Company price lists, the default list and tax remain company-wide: tax is the company's legal set-up, and a company list is shared by every industry.
- Every price write is checked against the record's industry in the service: a product's prices against the product's industry, a list against its industry (before and after a change), a rule against its product, category or list, each suggestion against its product.
- Plain words (owner: "fix it anywhere technical words appear"): role limits shown and entered in cedis and percent (`Plain::limits`; a figure of a thousand million cedis or more means no limit); the audit log shows actions, records, sources and changes in words, with the technical action under it for searching. The stored values do not change.

## Correcting a direct purchase before it is posted (2026-11-10)
- The owner: a direct purchase waiting for approval could not be edited, so a mistake found when posting (here a batch already recorded with another expiry) meant entering it all again. Nothing reaches stock or the books until posting, so correcting is safe. Who: whoever entered or sent it (with the direct-purchase right at the store), or an approver for the store. It stays waiting for approval, no second sending; the change is audited as `direct_purchase.corrected`.
- Separation of duties is unchanged: the preparer and sender still cannot approve their own. An approver who corrects someone else's purchase may still approve it: the correction is theirs and on the record, and requiring a third person in a small shop would leave the purchase stuck.

## What to order: a fixed order (2026-11-10)
- Found while checking a CI failure on another change: the What to order list took products from the database without an ORDER BY, so their order (and what fell on which page) was whatever PostgreSQL returned; a test of page 2 failed now and then. The list is now in natural name order, then code. The other paged lists (suggested levels, expiry, sign-offs) already had an order.

## Prices set by hand stand until a newer cost (2026-11-10)
- Owner report: direct purchases' selling prices did not take effect (Cytotec 10.00 a tablet showed 5.00). Probed on the client's data, read-only: DP-HQ-000003 did set 10.00 on Retail per tablet; four days later a rule suggestion (cost × 1.40 from GRN-HQ-000004, the same delivery, 209 / 60 = 3.48 → 4.88 → 5.00) was approved and replaced it. Reproduced in a test: without the fix the scheduled `erp:pricing-rules` job (recent deliveries) re-suggests the price after posting.
- Cause: `PricingRules::follow` did not know a price had been set on purpose after the cost it works from. With `rise_auto`, a deliberately lower price would have been raised automatically. Fix: `prices.set_by_hand_at`, set by the product form / price files (CatalogService) and a direct purchase's new price, cleared when the rules set a price; the price also remembers the product's latest delivery line at that moment (`set_by_hand_cost_line_id`), and `follow` leaves a price set by hand while that is still the latest cost, dismissing its pending suggestions. A delivery line, not a time: times are kept to the second, and a price typed and a delivery posted in the same second must still be told apart (the first draft compared times and failed three tests). No database link on that column: prices reach branch servers apart from deliveries, in any order, and the rules do not run there. A newer delivery brings a new cost and the rule works again. Reorder levels already followed this pattern (automatic levels never over a product's own figure).
- Repair (migration, once): existing prices count as set by hand unless the rules set them last; each posted direct purchase's price that a rule later replaced citing that purchase's own delivery is put back and audited (`price.restored`); anything changed by a person afterwards is left. Pending suggestions that would undo a price set by hand after their cost are dismissed.

## The Owner runs the business; the technical side is IT and SyncLytics support (2026-11-13)
- Owner request: "Remove all technical roles from the owners role… to make sure the system stays safe even when anyone gets access to owners PC or credentials." Answers: the owner keeps a read-only view of users and access; IT Admin access changes go to the owner or Superadmin for approval (72 h), Superadmin acts directly and the owner is told; settings split business/technical; Oheneba handled by SyncLytics support for now; free for every client; the support-account and remote-consent switches are Superadmin only; extras: passkey/2-step for IT, owner re-confirms big money, new sign-in alerts, IT activity page (later steps).
- The Owner role stays '*' in the catalogue and is reduced per company only once an active Superadmin or IT Admin exists (grant of it_admin, erp:support-account, the migration). **Why:** a fresh install has only the owner; removing it there would leave nobody able to add a user. Until then a banner asks the owner to hand it over. New technical permissions skip a reduced owner (AccessCatalogSync).
- Kept on the owner: `admin.users.view` (see users and access; Who can do what already needs only audit.view). Kept as business: support.access.grant (the owner's consent to device access), sync.review (stock and money decisions), ai.usage.view, iot.manage. Made technical: api.manage (keys and webhooks reach the data from outside); min level 4 so IT Admin can hold it. General and Branch Managers keep pos.settings (till printer and scale at the till).
- Accounts stay apart both ways (owner ↔ technical role): one stolen login never holds both. The last IT administrator cannot be revoked. The approver of an IT request is the authority for business power: granting a role already needs every permission in it, which IT Admin does not hold (step 2 builds on this).
- Settings carry 'who'; enforced in the Settings page and in branch own-values (OrgService). Superadmin-only: security.support_account and remote.consent (owner chose "Superadmin only": a stolen owner login must not lock support out).

## A request without an answer is cut off after a minute (2026-11-13)
- Owner report: a direct purchase stuck at 5 lines; a reload worked, losing the typing. Not a limit: the form adds lines past 8, new or corrected (browser and Livewire tests). Reproduced by holding one Add-a-line request unanswered (a line that stalls without breaking): Livewire queues the page's later requests behind it, Filament greys the button, no error fires, so the page waits for ever with no message.
- Fix: every back-office page gives a request 60 s; without an answer, and with no progress reported by the server (`progress.status`, so imports and bulk changes are never cut off while they report), the fetch is aborted. Livewire treats it as a failed request, which frees the page; the entries stay on screen and go with the next request. A persistent notice says what happened and, because the server may have done it, to check before saving again. 60 s, not less: an invoice read by AI or a large report can take tens of seconds on a slow line. Proven in the browser with the request held: the page recovered and the typed invoice number stayed.

## IT Admin asks; the owner or SyncLytics support approves (2026-11-13)
- Owner's answer: "IT asks, Superadmin or owner approves, but Superadmin does it, owner is alerted. Superadmin has unrestricted access." Requests lapse after 72 h.
- Needs a yes: a new user; a change of e-mail, username, phone, password, level or sign-in method, or switching an account back on; giving access; changing a role; another person's till PIN; resetting another person's two-step sign-in. **Why:** each either gives power or opens an account to someone else (a new password or authenticator on a finance manager's account is a takeover). At once: revoking, narrowing, switching off, renaming, a lost card. **Why:** taking power away is the safe direction and must not wait. A staff card stays immediate (the PIN is still needed).
- The request is enforced in AccessService (not the screens), so no other path skips it. On approval the same method runs with the approver as actor: levels and "hold every permission you hand out" are the approver's (IT does not hold business permissions, so IT alone could never hand out a cashier role); technical permissions are checked against the IT person who asked (the owner holds none). The asker must still hold the admin permission when it is approved. Nobody decides their own request or asks about their own account.
- Refused at once, not sent: a change to an account above the asker's own level (the owner's PIN, two-step sign-in or details, even with approval: that would be a takeover of the approver), technical permissions the asker does not hold (they could never be approved), and the SyncLytics level. New users and access at higher levels go to the owner: deciding those is the approval's purpose.
- Stored payloads never contain a password or PIN: only hashes (User's hashed cast keeps an already-hashed value).
- Support's direct changes notify everyone holding settings.business except support (that permission is the owner's alone).

## Sign-in protection for the owner, IT and SyncLytics support (2026-11-14)
- Owner's choices: passkey or 2-step for IT, with a shorter idle sign-out; alert the owner on new sign-ins with a one-tap "This wasn't me" that signs it out everywhere.
- Always a second step for the owner, IT and support, whatever `security.mfa_from_level` says: that setting is now technical, so it must not be able to remove the owner's second step. IT and support: authenticator app or passkey only (a WhatsApp or e-mail code can be intercepted or forwarded; NIST 800-63B treats out-of-band codes as restricted). The owner keeps the code by message if chosen.
- Idle: 15 minutes for IT and support only (the owner and staff keep the session rule). Server-side in SignOutWhenIdle, counting page loads and Livewire requests that carry input or call a method, not `$refresh` polls (the bell every 30 s would otherwise keep a session alive for ever); the page also signs itself out (all tabs share the last-input time).
- New computer = a computer key (lasting browser ID already used for System → Computers and the audit log) not seen in any earlier `auth.signed_in` of that person; the first sign-in ever is not reported. No new table: the audit log is the record. Watched: the owner and IT (support's every sign-in already tells the owner).
- "This wasn't me" goes further than signing out: by default it also locks the account (untick to only sign out). **Why:** whoever signed in may know the password, and the back office has no e-mailed password reset; SyncLytics support restores the account after a call (new password, new authenticator). The link shows a page and the button acts, so mail scanners opening the link change nothing; signed, 7 days.

## Opening stock after selling has started (2026-11-15)
- Owner: SUPBOG counted before its first sale; the count was loaded after selling began, and some products sold below zero. The opening import refused any product with stock history, i.e. every product sold. A stock adjustment instead would put the whole stock through profit and loss (found / surplus) instead of opening equity.
- Till sales and returns no longer block an opening balance; receipts, adjustments, transfers and an earlier opening still do. On-hand = count − sold since, which is right because the count came first (the owner confirmed). A count made after selling began would need set-to-count instead: the guide says to ask SyncLytics.
- No cost on a row: the product's cost on file (average here, else its supplier's last price) instead of no value (owner's choice).
- Known gap left for a separate change: a sale below zero is costed at the average, which is empty then, so its cost of goods is nil and the books keep the opening value of goods already sold. A settlement (cost the oversold quantity when stock comes back in) is the proper fix.

## Sales below zero are costed when stock with a cost comes in (2026-11-15)
- Found while loading SUPBOG's opening stock: a sale with no average cost (nothing with a cost in yet, or below zero) posts no cost of goods; StockProjection::newAverage treats the negative on-hand as 0, so the oversold goods were never costed and the opening value of goods already sold stayed in the books. Owner: free for every client; from now on only (no backfill: it would move past months' figures).
- Settled in StockLedger at the moment stock with a cost comes in, as a pair of `oversold_cost` movements (out at the incoming cost, back in with none). **Why a pair:** the ledger values stock as the sum of its movements (GlCheck ties the books to that sum), so the settlement must be a movement with value; out and back in keeps the quantity, and an incoming row without a cost leaves the average alone. Posted as cost of sales against stock.
- How much: the least of what came in, how far below zero it was before, and what was sold at no cost and not yet settled or caught up by a cost run. **Why:** a sale costed at the average (stock had a cost, then ran out) is already costed; a cost run's catch-up (estimated from the price) already costed some; never more than came in, the rest waits for the next delivery. Settled at the incoming cost, the best evidence of what those goods cost. Till returns, cost runs, unit changes and moves inside a warehouse do not settle.

## A shift opened twice is one shift (2026-11-15)
- Owner report: SUPBOG Till 1 showed 149 items needing a supervisor; Retry and Export did not help. Probed on the server (read-only): 146 sales on the Dual Monitor PC and 7 on the Exit Teller PC refused with *The shift for this offline sale was not received*, each after a queued shift open refused with *This till already has an open shift*. Every refused shift id (UUIDv7, so it carries its creation time) was created 8 to 30 seconds after a shift the server had accepted on the same PC, by the same person; the server's shift that morning had 0 sales. The Open shift button had no busy guard: a second press on a slow line started a second open with a new id, queued when the connection looked unsteady, and the till kept whichever finished last.
- Fix in the till (one open at a time; buttons greyed while working) and on the server, so tills not yet updated and the refused sales are covered: an offline shift open by the same person on the same device within 10 minutes of a shift the server has is that shift (alias table, not a rename: the till keeps using its id). **Why 10 minutes:** the observed gaps were under a minute; two genuine shifts by one person minutes apart on one till do not happen (a close comes between, and its shift is then the one matched). A different person, or longer apart, is still refused.
- Sales that reach a shift after it was counted are accepted (they are real) and listed for review (`after_count`): the count was made without them. Ordering on retry: the till sends refused items in their original order, so the second open comes before its sales.
- Export unsent sales on the desktop till: not changed in this fix (the till already saves the same signed file every 15 minutes in Documents\ZionEX Till\Unsent sales); to be checked separately whether the button's download works in the desktop app.

## IT and support activity, and the list filter bug (2026-11-15)
- Owner's choice (2026-11-13): "Owner sees all IT activity". Step 5 of keeping the owner on the business and IT on the technical side: the owner cannot change the technical side, so they must be able to see it. One read-only page, built on the audit log (which cannot be changed), rather than a new log: nothing new to keep in step, and every row already has who, when, what, the computer and the reason.
- What counts: **everything** IT Admin and support did (even business screens, should they reach one), plus **technical changes by anyone** (users, access, access requests, roles, devices, computers, settings, sync, remote sessions, API keys, modules, backups, licence, sign-in security such as two-step and passkeys), so a change made by someone else with a technical role, or the owner, is visible too. Left out: a person's own dashboard and favourites (not a change to the system), and everyday trading (it is on its own screens). "Technical people" includes anyone who *ever* held a technical role, so taking the role away does not hide what they did.
- Who sees it: the owner, support, and anyone allowed to read the audit log. Not staff.
- Found while testing: Filament passes a filter's query by the **parameter name** `$query`. Thirteen filters used `$q` and got an empty query: they silently did nothing, and Customers → *Owes money* crashed the list. **Why a scan test, not one test per filter:** the mistake is in the name, so a test that reads every Filament file stops it everywhere, including filters not written yet.

## Confirm it's you before money leaves (2026-11-15)
- Owner's choice (2026-11-13): "Owner re-confirms big money", limit GH₵ 3,000 (2026-11-15). Applied to whoever does it (step-up authentication, as banks do), not only the owner: the risk is a session left open or stolen, whoever's it is.
- Above the limit: supplier payments made at the screen, expense claims paid, payroll paid, money moved between accounts (back office), staff loans paid out, credit notes for returned goods. Always: credit notes with no goods back (a debt written off), new bank or MoMo details for a supplier or a member of staff (payments could be redirected), and changing the limit (a stolen session must not raise it first). **Not:** a branch banking its takings (money into the bank), a payment recorded by an approved direct purchase, the API, the server, the tills (PINs and their own approvals).
- Enforced in the domain services, for people at a screen (actor source web), with a session time window of 5 minutes, so it cannot be skipped by another screen. The note opens the confirmation in a new tab so the form keeps what was typed; then the person presses again. Ways to confirm: authenticator code, passkey, a code by WhatsApp or e-mail (SignInCode), or the password for someone with none of these. **Why not a code field on every form:** one page covers every money screen and every way to confirm, including passkeys.

## Notes and the guide PDF no longer collide between open changes (2026-11-15)
- Owner: "the notes and guide keeps happening. find a lasting fix." Cause: every change edited the top of CHANGELOG.md and docs/STATE.md and the end of docs/DECISIONS.md, and rebuilt the guide PDF (a binary git cannot merge). Any two open PRs therefore conflicted, after every merge.
- Fix: one note file per change in each of `changes/`, `docs/state/`, `docs/decisions/` (the pattern of towncrier, changesets and architecture decision records): new files never collide. `npm run notes` folds them into the three shared files in one PR before a release, which nothing else touches at that moment. The guide PDF is a build product: generated locally from the chapters (and not needed by the release, which does not ship it), so it is git-ignored. **Not chosen:** `.gitattributes merge=union` (git-only; GitHub's own mergeability check does not run merge drivers, so PRs would still show as conflicting), committing the PDF only on main (still a binary to merge between branches).
- Still possible: two changes editing the same paragraph of the same guide chapter. Rare; resolved by hand.

## A manager approves till actions from their phone (2026-11-15)
- **The request.** The branch manager is not always near the till, and typing the manager's PIN at the till shows it.
- **The owner's choices:**
  - remote approval for returns and refunds, voids and removed lines, discounts and price changes, and opening the drawer with no sale;
  - the manager answers from a phone notification and a page, confirming with a passkey or fingerprint;
  - free for everyone.
- **One rule for both ways.** A remote yes needs exactly what a PIN yes needs: the same permission and limit for that till, and never the cashier. It is checked when the request is made and again when the till uses it. The till sends the request id in place of the PIN, so every existing approval point accepts it without changing its rules.
- **Single use, short life.** The manager has 10 minutes to answer, and the till has 10 minutes to use the approval. It only works on the same till, for the same cashier and the same kind of action, and for no more than the amount asked. **Why:** an approval must not be saved up and spent on something else.
- **Confirm it's you on every remote yes** with a passkey, fingerprint or authenticator code. One confirmation covers 5 minutes. **Why:** a phone left unlocked must not approve refunds.
- **Phone notifications use Web Push, not WhatsApp.**
  - They are free, instant and need no provider, and the page opens in one tap.
  - The server makes its own key pair once; the private key is stored encrypted.
  - Notifications go out after the server has replied, so the till never waits.
  - iPhones need the site added to the home screen (an Apple rule).
- **Staff card at the till for approvals too.** The manager scans their card instead of typing their username, so only the PIN is typed.
- **Removing items.**
  - Until now the till let cashiers remove items freely. A company setting (off by default) now asks a supervisor above an amount.
  - What counts is the quantity taken off since the last approval. Typing over a quantity is not a removal, and a lowered quantity is caught at payment.
  - Offline, the till checks the supervisor's PIN against their offline sign-in.

## The new back office: how it is built and introduced (2026-11-16)
- **The owner's choices:**
  - rewrite the back office (and later the till) in React with Fluent UI v9, so it looks and feels like a Windows program;
  - two looks: a NetSuite-style menu across the top (the default) and a slim side menu (Oracle-style template);
  - move screen by screen, daily work first;
  - everyone moves to it after release 1, with a link back to the classic back office for a few releases;
  - keep today's sign-in page for now;
  - free.
- **One source of truth.** The new app asks the server for the menu, and the server builds it with the current back office's own code, so permissions, modules, licence and the owner/IT split stay identical. Business rules stay in the domain services; the new screens only call them.
- **Old screens inside the new frame.** They are framed without their own menus. **Why:** people see one menu and one look from day one, and each rebuilt screen simply replaces its framed version. Only the same site may frame them (SAMEORIGIN, frame-ancestors 'self' are unchanged).
- **The address is `/office`, not `/app`.** On installed servers `/app/*` already carries the live updates (Reverb); found by checking the installers before release.
- **In the till's JavaScript package (`pos/`).** One install, one CI job, the same tests and type checks; the release build adds one step.
- **Pinned Fluent versions,** at least two weeks old, exact, like the other pinned tools.
- **Not a reproduction** of NetSuite or Oracle: their layout ideas, our name, colours and content.

## To-do, and everyone into the new back office (2026-11-16)
- **To-do lists the items, not counts.** People decide faster when they see the order number, who asked and the amount. The rules are the dashboard's own (`MyApprovals::KINDS`): only kinds the person may approve, where they may, never their own. So To-do can never show more than the pages behind it.
- **Till requests are answered in To-do itself.** A cashier is waiting at the till. Every other kind opens its own page, which already has the full approve or turn-down logic; that logic is rebuilt screen by screen later, not duplicated now.
- **"Confirm it's you" inside the page.** The same rule as on the Till requests page, shown in a dialog so the manager stays in To-do.
- **Signing in opens the new back office** (the owner's choice for release 1):
  - A page someone was going to (a notification's link) still opens.
  - Their chosen home (Today, a favourite) opens inside the new frame.
  - The classic back office is one click away both ways, for a few releases.

## Staff card generator and card-only sign-in (2026-11-16)
- **The request:** cards generated and printed straight away, so staff scan instead of typing.
- **The owner's choices:**
  - default: card plus PIN; option: card alone;
  - printing on an A4 sheet and on a PVC card printer;
  - free.
- **A barcode (Code 128), not a QR code.** Many supermarket scanners are laser scanners that cannot read QR codes; every scanner reads Code 128. New codes are shorter (`SLB1-` plus 14 characters, 70 random bits), so the bars stay wide enough to read on a card. Old cards keep working.
- **Printed once, never kept.**
  - A card's code is stored only as a hash, so it can be printed only when it is made.
  - A batch's codes sit encrypted in the cache for 10 minutes, for one print page that only its maker can open.
  - **Why:** a copied link or a later visitor cannot print a duplicate card.
  - The code is never printed as text, so nobody can type it in.
- **Card alone is off by default.** With it on, whoever holds the card is that person at the till.
  - Approvals still need the PIN, or a manager's yes from their phone.
  - A card-only sign-in does not replace the till's offline grant: the grant holds the PIN hash that offline approvals need.
  - Offline, the card alone works only if the grant was issued while the company allowed it (signed `card_only` flag).
- **Sign-in screen fix:** the screen used to swap the username box for "Staff card scanned" as soon as `SLB1-` arrived, so a scanner's later characters and its Enter could be lost. It now waits for the Enter. Found by the new end-to-end test; not confirmed on a real scanner.

## The product form in the new back office
- **Saved by the same service, through one translation layer.** `ProductForm::save` turns the form's values into exactly what the current form sends to `CatalogService::saveProduct`. All rules (SKU, PLU, medicines need batches, serials versus batches, packs without stock, recipes, the buying unit) stay in one place.
- **Hidden sections are not sent.**
  - Found: sending empty values for a module the company does not use would clear data a product may still hold (for example from an import).
  - Decided: only the sections shown are sent.
- **The base unit is not sent once stock has moved.** The service would refuse it. The form shows it locked with the way to change it (Change the unit on the product page), so a stray pick cannot block the save.
- **Prices need the pricing permission for the product's industry**, as on the current form. Without it they are neither shown nor sent, so they are never wiped.
- **Quick add picks an existing entry** with the same name (or unit code) instead of making a second one, as the current form's "+" does.
- **Form fields live outside the page component**, so typing never rebuilds them. The browser check types into a field to prove it.

## Products in the new back office
- **Split:** release 3 (products and stock) is too large for one change. Products (list and product page) come first, then the product form, then the stock screens. Release 2 was split the same way.
- **The product form stays classic for now.**
  - Found: it has ten module sections (medicine, serials, containers, consignment, health check, services and packs, restaurant recipes, units, prices) and the AI description.
  - Decided: rebuilding it properly is its own change. Until then New product and Edit open it framed, as other pages not yet rebuilt do.
- **Every action of the current list is kept, through the same code.** Labels, the bulk changes and Switch on batches for all call the same services (CatalogService, Labels, UnitChangeService via `ProductResource::changeUnit`). Export prices and the cost run hand the ticked products over through the same session keys, so the two screens cannot drift apart.
- **"Every product that matches" is sent as the filters, not as ids,** so ticking 1,500 products does not mean sending 1,500 ids. The server picks them again with the same filters, inside the person's industries, capped at 5,000.
- **Stock on hand follows stock permissions.**
  - Found: the current list sums stock in every warehouse, even for someone who may see only one branch's stock.
  - Decided: the new screen shows only the warehouses whose stock the person may see, and no stock figure at all without `stock.view`.
  - Likewise, the pricing note (it shows the latest cost) needs `pricing.manage`, as the Prices section of the form does.
- **A link to the old list with a search** (`/admin/products?tableSearch=…`) opens the new list with the same search.

## Till sales rebuilt; every request limit on its own counter (2026-11-16)
- **The first rebuilt list sets the pattern for the others.**
  - The server keeps the current screen's rules: who sees which branches, the same filters, the same detail.
  - The list's state lives in the address, so Back, reload and links work.
  - A reusable Fluent table with sortable headings and page controls.
  - "Classic version" stays one click away until the old screens are retired.
- **Rebuilt pages are listed in one place (`REBUILT`).** A menu link, a search result or a To-do item for that page opens the new screen; nothing else changes. Each later screen is added there.
- **Request limits.**
  - The new back office's checks found the favourite star refused after two changes. The cause, confirmed in Laravel's own code and reproduced in a test: a plain `throttle:N,M` is counted per person (or per address), not per route, so every limited route shared one counter. The same applied to the online shop's cart and checkout.
  - **Why fix all of them now:** it was a fault for every install; the new back office only made it visible.

## The vault count in the new back office
- **Found:**
  - The vault count was the last part of release 2 still on the classic screen.
  - The rule itself (blind count, one recount on the first mismatch, the second count booked) already lives in `TellerVaults::check`.
- **Decided:**
  - The new form calls that same service, so both screens follow one rule.
  - The form shows the running total of what the manager typed (it helps them catch a typo), but never the teller's or the expected figure, because the count must stay blind.
  - After a mismatch the boxes are cleared, not kept, so the recount really starts from the tray.
- **Found while checking:** a reload of a deep `/office/…` address 404s under `php artisan serve`.
  - Proven with a request-echo router: SCRIPT_NAME was `/office/index.html` and PATH_INFO was `/shifts`.
  - This is the PHP built-in server, not the app. In Pest the same addresses answer normally, and the installed web servers use try_files.
  - Not worked around in the app. The browser check now reaches the shift by clicking, as a person does.

## A dated waiver for one npm advisory with no fix yet
- **Found:** CI's `npm audit --audit-level=high` began failing on every PR because of GHSA-fc5q-39xc-vjpf: picomatch ReDoS, every release up to 4.0.7.
  - 4.0.7 is the newest picomatch, so no update can fix it.
  - It reaches only build tools: vite, vitest and vite-plugin-pwa (via tinyglobby, fdir and workbox-build), all devDependencies, matching our own file patterns at build time.
  - `npm audit --omit=dev` finds nothing: the till and the browser never run it.
- **Decided (owner, 2026-11-17):** waive exactly this advisory until 2026-12-31 rather than stop auditing build tools.
  - `pos/scripts/audit.mjs` (`npm run audit`, used by CI) still fails on any other high or critical advisory, and on this one once its waiver has ended. This was checked both ways.
  - When picomatch ships a fixed release: update it (`npm update picomatch`) and remove the waiver.

## Stock adjustments in the new back office
- **Every rule stays in StockAdjustmentService.** The form saves through `saveDraft`, which replaces the lines in order, and the actions call `submit`, `post`, `reopen` and `cancel`. Approval above the limit by someone else, photos of losses, batch and serial rules and disposals by a second person therefore behave exactly as before. A refused line says its number ("Line 2: …").
- **The approval warning uses the gross value**, as posting does, not the net value shown (a decrease shows as negative).
- **Live figures on each line** (Available, After, Value) come from a small shared endpoint over `Fields::stockOf`, limited to warehouses the person may see. Transfers, counts and requests will use the same endpoint and `UnitPicker`.
- **Photos** are uploaded when chosen (validated as an image, at most 5 MB) and kept on the private disk under `stock-photos/`. The service only accepts a path there, as before.
- **Found:** the current form warns when the same product (and batch) is on two lines. The new form now does too (`alsoOn`).
- **Checked without touching the dev data:** the browser check opens the form but saves nothing, and draws one adjustment from an answer made up in the browser. Posting is proven by the server tests.

## Stock counts in the new back office
- **StockCountService decides everything:** start, record, submit, post and cancel. A blind count's expected figures are hidden by the current screen's own rule (`StockCountResource::showsExpected`), applied on the server, so a counter never receives them.
- **Found: a product counted again replaces its earlier count** (StockCountService::record: "replaces an earlier entry for the same product and bin"). That is deliberate, because a recount corrects. My first test assumed counts add up; the test now proves the replacement instead. Because the classic form says nothing about it, two lines naming the same product in one entry would silently keep only the later one. The new Enter counts dialog therefore names those lines and does not save until they are combined, and the guide says to add them up.
- **Found: the person who submitted a count may not approve it** (`own_document`). The test proves this, and a second person posts.
- **Lines are shown in the order they were counted** (their UUIDv7 id); count lines have no `created_at`.

## Export on the rebuilt lists
- **Found:** every classic table gets Export (Excel, CSV, PDF) from `TableExport::group()`. The rebuilt lists of releases 2 and 3 had none, which is a feature the new back office had quietly lost.
- **One export for all of them, from the screens' own queries.**
  - Each screen's list is now split into filtered query, order and row. Both the list and `ListExport` use them, so a file always matches the screen: same search, filters, order and branch or warehouse scope.
  - A separate export query per list would drift.
- **The same Exporter as the classic back office:** licence check, audit row, CSV-injection guard, the 800-row PDF limit, and file names and layout identical to today's exports.
- **The browser fetches the file instead of following a link,** so a refusal (too many rows, or a licence without output) is shown as a message and not as a page of raw JSON.
- **Every list rebuilt from now on adds its export case** (state note).

## Stock requests in the new back office
- **StockRequestService decides everything:**
  - who may approve, and that the person who asked cannot approve;
  - the order of approvals between industries;
  - the own-product rule and the serial-number refusal when sending;
  - the reasons.
  The screens only gather what the person types and show what the service allows.
- **"Waiting on you" in SQL.** The current menu badge loads every open request and filters in PHP.
  - The new list needs the same rule as a filter that can be paged, so `RequestsScreen::waitingOnMe()` writes it as a query.
  - Rows still show the current list's wording ("Awaiting approval (asking side)").
- **"They have" shows any warehouse's stock,** as the current form does. A branch needs to see what it is asking for. The shared `stock/unit-stock` endpoint is limited to warehouses the person may see, so requests have their own endpoint.
- **The own-product search** between industries is open only to someone who may send that request now. It searches the supplier's industry, plus products with no industry.
- **The Send dialog asks for an own product only on lines with a quantity above 0.** The service needs one only for lines actually sent.
- **The framed example in the office check** moved to Waybills, which is not rebuilt yet.

## Stock on hand and the stock ledger in the new back office
- **The current screens' own queries.** `StockScreen` starts from `StockLevelResource::getEloquentQuery()` and `StockMovementResource::getEloquentQuery()`, not copies of them. Which warehouses and industries a person sees therefore cannot drift between the two back offices.
- **Search also finds a scanned barcode** (exact match), as the products list does. The current Stock on hand searches only SKU and name.
- **The adjustment form finds products as you type** (SKU, name or barcode, products that track stock in the person's industries) and offers the product's units. The service (`InventoryService::adjust`) checks `stock.adjust` for the warehouse, as before.
- **The stock sheet is the same code**, moved from the current page's action into the controller, so the PDF and CSV are identical.
- **Found: no export on the rebuilt lists.** Every current table gets Export (Excel, CSV, PDF) from `TableExport::group()`. The rebuilt lists of releases 2 and 3 have none. Decided: add one shared export to all rebuilt lists in its own change, rather than piecemeal.

## Transfers in the new back office
- **TransferService decides everything:** the same-warehouse refusal, transfers between industries (stock requests only), catalogue and serial rules, dispatch, receive and the difference on arrival. The new screens only gather what the person types.
- **Receive starts filled in with what was sent.** Usually everything arrives, so the receiver changes only the lines that differ. A difference is pointed out in the dialog, and the guide says to explain it in the note, because it goes to the review queue.
- **"Yours to receive" is the current menu badge's count** (in transit to the person's branches with `stock.transfer`), shown as a card.
- **Filter keys `from_wh` and `to_wh`:** `from` and `to` already mean dates elsewhere (sales, the ledger) and in the export's filter description.
- **The available-to-send figure** uses the same shared endpoint as adjustments (`stock/unit-stock`, limited to warehouses the person may see).
- **Found while testing: a test run could stop with "Maximum execution time of 600 seconds exceeded".**
  - Long exports and bulk changes call `set_time_limit()`. The whole test run is one PHP process, and on Windows the limit counts clock time, so a limit set by one test stopped the run once the tests after it took longer than that.
  - Earlier runs passed only because they were faster; this one was slower because the dev server and browser checks were running at the same time.
  - Decided: `Tests\TestCase::tearDown()` lifts the limit after each test. The live code keeps its limits.

## An update keeps the internet name it was installed with
- **Found:** a client server updated with `install.sh --zip …` and no `--domain` stopped answering on its internet name (ERR_SSL_PROTOCOL_ERROR). Confirmed on the server: the Caddy site listed only the IP address and host name with Caddy's own certificate, so the internet name had no site and Caddy refused the handshake. The installer rebuilds the site file from its options on every run, and the release instructions gave the update command without `--domain`.
- **Decided:** the installer remembers. Without `--domain` it takes the name from `APP_URL` in the existing `.env` (the installer wrote it the last time), and the certificate email from the Caddyfile; it says so on screen. Leaving an option out of an update must not take the site down.
- **`--no-domain`** for the rare deliberate move back to the network address, so the old behaviour stays possible but never happens by accident.
- **Not remembered:** an IP or localhost in `APP_URL` (that is the no-domain set-up anyway), and shared-server copies, which already require `--domain`.

## Customers in the new back office
- **Same services, same rules.** Saving goes through `CustomerService::save`, credit through `setCredit`, the opening balance through `openingBalance`, payments through `ReceivablesService::recordPayment`, patient details through `PharmacyService::savePatient`, follow-ups through `Crm::logActivity`, archive and restore through `ArchiveService`. The screens only gather what the person types and show what the services allow.
- **Credit stays out of the edit form**, as on the current screen: it is set when adding at head office, and afterwards only with **Credit** and a reason.
- **Patient details were refused to branch pharmacists.** Found while testing: `savePatient` asked for `pharmacy.patients` company-wide, while the button showed for the permission held anywhere. A pharmacist given the role at one branch saw the button and was refused, on the current screen too. Customers are shared by every branch, so the service now accepts the permission held at any branch, the same rule as the button and the till's health checks.
- **The list's search also matches the contact person,** and the phone written the stored way (+233…) when typed as 024…, as the current global search does.
- **Statement, Follow-up and New deal:** the statement opens the existing print page with the chosen dates; New deal opens the current CRM form, which is not rebuilt yet.
- **Save on the form waits for the industry** when the person works in more than one, as the current form requires it. Otherwise the service would file the customer under the home branch's industry, or none.

## Direct purchases in the new back office
- **Same service, same rules.** Saving, sending for approval, posting and cancelling go through `DirectPurchases` (duplicate invoice numbers, batches on medicines, expired stock, the approval limit and "nobody approves their own" checked there); the scan through `InvoiceScanner::scanPurchase`; a product added from a line through `CatalogService::saveProduct` with the same fields as the current form.
- **Invoice pages are uploaded first, then attached.** The form uploads each page and keeps its path; saving accepts only paths of the purchase's own pages or pages this person uploaded in this sign-in, so a form cannot attach another invoice's file.
- **The margin and short-dated note is worked out on the page** from the unit's factor, as the current form works it out on the server; the posting checks (`warnings`) remain the server's.
- **Found while checking:** the product search answered, but the browser check typed without opening the list; it now clicks the box first, as a person does. Nothing in the screen changed.

## Expense claims in the new back office
- **Same service, same rules.** New claim, Approve, Reject and Pay go through `ExpenseService` (approval limits, "never your own", the expense accounts) as on the current screen.
- **The receipt goes with the claim in one request** and is kept only if the claim is saved; a refused claim deletes the file again.
- **Pay asks to confirm it's you above the company's limit** (`Reconfirm`), inside the back office, as supplier bank details and credit notes do.
- **Release 6 is the spending side of Finance:** expense claims, supplier bills, supplier payments and aged payables, withholding tax. Journals, budgets, month-end, the chart of accounts, bank and cash, money moved, fixed assets and the exports follow with reports and settings, where they are used.

## Goods received in the new back office
- **Same service, same rules.** Accept, refuse and reverse go through `GoodsReceiptService`; notes are still made only by receiving an order (or on the handheld), as now.
- **Labels reuse the Products dialog** (the same choices and the same label service), given the products on the note, so labels look the same wherever they are printed.
- **Supplier waybill** opens the current waybill page (not rebuilt yet): the note's waybill if there is one, else a new inbound waybill for it.
- **The address is `/office/goods-received`**, the words on the menu, rather than the classic `goods-receipts`.

## Invoices in the new back office
- **Same service, same rule.** Credit note goes through `ReceivablesService::creditNote`; invoices are never edited or deleted, as on the current screen. Invoices are still raised only by deliveries.
- **What is still owed comes from one query.** The current list asked the ledger once per row. The new list works out each invoice's open amount in the same query (its ledger entry less what was matched to it, the same sum as `CustomerLedger::openItems`), so it can also filter **Still owed**, sort by it and total it on the cards.
- **Confirm it's you in the back office.** A write-off always asks the person to confirm it is them (`Reconfirm`, `always`). The server answers 428 with the confirm page's address and the page opens in a dialog, as To-do does for till approvals; the dialog is now one shared component (`ConfirmItsYou`) for the screens still to come that pay money out (expenses, suppliers, payroll).
- **Added, not in the current page:** "Settled by" (which payments, credit notes or till returns paid the invoice) and the invoice's credit notes. They are read from the ledger, so nothing new is stored.
- **The warehouse for returned goods** must be one the current list offers (active, a branch where the person may deliver); anything else is refused.

## Purchase orders in the new back office
- **Same services, same rules.** Drafts through `PurchaseOrderService::saveDraft` (pack rules, blocked or unapproved suppliers, agreements and budgets checked there), the buttons through `PurchaseOrderService`, `OrderSender` and `GoodsReceiptService::receive`, Order from a file through `OrderImporter`.
- **Approve is hidden on one's own order.** The service refuses it ("someone else must approve it"); the current page showed the button anyway. The new page shows it only to someone else who may approve.
- **Receive goods stays on the order**, as on the current page, with the same fields; the goods received list itself is rebuilt next (part 3).
- **The pack code is read on the server** (`Gs1::parse`, the same reader the current form uses), so both screens understand the same codes.
- **Adding a supplier from the order** uses the current quick-create rule: one already there under that name or code is chosen instead of making a second.
- **Branch built on top of suppliers** so the two PRs do not change the same lines twice; it merges after PR 211.

## Reorder levels, what to order and suggested levels in the new back office
- **Same services, same rules.** Levels through `ReorderService::saveRule` and `useDefault`; what to order from `ReorderService::suggestions`, with the buyer's changes applied by `ReorderService::change` and orders made by `createDrafts`; moves by `requestMoves`; suggested levels by `SmartReorderLevels`.
- **The buyer's changes stay in the page** (as the current page keeps them in its session) and go with each refresh and with Create draft purchase orders; nothing is saved until the orders are made, except the levels, which save at once as now.
- **One dialog per line instead of four pencils.** The current page opens a small window per value (supplier, quantity, cost, levels); the new one opens one dialog with all of them and Undo, and the levels on a second step.
- **Found while testing:** `Fields::qty` refused unit factors stored with six decimals ("24.000000"), so the current Reorder levels form's unit list failed for every product bought in packs. Fixed in the helper (zeros beyond three decimals dropped, a true fraction shown as is), so both screens work.

## Supplier bills in the new back office
- **Same services, same rules.** Bills through `BillService` (never more than received, the price tolerance, approval by someone else), scans through `InvoiceScanner`, the supplier's own invoice marked entered through `SupplierPortal`, as the current create page does after saving.
- **The form takes a scan or a sent invoice from the address** (`?scan=` / `?invoice=`), as the current one; the classic address carries them over, so Invoices from suppliers' buttons open the rebuilt form.
- **Add a supplier from the bill** has its own endpoint: the purchase order one needs purchasing rights accountants may not have. It keeps the current rule (only people who manage suppliers, and an existing supplier of that name or code is chosen instead).
- **Choosing another supplier clears the received and order lines**, as now (they belong to the supplier); other charges stay.

## Invoices from suppliers and consignment to pay in the new back office
- **Same services, same rules.** Mark entered and Turn back through `SupplierPortal`, Read with AI through `InvoiceScanner::scan`, Settle through `ConsignmentService::settle`.
- **Entering the bill stays on the current form.** Enter as bill and Read with AI open the current supplier bill form (Finance, rebuilt later), as the current buttons do.
- **No page per invoice.** The current screen has none; a row opens a dialog with its facts and buttons, which keeps the list the place to work from.
- **Export on Invoices from suppliers**, as on every current list; Consignment to pay is a small table on the current screen too, without one.

## Supplier payments and aged payables in the new back office
- **Same service, same rules.** Pay a supplier goes through `SupplierPaymentService::pay` (oldest bills first, withholding tax, verified bank or MoMo details, confirm it's you above the limit), as the current dialog.
- **The withholding tax preview is the server's**, worked out by `WithholdingTax::compute` on the bills the amount would settle, as the current dialog does, so what the person sees is what is kept back.
- **One Pay dialog for both pages**, and a Pay button on each row of Aged payables with the supplier chosen (the current page has only the one at the top).
- **A payment row opens its supplier**; the current list has no page per payment.

## Suppliers in the new back office
- **Same services, same rules.** Saving goes through `SupplierService::save` (with the products), approve, block, unblock, verify bank details and the documents through `SupplierOnboarding`, the portal link through `SupplierPortal`, the opening balance through `SupplierPaymentService::opening`, archive and restore through `ArchiveService`.
- **One page per supplier.** The current screen has only a list (with the actions on each row) and the edit form with a Documents tab. The new back office gives each supplier a page, like customers; the classic edit address opens it.
- **Bank details are shown only to the people who keep or check them** (manage or approve suppliers). Others see that details are on file. Before, anyone who could open the edit form saw them, and only managers could open it, so nothing changes for them.
- **Opening balance follows the service's own check.** The current button shows for `finance.journal` held anywhere, while the service asks for it company-wide; the new button asks what the service asks, so nobody sees a button that refuses them.
- **Products supplied search** offers buying units of every active product (as the current form), not only stocked ones as the stock screens do.
- **A document's file is kept only if the document is saved;** a refused upload removes the file again.

## Redirects to an address ending in "/"
- **Found:** on a client server, `https://<domain>/office` answered 302 to `/office` itself (checked with curl on the server); `/office/` served the page. `redirect('/office/')` goes through Laravel's URL generator, which trims a final slash. The dev server never showed it because the check always opens `/office/`, and the web server (Caddy) only serves the app under `/office/*`, so the bare `/office` always reaches Laravel.
- **Decided:** build the full address and use `redirect()->away(...)`, which keeps it exactly, in the three places that send people to such an address (`/office`, `/pos`, sign-in back to the new back office). A test checks each.

## Deep links on the dev preview
- **Found:** on `php artisan serve`, `/office/sales` reached Laravel with `SCRIPT_NAME=/office/index.html` and `PATH_INFO=/sales` (proved with a router that printed `$_SERVER`). PHP's built-in server does that when a folder on the way (`public/office/`, `public/pos/`) holds an index file. Laravel then took `/office` as its own address and looked for a page `/sales`: "Not Found". The same request through the HTTP kernel gave the expected sign-in redirect, so the routes were fine.
- **Decided:** a project `server/server.php` that resets the script to `/index.php` for anything that is not a real file, then runs Laravel's router unchanged. Real files (`/office/assets/…`) and folders are served as before.
- **Why not elsewhere:** installs use Caddy, nginx or IIS, which never load this file; no installer runs `artisan serve`.
- **Proved:** before, `/office/sales`, `/office/todo`, `/office/a/products` and `/pos/sale/x` gave 404 on 8010. After, the `/office` addresses redirect to sign-in (302) like an install, `/pos/…` opens the till, unknown addresses still give 404 and asset files load. `check:office` and `check:layout` pass.

## Bank & cash in the new back office
- **Same service, same rules:** every step through `BankingService` (permission `banking.manage`, matching rules, suggestions only when there is exactly one candidate both ways), so the classic and new pages cannot reconcile differently.
- **The reconciliation keeps its two lists side by side** with the running total of what is ticked, and each button is only on when its step can work (one statement line and an account to post; a reason to ignore), so a step is not pressed only to be refused.
- **Archiving asks for the reason** as everywhere else; it is kept in the audit log.

## Batches & expiry in the new back office
- **Same queries and services as the current page,** so the suggestions, markdown prices and corrections cannot differ between the two while both exist.
- **Add or move a batch stays a draft adjustment** opened next for checking and posting, so the usual approval above the limit still applies.
- **The store is checked on every action,** not only on the page: a changed request cannot reach another branch's batches.
- **The "all batches" list keeps the current limit of 500** (earliest expiry first) and says so when it is reached.

## Chart of accounts, month-end and budgets in the new back office
- **Same services and rules as now:** accounts through `AccountService` (codes, types, purposes, control accounts protected), archive instead of delete, closing through `PeriodService` (refused while anything is unposted or the ledger does not tie; the page shows why before you press), reopening with its own permission and a reason.
- **The budget grid scrolls sideways** with fixed column widths rather than squeezing twelve months into the screen, so account names and amounts stay readable.
- **Spread uses the server's rounding** (the same as the current page), so the months always add up to the yearly figure.

## Financial reports in the new back office
- **One page, eight reports, as now**, with the same filters, so the accountant's way of working does not change.
- **The server writes the cells** (amounts formatted, links, red/green) and the page draws them as they come. The screen and the export then cannot disagree, and the report logic stays in one place (`FinancialReports`), as the classic page's "export what is shown" did.
- **Links stay inside the reports:** an account opens its ledger with the same dates; a journal opens the classic journal page inside the new back office until journals are rebuilt.

## Insights in the new back office
- **Same analytics, same tabs, same rules:** company-wide money and customer figures (cash, customers, pricing) only with company-wide access; loss prevention only with its own permission. The server leaves out the tabs a person may not open.
- **Built on the report tables of the financial reports:** one way to draw and export a report in the new back office, so later reports (stock reports, the report builder) reuse it.

## Journals in the new back office
- **Posted journals stay immutable:** the page offers Reverse (journals typed by hand and opening balances), never edit; automatic journals are corrected at their source document, as now.
- **The form checks the balance as you type** (debits against credits) and only sends filled lines; the journal service still refuses an unbalanced journal, so the rule holds whatever sends it.
- **Control accounts are not offered** on a journal (as now): customers, suppliers and stock are posted by their own screens so the sub-ledgers stay tied to the ledger.

## Report builder in the new back office
- **Same engine, same rules:** runs through `ReportEngine` (permissions, branch scope, company-wide datasets) and saves through `ReportService` (only who saved a report changes, sends or deletes it; a schedule needs a recipient and its own permission).
- **The builder's choices stay on the page, not in the address;** a saved report has its own address (`?report=…`) to bookmark or share. Export sends the choices with the request so the file is exactly the report shown, with the "Open" column left out.
- **Runs as choices change** (the text filter after a pause), as the current page does, so there is no separate Run step to forget.

## Returns in the new back office
- **Built on the till sales list's filters,** so a return is found the same way as a sale (period, person, search) and branch access is the same.
- **The return slip is one method used by both back offices** (`ReturnsReport::slipPdf`), so the slip cannot differ between them; the new back office calls it without the classic page's on-screen notices.
- **The 30-day summary keeps the current rule:** one person is named when they did more than half of the returns and at least five.

## Stock reports in the new back office
- **The current pages' queries are reused, not copied:** the screen sets the classic page's filters and calls its methods, so the old and new pages cannot drift apart while both exist.
- **Move asks first, then opens the draft transfer** to check and dispatch, as the current page does; nothing leaves the store until it is dispatched.
- **Part 4 split in three PRs** (shrink and slow stock; batches and expiry; returns): batches and returns each carry their own actions and are easier to check alone.

## Withholding tax in the new back office
- **Same figures, same CSV.** The month's payments that kept tax back, the due date (the 15th of the next month) and the CSV with the current page's columns, so the GRA schedule and the accountant's file do not change.
- **A missing TIN is said at the top** as well as on the row, because a return cannot be filed without it.
- **Kept on the payments controller**: it is the same data (supplier payments) and the same access as Aged payables.

## A till never waits silently at start-up
- **Found:** the product-list download was the only start-up request without a time limit; a slow or stalled answer left the till on "Starting the till…" for good, with no message and no button.
- **Decided:** a time limit on that download long enough for a large shop's list (2 minutes, against 20 s for the other calls), after which the saved product list is used, as for any network failure; and a start-up watchdog that names the step it is on.
- **Why not more:** the cause at the supermarket is not confirmed (the owner was away). This makes the till say where it stops instead of guessing; a server-side fix to the product list follows only if the screen or the slow-pages list shows that is where it stops.

## The other People & access pages in the new back office
- **An IT Admin's "Give a branch" was rolled back.** Found by test: narrowing grants the branch and revokes the company-wide access inside one transaction; for IT the grant saved an approval request and then raised "sent for approval", which rolled the transaction back, request included. The screen still said "sent for approval". Fixed in AccessService for both the current and the new screen: IT's request is submitted first, outside that transaction, as one request for the whole change ("Limit company-wide access"); approving it runs the narrowing as a whole. The owner and SyncLytics support narrow at once, as before.
- **Staff cards showed every company's people.** Found by test: users carry no company scope of their own, and the current page did not filter by company, so a second company on the same server (such as a practice company) showed up. Both pages now filter by company. Printing for someone of another company was already refused by AccessService.
- **IT activity keeps the current list of what counts as technical,** including a person's own look changes logged as profile updates; it is the same audit query as now.
- **Who can do what** is the same review as now (risky combinations, notes, everyone's access, CSV), with names opening the user's page when you may see users.

## GRA E-VAT and accounting export in the new back office
- **Sending to GRA is not wrapped in a database transaction.** It is a call to GRA's server; FiscalService already records the result, or the error and the next try, on the report itself, as the current screen does. Holding a transaction open across a slow network call would block other writers.
- **Send again refuses a report GRA already accepted** on the server (the current screen only hid the button), and needs `finance.journal`, as the current button did.
- **Send the waiting sales now is refused unless the mode is the daily batch,** as the current button was only shown then.
- **Branch scope for GRA reports.** The current list showed every branch's reports to anyone with finance.view anywhere. The new one limits a branch-scoped finance role to its branches (missing scope is not global scope). Company-wide roles see the same as before.
- **One report opens as its own page** (with an address that can be shared), instead of the current pop-up, so what was sent and what GRA answered have room.
- **The export keeps its rules in AccountingExport:** a company-wide finance role only, start not after end, and a clear message when the period has no journals. The page reuses the list download helper, so a refusal shows as a message, not a broken file.

## Fixed assets in the new back office
- **Registering still does not post the cost,** as now: the purchase is a supplier bill (or the opening balances), so the cost is never in the books twice. The form says so.
- **Disposing asks where the money went only when money was received,** and the server refuses proceeds without an account, so the gain or loss always has its other side.
- **Kinds of asset sit with the register** (a button on it), not as a menu item of their own, as on the current screen.

## Devices and computers in the new back office
- **The enrolment code is shown once,** in a dialog after Register or New code, and is not in the list afterwards (a test checks it). Losing it means giving a new code, as now.
- **Remote support stays a link** to the relay (View screen, Take control), opened in a new tab; the relay route checks and audits again, as now.
- **Send a fix keeps its rule:** only with the Remote access add-on and the control level at that branch (DeviceHealth); the server refuses otherwise.
- **Actions sit in a menu on each row,** since a device can have up to eight of them.
- **What it did** still opens the audit log filtered to that computer; the audit log is not rebuilt yet, so it opens the current page inside the new back office.

## Messaging in the new back office
- **Saved credentials never leave the server.** The set-up answer carries, for each credential box, only whether one is saved; an empty box keeps it (ProviderSetup, as now). A test checks that saved keys and tokens do not appear anywhere in the answer. The WhatsApp verify token and callback address are shown, as now, because they are typed at Meta.
- **Try again stays as it is:** whoever may see the message log can queue a failed or not-sent message again (the relay sends it). The server now refuses one that is not failed or not sent.
- **Templates open in a dialog** with the same fields as now; archiving asks why, as on the other lists.

## Pricing rules and prices to review in the new back office
- **Every rule stays in PricingRules:** the value ranges (× at least 1, markup, margin below 95 %), one active rule per place and price list, who may price which industry. The screen only collects the choices and shows PricingRules' message.
- **Approve and Keep current work on what was ticked,** but only among the prices this person may see (their industries; all for company-wide pricing), as now.
- **The worked example** ("a cost of 10.00 gives 14.00, before rounding") is shown as the rule is typed, as on the current form.

## Catalogue and pricing reference lists in the new back office
- **One screen and one page for six lists.** They are the same shape (a short list, a small form, a few actions), so one server screen and one page, configured per kind, replace six copies. Who may see and change each list is still that list's current rule (its Resource): catalogue lists for stock people of any branch, tax and price lists for people who hold pricing for the whole company or, for price lists, for that industry.
- **Each kind saves only its own form's fields** (a whitelist), so the screen can never set anything else on the record. The rules stay in CatalogService: names once (per industry and parent), unit codes, a tax rate's code fixed once added (the server refuses a change), price lists that already have prices.
- **Which lists archive and which delete is unchanged:** categories, tax rates and price lists archive; categories, brands and units delete only when unused; brands and units do not archive.
- **Actions sit in a menu on each row;** clicking a row opens Change.

## Roles and access requests in the new back office
- **A role is changed on its own page,** not in a pop-up: with about 160 permissions the list needs room, a search box and an "only the ones it has" switch. Save sends the whole set; AccessService still refuses permissions you do not hold company-wide, business permissions on a technical role, and levels above your own.
- **Technical or not is chosen when a role is added and then fixed,** as on the current form (it was disabled when editing). The server refuses a change to it.
- **Approving your own request is refused with "not allowed"** (AccessRequests decides who may decide; only the owner or SyncLytics support, never the asker).
- **An approved change that cannot be done is shown as such,** with the reason, as on the current screen ("Approved, but it could not be done").
- **The users and roles controllers share one way of answering** (the approval-aware transaction), so an IT Admin's request is never rolled back by either.

## Settings and modules in the new back office
- **The server checks who may change each setting.** The current page greyed them out; the new one does too, and the server refuses a change to a setting this person may not change (for example one only SyncLytics support changes), naming it. Settings in hidden groups (an industry not running here, an add-on not licensed) and unknown keys are ignored, as before.
- **Only what changed is sent and saved,** one audit entry per setting, with the reason. Each value is still checked by Settings (type, minimum, maximum, choices).
- **Changing when payments need "confirm it's you" asks for it first,** as now.
- **Modules: the rules stay in ModuleService** (for example a branch runs one industry); the screen shows its message. Changes are applied enabling first, then turning off, as now.
- **Searching opens the matching groups,** as on the current page.

## Users in the new back office
- **An IT Admin's change is kept as a request, not lost.** AccessService raises "sent for approval" after saving the request. The new controller catches it inside the database transaction, so the request is committed and the screen says it waits for the owner or SyncLytics support. Catching it outside would have rolled the request back.
- **Who may do what is unchanged:** the list follows the current screen's company and industry filter; Change, PIN, card and two-step reset need `admin.users.manage` and a person at or below your level; Grant and Revoke need `admin.roles.manage`. AccessService still decides every rule (no access to yourself, levels, technical roles, approvals).
- **Levels offered stop at your own (never the SyncLytics level),** as on the current form; the server refuses a higher one too.
- **Passwords and PINs are typed in masked boxes** and never sent back by the server.
- **Grant limits use the company currency's decimals** (the current screen multiplied by 100, which is the same for cedis).
- **One user opens as a page** with Change and the other actions on it, instead of the current edit form with buttons in its header; the access list shows current access, with a switch for ended ones (the current filter).

## Sample records for every screen
- **Through the services, not inserted rows**, so the samples obey the same rules, numbering, audit and outbox as real ones, and stay right as the rules change.
- **Only kinds that have no record yet**, so it can run on a demo that already has data and run again safely ("seeders only add missing rows").
- **A sample pharmacist, not the owner, sells at the pharmacy till:** with cash control on nobody may issue a float to themselves, and a pharmacist's sale is what makes a prescription and the controlled-drug register. The account never signs in; its password is random and not kept.
- **Not made:** GRA E-VAT submissions (the feature stays off until it is set up) and access requests (they only exist once an IT Admin does, and adding one would take user management from the owner). The message is logged as "not set up", as a real one would be without a provider.
- **The browser check matches menu links with or without their count badge.** With the samples in place, a menu item's red count (e.g. one invoice from a supplier waiting) became part of the link's name, and the exact-name match failed: a check that passed only because the demo had nothing waiting.
- **The controlled-drug register offers only pharmacy stores.** With samples in a multi-industry demo it opened on Branch A's grocery store (the first by code) and looked empty, though the controlled medicine had moved in the pharmacy's store.

## HIV, typhoid, HB and wound dressing as health checks
- **Owner's choices (2026-11-21):** free for every client; the receipt says only "HIV test done"; a wound dressing is recorded with a note of what was done.
- **An HIV result is kept out of the audit log**, not only off the receipt: every reading was written to the audit log with its values, which more people may read (auditors, managers) than may see patients. The audit row keeps who recorded which kind of test, when and where, and marks the result, flag and note `[redacted]`. Other readings are logged as before.
- **The server enforces the receipt rule** (the sale line's note for an HIV test is always "HIV test done"), so an older till or a mistake cannot print a result.
- **Limits are screening prompts, not a diagnosis:** HB below 12 g/dL low, below 7 refer now, 18 or more high (one limit for everyone, as the till does not know sex or pregnancy); reactive HIV refer now (counselling and a confirmatory test); positive typhoid see a clinic; invalid, test again. The pharmacist should agree them.
- **Rapid-test results are stored as a result** (`result` column) rather than a number, so they are never mistaken for a measurement.

## Installer carries on when only PHP's package source is mid-update
- **Found (probed with curl):** packages.sury.org republishes about hourly (05:16, 06:21 GMT on 2026-11-21); its network keeps `InRelease` up to an hour (`max-age=3600`, ignores `no-cache`) but serves the new `Packages.xz` sooner, so apt sees a size mismatch for up to an hour after each publish. The repository has no by-hash files, so apt cannot avoid it. Retrying for two minutes is not enough.
- **Decided:** on an update, a failed PHP index is not a reason to stop when PHP is already installed: the server keeps its PHP and gets PHP's updates next time. Only when every error is about packages.sury.org; any other source failing still stops, and a first install (no PHP yet) still stops with "wait a few minutes".

## PHP package source moved to packages.sury.org
- **Found:** a client server re-install stopped at step 1: apt refused `ppa:ondrej/php` because its Label changed to "PPA for PHP (deprecated)". The Launchpad page says the PPA is frozen and Ubuntu PHP packages are now published at packages.sury.org/php.
- **Decided:** use packages.sury.org with its keyring package, as its README says, rather than `--allow-releaseinfo-change` (that only silences apt and leaves the server on a source that gets no PHP security updates).
- **Existing servers:** the old PPA entry is removed before apt reads it, so a re-run of the installer is the whole fix; the same package names come from the new source.

## The Cash area in the new back office
- **The handover's "count again" is remembered by the server** (in the person's sign-in), not sent by the page: the first blind count that differs from the cashier's asks for a recount, and only the second stands. The current page kept it in page state, which a person could change; the till vault's recount was already stored on the record.
- **Income control lists the branches of "view cash" and "income control" together.** The current page used the "view cash" branches and fell back to the other only when the first was missing, so someone with income control at a branch they could not view saw nothing there. Every role in the catalogue has both, so no install changes today.
- **Records are looked up within the person's branches** before the service runs (a vault, tray, handover or difference elsewhere is "not found"); a teller's own vault can be changed only within the branches the person sets up, as moving one in from another branch was not checked by the service.
- **One blind-count dialog** (`BlindCount`) for the manager's vault count, the cashier's tray and the income controller's bundle, so the three cannot drift apart.

## Price list and shared products in the new back office
- **The ticked products stay in the session, not the address:** hundreds may be ticked. The new page reads them (without removing them) while `only=1` is in the address, so paging and Export see the same products.
- **Export takes every column this person may see,** including stock (and cost and margin for people who set prices), whatever is switched on screen. The classic export followed the columns shown; a customer copy still never carries cost, because that depends on the person, not the switch.
- **The product filter keeps names only for products picked on this visit;** after a reload a picked product shows as "Chosen product" (the filter still applies).
- **Moving shared products stays in SharedProducts:** the ticked ones go to their single suggested industry and the rest stay; Move all only to a licensed industry.

## Company setup, health checks and scale items in the new back office
- **A branch is one page**, new or existing: its details and the settings it may set for itself on top, its stores and tills below, instead of the current page's form plus two separate tables. A setting left empty follows the company, as now; one in a section not shown (Pharmacy off) keeps what the branch had.
- **One archive endpoint for the five kinds** (branch, store, till, industry, legal entity), through `ArchiveService` as the current buttons; a branch's stores and tills are found only within the branches the person may manage.
- **A brand colour suggested from a new logo is only offered**, saved with "Save colour and receipts", as now.
- **Health checks keep the current page's rule**: only people who may see patients, and the patient's name in a row filters to their history.

## Landed costs, cost runs, estimated costs and spend analytics in the new back office
- **One screen class for the four**, as they are all about what stock and buying really cost; the services are unchanged (`LandedCostService`, `StockCostRuns`, `SpendAnalytics`).
- **A run's products come a page at a time** with the same filter as the current page (what happens) plus a search, because a run can cover the whole catalogue.
- **After Undo the page stays on the run**, now marked undone, with a link to the run that undid it (and that run links back), as the current page stays on the record.
- **Spend analytics exports its own tables** (summary, month, supplier, category, how it was bought, department) instead of reading them back from the page's HTML, which the new page does not draw on the server.
- **office-check's "old page inside" step moved to Sales → Leads**, the next page not rebuilt, since Cost runs now opens the new screen.

## Markdowns and expiry returns in the new back office
- **The markdown pages reuse the rebuilt Batches & expiry page** with an industry, as the classic pages extend BatchesExpiry: one set of code, the industry's stores and access rule, and no full batch list.
- **Disposal certificates go up as a form** (like supplier documents), stored before the disposal is prepared, as the current form does.
- **With no store to handle expiry in, the list is empty**, not every store: an empty store list would have meant "no filter" to `ExpiryService::batches` (missing scope is not global scope).
- **Returns to suppliers stay on the current screens** for now; Expiry & returns links there and a prepared return opens there.

## NHIS claims and sales to sign off in the new back office
- **Found while rebuilding:** the classic NHIS claim page crashed for any claim with sales ("undefined relationship [customer] on model Sale"); its test only opened the page, not the sales list, and an empty claim never loads it. Proved with a test that renders the list for a real claim (failed before, passes after adding `Sale::customer()`).
- **A claim gets its own page** (not a dialog): it has several steps over weeks and a long list of sales.
- **Temperature log is not part of pharmacy:** it sits under Sensors in the menu and is rebuilt with the sensors screens. **Markdowns** are shared with grocery, so pharmacy and grocery markdowns are rebuilt together in part 13 with expiry returns.

## Pharmacy records in the new back office
- **Split in two parts:** the records (prescriptions, refill reminders, interactions, controlled-drug register) first; the claim and compliance screens (NHIS claims, sign-offs, temperature log, markdowns, expiry returns) next, so each PR stays reviewable.
- **A prescription opens in a dialog, not a page:** it is read only and short; the address keeps `?open=id` so a link from the classic screen or global search lands on it.
- **Refill reminder Send now and Cancel check `customers.manage` in the controller,** because `RefillReminders::sendNow` itself does not (the classic screen hid the buttons); a nurse (customers.view only) still sees the list, as before.
- **Print register and NHIS claims stay the existing print routes;** the page links to them with the chosen warehouse and period.

## Purchase requests, RFQs and contracts in the new back office
- **One screen class for the three**, as they share the buying line (a product unit, or a service with its kind of spending) and the lists' shape; one `ProcList` on the client for the three lists.
- **A request for quotation's prices stay sealed** exactly as the current page: the comparison and totals are only sent once the closing time passed or the buyer closed it (`Rfq::isUnsealed`), so a person cannot read them from the page's data early.
- **The signed agreement goes up with the form** (multipart, lines as JSON), stored like the current form's upload; replacing it is optional when editing.

## Promotions in the new back office
- **Every rule stays in PromotionService:** the numbers each kind needs, unique coupon codes, both happy-hour times or neither, the end after the start. Percentages and money go through `PromotionResource::toDomain`, so the new and classic forms store the same values.
- **Only the fields a kind asks for are sent.** The current form hides the others and does not save them; the server drops them too, so an amount typed before switching to Buy X get Y is not kept.
- **Who sees what is unchanged:** people with catalog access see the list without New or Change; changing needs promotions.manage on head office (branch servers only receive promotions).
- **Archived branches already chosen stay on the promotion** and show as "(archived)", as now.

## The rest of Sales in the new back office
- **Phone notifications on Windows:** probed on a Windows PC: making the notification key and encrypting a message both failed ("Unable to create the key" / "Unable to create the local key"), in the app and in tests, because PHP on Windows has no OpenSSL configuration. The library makes its per-message key in a private method, so the app cannot pass a configuration there; PHP reads `OPENSSL_CONF` only when it starts. So: the company key is made by the app with a shipped configuration file (`PhonePush::newKeys`, same format as the library's), and the Windows installer sets `OPENSSL_CONF` for every PHP it starts. With it set, encrypting a message was proved to work. Every Windows install gets this on its next update.
- **Back-office returns are listed by branch** (where the person enters or approves returns), not company-wide: missing scope is not global scope.
- **Return goods lives on the rebuilt sale page**, as on the current one, so a return can be started without leaving the new back office.
- **Approving a till request keeps one endpoint** (the To-do's), so the To-do and Till requests cannot behave differently.

## Quotes & orders and receivables in the new back office
- **Part 15 is the receivables half of Sales** (quotes and orders, payments received, aged receivables); till requests, back-office returns, the review queue and gift cards follow in part 16, to keep each part reviewable.
- **Release credit hold is hidden from the person who entered the order**, as Approve is on the rebuilt purchase orders: `CustomerOrderService::release` already refuses one's own order, so the button only led to an error.
- **A customer is chosen by typing** (name, code or phone), not from a full list: a wholesale business can have thousands. A missing customer is added from the form as the current quick-create does (one with the same phone is chosen instead).
- **Aged receivables stays company-wide**, as the current page: customer balances are not kept per branch.

## The stock floor in the new back office
- **The remaining Stock and Purchasing screens come in three parts** (17: returns to suppliers, waybills, bins, My day; 18: purchase requests, RFQs, contracts; 19: landed costs, cost runs, estimated costs, spend analytics), each small enough to review.
- **New waybill lists only documents from branches where the person may make that kind of waybill** (deliveries: sales.deliver; transfers: stock.transfer from their stores; returns: stock.expiry; goods received: stock.receive). The service already refused the rest; the list no longer shows other branches' documents.
- **My day links to the rebuilt screens** (What to order on that store, Expiry & returns, Stock on hand, Adjustments, Transfers, Purchase orders, the count), and starts the cycle count only in a store the person may see.

## Recent bank matches: newest first, truly
- **Found:** `OfficeBankingTest` failed once in a full `--filter=Office` run (the undone match put no statement line back) and passed alone (10 of 10). A probe showed the test's three matches (automatic, bank charge, matched earlier) share one `created_at`: the column is stored to the second, and the list was ordered by it alone, so Postgres returned them in storage order. The newest, "matched earlier", has no statement line; when the three straddled a second it came first, and undoing it left the statement list empty.
- **Decided:** order by `created_at` then the uuid7 `id` (time-ordered to the millisecond) on both pages, rather than widening the column (a migration for every install) or only changing the test. The test now undoes the deposit's match by what it is and checks the order.

## API clients, mobile money, support access and sync in the new back office
- **A key or secret is answered once and never listed again** (an API key, a webhook signing secret, a branch server's join secret), shown in one dialog with Copy and a warning, as the current page's notification.
- **Saved payment provider secrets never leave the server**: their boxes come back empty with "Saved — leave empty to keep"; an empty box keeps the saved one (`MomoCollections::saveGateway`).
- **Go-live and Import data are a part of their own (24)**: together they are about 1,070 lines of current pages.

## CRM in the new back office
- **The pipeline keeps drag and drop**, and adds "Move to…" on each card for a phone or a keyboard, where dragging is awkward; dropping on Lost asks why, as now.
- **A campaign is saved as a draft and sent from the list**, after a last look at how many it reaches, as the current page (no "send" from the form).
- **office-check's "old page inside" step moved to Kitchen stations** (Restaurant), the next page not rebuilt that the dev company has switched on.

## Go-live and Import data in the new back office
- **An uploaded import file stays on the server under a token for the person who uploaded it** (cache, one day), so Check and Import use the same file without sending it again, and nobody else can run it; the duplicate check uses its fingerprint taken at upload.
- **Going live is refused until the go-live backup exists**, as before (GoLiveService); with required steps still open, the page asks for the reason first.
- **Every "Import" link now opens the new page**: `/admin/import-data?…` maps to `/office/import?…` with its type, count or adjustment, and the import to show.

## HR & payroll in the new back office
- **Pay and bank details only reach HR**: the employee form (and its data) opens only for people who manage HR, as the current page; others see the list.
- **A payslip's name and pay method come from its snapshot**, taken when the payroll was worked out, so a later change to the employee does not rewrite an old payroll.
- **Bank details stay when the pay method changes**, as on the current form (the hidden fields are not cleared).
- **Leave requests go up as a form** so the doctor's note can go with them; a person may only cancel their own request from My leave & payslips.

## Ask your business, Alerts and the AI usage log in the new back office
- **The chat lives in the page, not on the server:** as the current page, each question is sent with the chat so far, and New chat (or leaving the page) starts again. Nothing about the conversation is stored except the AI usage log row the gateway already writes.
- **An answer that cannot be given is a note in the chat, not an error:** AI off or over budget, or a question it cannot answer, comes back as the same note as now, pointing to the quick questions.
- **Refresh now stays company-wide only**, checked on the server, as the current button.
- **office-check finds menu links with a "99+" badge** (Alerts showed "Alerts 99+", which the link matcher did not allow, so the step was skipped).

## Maintenance in the new back office
- **Equipment and work orders are pages, not dialogs,** like the current ones: each has many fields, a history (plans, work orders, parts) and several actions.
- **A blank checklist step is dropped, not refused:** the current form's tag field never sends one; the new form's list could, so the server treats it as nothing typed.
- **Archive shows only when ArchiveService allows it,** with its blockers (an open work order) shown in the dialog; an archived item shows why and offers Restore.
- **A ticket's Work order now opens the new work order page** (part 28 sent it to the current page while Maintenance was not rebuilt; the same address now maps to the new one).
- **office-check's "old page inside" step moved to Stock → Sensors**, the next page not rebuilt that the dev company has switched on.

## Online in the new back office
- **A channel's secrets never come back to the page:** the form gets, for each secret the kind of channel needs, only whether one is saved; a blank field keeps it (ChannelAdmin already keeps a blank one).
- **Hand over asks how it was paid only when not paid online,** as the current button.
- **WhatsApp photos open through the existing protected file address** (signed in only), as on the current page.
- **office-check's "old page inside" step moved to Insights → Today:** with Online rebuilt, Today is the page not rebuilt that the dev company always has. It is a dashboard, so the step checks its heading instead of a list.

## Projects in the new back office
- **Projects first, Service desk next:** the two were planned as one part; Projects alone is a full part (a project page with tasks, milestones, costs and stock), so the Service desk is part 28.
- **"Invoice the selected" became ticking costs on the project page:** the same rule (only costs not yet invoiced can be ticked), with the button showing how many are ticked.
- **Time to approve keeps the grouping by person** as one panel per person, each with its total, and approve / send back works on one entry or on everything ticked across people.
- **Every action goes through the Projects and Timesheets services**, so the rules (closed projects, 24 hours a day, milestones not above the agreed price, own time approved by someone else) are the same as on the current pages.

## The restaurant in the new back office
- **One bill opens in a dialog, not its own page:** a bill is read-only (it is worked at the till) and short; the bill shown lives in the address (`?bill=`), so the current page's links to a bill still land on it.
- **Tips & voids uses the current page's own queries** (its period and branches), so both always show the same figures.
- **One archive endpoint for the restaurant's tables, stations and modifier groups**, each checked against its own list and ArchiveService's rules (a table with an open order cannot be archived).
- **office-check's "old page inside" step moved to Stock → Equipment** (Maintenance), the next page not rebuilt that the dev company has switched on.

## Sensors in the new back office
- **The sensor address is its own request, for people who manage sensors only:** it is a secret (anyone with it can send readings), so it is not part of the sensor's page data.
- **Cloud passwords and secrets never come back to the page:** the form shows them empty, and empty keeps the saved one, as the current form.
- **The 24-hour chart is drawn in the page** from the readings the server sends (the current page draws the same on the server).
- **Printing the temperature log prints only the log:** a print style hides the menus and filters, as the current page's print does.
- **office-check's "old page inside" step moved to Sales → Online orders**, the next page not rebuilt that the dev company has switched on.

## Service desk in the new back office
- **New ticket is a page, not a dialog,** like the current form: it has three parts (the ticket, who it is for, where and who) and enough fields that a dialog would scroll.
- **Someone who may only ask for help is held to it on the server,** not only in the form: whatever they send is opened as their own staff request, with nobody assigned, as the current rule in ServiceDesk::open.
- **Work order still opens the current maintenance page** (Maintenance is not rebuilt yet); the address follows it inside the new back office.
- **The conversation keeps its three looks:** theirs on the left, ours on the right, staff notes across the full width.

## Services in the new back office
- **Every action reuses the current domain services** (appointments, passes, memberships, licence keys), so the rules, audit rows and events are the same as on the current pages.
- **Show key goes through its own request** and appears in the shown-once dialog; the list only ever carries a key's last characters, as now.
- **Pause and Cancel ask for a reason** (on a membership, as on a pass Void), so the history says why.
- **office-check skips Services pages missing from the menu**, because the services module is an industry switch that a company may have off.
- **Services stays under More**, as in the current menu (it is not one of the named tabs; a More holding only Services is named Services). Moving it to a named tab is a menu change for the owner to decide, not part of the rebuild.
- **office-check waits for a closed dialog to be gone** before using the menu again: while a dialog fades out, the page behind it is hidden from the accessibility tree, and an immediate count found no menu button.
- **Verified with the module on:** the dev company has services off, so the check was run once with it switched on for HQ (every page and its dialog opened), then switched off again.

## System pages in the new back office (first half)
- **System is rebuilt in two parts**: about 2,000 lines of current pages; this half is what is opened most (health, backups, licence, audit, problem reports, integrations); Go-live, Import data, API clients, Mobile money, Support access and Sync Center follow.
- **Backup destination secrets never leave the server**: their boxes come back empty and an empty box keeps the saved one, as the current form; every save is tested with a copy first.
- **The installation code and its QR only reach the owner or general manager**; everyone else still sees the licence state, so they know why the system is locked.
- **Back up now and Check the newest backup answer when done** (they may take minutes), as the current buttons.

## Every address in the new look, from one map
- **The client's address map is the source; the server's is generated from it** (`office-routes.json`), not copied by hand: two hand-kept lists of ~300 pages would drift. Both sides test that the file is current.
- **Call sites write the new address itself** (owner 2026-11-26: "clear every classic address"), with the query names the new pages read; only links whose page is known at run time are converted.
- **Query strings:** the new pages read the same names (kind, source, customer, scan, invoice, id, type), and a search is `q`; the computer filter of the audit log is `computer` (it was dropped before: fixed).
- **Saved addresses moved once by a migration,** and kept as new-look addresses from now on; the client still reads old ones (Recent in the browser, anything not yet migrated) through `appPathFor`.
- **Found: the new back office has no notifications bell;** notifications show only in the classic back office. It must be rebuilt before the classic back office is switched off (part 43).

## The industry and branch picker
- **Owner 2026-11-26: free; a chosen branch filters every page and fills in new documents.** 2026-11-27: choose an industry, then all of its branches or one; only people with access to them see them.
- **One picker instead of two boxes (owner's choice),** after Dynamics 365's company switcher and Fiori's context selector: one press reaches *Grocery › Spintex*; search and recent places for people with many branches.
- **Shown to anyone whose access covers two or more branches (owner);** someone in one branch has nothing to choose. **An industry with one of the person's branches shows no branch list (owner):** the industry is enough.
- **Remembered per person (owner),** in the audited preferences, and read at the start of each session; checked against access every time, so a saved place never widens what anyone sees.
- **One chokepoint:** `Erp::branchIds` already narrowed by industry for 172 call sites; the branch joins it there, so no screen needed its own change.
- **Found:** the first version hid the branch box whenever the chosen industry had one branch, which is every industry in the demo data, so it looked missing once an industry was chosen.
- **Rights are not the view.** 21 checks used "`Erp::branchIds(x) === null`" to mean "company-wide". With an industry or branch chosen that is never true, so choosing a place hid the owner's *Export to QuickBooks / Xero / Sage* (already so with the industry box of part 43). Pages and actions that need company-wide rights now ask `Erp::companyWide()` (the grant, not the view): Accounting export, refreshing AI insights, the AI alerts action. Figures with no branch (*Customers owe*, *We owe suppliers*, the Insights cash/customers/pricing tabs, company-wide report types, To-do items without a branch) still show only under *All industries › All branches*, so a branch view never shows company totals as if they were the branch's.

## Switching the classic back office off
- **Owner decision 2026-11-26: "Switch it off".** Every classic address redirects to its new page; the classic look choice and links are removed. Done by a config switch (`ERP_CLASSIC_BACK_OFFICE`, off) rather than deleting the panel: the new screens reuse the classic resources' queries, permissions and forms, and their tests keep running with the switch on. Support can switch it back on one server if a page turns out to be missing, without a release.
- **Only safe requests are redirected.** A POST from a classic page left open in a browser is not turned into a GET elsewhere; it fails, and the next page opened is the new one.
- **Found while switching off: three things lived only in the classic shell** — the notifications bell, the licence gate and the industry switch (people covering several industries would have lost "All industries / Pharmacy / …"). All three are rebuilt in the new look before the switch, so nothing is lost.
- **Production serves `/office` as static files,** so the licence and setup gates are enforced by the client from `me` (and by the server for the API); the server-side redirect in `OfficeController::index` covers development and the PHP-served case.
- **The layout check moved to the new look,** since the classic pages it opened now redirect; the rule (never ship a layout change it fails) is unchanged.
- **`erp:page-timings` times the data calls,** not HTML pages: the new back office's pages are static and wait for their data, so the data calls are what people wait for.

## "Confirm it's you" in the new back office
- **A passkey confirms without signing in again:** the current page ran a full passkey sign-in and came back; here the passkey's answer is checked against a challenge made for confirming (user verification required, used once), and it must be one of the signed-in person's own passkeys. A sign-in is not repeated, so the session and the passkey-verified flag stay as they were.
- **Same rules as the current page:** the code from the app; a sent code only after one was sent; the password only for someone with neither an app nor a passkey; five tries a minute; it lasts five minutes and is audited.
- **The dialog keeps its props:** the seven pages that ask for it are unchanged; its button turns on once confirmed, so the step is not tried again before.
- **The classic page stays** for the classic look and its "Confirm it's you" note; the server's answer still carries its address, which the new look now opens as the new page.

## Sales & distribution in the new back office
- **The industry pages are split into three parts** (Distribution, Manufacturing, Fashion with Electronics): fifteen pages in one part would be too much to check.
- **A settlement is approved by someone other than who submitted it,** as the current rule; the storekeeper who counts and submits gets a refusal, and a manager settles.
- **Route stops are reordered with up and down buttons** instead of dragging, so it works on a phone and with the keyboard.
- **A van's own page stays the list's dialog:** the current page has only its form (no history), so a dialog is enough; its old edit address opens the vans list.
- **Verified with the module on:** the dev company has Distribution off, so check:office was run once with it switched on for HQ, then off again.
- **Distribution stays under More,** as in the current menu (it is not one of the named tabs); office-check looks for it there.

## Fashion and Electronics in the new back office
- **Style form is its own page** (the current one is a dialog): sizes and colours with a reason line, and a page holds them better on a phone. "Classic version" from the form opens the style, where the current dialog is.
- **Alterations and New repair job stay dialogs,** as the current pages; a new repair job opens its page at once, so parts can be added.
- **Settling a consignor stays on the report,** as the current page, with a link to the bill it raised.
- **Serial numbers do not list their repairs:** the current page does not, and people who see stock may not see repairs.
- **Verified with each module on:** Fashion and Electronics are industry modules and a branch runs one industry, so check:office ran twice, with each module on for the dev HQ in turn; HQ was put back to company level each time.

## Departments, Tax and SSNIT rules and the setup wizard in the new back office
- **My profile is a part of its own (39):** it holds two-factor sign-in (the authenticator app set-up and recovery codes) and passkeys, security flows that need their own care and checks; the other three pages are plain forms.
- **The wizard's brand is sent with the form** (the logo and icon as files) and saved after the company, exactly as the current wizard: a logo problem is reported and never undoes the setup.
- **Not set up yet opens the wizard first,** as the current back office's redirect, but only for someone who may set the company up; the licence page stays reachable so a licence can be activated first.
- **The "page inside" check moved to My profile,** the last current page reached from the menus.

## Manufacturing in the new back office
- **New work order stays a dialog,** as on the current list (its own page would add nothing); it is shared by the list and offered from a BOM's Make… and from planning's Raise.
- **Issue and Return show one quantity box per material line,** the same lines the current modals list, so materials by hand and returns need no product search.
- **A BOM in use cannot open its form:** the server refuses with "Start a new revision", as the current page hides Edit; New revision opens the draft's form at once.
- **Planning uses the current page's own plan** (`ProductionPlanning::plan()`), so its suggestions and "Raise" give exactly what the current page gives.
- **Whole-number fix in four earlier screens:** found by this part's test (run minutes "30" came back "3"); it would have shown wrong numbers wherever a value is stored without decimals, so it is fixed for every install.
- **Verified with the module on:** the dev company has Manufacturing off. Manufacturing is an industry module, so HQ was put back to company level (no industry) before and after one check:office run. This also undid HQ being left as a Services branch by the part 26 check: switching an industry module off leaves the branch in that industry.

## Business Portal, the save bar and unsaved work
- **"Business Portal" everywhere (owner 2026-11-26),** including the My profile setting; the side rail keeps a short label ("Portal") with the full name as its spoken name and tooltip, like the other rail items (owner).
- **The bar hung because a sticky element stops at its scroll box's padding;** the fix takes the page's padding back (CSS variables set by the page) instead of removing the padding, so the pages' spacing is unchanged. Found the same on the Settings bar (top) and fixed it there.
- **One shared save bar** instead of 31 copies: the look, the unsaved note and Ctrl+S stay the same on every form. Ctrl+S presses the visible save button rather than calling the page's save, so a save not allowed yet or already running is never sent twice.
- **Unsaved changes are judged by the values, after the person's own input,** so a form filling itself while it loads is never "unsaved", and undoing a change clears it. A save is known to have worked when the server accepts the change sent after the person asked to save; no page needed its own wiring.
- **The browser's own box on tab close/reload** (a page may not show its own there); the in-app box everywhere else, with *Save and leave* (owner's choice).
- **Phones always use the side menu,** as the guide already said; the layout check now includes a phone size, which found the side panels overflowing.

## My profile in the new back office
- **Two-factor and passkeys through the same providers:** Filament's `AppAuthentication` (secret, QR code, code window, hashed recovery codes, one-use codes) and spatie's passkey actions, so the sign-in side and the audit trail stay exactly as they were.
- **Recovery codes are shown only after the code and password are confirmed** (the current page reveals them one step earlier, inside the sealed set-up); they are shown once, with Copy and Download.
- **The set-up is sealed for the person and 15 minutes:** a set-up started by one person, or an old one, cannot be finished.
- **Found and fixed: the new back office did not ask for two-factor set-up.** The "needs two-factor" rule ran only on the classic pages; now `/office` and its API run the same rule. Without it, turning two-factor off on the new page would have left someone who needs it using the back office without it.
- **Both looks on one page:** the new back office's menu (across the top or the side) and the classic back office's look are both personal choices, so both are on the profile.
- **Sign-in pages stay as they are:** signing in and the two-factor challenge and set-up come before the back office opens. "Confirm it's you" is rebuilt next (part 40, owner 2026-11-26).
- **Found and fixed: Recent listed only pages still on the current look,** so with every page rebuilt it would have stayed empty; every page with a title is now recorded.

## Signing in to the new back office
- **The same steps and guards as the current sign-in,** written out on the server rather than calling Filament's page: Timebox on every failure (no telling a wrong password from an account that may not sign in), five tries a minute, the challenge with its own limit, the password and access checked again after the challenge, and the session regenerated. Signing in through `Auth::login` keeps the audit trail, the new-computer warning and the support-account notice, which listen to the sign-in events.
- **The challenge is kept on the server** (the session, 10 minutes, with a fingerprint of the password) rather than in the page, so the password is not carried to the second step.
- **Passkeys sign in through the package's own routes,** unchanged, so the checks there (inactive accounts refused, passkey-verified flag, audit) stay exactly as they are.
- **Found and fixed: recovery codes all used gave a server error** in Filament's provider; the new sign-in and My profile check first and answer "not right".
- **Staged switch-off (owner 2026-11-26):** sign-in first (this part); every address the server sends (part 42); then the classic back office off (part 43). `/admin/login` keeps working until part 43, for the layout check of the classic looks.

## Today in the new back office
- **Same figures, one endpoint:** the page reads `OwnerToday::build` as the current page does, so the daily WhatsApp summary, the current page and the new one can never disagree.
- **Kept "Add to Home screen":** the current page had a web manifest; without one the new Today would open as a browser tab. `office.webmanifest` starts at `/office/today`; phones that saved the old shortcut keep working, as `/admin/today` still opens.
- **Yesterday is in the address** (`?yesterday=1`), as the current page, so a saved link opens the same day view.
- **The "page inside" check moved to Departments:** with Today rebuilt, Departments (opened from Employees) is a current page still shown inside the new look.
- **Not every old page is rebuilt yet:** part 36 called Today the last one; Departments, Tax and SSNIT rules, My profile and the Setup wizard still open as current pages. The owner decides whether they are rebuilt next.

## Brand colours: contrast is computed, not assumed
- **Found (owner screenshot, dark mode):** brand-coloured words used fixed ramp shades (Fluent's 100/110), fine for a bright colour but 2.6–3.3:1 for dark ones (navy, slate, dark green) on #292929; even the demo orange was 4.3:1. Filled controls used the brand itself: a navy Create button was 1.1:1 against the dark page.
- **Decided:** pick shades by measured WCAG contrast for each theme (4.5:1 text, 3:1 controls), rather than per-brand exceptions or a "too dark" warning on the brand page: every company's colour works without anyone having to know about contrast, and the company's own colour is kept wherever it already reads.
- **Text on filled controls** is white or black, whichever reads on all its states, not the fixed luminance threshold used for the menu band, which picked wrongly for mid-tones.

## Duplicates: merge without rewriting history
- **Posted documents never change** (the project's rule), so a merge does not re-point past sales, invoices, bills, payments, stock movements or ledger entries (31 tables refer to customers, 16 to suppliers, 61 to products). What is *current* moves; the copy is archived with `merged_into_id`, and each page links the two, so the history is one click away.
- **Money and stock are settled before, not moved by the merge:** moving a balance between two customers or stock between two products is a posting with its own document (payment, credit note, adjustment, transfer) that the accountant can see; the merge says what to do. Loyalty points, gift cards and memberships move because they are the customer's, not a posting of the business.
- **Warn, never block, at creation:** two genuinely different customers may share a name; the warning links the existing record. (Customers already cannot share a phone number.)
- **Possible duplicates** groups by normalised name (company words like Ltd, Company, Limited ignored), phone (last 9 digits), e-mail and TIN, within an industry.
- **Free** (owner, 2026-11-28).

## Forms offer their next step
- **Save draft + the next step on the form** (common ERP practice): the person who fills the form usually does the next step; sending them to another page to find it read as "no buttons".
- **Irreversible steps ask first** (post, dispatch); reversible ones do not (submit for approval can be sent back).
- **The server stays the judge:** the form saves, then asks for the step; if refused (limit, rights), the draft is kept and the reason shown. No rules are duplicated in the form except choosing Submit above the approval limit, which the form already showed.
- **Ctrl+S never does more than save:** a shortcut must not post stock or submit an order.
- **One back link component** rather than a layout rule: it places itself whatever box it is in.

## Industry branding
- **Owner 2026-11-28:** each industry's brand shows on tills and receipts, the back office (when that industry is chosen), printed documents and customer screens; an optional trading name; free.
- **Fallback per field, not all-or-nothing:** an industry that only changes its colour keeps the company's logo; one page with *Brand for* rather than a second branding page, so the two never drift apart.
- **The legal name and TIN stay on receipts and invoices** beneath the trading name (Ghana: the registered name and TIN on tax invoices); the industry's legal entity, where set, already gives the legal name.
- **Supplier-facing documents keep the legal name** (purchase orders, RFQs): suppliers contract with the legal entity.
- **Images per industry share the company's checks** (re-encoding, SVG cleaning, size caps) and are served by the same public address with `?i=`, so caches and receipts work offline as before.

## A shift left open by a lost till
- **Both ways (owner 2026-11-28):** continue it on the replacement till with a manager's PIN, or close it in the back office.
- **Continue = move the shift to the new device**, not a new shift: the drawer's cash belongs to that shift; one count for one drawer. The old device id is kept so its queued sales still land in it.
- **Only from a till that is gone:** revoked, or silent for 15 minutes (no request and no health report). A till still in use never loses its shift to another device.
- **Manager approval by PIN with `cash.setup`,** the permission that already closes shifts in the back office; no new permission. The manager may approve their own shift (as for till settings): one-person shops.
- **Vault shifts close in the back office with a blind count** that stands for the teller's; the cashier's receive (blind, with recount) and the variance flow stay unchanged, so the cash-control chain is not bypassed.
- **Revoking does not close the shift by itself:** the cash must be counted; revoking points to the two ways out.

## Till windows keep their buttons in view
- **One height for the payment window:** switching the way to pay no longer moves the buttons under the cashier's hand; what is due never scrolls away.
- **Fixed in the shared window style, not window by window:** every till window scrolls inside itself with its bottom buttons kept in view, so a new window gets it too. The 11 windows sharing the payment window's class keep their own layout.
- **A test holds it:** every way to pay and the daily windows at three screen sizes, buttons on screen and not covered.
- **Last seen = any contact:** a health report is contact from the till; showing it as older than the health report confused the owner.

## Desktop till receipts follow the screen receipt
- **Owner 2026-11-28: the screen receipt's format is preferred.** The silent printout now mirrors it part for part, rather than printing the screen receipt as a picture: printer text stays fast, sharp and small on thermal printers, and the screen receipt is itself a monospaced 80 mm layout, so it maps to columns one-to-one.
- **One character spare on every line,** for printers and drivers that start a new line when a line is completely full (the cause of the amounts printing below their labels). It costs nothing on printers that do not.
- **Words are never broken:** long names and lines wrap between words, in their column for items.
- **Not caused by the till new look work:** the desktop print layout predates it and was not part of the restyle.

## Till readability and Esc
- **Measured, not assumed:** the same automated WCAG check the till already used in light now runs in dark with the company's brand on, on every daily screen. The till passed: unlike the back office, its colours do not come from the brand, so the back office's problem (part 47) did not apply.
- **Esc on every till window (WAI-ARIA dialog pattern):** most till windows closed on Esc, 14 did not; keyboard tills and fast cashiers use it. Only the innermost window closes, and never while it is saving, so an approval opened from the Drawer does not close the Drawer.

## Favourite tiles per branch
- **Who sets them: whoever may change the branch's till settings (`pos.settings`).** A branch manager has it for their branch; the owner everywhere. Choosing what sells fastest at a shop is a shop decision, not company setup (Company → Branches is for setup rights only), so it is its own page under Sales.
- **A column of its own, not `branches.settings`:** that field holds only branch overrides of company settings and is rewritten whole on each branch save.
- **Order is the owner's:** the till shows them exactly in the order set; products no longer sold there drop out by themselves.
- **48 at most:** one screen of tiles; more belongs in categories.
- **Found while testing:** a short form's save bar floated half-way up; pages are now a column and the bar takes the space above it.

## The till's new look, part 1
- **Owner 2026-11-28:** tiles + cart (with a setting to keep the plain list in the new look), tiles free, the brand on Pay and main buttons, selling screen first.
- **Fluent around the whole till at once, with a CSS bridge:** the till's stylesheet variables point at Fluent's theme tokens, so all 26 screens take the new colours (and the brand contrast rules) in part 1, while their layouts are rebuilt part by part. No screen keeps the old colours meanwhile, and each part stays a reviewable size.
- **One brand theme for both apps:** the till imports the back office's `themes()`, so the contrast rules (part 47) apply to both from one place.
- **Tiles from the catalogue's categories** need no setup: every till has them on day one; choosing favourites per branch (part 1b) adds to them.
- **Every button kept its name,** so the 30 till browser tests guarded the change; tests that matched text a tile can also show were scoped to the Payment window and the Cart.
- **Fluent's focus sentinels are left out of the axe check** (`[data-tabster-dummy]`): hidden, without content, and moving focus on at once; the arrow-key navigation they serve is worth more than the warning.
- **Size:** +51 KB gzip, downloaded once per update and kept offline.

## Till new look, part 2: payment and receipt
- **The amount due and the change are the largest things on screen:** they are what the cashier collects and hands back; mistakes there cost money.
- **One main action per screen:** on the receipt screen it is New sale (focused, so Enter starts the next customer); printing is secondary because the desktop till prints by itself.
- **The receipt keeps its printed form** on screen (left): what the customer gets is what the cashier sees; the new look only frames it.
- **Every control kept its name** (the ways to pay stay a tab list with the same names), so the existing tests and screen readers are unaffected.

## Till new look, part 3: drawer, close shift, and scan timing
- **The Drawer reuses the payment window's tiles,** so the till has one way of choosing "what kind of money movement" everywhere.
- **Close shift fits one till screen** at 1366 × 768: nothing to scroll past at the end of a long day, and Close shift is always in reach.
- **Scan timing (found by the handheld test):** a scan typed while the cursor was not in a box was told apart from a person by the gaps between keys, measured when the page handled them; on a busy or slow till that is late, and a scan could be missed. Now measured when the key was pressed (`event.timeStamp`), with up to 50 ms between keys (scanners send 1–5 ms; people 70–80 ms or more).

## Till new look, part 4: returns and the customer
- **The customer moved to the cart:** found while photographing an approval, the top row wrapped onto two lines when a customer was chosen (name, credit, Take payment). The customer belongs to the sale, so it sits with the cart; the top row keeps to one line on a 1366 px till.
- **The refund is shown like the amount due:** large, because it is money going back out of the drawer.

## Till new look, part 5a: sign-in
- **The company's side comes from the till's own copy** of the last start (bootstrap and logo cached), so it shows offline; nothing new is asked of the server before sign-in.
- **No dimmed text on the brand colour:** the first version faded the smaller lines and axe failed them (below 4.5:1); they are full strength and smaller instead.
- Till settings and opening the shift were left as they are: already clear, and they took the new colours in part 1.

## Till new look, part 5b: industry screens
- **Fixed what the screenshots showed, kept what worked:** the industry windows were already laid out for their work (two columns, grids); part 1's colours carry them. The tiles from part 1 were wrong for two industries and the prescription window had gaps.
- **One tile per fashion style:** sizes and colours are chosen in the grid, as when scanning the style; nine variant tiles of one dress helped nobody.
- **What the till adds itself is never a tile** (service charge, alteration charge): pressing one would only add an unpriced line.
- **The handheld scan test sends the scanner's burst inside the page:** the trace proved the miss was Playwright's per-key round trips, not the till; the till's own scan timing was improved in part 3 for real slow tills.

## Training guides and Ask for access
- **Checked by script, not by eye:** the guides' menu paths were compared with the real menu read from the server (all industries and branches), so every path a member of staff reads exists. Paths keep the guides' "Section → Page" convention (as the installation guide).
- **Found: Ask for access was lost in part 43.** It lived only on the old back office's no-access page; the new look showed "You cannot see this." with no way to ask, while the new-features checklist promised the button. Restored in the new look on the existing request flow (bell to the people who give roles, audit row), instead of a new mechanism.
- **A notice, not a replacement page:** a refused read can be the whole page or one part of it; the notice says "this page, or part of it" and leaves what the person may see on screen. It can be closed, in case a role is refused a minor part on purpose.

## Count badges over the icon's corner
- **Kept the badge over the corner** (the common pattern for unread counts) and let its button show it, rather than moving it inside the icon, where a three-character "99+" would cover the symbol.

## Branch branding and the name at the top
- **Owner 2026-11-29:** branches may have their own brand (free); the name beside the logo is the trading name, else the legal entity's.
- **Three levels, per field:** branch → industry → company, so a branch changes only what differs (say its name) and keeps the rest.
- **Legal entity as the fallback name** restores the owner's 2026-10-22 rule (the company one trades as, not the group) that the classic back office had; it matches what tills and receipts already print.
- **A branch's images belong to the branch only** (`branch_id`, no industry), so moving a branch to another industry keeps its own logo.

## Customer screen
- **Same app, second window** (`?display=customer`) rather than a separate program: it gets the till's brand and image cache, works offline, and updates with every till release.
- **Local channel only** (BroadcastChannel + localStorage): nothing goes through the server; the screen cannot show another till's sale.
- **"Paid" is what the customer handed over** (applied + change), as customers count it; the till's own figures are unchanged.
- **Desktop till opens it itself** on the chosen monitor at start; the browser till needs a click (browsers block self-opened windows) and F11.
- **Free** (owner).

## Slides and the mobile money QR code
- **The merchant's own static QR** (the network's sticker), not a generated payment QR: Ghana's networks give merchants a printed code; a dynamic QR needs a payment provider's API per network. The screen shows the amount beside it so the customer types the right one.
- **Every branch or one branch,** with the branch's own first: head office sets the group's promotions, a branch adds its own.
- **Stored in the database like the brand images** (cleaned, resized, capped), so branch servers and backups carry them without a file store.
- **Shown only when mobile money is chosen** and something is due, so cash customers are not confused.

## Menu paths in the guide and the app
- **Written as the menu shows them across the top: Tab → Page**, adding the section only where it helps (industries: Industries → Pharmacy → …); the side menu shows the same tabs.
- **Derived from the real menu, not by hand,** and the app's own messages changed by the same rules, so the guide and the screens never disagree.
- **Pictures stay in the light look** at 1280 wide (the script forces light for its own browser only).

## Pole display
- **Epson/CD5220 command set** (reset, clear, 40 characters across two lines): the one most 2×20 pole displays sold locally speak; no driver needed.
- **The till formats the lines, the desktop app only writes bytes:** the wording follows the customer screen's moments and is tested in TypeScript; the Rust side stays a thin, tested byte writer.
- **Independent of the customer screen:** a shop may have a pole display, a monitor, or both.
- **ASCII only, GHS for ₵:** these displays have no cedi sign.

## Security updates
- **Updated, not waived:** the advisories affect authorization in Filament actions and tables, which the menu and classic pages still use; staying on 5.9 would leave them open.
- **Within the major version** (5.x) so nothing else changes; the one breaking change (method signatures) is fixed in code and covered by the full suite.

## The new back office's own menu (classic removal, part 1)
- **Found:** the new back office's menu was built from the classic panel's navigation (Filament), so the classic panel could not be removed. 179 pages came from one dump; two (Licence, Set up your company) were missing because they show only to some people, so the test also checks every classic page is listed.
- **Decided:** a plain list of pages in the new back office (`App\Office\MenuRegistry`), generated once and edited by hand afterwards. Who may see a page is still asked of its classic class for now: moving those rules is part 3, and doing it here would mix two risky changes.
- **Why a side-by-side test:** the menu decides what each person can reach; the classic builder is kept only to prove, for many roles, that nothing appears or disappears. Both go in part 6.

## Shared helpers out of the classic back office (classic removal, part 2)
- **Found:** 23 helper classes in `app/Filament/Support`; 13 were used outside the classic screens (`Erp` alone in 103 places). Several mix plain lookups with Filament form parts.
- **Decided:** split by method instead of copying: the plain part becomes a base class in `App\Support` (`Erp`) or `App\Support\Ui` (the rest), and the classic class extends it. One copy of each rule, the classic screens keep working unchanged, and part 4 deletes the classic classes without touching the new back office.
- **Same names kept** (`Erp`, `Fields`, `FinanceUi`…), so only import lines changed in 250 files; renaming would hide the move in a much larger diff.
- `App\Support\Erp::user()` reads the `web` guard directly: that is the guard the panel used, so nothing changes for anyone signed in.

# 2026-12-03 — the new back office checks access on every request

**Found:** while moving the classic tests to the new back office (classic removal part 4), `HealthWatchTest` checks that switching the
SyncLytics support account off locks it out, through the classic panel's `canAccessPanel`. The classic panel asked that on every request.
The new back office asked it only at sign-in (`Office\SignInController`, the passkey sign-in). A probe proved the gap: with a support
session open, the company switched the support account off; `/office-api/me`, `/office-api/users` and `/office/sales` still answered
200, while `/admin/users` answered 403. The same held for an account switched off (`is_active` false). Production runs the new back
office only, so this was live.

**Decided:**
- `User::canUseBackOffice()` holds the rule (active, above L0, not the support account the company switched off). `canAccessPanel`
  uses it, so sign-in and every request apply the same rule.
- `OfficeMfa` checks it first on every request, signs the account out, records `auth.signed_out_no_access` and answers 401 to the
  app (which opens sign-in) or redirects the page to sign-in. `OfficeMfa` already guards the `/office` page and every business endpoint.
  A new middleware on the route lines would collide with the open idle sign-out PR, which edits the same lines.
- The few endpoints before the two-factor step (sign out, set up two-factor) are not covered: they only end the session or set up the
  account's own two-factor sign-in.
- A small PR from main, ahead of the classic removal, because production is affected. Free: it restores what the classic panel did.

**Proof:** `OfficeAccessCheckTest`: both tests fail without the change and pass with it.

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

## The classic sign-in, setup, Confirm it's you and licence pages removed (classic removal, part 5)
- **Found:** besides the five pages, the new back office still used parts of Filament:
  - its authenticator-app code (secrets, codes, recovery codes, the one-time use of a code);
  - the "sign-in code" provider's interface;
  - its notifications, for every bell notice;
  - the panel's sign-in check (`canAccessPanel`) and its URLs;
  - the Livewire header in the idle sign-out and the error handler.
- **Decided:**
  - **Our own authenticator-app class**, doing the same work the same way. It uses the same code window and the same cache keys and lock to stop a code being used twice, and stores recovery codes hashed as before. A code entered just before the update can't be replayed after it, and every authenticator and recovery code already set up keeps working.
  - **Our own bell notice**, stored in Filament's shape. The bell reads old notices (type `Filament\Notifications\DatabaseNotification`) and new ones (`App\Notifications\BellNotice`) the same way, so nothing is migrated. Like Filament's, it is queued.
  - **No classic switch left:** `erp.classic_back_office` turned the old pages back on. With the pages gone it has nothing to turn on, so the setting goes (no orphan settings).
  - **Old links:** `/admin/...` addresses still open their new pages through the route fallback.
- **Proved:**
  - The sign-in, two-factor, recovery-code, passkey, idle, Confirm it's you, licence-first and setup-wizard checks now run against the new back office's own pages and endpoints.
  - A guard test fails if Filament or Livewire is used anywhere in `app/` again.
- **Merged in:** PRs 312 and 313. They edit the same lines (idle sign-out, routes, `User`); without them this part would conflict with both.

## Filament and Livewire uninstalled (classic removal, part 6)
- **Found:**
  - After part 5, nothing in `app/` used Filament or Livewire; a test guards that.
  - The three installers and Chapter 12's by-hand update still ran `php artisan filament:optimize`. Once the package is gone, that command does not exist, so every install and update would have stopped there.
- **Decided:**
  - Remove the package, and remove the command from every installer and from the manual, in the same change.
  - Checked how updates treat the cached package list. Laravel's `composer install` step deletes it before rebuilding it, so an updated server cannot fail on a cached Filament provider.
- **Not cleaned on servers:** the old published Filament files under `public/` and `bootstrap/cache/filament` stay where they are until a fresh install. They are static and unused, and deleting files on customers' servers from an installer was not worth the risk.
- **Queued work at update time:** a bell notice queued by the old code just before an update (stored as a Filament class) fails to run after it. Part 5 already queues our own class, so this affects only notices waiting in the queue during that one update.
- **Proved:**
  - The app boots, `php artisan optimize` runs as the installers run it, and no Filament or Livewire route is left.
  - The full test suite passes, and so do the office's type check and tests.

## The new back office's own report figures (classic removal, part 3, second half)
- **Found:** eleven new-back-office screens created classic report pages (Livewire components) just to call their figure methods, and the Home used the classic dashboard widget for its approval counts. Three screens imported classic pages they no longer used.
- **Decided:** move only what the new back office calls (and what those members need) into traits under `App\Office\Reports`; the classic pages use the same traits, so the figures exist once and part 4 deletes the pages without touching the office. Plain classes keep the classic short names so the office screens changed one import line each.
- **Why traits, not services:** the office screens set the page's filters as properties and call methods on it; a trait keeps that shape, so nothing in the screens' logic changed and the risk stays in one mechanical move.
- **Home approvals:** written new in `MyApprovalsRules::items()` with the new back office's links rather than moved, because the classic copy builds classic addresses; a test proves the counts and (mapped) links equal the classic widget's.
- **Unused imports** of FinancialReports, Insights and ReportBuilder removed.

## The new back office's own page rules (classic removal, part 3)
- **Found:** 206 classic classes were asked for rules from outside the classic screens (800+ calls), mostly canViewAny / canCreate / canAccess / canEdit / getEloquentQuery; the menu registry asked all 181 menu pages. Some pages relied on the classic framework's defaults (no policy: allowed), some on inheritance (catalogue lists, near-expiry markdowns).
- **Decided:** one rules class per page in `App\Office\Rules`, moved by a script, with the classic class handing over to it, so each rule exists once and part 4 can delete the classic classes. The defaults are written out in the rules classes, so the new back office no longer depends on the framework for them.
- **Proved before switching:** the rules classes were generated first and compared with the untouched classic classes for 14 roles (each answer, and each list's SQL); three differences found that way were generator gaps (an overridden static property, a subclass default, a comment that confused the parser), fixed in the generator, not by hand.
- **Names:** `<Page>Rules` (StyleResource → StyleRules) so the new back office reads naturally; call sites changed from the classic name to the rules name.
- **Report pages split off** into the second half of part 3: they need their figures moved into the domain, not just rules, and keeping them apart keeps this change reviewable.

## Office product pickers follow the industry in view
- **Found:** a classic test (another industry's product is not offered in pickers) had no new-back-office counterpart; moving it showed 14 office search pickers offering every industry's products. Single-industry installs were not affected; companies running several industries were, since the classic back office is off in production.
- **Decided:** fix it on its own from main (not inside the classic-removal chain) so it can ship without waiting for that chain; the same `IndustryContext::productScope` the classic picker and the office's main pickers already use, so behaviour matches: company-wide people under All industries still see everything, shared products show everywhere.
- **Proved:** the new test fails on every picker before the change and passes after; the affected screens' tests pass.

# 2026-12-03 — idle sign-out and computer ID in the new back office

**Found:** while moving the classic tests to the new back office, two classic-only safeguards came to light. They never ran in the new back office, which is the only one in production:
- `SignOutWhenIdle` (owner decision 2026-11-13: IT and support signed out after 15 idle minutes);
- `TrackComputer` (Setup → Computers, the audit log's computer).

**Decided:** apply both middlewares to the office routes, in a small PR from main ahead of the rest of the classic removal, because production is affected today.

**How idle is judged:** the new back office refreshes itself in the background (the to-do count every 30 s), so requests alone would keep the session alive forever. The page reports how long ago the person last clicked or typed. That moment is the last use, so the page's own refreshes keep nobody signed in. A request without the header (a page opened) counts as use, as before. Someone with the session could send a false age, but they could equally click, so this weakens nothing.

## A reason for every stock count difference
- **Found:** a count posted its differences with only "Stock count N" in the stock ledger; nobody could say why a product was short or over, and the owner asked for the stock controller to be able to say so.
- **Decided:** a fixed list of reasons plus an optional note per line (owner's choice). A list, not free text, so shortfalls can be totalled by cause later (theft suspected vs damage vs paperwork); "other" must say what in the note.
- **When it is required:** before posting, always, so no difference reaches the books unexplained. On a count that shows the expected figures, already before submitting, since the counter sees the difference. A blind count's counter cannot see the differences, so asking them would reveal the expected figures; there the reasons are given after submitting, by the counter or the approver, before approval.
- **Where it shows:** on the count, on each count movement in the stock ledger (reason and note in its text), in the audit log (who gave or changed it), and in the count's CSV both ways.
- A posted count's reasons cannot be changed (posted documents are not edited).

## One filter panel for every list, and finding documents by item
- **Found:** the Filters popover on Till sales was 320px wide with dropdowns and date fields that would not shrink, so its contents ran past its right edge; on a short screen Apply fell below the window. Six other lists used the same popover. The layout check never opened it, and it was checking a wrong address for the stock ledger.
- **Decided:** a side panel (drawer) on the right for every list: full width on a phone, fields fill it and may shrink, the body scrolls, Clear all and Apply sit in a footer that never scrolls away. Nothing is applied until Apply, so a half-chosen filter never reloads a long list. The layout check now opens each panel at every size and look.
- **Find by item:** one finder (`/office-api/find/products`) and one server rule (`ItemFilter`) shared by every document list, rather than a filter written per screen. Archived items are offered, since old documents still carry them. The item's name travels in the address with its id, only so the chip can name it after a reload; the server ignores it.
- **Phone:** compared on digits only and without the leading 0, because walk-in phones are kept as typed and customer phones in the +233 form.
- **Paid by sort:** by the sale's ways of paying joined in a fixed order, so sales paid the same way sit together.
- **Not done here:** filters on lists that have none yet (customers, suppliers, journals) are left to the parts that touch them.

# Who prepared a stock entry, not only who posted it (2026-12-03)

**Found:**
- The stock ledger's "By" was the movement's `actor_name`, that is, whoever posted it.
- For an adjustment above the approval limit, that is the approving manager. A loss typed by a storekeeper therefore read as the manager's, both in the ledger and in "Losses larger than usual".
- The same happens for counts (the poster is not the counter) and direct purchases (the poster is not whoever entered it).

**Decided:** derive the preparer at read time from the document the movement came from (`Preparers`). Do not store it on the movement.

**Why:**
- `stock_movements` is append-only: a database trigger refuses UPDATE, so a back-fill column is impossible without breaking the ledger's guarantee.
- Every document already records who made it, so reading it from there covers old and new movements alike and needs no migration.
- The lookup costs one query per source type per page.

**Not changed:**
- Invoices and credit notes are raised and posted by the same person in one step.
- Automatic journals are posted by "Automatic posting" and link to their source.
- Documents with an approval step already show both names (adjustments, supplier bills, direct purchases, requests).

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

## Whose name is on a report
- **Found:** printed documents (receipts, invoices, statements, orders) already used their branch's brand, but every PDF report went through one exporter that printed the group's name and logo. So a pharmacy's shift report read as the group's. A few messages to suppliers and customers also used the group's or the legal entity's name instead of the trading name.
- **Decided (owner's choice: branch brand plus a legal line):**
  - The top carries the brand of what the report is about: its trading name and logo, the branch, address, phone and TIN.
  - The legal name and TIN go in small print at the foot of every page, so it is always clear who stands behind the paper.
- **How the scope is found, most specific first:**
  1. A document's own branch (a shift, a count, an adjustment).
  2. Else the report's branch filter, or its industry filter.
  3. Else the branch or industry chosen at the top of the back office.
  4. Else the company.

  A report covering several branches carries the company, which is what it is about.
- **One place:** `Letterhead` beside `Branding`, used by the exporter, so every current and future report follows the rule without each screen doing it.
- The export log notes the name each PDF was printed under, so a printout can be traced to its scope.
- **Not changed:** Excel and CSV exports carry no letterhead (they are data); company-wide messages (daily summary) keep the group's name.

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

## Signing in counts as use for the idle sign-out
- **Found:** on a client server, the support account entered the authenticator code, saw "Opening the back office…" and was back on the sign-in page; in a private window it worked.
  - The back office keeps the last click or key in the browser (`zx-last-input`) and sends its age with every request.
  - The server takes the newer of that and its own session time, and signs IT and support out after 15 minutes.
  - A new sign-in had no session time, and the sign-in page recorded no click. So the first request carried the age of a click hours old, and the account was signed out as idle at once.
  - Reproduced in a test before fixing.
- **Decided:** fix it on the server, so it holds for every browser and for passkey sign-in: signing in sets the session's activity time. The sign-in page also records typing as use, so the browser's value is fresh too.
- **Why not stop sending the age on the first request:** the server must not trust the browser to decide when someone was last active. Its own clock, started at sign-in, is the floor.

## The Ubuntu installer empties its release folder before unpacking
- **Found:**
  - The first update after the classic back office was removed stopped at `php artisan optimize` (views): `Unable to locate a class or view for component [filament::icon]`.
  - The release itself had no such view, and the same step passed on a clean checkout.
  - The installer unpacks into `/tmp/<slug>-release` with `unzip -o`, which never removes anything, so every earlier release's files were still there.
  - `rsync --delete` mirrors that folder into the server, so the deleted views came back.
- **Decided:** empty the folder before unpacking, as the Windows installer already does. Keep `rsync --delete`; it was right once its source is right.
- **Why it never showed before:** releases rarely deleted files that something reads on its own. Compiling every view does: it compiles all the views in the folder, used or not.

## AI empty boxes, Powered by placement, sign-in card (2026-12-04)
- **Found:** the owner's AI settings showed empty model and address boxes with no hint of what would be used; the built-in Gemini default (`gemini-2.5-flash`) had been shut down by Google on 2026-12-01. "Powered by" stayed fixed at the foot of the window because each page scrolls inside itself and the line sat after it. On the sign-in card a long message stretched the content to 848 px while the card stayed 420 px.
- **Decided:** show the effective value as the box's placeholder (from config, per chosen service) rather than filling the setting, so a later default change still reaches installs that never chose a model; move Gemini to `gemini-3.8-flash`. Put the line at the end of the scrolling page with its own box kept last, rather than making `main` the scroller (the sticky Settings bar and save bars measure from the page's own padding). Constrain the sign-in card's grid column so messages wrap.
- **Why:** the owner asked for the details to be filled and the line only at the very bottom; never guess a model name (checked on Google's pages first).

## AI service defaults re-checked; busy retry as a setting (2026-12-04)
- **Owner:** yes to a setting for the busy retry (on by default) and to checking Groq, OpenRouter and Mistral for lighter models.
- **Found:** Groq's built-in models (llama-3.3-70b-versatile, llama-4-scout) were shut down in July/August 2026 and OpenRouter's free llama-3.3 / gemma-3 were no longer listed, so those two services could not answer at all; OpenAI's gpt-4o-mini shuts down 2027-01-14. Mistral's mistral-small-latest is current (Small 4).
- **Decided:** replace the dead defaults with each service's current tool-capable model; add a lighter model per service for busy moments, a separate one for pictures where the text one cannot read them (Groq's gpt-oss-20b reads no pictures, so Groq has none for photos); send gpt-6-luna's `reasoning_effort: none` only to that model. OpenAI gets no lighter model (none smaller is listed).
- **Why:** never ship a model name that was not checked on the service's own page; a default that silently died left a client's AI broken with no hint.

## Ask your business: product name, live steps, charts, export, suggestions (2026-12-04)
- **Owner:** "Make it asking ZionEX Business Intelligence. Keep the AI model behind the scenes"; chose all four extras (live steps, follow-up suggestions, automatic charts, export and copy), all free.
- **Found:** the Gemini error was ours (thought signature dropped); and the free gemini-3.8-flash allows only 20 requests a day per model, so a pharmacy using Ask your business would run dry by mid-morning.
- **Decided:** the name is the product's (white-label brands get theirs); service errors are reworded by reason, setup messages stay as they are; a limit or a hang goes to the lighter model at once (limits are per model on free plans), still never waiting on a limit; charts are drawn in the browser from the same table (no new figures, nothing recomputed); CSV made in the browser (the figures are already on the page); suggestions come from the model's last line rather than a second request (no extra quota).
- **Why:** staff trust what they can follow (steps, the table behind the chart); free quotas are small, so nothing should spend a request it does not need.

## Powered by under the company name; busy AI retried (2026-12-04)
- **Owner:** remove the page footer; put "Powered by ZionEX" under the company/industry name, aligned right. Answers to the follow-up questions: the sign-in page keeps its line; the new wording is for the back office only (receipts and printouts keep "ZionEX · Powered by SES Labs"); small grey text linking to the website, with the ZionEX lettermark after "Powered by"; a busy AI service is retried and then a lighter model answers (free, all installs).
- **Found:** with the key set, Gemini answered "This model is currently experiencing high demand", a 503 that usually passes within seconds; nothing retried it.
- **Decided:** two retries (2 s, 5 s; honour a short Retry-After) for the 5xx/529 "busy" answers only, never for 429 limits or refused keys (waiting does not change those); then one lighter model of the same service, only where checked (Gemini 3.5 Flash-Lite: free tier, tools and images). Claude gets the retry but no fallback (its price differs per model and the budget counts it). Hidden on phones: no room beside the menu.
- **Why:** best practice for cloud AI is exponential backoff on transient errors plus a graceful fallback, so people are not asked to press Ask again for a moment's overload.

## Pinned bars: one rule, checked by measurement (2026-12-04)
- **Found:** the Ask box repeated the save bar's 2026-11-26 mistake, because each bar wrote its own sticky style and the layout check only measured the save bar. The progress card's padding was a template written in double quotes, which the type checker accepts.
- **Decided:** one shared style for pinned bars (shell/edgeBar) and a source rule forbidding hand-written sticky bottoms; the layout check measures any sticky bar, not a named one; a source rule for `${…}` in quotes. The progress card moves above pinned bars rather than the Ask page hiding it (it carries the time left).
- **Why:** the owner asked to fix it everywhere and make sure it does not happen again; checks that find the mistake by its shape catch the next bar too.

## Entry checks: rules find, the AI explains (2026-12-05)
- **Owner:** chose all four areas (cash, refunds and discounts, stock, timing and edits), a page plus the bell plus Ask, free, staff names masked, and a switch to keep a person out (Owner and Superadmin always in).
- **Decided:**
  - The findings come from fixed rules over the entries, not from the AI. They are repeatable, they work with the AI off and they cost no quota; the AI only ranks and explains the open ones on request.
  - Findings are kept until someone marks them (unlike alerts, which close by themselves), because a past shortfall does not go away.
  - "Checked" needs a note, and nobody marks a finding about their own entry.
  - The per-user switch is a flag on the user rather than a role change, so the owner can keep one manager out without touching the role.
  - Rounding below one unit is not "stock below zero".
- **Why:** a finding names staff, so it must be fair (a reason to look, not proof), visible only to the right people, and its review recorded.

# Editions, part 2a: building one product per industry (2026-12-06)

## Found
- The product-line record said both that an edition copy "leaves out other industries' code" and that upgrading needs
  no reinstall. Only one can be literally true.
- Releases are built per customer already (`release:build`): committed code, a hidden stamp, and a signed manifest of
  the licensing files. The licence lists the modules a client may use.
- After part 1, shared code finds modules only through ModuleParts, ModuleRegistry (`module.json`) and, in the back
  office, `import.meta.glob`. Seeding copes with missing modules: roles take only permissions that exist. Only 3 module
  routes have names, and shared code uses none of them.

## Decided
- **Leave other modules' code out (owner, 2026-12-06).** An edition copy holds the core, its industry and the add-ons
  named. Other industries' code never reaches the client. Upgrading is a new licence key and then the Suite copy as an
  update: no reinstall and no data move, but not instant. Every table still ships.
- **The edition lives in the signed manifest**, not in `.env` or settings, so a client cannot turn a Pharmacy copy into
  another edition by editing a file. `Edition.php` sits in the guarded licensing folder, and `config/editions.php` was
  added to the guarded files.
- **The licence must agree with the copy.** A copy goes read-only on a licence without its industry. A licence with
  modules the copy lacks only warns and asks for the update, so a client who has just bought an upgrade keeps working
  until it arrives. A licence for every module (no list) runs on any edition.
- **The back office drops screens at build time** through a Vite plugin (`OFFICE_MODULES`) that turns other modules'
  `routes.ts` and `pages.tsx` into empty stubs. Their screens are then never imported, and the working tree is never
  touched during a build. The shared `api.ts` still names other modules' API addresses; that text is harmless, and it
  moves out when `api.ts` is split.
- **Add-ons are named per build** (`--addons`) rather than shipped in every edition, matching "leave other code out".
  Adding one later is the same path as upgrading.
- **The till is unchanged** (owner, part 1f): its industry features show only when the server sends that module's data.

# Editions 2b: how an edition gets its name (2026-12-06)

**Found.** Every place the product name appears (sign-in page, receipts' "Powered by", licence texts, emails, SMS,
the AI assistant, the API docs) already reads `config('brand.name')`; the till and back office take their window title
and home-screen name from `branding/product/brand.json` at build time.

**Decided.**
- The server sets `brand.name` from the signed release manifest's edition at boot, rather than a new env key, so the
  name cannot drift from what the copy actually contains and needs no installer step. The code lives in the guarded
  `app/Domain/Licensing/Edition.php`.
- Only the default name gives way: a reseller who set `BRAND_NAME` keeps their name.
- The builds take `PRODUCT_NAME` from `release:build`, falling back to brand.json, so development builds are unchanged.
- **Each edition has its own colour** (owner request 2026-12-07), so the products are told apart by colour as well as
  name. The ZionEX shape and the navy "Zion" lettering stay the same, so they still read as one family.
  - Each edition's accent replaces the Suite's teal (the Z diagonal, the pale squares and "EX").
  - The app icon's tile takes a dark shade of that colour instead of navy. The owner saw the icons look alike at
    taskbar size when only three small squares changed.
  - The colours: Pharmacy green #16A34A, Restaurant red #DC2626 (not orange: it looked like Retail & Wholesale's
    amber), Grocery lime #65A30D, Fashion pink #DB2777, Electronics blue #2563EB, Retail & Wholesale
  amber #D97706, Services violet #7C3AED. The Suite keeps teal #06AAAA.
  - The colours live in `branding/product/brand.json` ("editions").
  - `npm run brand:editions` (also run by `npm run brand`) writes `server/public/brand/<edition>/` (SVGs and PNG icons).
  - The server points `brand.logo` and the rest at them on an edition copy.
  - `release:build` passes `PRODUCT_EDITION`, so the till build lays the edition's icons over its public folder.
  - The colours are recoloured copies of the artwork, not new drawings, so a change to the master artwork reaches
    every edition with one command.
- Installer file names, manuals and practice data per edition: part 2c.

# Industry walls, part 1a: how modules join shared code (2026-12-06)

## Found
- About 29 places in shared code name an industry's services directly (sale, return, day close, catalogue, settings, the till API, printouts). Shared lists also name industry models and rules: menu, search, sync children and archiving.
- Audit and outbox rows store a short type (`work_order`, from `class_basename`), not the class path. Moving classes to another namespace therefore leaves history and sync untouched.
- The release build packages the whole committed `server/` folder, and every installer mirrors it, then runs composer.

## Decided
- **Pull, not push:**
  - Shared code asks `ModuleParts` what the installed modules add. Each module answers through one `Module` class with plain methods.
  - There are no service-provider tricks or `class_exists` checks scattered through shared code.
  - An edition built without a module's folder simply gets nothing from it.
- **Walls by class reference, checked by parsing:**
  - The wall test resolves every class name with php-parser, the way PHP resolves it, across shared code and modules.
  - Text keys (permission names, setting keys, table names) are data and stay allowed.
  - Why parsing rather than Pest's arch plugin: it also covers route files and tests, and it checks that every class a module names exists.
- **Tables ship in every edition:**
  - Migrations stay in `database/migrations`.
  - An edition has empty tables for modules it does not use. Moving to the Suite or adding an add-on is then a new licence key plus a normal update, with no data move.
  - Shared code that names an industry's tables in text (sync, test-trading reset, accounts posting) keeps working.
- **Order kept exactly:**
  - Menu items keep their `order`.
  - Search inserts module kinds where the classic order put them. Today's order is alphabetical by rules class, except one old quirk (sales orders before sales), so a plain sort would have changed it.
- **Smallest module first:** Manufacturing had the fewest links (5 shared files), so it proves the framework before the till sale flow is touched. Pharmacy goes last, because it is live at a client.

# Industry walls, part 1b: the till's connection points (2026-12-06)

## Found
- Electronics was the first industry inside the till sale: `SaleService` called `ElectronicsSales` to check trade-ins
  before payment and to put them into stock after the sale.
- Distribution reached the till three ways: offline visits and orders (`PosSyncService`), the van's day in the till's
  start-up data (`PosController`), and the till API routes.
- Grocery's shelf-label relay was run by name in `erp:relay`.
- Near-expiry markdowns started in Grocery, but Pharmacy uses the same service and pages. Waybills sat under
  Logistics, but transfers, goods receipts, supplier returns and deliveries all print them.
- **Bug:** the till queues offline `visit` and `order` events, but `PosSyncService::TYPES` never listed them, so the
  server refused them as malformed. The code that handled them could never run. Reproduced with a signed sync from a
  test till: both events came back "rejected".

## Decided
- **One small interface per connection point** (`App\Modules\Hooks`: SaleStep, TillEvent, TillStartPart, Relay), listed
  by each module's `Module` class and merged by `ModuleParts`. It is the same pull model as part 1a, with no events
  bus and no service-provider wiring.
  - Why interfaces rather than Laravel events: a sale step must return findings that the sale uses, such as the
    trade-in value checked against the tender. It must also run inside the sale's single transaction, in a known
    order. Events give neither guarantee.
- **The shared sale keeps its own safety check:** the "trade_in" tender must equal what the steps account for. In an
  edition without Electronics nothing accounts for it, so a till cannot slip in a trade-in payment with no item.
  The tender itself (labels, ledger account) was already shared.
- **A feature used by more than one industry stays shared,** even if it began in one: markdowns, waybills and serial
  numbers. Its code moved to a neutral namespace (`App\Domain\Inventory`), and the industry module adds only its menu
  item. Moving it into one industry would have forced Pharmacy to require Grocery.
- **The till start-up key is left out, not set to null,** when its module is absent. The till already tests it for
  truth (`boot.van &&`), so both mean "not a van".
- **The offline visit and order fix comes with the move:** module event types join the accepted list automatically,
  so a module cannot add a handler that sync then refuses.

# Industry walls, part 1c: cart lines, returns and shared features (2026-12-06)

## Found
- Fashion and Services reach the till sale per line, not per sale. An alteration has its own price, and a pass session
  costs nothing. Who did a service, the pass used and the appointment are saved on the sale line.
- `ServiceSales::settle` also recorded **commissions**, which Distribution's van reps earn too. Moving it with Services
  would have silently stopped rep commission in an edition without Services.
- Consignment looked like Fashion, but it is a product field (consignor) with its page under Purchasing, and no module
  check gates it.
- Restaurant's booking SMS used Services' SMS gateway, a link from one industry into another.
- Two Services commands and their schedule lived in shared code. Laravel only auto-discovers `app/Console/Commands`.

## Decided
- **Per-line connection point (`SaleLinePart`):** a part returns an optional own price, a promotion-engine key and the
  sale-line columns it fills.
  - Shared code keeps the order: markdown sticker first, then the first module price, then the price list. This is the
    order the code had.
  - Modules read their ids back from the saved sale lines when they settle, so nothing module-shaped travels through
    the shared sale.
- **Commissions, consignment and the SMS gateway stay shared** (HR, Purchasing, Messaging). The shared sale and return
  record commissions after the module steps.
- **Module commands and schedules are module parts**, registered by the app service provider and routes/console.php.
  An edition without a module neither lists nor schedules its commands, so nothing fails at 01:30 calling a missing
  command.
- **Catalogue and receipt keys are left out when a module is absent.** The till already treats each one as optional
  (`?? null`, `?? []`).

# Industry walls, part 1d: Restaurant (2026-12-06)

## Found
- Restaurant reached into the shared till sale in six places: the service charge line, the bill being paid, the tip's
  waiter, the stock that leaves (recipes), closing the bill or sending a counter order to the kitchen, and booking
  deposits used as a tender.
- **Recipes are not Restaurant-only.** RecipeLine is part of the shared catalogue (product form, sync snapshot), and the
  stock deduction for a dish with a recipe sat inside DiningSales. Moving it with Restaurant would have made a bakery or
  made-to-order shop in another edition sell recipe items as themselves.
- **The "booking SMS" relay also sends Services' appointment messages.** It reads only the outbox event; only its
  reminder queueing read the Reservation table.
- The kitchen screen routes are a separate route group (the kitchen device itself, no person signed in), so the
  existing `api` and `office` includes did not cover them.
- Archiving a table checks for an open bill: a module-specific reason in the shared archive rules.

## Decided
- **Recipes stay shared** as `App\Domain\Pos\SaleStock::entries()`, called by the shared sale for every edition.
- **The SMS relay stays shared** in Messaging, with the same outbox consumer name (`sms`). Splitting it into two
  consumers would have started the new one "from now" and could drop messages queued just before an upgrade.
  Reservation reminder queueing moved into ReservationService.
- **DiningSales becomes a sale step.** Steps now see the sale's lines (check and settle) and may return `sale`
  columns and `tip_to`; shared code saves those without knowing what they mean. The tip check moved after the steps
  (same rule, same message).
- **Small, specific connection points instead of one broad one:** service charge, tender uses, till channels, channel
  intakes (delivery apps), product-form pick lists, archive guards. Each has one caller and an obvious "nothing
  installed" result.
- **Without the module, shared code refuses plainly:** a "deposit" payment ("Booking deposits are not taken here."),
  a delivery-app order ("Delivery app orders need the Restaurant module.", put up for review). The product form keeps
  empty `stations` and `modifier_groups` lists so the back office screen needs no change.
- Tables stay in `database/migrations` and ship in every edition, as decided in part 1a.

# Industry walls, part 1e: Pharmacy (2026-12-06)

## Found
- Pharmacy reached into more shared places than any other industry: the till sale (prescriptions, the pharmacist's
  approval, NHIS as a payment, health readings, the HIV note), day close (medicine sales to sign off), the customer
  page and customer merge (the patient record, refill reminders), the till's customer list and catalogue (allergies,
  NHIS cards, drug interactions), product saving (active ingredients), Batches (near-expiry markdowns), printouts
  (controlled-drug register, NHIS claims), the shared "counter" page (health checks) and the demo-records command.
- **Posted sale lines cannot be changed.** A database trigger refuses any update to a posted sale's lines. The first
  cut filed the prescription after the lines were saved and then stamped `prescription_id` on them; the demo-records
  run caught the refusal. The old code filed the prescription between saving the sale and saving its lines.
- The "counter" page mixed Pharmacy's health checks with Grocery's scale items.

## Decided
- **A sale rule has two steps:** `lines()` runs after the sale row is saved and before its lines, and returns columns
  for some lines (the prescription each medicine was sold on); `settle()` runs after the lines (health readings). The
  order of writes is the same as before the move, and the trigger stays as it is.
- **NHIS is a tender check**, not a sale rule: it adjusts the payments before they are checked. Without the module an
  "NHIS" payment is refused ("NHIS is not taken here."), or put up for review when it came from an offline till.
- **Health checks become their own Pharmacy page and controller**; Scale items stay on the shared counter page. The
  URLs and route names are unchanged.
- **Pharmacy printouts extend the shared PrintController**, so they keep exactly the same permission, company header
  and period checks; those three helpers became `protected`.
- **The pharmacy levels list moved to Settings** (`Settings::PHARMACY_LEVELS`), because the shared Settings page
  validates it and must not name a module class.
- **Shared tests keep their checks** and read the pharmacy tables directly (or the menu), rather than moving out of
  the shared suite; the module's own behaviour is tested in `modules/Pharmacy/tests`.
- Tables stay in `database/migrations` and ship in every edition, as decided in part 1a.

# Industry walls, part 1f: back-office screens (2026-12-06)

## Found
- The new back office named every industry page in four shared places:
  - the `Route` type;
  - `routeOf`, which turns addresses into pages;
  - `adminEquivalent` and the classic-address list (`REBUILT`);
  - App.tsx's page chain and list titles.
- The industry pages took only `id` and `onTitle`, so one small contract covers all of them.
- `office-routes.json`, the server's copy of the address map, is written from `appPathFor`. The module pages' classic
  addresses must keep producing the same file.
- The office `api.ts` (2,400 lines) also holds the industry types and calls. Moving those is a separate, larger step.

## Decided
- **Module screens live in `pos/office/src/modules/<Name>/`**, inside the back office's own source root, rather than
  in `server/modules/<Name>`. Files outside the Vite root and `node_modules` would need path aliases and dedupe rules
  for React and Fluent UI in both the build and the type checker. Inside the root, a moved page only changes `../` to
  `../../`. An edition build removes `server/modules/<Name>` and the module's front-end folders together.
- **Found with `import.meta.glob`, never imported by name**, the front-end counterpart of the server's ModuleParts.
  Eager globbing keeps the pages in the main bundle exactly as the static imports did, so loading is unchanged.
- **Two files per module.** `routes.ts` is plain data, with no screens and no React. `paths.ts` and the node tests
  load it without pulling in a single page, and there is no import cycle through `paths.ts`. `pages.tsx` holds the
  screens and is loaded only by App.tsx.
- **One route shape for every module page:** `{ page: 'module', key, id }`. The shared `Route` union stays exact for
  shared pages, and module pages need no change to shared types.
- **A code rule, not a convention:** `codeRules.test.ts` fails on any import across the wall. The glob strings are
  not imports, so they pass.
- **Scale items went with Grocery** (its menu is Grocery's), although its server screen stays shared.
- The Markdowns page stays shared: it serves both Grocery and Pharmacy, and the server already takes its kinds from
  the modules.
- **The till's industry code stays shared for now (owner, 2026-12-06).** It is woven through the sale screen, the cart
  and the payment window rather than kept on pages of its own, so splitting it means plug-in points throughout the
  live till. Each till feature already appears only when the server sends that module's data, and since parts 1a–1e
  only an installed module sends it, so an edition without a module shows none of its till features. Edition builds
  come next; the till split waits, ideally for a till rewrite.

# ZionEX product line: editions, platform and new apps (2026-12-06)

## What was asked
The owner wants single-industry products, because some clients have only one industry, and new products in the ZionEX line. The first new product is a complete church management system, with its own live stream and podcast.

## What was found
- The 11 industries are already modules (`server/modules/*/module.json`) that are switched on per branch (`ModuleService`). The licence already lists which modules a client may use (`LicenseManager::allowsModule`).
- Industry code lives in `app/Domain/<Industry>`. Shared code calls an industry directly in about 29 places (measured 2026-12-06), for example `SaleService` → Pharmacy and `Settings` → industry settings. Of these, 7 are Pharmacy, 7 Services, 4 Restaurant, 4 Fashion, and 1–2 for each of the others. The rest of the links are office screens and commands, which belong to the industry anyway.

## Decided (owner, 2026-12-06)
1. **Editions of one codebase, with firmer walls.** There is one Suite codebase. Each industry moves into its own module (its own code, routes, migrations, settings, menu items and tests). Shared code reaches an industry only through extension points (contracts and events), never by naming its classes. An architecture test fails the build if shared code or another industry reaches in.
   - Why: one release fixes every edition. A client adds an industry by changing their licence, with no reinstall and no second set of books.
   - Rejected: separate projects sharing a core. Every core fix would need 11 releases, and multi-industry clients would need a combined product plus a data move.
2. **Names:**
   - Master brand plus descriptor: **ZionEX Suite** (all industries), **ZionEX Pharmacy**, **ZionEX Restaurant**, **ZionEX Grocery**, **ZionEX Fashion**, **ZionEX Electronics**, **ZionEX Retail & Wholesale** and **ZionEX Services**.
   - Church: **ZionEX Zoe** (name to be checked for domains and existing products before launch).
3. **Line-up: 7 editions plus 4 add-ons.** Each edition is one industry plus the core. Online Storefront, Sales & Distribution, Logistics and Manufacturing are add-ons that any edition can license. The Suite includes everything.
4. **Shared platform packages.** The parts every app needs move into "ZionEX Platform" packages, a Composer package plus npm packages:
   - sign-in, passkeys and two-step sign-in
   - staff, roles and permissions (deny by default)
   - tenancy, audit trail and outbox
   - licensing and check-in
   - signed updates and the installer
   - offline sync
   - AI gateway and masking
   - notifications (bell, push, WhatsApp, SMS, email)
   - the Fluent v9 shell and design tokens
   Code moves out of the Suite **only when a second app needs it**, so neither product stalls.
5. **Repos:**
   - The Suite repo stays as it is.
   - New private repos: `zionex-platform` and `zionex-zoe`.
   - Apps pin a platform version (semantic versioning, with a changelog), so a platform change never breaks an app by surprise.
   - Packages are served privately: Composer from the private Git repo, npm from GitHub Packages.
6. **Licensing:**
   - One licence app (SES Licensing) issues licences for every product.
   - A licence names the product, edition, modules and limits.
   - One licence server checks them all in.
   - Moving from an edition to the Suite, or adding an add-on, is a new licence key.
7. **Order:**
   1. Firmer walls between industries.
   2. Edition builds, installers and manuals.
   3. Platform packages.
   4. ZionEX Zoe.
8. **Technology for new apps:**
   - The same stack: Laravel 13, PostgreSQL, React and Fluent v9.
   - Members get an installable web app (PWA), with a phone app later.
   - The same installer, updates and licensing.

## Added on top of what was asked (best practice)
- **Edition builds:**
  - `release:build --edition=pharmacy` leaves out other industries' code, menus, demo data and manual chapters.
  - Their tables still ship, empty. The upgrade path stays a licence change, and shared code that names a table keeps working (see `2026-12-06-industry-walls-1a.md`).
  - The licence and the build must agree. A Pharmacy build refuses a Restaurant licence, with a plain message.
  - Every build gets a software bill of materials (SBOM) and is signed, as today.
- **Per-edition branding:** name, logo, colours, installer name, sign-in page, receipts footer ("Powered by ZionEX Pharmacy"), manual PDF and practice company.
- **Upgrade path:** an edition client who buys the Suite or an add-on enters the new key. The extra menus appear without a reinstall, and no data moves.
- **One support console and one update channel** across all products, each release labelled with its product and edition.
- **Data protection:** church records include religious belief, a special category of personal data under Ghana's Data Protection Act 2012 (Act 843). Zoe therefore needs consent records, need-to-know access, an export or delete-on-request process, and masked names for any cloud AI, as the Suite does.
- **Brand checks before launch:** domains, social handles and a trademark search for ZionEX Zoe and the edition names.

# Editions 2c: what an edition's client receives (2026-12-07)

**Found.**
- The guide, the Windows installer and the setup wizard all assumed the Suite. The guide explains every industry. The
  installer is called "ZionEX Suite server". The wizard proposes grocery, restaurant and pharmacy branches, which on a
  Pharmacy copy would come up without modules.
- The guide's page footer printed `${brand.name}` literally (a template in single quotes).
- The practice company already copies only the modules the company uses.

**Decided.**
- **One guide source, filtered per edition.** Industry-only sections are marked in the chapters, not copied into
  per-edition files, so a fix to a shared step reaches every edition's guide. Add-on sections stay in every edition's
  guide, because any edition can add them on its licence.
- **The installer changes only what the client sees:** name, icon and file name. The app id, the folder `C:\SESLabs`,
  the service and the task names stay the same for every edition. Moving to the Suite (owner decision 2026-12-06: a new
  key and the Suite copy as an update) is then the Suite's setup.exe run over the edition's, keeping the data.
- **The wizard suggests the edition's industry only** (a head office and one branch). The owner changes names and the
  number of branches as before.
- **Ubuntu and Docker are unchanged:** they show no product name, and the release zip already carries the edition.
- **Not done:** a separate training guide per edition (`docs/training`). The role guides are mostly industry-neutral.
  This waits until an edition client needs it.

# Licences per product (2026-12-07)

**Found:** one signing key signs every key, so a Pharmacy client's key would open the Restaurant edition, and a ZionEX
key would open the coming church app. The key itself has to say what it is for.

**Decided:**
- Two optional payload fields, `product` and `edition`, added only when given. Keeping old keys byte-identical and
  `v=1` means no client needs a new key and older ERP versions accept new keys.
- A key for another product is read-only, not a warning: it is not a licence for this software at all.
- An edition key on another edition's copy is read-only. A Suite key opens any edition copy (the Suite includes it),
  and an edition key opens the Suite copy, where its modules already limit what opens. So moving a client to the Suite
  later needs only the Suite copy, not a new key.
- No plan field: the edition follows from the plan's only industry, and the issuer can change it. One fewer thing to
  keep in step between the server and SES Licensing.
- The industry is always added to an edition key's module list, so a hand-made module list cannot leave the edition
  without its own module (which would make the copy read-only).
- Department modules are now licensable from the generator; leaving them out was an oversight in `modules()`.

# The church app is ZionEX Zoe (2026-12-10)

**Decided by the owner:** ZionEX Ecclesia is renamed **ZionEX Zoe**, everywhere.

- The licence product key changes from `ecclesia` to `zoe` (Suite `config/editions.php`, SES Licensing, the Platform
  tokens, the church app). **Why now:** no church app key had been issued, so the key costs nothing to change today;
  after the first key it would have needed both names for good.
- The church app's repository, folder, config file, commands (`zoe:install`…) and databases follow the new name.
- Earlier notes were rewritten with the new name too (owner's choice), so no reader meets two names for one product.

# Review items people can act on (2026-12-11)

**Found.** The review queue said "1 line(s) sold at a price different from the current one" (which line? which
product? what price?) and "TM INJECTION is at -2.000 in PHA-W1 after offline sale … — count it" (in what unit? and a
new line for every sale of the same product). The stock ledger answered a search for a product that never moved with
"No movements match", which looked as if the product were missing: the dev data had 1,967 stock rows at zero that had
never moved, and every one would look lost. "(s)" plurals were used in about 200 messages across the server, the
modules, the till and the back office.

**Decided.**
- Every review item names the thing to deal with in its summary (product, code, line, quantity with unit, both prices)
  and keeps the facts in `details`, so the back office can show a table and act (count, open the sale or product).
- Repeats of the same open situation are one item with a count and the time of the last one, never deleted or
  merged after resolution: resolving closes it, and the next time opens a new one. Old open duplicates stay as they
  were (resolving is a person's decision); only their wording is updated.
- One wording helper per side (`Words` on the server, `words.ts` in the browser) and a test on each side that fails on
  "(s)" in code people read. Message templates companies can edit keep their placeholders; only the default wording
  changed, so an edited template never reads "3 payments payment(s)".
- The stock card's balance is the running total over the product's whole history (a window function), so a date or
  type filter never changes what "balance after" means; the opening is everything before the first date chosen.

**Why.** An item that does not say what to look at gets resolved without checking, or not at all; the review queue
exists for the cases the system must not decide alone.

**Owner, 2026-12-11.** These improvements are free. The open below-zero items from before grouping are merged too
(migration `2027_01_25_100002`, `ReviewQueue::mergeRepeats()`): the newest stays open with the times added up and
every occasion; the others are closed by the system with "Merged into the newer item…", audited. The wording helper
moves into ZionEX Platform 0.5.0 so every product shares one copy.

# Installing without GitHub or internet, 2026-12-11

**Found.** The owner asked whether the software can be installed without GitHub. No GitHub account was ever needed,
but every install and update ran `composer install`, which downloads about 130 libraries, nearly all stored on
github.com, and the Windows installer fetched Caddy from GitHub and PHP, PostgreSQL and Composer from their sites.
No internet, or one site down, stopped the installation.

**Decided (owner).**
- The release ZIP carries the PHP libraries. With `vendor/` matching `composer.lock`, `composer install` downloads
  nothing (proven with the network blocked), so the installers keep running it unchanged on both routes.
- A Windows offline pack is the **backup route only**, for when there is no internet at the installation or the
  sites cannot be reached. The usual installation stays online and unchanged.
- Free.

**Why this way.**
- Every install gets exactly the libraries that were tested, and the platform package (next part of the plan) then
  matters only when a release is built, never on a client's server.
- The pack is checked twice: against the makers' fingerprints when it is made, and against its own list when it is
  used, so a damaged USB copy is caught.
- Ubuntu is not covered by the pack: its system packages come through `apt`, and Ubuntu servers are normally online.
  The app's own libraries still come from the ZIP there.

# The Suite keeps ZionEX Platform's files in its own repository, 2026-12-11

**Asked.** Share the counted-wording helper between the Suite and Zoe through the platform (owner: yes). The platform
repository is private, and every Suite install builds on the client's server.

**Options.** A token on every client server (a leaked one exposes the platform's source); making the platform public
(its licensing and sign-in code visible to all); keeping the Suite's own copy; or keeping the platform's released
package files in the Suite. **Owner chose the last.**

**Costs and how they were removed (owner approved the plan).**
- Updating by hand → the weekly Platform update job opens the pull request; merging is the only step.
- Files in two places → only released, reproducible files (the same commit gives the same file), and the job keeps
  them in step.
- The platform's tables would clash with the Suite's → platform 0.6.0 lets an app switch them off.

**Why.** Client servers, installers and CI need no GitHub access or secret; installs stay offline-capable (see
2026-12-11-offline-install). The only secret is a read-only token used by the update job, kept in GitHub.

# Releases on the licence server (2026-12-12)

**Found:** ZionEX Zoe needed an in-app "update available" notice (owner, 2026-12-12), and Zoe keys had to be issued from
SES Licensing, which only knew ZionEX features and editions.

**Decided:**
- Releases are a synced record like plans, edited in SES Licensing and sent to the licence server, not a second admin
  screen on the server. **Why:** the owner already does all licence work offline in that app, and the sync is there.
- The check-in answer names the newest *published* release of the product the copy reports (default `zionex`), inside
  the signed answer. **Why:** the copy already trusts that signature, so a forged notice cannot point clients elsewhere;
  unpublished rows let the owner prepare notes before the ZIP is ready.
- The number field is `number`, not `version`, because `version` is the sync counter on every synced row.
- Zoe's extras reach the app through the sync `meta` (`product_features`), with a built-in copy in the app for when it
  has not synced. **Why:** one list on the server, as with ZionEX features and editions.

# 2026-12-12 — The Suite on the Platform's backup engine

**Found:** the Platform's engine (0.7.0) is the Suite's own code moved out: the same SYNBAK1 format, archive layout and
restore drill. The Suite still had its copy, so a fix in one would not reach the other.

**Decided:**
- The Suite uses the engine and keeps only what is its own: the run list, destinations and the off-site add-on, keeping
  the newest N, and its messages (`erp:backup:key`). The public methods stay, so the commands, System screen, go-live
  and health checks are untouched.
- A fixture made with the removed `BackupCrypto` stays in the tests, so a future change to the engine can never make
  clients' existing backups unreadable without a test failing.
- Same-second names get `-2`, as in Zoe.

**Why:** one engine for every ZionEX app (owner, 2026-12-12: option 2 after Zoe's part 12).

# SyncLytics SMS/WhatsApp credit through the licence server (2026-12-13)

**Asked (owner):** clients may pay for SMS and WhatsApp "both ways": through their own provider account, or with
SyncLytics credit bundles. Prices, bundle sizes and SyncLytics' provider are decided later.

**Decided:**
- **The licence server relays the messages and keeps the credit.** It already knows every client installation and
  signs its answers, and it is SyncLytics' only server. Provider keys never leave it.
- **Credit is a ledger.** It is added in SES Licensing as an add-only synced record, like payments. Bought credit
  names a paid invoice of that client and is added once per invoice and channel. Free credit, or credit taken back,
  needs a note. The balance is the credit less what the relay charged. **Why:** an unpaid invoice never becomes credit,
  and every unit can be traced to a payment or a note.
- **The relay token comes in the signed check-in answer,** and only to the installation the licence belongs to, only
  while the licence stands. Each relay request carries the licence, the installation and the token. **Why:** nothing
  new for the owner to hand out, and revoking the licence stops the credit too.
- **A batch that needs more than is left is refused whole, before sending.** Only messages that went are charged:
  SMS by parts (GSM 160/153, otherwise 70/67), WhatsApp per message. The licence row is locked, so two batches cannot
  both spend the last credit.
- **The sender:** SMS goes out with the client's own sender name only once SyncLytics' provider approved it and it is
  on the licence; until then it uses SyncLytics' sender name. WhatsApp comes from SyncLytics' number with an approved
  template "{{1}}: {{2}}" (the client's name as signed in its licence, then the message). **Why:** providers refuse
  unapproved sender names, and members must see which church or business wrote.
- Off by default (`MESSAGE_CREDIT=false`) until the licence server and SyncLytics' accounts exist.

# Closing money count in the reports; lists that read properly (2026-12-17)

**Found.** The till saved the notes and coins counted at each close (`shifts.counted_denoms`, and `checked_denoms` for
a manager's vault recount), but no report showed them. The owner's screenshots of the review queue showed three
layout faults that every list and dialog shared: Fluent lays tables out with `table-layout: fixed` (equal columns, so
the summary was squeezed while Status and Resolution stood half empty); a badge's text wrapped inside its fixed
height and spilled over the outline; dialog buttons broke their words ("Open / the / sale") instead of moving to a
new row. A third: "GH₵" split from its amount at the end of a line, because the server writes a plain space.

**Decided (owner).** The count goes on the shift report, Close the day, the report builder, and an end-of-shift till
slip that is a setting (off until switched on). All free. The layout fix goes into every list and dialog, Suite and
Platform.

**How, and why.**
- One helper (`CashControl::breakdown`) for every place that lists notes, so they always come largest first and add up
  the same way.
- The blind count is kept: a personal vault waiting for the manager's count shows no notes, no per-till figure, and
  is left out of the report builder. Showing the teller's notes would hand the manager the answer.
- A corrected count is reported as corrected (latest correction, then the recount, then the teller's figure), as the
  shift list already does. The notes table says "(before the count was corrected)" because the notes are the
  original count.
- The slip leaves out anything about the till's connection (owner 2026-11-09: nothing about it on paper).
- The layout fix is global CSS rather than a change to each of ~120 lists: one rule cannot be forgotten on the next
  page. `table.fui-Table` (element + class) wins over Fluent's single-class atomic rule. The Platform `DataTable`
  also moved from `overflow-wrap: anywhere`, which shrinks a column's narrowest width to one letter, to `break-word`.
- Amounts: a no-break space is added when the text is shown, not in `Money::display`. The same text goes into SMS
  (a no-break space forces the costlier Unicode encoding), CSV and Excel, and edit forms that could save it back.
- Review queue: "Count TRAMADOL INJ (AMADEN) in PHA-W1" became "Count the stock", with the full wording as its tooltip
  and accessible name; the product's current name is a fact of its own when it was renamed after it was flagged.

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

# SyncLytics SMS/WhatsApp bundles: provider, sizes and prices (2026-12-17)

**Found:** the owner asked for these to be decided (2026-12-17). Public price lists, checked 2026-12-17:
- **Arkesel:** about GHS 0.025 to 0.031 per SMS on credits that never run out (0.022 to 0.029 on 3-month credits).
  The relay already supports it.
- **mNotify:** GHS 0.027 to 0.035, never running out.
- **Hubtel:** no price per SMS published; about 0.033 reported by a third party.
- **WhatsApp (Meta, Ghana in "Rest of Africa"):** sources disagree, from about US$0.004 to 0.01 for utility
  messages and US$0.02 to 0.04 for marketing. Church and shop notices are most likely billed as **marketing**.

**Decided:**
- **SMS provider: Arkesel** (cheapest, with an API and sender-name approval), on credits that never run out. These
  match the bundles, which never run out either. **mNotify is the fallback:** if Arkesel fails or raises its prices,
  `MESSAGE_CREDIT_SMS_PROVIDER=mnotify` switches over without any code change.
- **SMS bundles** (one unit = one SMS part of 160 letters, or 70 with non-Latin letters), in GHS:

  | Bundle | SMS | Price | Per SMS |
  |---|---|---|---|
  | Starter | 500 | 25 | 0.050 |
  | Standard | 2,000 | 90 | 0.045 |
  | Large | 5,000 | 200 | 0.040 |
  | Bulk | 20,000 | 700 | 0.035 |

- **WhatsApp bundles** (one unit = one message), in GHS:

  | Bundle | Messages | Price | Per message |
  |---|---|---|---|
  | Starter | 100 | 60 | 0.60 |
  | Standard | 500 | 275 | 0.55 |
  | Large | 2,000 | 1,000 | 0.50 |

- **Bundles never run out**, so there is nothing to explain or refund.
- **Prices are before any VAT and levies** SyncLytics must charge.

**Why these prices:**
- **SMS** keeps a 30% to 50% margin over Arkesel's never-run-out rate, after about 2% payment fees. That pays for the
  sender-name requests and for support, and it stays below what a client pays a provider for small amounts.
- **WhatsApp** is priced for the marketing rate at the dearer end (up to about GHS 0.45 a message with the
  exchange rate). The cheapest is still a clear step up from SMS, and a church that wants it cheaper can use its own
  WhatsApp account for free.

**Check before go-live and every quarter:**
- Meta's official rate card for Ghana, and the template's category once Meta approves `client_message`.
- Arkesel's price list and the exchange rate. Change the prices if the margin falls below 25%.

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

# Bank reconciliation is as at its date (2026-12-18)

Found by the sales demo's six months of statements: June, July, August and October each showed a difference, equal to the
pesewa to the items booked in the month and on the bank's statement in the next. `BankingService::reconciliation` took
"matched today" for "matched at that date". Now a match with any line after the date is counted by its lines up to the
date: outstanding on the ledger side, unrecorded on the statement side. Nothing is stored, so past months correct
themselves; matches and postings are unchanged. Lines cleared as older than the first statement stay cleared.

# Sales demo books: kept day by day, proved by the ledger (2026-12-18)

- **The office's day runs inside the trading loop**, not in a pass afterwards: posting the ledger each night gives
  journals, statements and month-end their natural order, and a month can be closed when it would be.
- **The ledger found what the sales screens hid** in part 3: electronics made 1 % (costs were set without taking the
  tax out of the prices), factory goods cost nothing, GH₵ 9.9M of phones was received but never billed, and 69 stock
  lines were below zero. Fixed at the source; the test now fails on any ledger problem, unbilled delivery, unreconciled
  bank month or negative stock.
- **Two tellers a day.** One person clocking 13 hours, seven days a week would be a poor thing to show next to payroll
  and attendance. The planted shortage stays with one person, so the reports can point at them.
- **Some work is left undone on purpose** (newest statement, last month, leave, claims): doing it is the presentation.
- **The month-long test uses one branch of two businesses.** A test is one transaction, where each audit row walks past
  every earlier version of the chain's head, so 4 branches for 7 weeks took 9 minutes (one, outside a test). Two give the
  same checks in a minute and a half. The date is fixed, so payroll and month-end are always inside it.
- **`synchronous_commit` is off for the build's own session**: the demo can be built again, a client's data cannot,
  so nothing else does this.

# Sales demo: the paid features happen, they are not filled in (2026-12-18)

- **Everything goes through the product's own services, on its day.** Filling tables would be quicker, but the books,
  stock and reports would not agree. This way the demo build also tests the product: it found the two faults below.
- **An agenda instead of a method per day.** Each part writes down what will happen; the trading loop walks it. A story
  that stops part-way (a refused step) stops there, as it would in life, and is reported.
- **Found: the rating link failed** outside a transaction. Tests run inside one, so they could not see it; the test now
  checks that the rating opens its own. Every other audit write was checked: they are all inside one.
- **Found: shops showed every business's products.** The public shop has no signed-in person, so the industry filter did
  not apply. `ChannelSync::products()` is now the one place that says what a shop may sell. A product already sent to an
  outside shop by mistake is still kept up to date there (its stock would otherwise go stale) until someone removes it.
- **Found: warehouse codes hold 10 letters**, and a quarantine store took the branch's whole code. Both places that make
  one now shorten it and pick a free code.
- **Prescription-only medicines online: ask first** (owner, 2026-12-18). They stay listed; the prescription comes with the
  order, which waits as *pending* (a status that existed and was never used) until a pharmacist accepts it. Sale rules decide
  when to ask, so a branch that sells them freely is not slowed down. Treated as part of the shop, so free.
- **The prescription has its own table, not columns on the order**: orders are sent to web shops and integrations, and a
  prescription is health data. Only people who may dispense can open it; it is deleted when the order is refused.
- **Pharmacists get "see online orders"** (one-time migration); accepting or refusing needs only the right to dispense.
- **The demo test commits for real** and the database is made again afterwards: two builds take 2 minutes instead of 19, and
  work done outside a transaction (the rating fault) can no longer hide in a test's own transaction.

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

# Sales demo: ready to present (2026-12-18)

- **The demo counts as a practice company**, so everything that already keeps quiet for one does so here. One block on
  outside calls covers the rest, with a short list of exceptions: a new integration is then silent in the demo by itself.
- **A new demo is built beside the old one and renamed into place.** Wiping first would leave no demo for an hour, or none
  at all if the build failed.
- **Tried and dropped: moving the search extension to a schema of its own.** PostgreSQL lets only a superuser move pg_trgm,
  also when the database's user created it; a trial build showed it. The extension stays in `public`; the demo moves instead.
- **A hosted demo must have its own password.** The default is in the program's source, which is public on GitHub.
  On the internet the sign-in page does not list the people either, unless that is switched on.
- **Mobile money is played out, not switched off:** the refused payment is a strong moment in a presentation.
- **The bell holds the last day's notices only**, not six months of unread ones.
- **The old demo is deleted table by table.** Deleting its schema in one step takes more locks than PostgreSQL shares out
  between all its databases: a trial stopped itself and a build running in another database.

# Sales demo trading: real services, real dates (2026-12-18)

- **Post through SaleService and ShiftService with the clock set, rather than writing rows and re-dating them** (as
  `erp:demo-scale` does): receipts, stock, the books, audit rows and outbox events then agree with each other and
  with their dates, and every report, check and chart reads them as it reads a client's.
- **"Today" is read before the clock is frozen.** The first version read it inside the frozen build and started
  trading before the staff were hired; the till refused them ("not set up to use this till").
- **Shop tills use the Teller role.** "Cashier" in ZionEX is the cash office (floats, vault, hand-over) and has no
  till access; part 1 had given it to the shop tills. The test now checks every till person can open their till.
- **A repeatable random sequence**, not `rand()`: the same demo every night, so a presenter's script stays true.
- **One branch is often short at close** (a planted finding, owner request for "complete data"): within the
  everyday odd cents elsewhere, it is what the shortage reports, entry checks and alerts should find.
- **Restocks are prepared by the manager and approved by the owner** when over the direct-purchase limit, as the
  approval rules require (nobody approves their own).

# Logistics, part 1 (2026-12-18)

- **A delivery is not a new sales document.** It points at the online order or delivery note; the goods and money go through
  the service that already does that. An order the office completes while the rider is out is not charged or issued again.
- **One live delivery per document** is a database rule, so two people pressing at once cannot send the goods twice.
- **Cash with riders is its own account (1117)**, not the till's or the office's: what riders owe shows at any moment.
- **Blind count.** Whoever counts is not told what was collected, on screen or in the answer to a wrong count.
- **The count of wrong codes must survive the refusal.** The office's usual helper puts a request in one transaction, and a
  refusal would have taken the count back, so a four-digit code could be guessed. Delivering does not use it; tested.
- **The office may look a code up**, to read it out to the customer, and that is audited. Riders cannot.

# Logistics, part 2 (2026-12-18)

- **The rider's phone is an enrolled device with a PIN**, like a till, not a web sign-in: it can be blocked when lost, its
  offline work is signed, and one shared phone serves several riders.
- **Only the signed-in rider's own runs**, whatever else the person may do in the office.
- **A wrong code from the queue does not undo a delivery** when there is a photo or signature: the goods are already with the
  customer. It is kept without the code and a manager checks it. With a signal, the wrong code is refused at the door.
- **The code and tracking token are hidden in the audit log.** Found while building: creating a delivery wrote the code there,
  and the code is the proof of who received the goods.

# Logistics, part 3 (2026-12-18)

- **The fee is a line of the order, priced on the server.** Tax, the receipt and the books then need nothing special, and the
  browser cannot choose its own fee.
- **Delivery times are locked while an order is placed**, so two customers cannot both take the last place.
- **The tracking link is a random token and shows no address, phone number or code:** links get forwarded.
- **Only the rider's newest place is kept**, only while a run is out, and it is not audited: a trail of where a person went is
  not something to collect. The customer sees it only when they are next and it is under 10 minutes old.
- **Found while building:** stock was held for products that do not track stock, so any fee or service would have made an
  online order "short of stock". Fixed for every shop, not only for deliveries.
- **Messages go out only if the delivery is still in that state**, so a late message cannot say "on its way" after it arrived.

# Logistics, part 4 (2026-12-18)

- **Servicing stays in the service desk.** A vehicle points at its equipment record there, so there is one work-order list and
  one servicing history. Without the service desk the cost per kilometre covers fuel and papers.
- **A fuel entry never posts to the books.** Fuel on the company's money is already recorded where it was paid; posting it here
  would count it twice. Fuel from someone's own pocket becomes an expense claim, which posts as claims do.
- **No cost per kilometre from a single reading.** It shows a dash until the distance is really known, not a wrong figure. The very
  first tank is left out per kilometre, because it was used before the distance starts.
- **Papers are spread over the days they cover**, so a yearly insurance does not make one month look expensive.
- **A courier's charge is kept on the run and not posted.** The supplier's bill is the document; the page says what it should
  come to, so the bill can be checked. Every stop sent counts, delivered or not.
- **The stop order uses straight lines between known places.** An address is known once a rider has delivered there. It is a
  suggestion: the first stop stays first and a person can move any stop.
- **Ended papers warn, they do not block.** Whether a vehicle goes out is the manager's decision.

# Quarantine store: never the default (2026-12-18)

- **Found by walking through the sales demo:** *What to order* opened on "Demo Grocery Spintex quarantine". Its code
  (GRSPX-QUAR) sorts before the main store's (GRSPX-W1), and seven places took a branch's first store by code.
- **One rule in the model, not a filter in each place:** `Warehouse::sellable()` is where goods may be sold from without
  anybody choosing (not a van, not the quarantine); `Warehouse::mainFirst()` is the order of every list.
- **The quarantine can still be chosen**, to count it, write it off or send it back to the supplier.
- **A WhatsApp channel made before this fix keeps the store it was given.** If that is a quarantine store, change it on
  the channel (Sales → Channels). It is not changed by the update: the store of a channel is the owner's choice.

# Page-rules snapshot errors (2026-12-18)

- **Found:** the test fetched one sample record per page with `order by id`. Stock levels have no `id` column (their key is the
  product with the store). The failed query was caught and ignored, and PostgreSQL then refuses every later query in the same
  transaction, so every answer after it was frozen as "error", and the record checks after it were skipped. The product itself
  was never affected: only the test's own lookup used `id`.
- **Decided:** each question runs in its own savepoint, so one failure cannot hide the rest; the sample record is found by the
  table's own key and is no longer wrapped in a catch-all, so a broken lookup fails the test with its real message; and an
  answer that is an error fails the test instead of being frozen. Proved by putting the `id` lookup back: the test then fails
  with "column id does not exist".
- **Checked by hand:** the new answers. Pages of modules that are off are closed to everyone; branch staff get branch-limited
  lists; IT Admin gets no business lists; only the owner may change the owner's own user record; the tax-group count is the
  2 tax groups nobody has checked yet in a new company.

# Straight-day staff: own hours per person (2026-12-18)

- **Found:** the owner asked what happens when one person works opening to closing. The till allows it, but payroll had
  one standard day for the whole company and an overtime rate of at least 1 ×, so someone salaried for a long day was
  paid overtime on top, every day.
- **Decided (owner, free for all clients):** two fields on the employee. Hours alone are not enough (a late close would
  still add pay to an all-in salary), and a rate of 0 would hide the reason, so "Overtime is paid" is its own switch.
- **The hourly rate uses their own hours** too: a month's salary for 12-hour days is spread over 12-hour days.
- Timesheets keep showing unpaid extra hours: the employer should see how long people really work.

# Retail & Wholesale, part 1 (2026-12-18)

- **The core's selling is extended, not copied.** Price lists, quantity breaks, credit limits, quotations, part deliveries and
  statements already existed. The module adds only what was missing, and works through quotations and orders, not the till.
- **The discount lowers the line's price.** Deliveries, invoices and credit notes already work from that price, so they are right
  without change. The normal price and the reason are kept on the line for the customer and the office.
- **Best of tier and deal, never both.** Adding discounts together is how margins disappear without anyone deciding it.
- **A customer's own price list comes before the tier's.** It is the more particular agreement. The tier's discount still applies.
- **A deal counts cartons or pieces.** Loose pieces are not cartons: otherwise ten tins would count as ten cartons.
- **Prices are worked out when the quotation is saved** and stay as quoted when a tier or deal changes later.
- **A small order stays a quotation, it is not lost.** This also holds for van and API orders, which arrive when nobody can give a
  reason. Accepting one needs `trade.below_minimum` and is recorded with the reason.
- **The minimum is compared only in the company's currency.** Converting would make the same order pass one day and fail the next.
- **Credit limit and payment days stay on the customer**, where credit control already reads them.
- **The setup wizard put Retail & Wholesale on head office.** Harmless while the module was a placeholder; now it would have made
  every new company's head office a wholesale business. Head office is suggested without an industry.
- **The ordering portal will be a paid licence option** (owner, 2026-12-18); the rest comes with the edition.

# Retail & Wholesale part 2: picking, packing and back-orders (2026-12-18)

- **Free, in the edition** (owner: only the trade portal is a paid extra).
- **Built on core, not beside it.** A pick list ends in the ordinary delivery (`DeliveryService`), so stock, invoices,
  credit and Logistics work as before. Core gained only what any industry can use: naming the bins a delivery takes
  from, and letting the rest of an order go (`closed_qty`; lines keep what was ordered, since posted documents are never
  rewritten).
- **Who:** `sales.deliver` (already held by store staff, Picker / Packer and managers). No new permission. Letting the rest
  go uses `sales.orders.manage`.
- **Stock is held by open pick lists, not reserved on confirmation.** Orders did not reserve stock before; holding only
  what is being picked keeps tills selling freely and stops two pick lists promising the same cartons. First come, first
  served by confirmation time. Whole cartons for whole-carton lines.
- **Packages are stored on the pick list** (JSON) rather than as their own table: they are part of that one document and
  travel with it. Packing is optional per order (loose goods), but a packed order must hold exactly what was picked.
- **An order cancelled after picking** is left out of the delivery and named in the message, rather than blocking the
  rest of the truck.
- **Customers who take no back-orders** get the rest let go automatically at the first part delivery, from any screen.
- Found while testing: go-live "clear test trading" refused to run because pick lists pointed at orders; they are now
  cleared too and their numbers restart.

# Logistics and wholesale in the sales demo, 2026-12-19

**Owner (2026-12-17 and 2026-12-19):** every industry and every paid feature in the demo; rebuild it once both modules are
finished.

**Decided, and why:**
- **Through the real services, as everything in the demo.** A delivery in the demo went through the same checks as a
  client's, so the cash, stock and books agree.
- **The last working day is left unfinished.** The demo is made at 01:00, when nobody works. Without this, every list
  a visitor sees in the morning would be closed.
- **Fashion uses an outside courier.** It shows that a business without riders can use Logistics too.
- **Signatures only for the last two weeks.** Earlier deliveries are proved by code: nobody opens them, and pictures
  would pile up on the disk with each nightly rebuild.
- **The customer who pays late gets no carton orders.** Their credit hold stays the story the demo tells about them.

# Forgot username / password, 2026-12-19

**Owner decisions:**
- Back office only; till PINs stay reset by a manager.
- Also: new users set their own password at the first sign-in.
- The check: a code to the phone or e-mail is the default; asking an administrator is an option in settings.
- Owners and support may reset with the second step, and the others are told.
- Free for all clients.

**How we built it, and why:**
- **The code goes to both the phone and the e-mail on the account, never to an address typed on the page.** That way
  knowing a username is not enough.
- **The same answers for unknown accounts**, including on a one-company server where the "ask" setting is on. The page
  must not tell a stranger who works here.
- **The authenticator app as a second step** for anyone who has one. A stolen phone or a read mailbox alone then cannot
  take over an account that is otherwise protected by the app. Owners must have it: an owner account opens everything,
  so without the app it is reset only by another owner or support.
- **No automatic sign-in after a reset.** The person signs in with the new password as usual. The two-step check runs
  normally, and the "new computer" notice and audit entries stay as they are.
- **The first password works once** (`must_change_password`). This is on by default when someone sets another
  person's password, so passwords given out on paper or by phone stop working once used.
- **Not in the sales demo:** the demo shares fixed passwords, and one visitor must not lock out the next.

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

# Trade portal (Retail & Wholesale part 4), 2026-12-19

**Owner decisions (2026-12-19):**
- **Paid:** a paid licence add-on, `trade_portal`.
- **Sign-in:** a 6-digit code by phone (WhatsApp/SMS) or e-mail, with no passwords. Several people per customer,
  added by staff.
- **Features:** order at their own prices; orders and deliveries with documents; statement and rebates; pay by MoMo
  through the existing Paystack/Hubtel connection, recorded by itself.
- **Orders:** confirmed at once within the minimum and credit; otherwise they wait for a manager.
- **Alerts:** their rep (bell and To-do), else the managers. The person gets a confirmation message.

**How we built it, and why:**
- **Server-made pages, not a second app.** The portal reuses the supplier portal's look, so it works on any phone
  browser with nothing to install, and every page checks the person on the server.
- **One number or address per customer.** A login always means exactly one customer, so nobody can see another
  customer's orders by picking the wrong one. Someone who buys for two shops gets a second number or address.
- **The same answers for unknown numbers.** A number nobody added gets the same "we sent a code" page and the same
  "code not right" answer, so the page cannot be used to find out who buys from the company.
- **The code is not kept.** Only a hash in the person's session, five tries, three codes per 10 minutes. The code is
  blanked in the message log. A practice company (or the sales demo) shows the code on screen, as its messages never
  leave.
- **Below the minimum: on hold, not refused.** At the office a below-minimum order is refused unless someone waives it.
  From the portal, the order is held with the reason, as the owner asked, and a manager releases it as they release
  a credit hold. The basket says so before it is sent.
- **The payment is recorded by the provider's confirmation.** No person is involved, so it is written in the charge's
  own transaction the moment the provider says it is paid. That holds also for a late payment the page had given up
  on. It cannot be recorded twice, because the charge keeps the payment it became.
- **To-do from a module.** Shared code may not name a module, so modules add To-do groups through a new hook, like
  statement lines.
- **Not done now:** a delivery's live tracking link inside the portal (Logistics has its own link by message), and
  card payments.

# Retail & Wholesale part 3a: volume rebates (2026-12-19)

**Owner's answers:** free, in the edition. VAT is a choice for each company, defaulting to "lowers VAT", to be
confirmed by its accountant. Payouts: credit on the account, paid out, and goods on the next orders. A manager approves
what the system works out. Part 3 is split: 3a rebates, 3b statements.

- **Rebates are core credit notes, not module documents.** Only core writes the books and GRA E-VAT, and modules have no
  posting hook. Core gained what any industry can use: part credits (a later price cut), credit with no invoice, credit
  kept for the next invoices, and paying credit back. The module decides who gets what.
- **Lowering VAT = one part-credit per invoice of the period**, in proportion to what each invoice added, because GRA
  E-VAT takes a credit note only against a named invoice (`PARTIAL_REFUND`). The tax comes off in the invoice's own
  proportion; rounding goes to the last invoice (amount) and the first tax line (books).
- **Rebates reduce sales on their own account** (4150 *Rebates allowed to customers*, income, shown as a minus). IFRS 15
  treats volume rebates as less revenue, whether or not they touch VAT, so both VAT choices post there. Existing charts
  get it through `ChartTemplate::ensure` when the seeder runs on update.
- **Retrospective steps:** the highest step reached counts for everything bought in the period, the common trade
  practice and what customers expect. Base = invoice lines before tax on covered products, less non-rebate credit notes
  in proportion; till sales are not counted (trade customers buy on invoices).
- **Worked out at night, issued by a person.** Proposals are brought up to date until issued; an issued or cancelled
  one is never changed. The numbers are worked out again at issue in case an invoice was credited since. Issuing and
  paying out happen in one transaction, so a failed payout issues nothing.
- **Free goods = held credit**, used on the next invoices before anything else, rather than zero-priced lines. This
  keeps prices, VAT and margins true on the next invoice.
- **No new permission:** `trade.view` to see, `trade.manage` to set up and issue; paying out also needs
  `receivables.credit_note` and the person confirms it is them.
- **Part credits in the books and reports:** the auto-poster and the VAT return's zero-rated figure used to assume a
  credit note covers its whole invoice (always true until now); both now take the note's share.
- **Not built:** reversing an issued rebate (credit notes are never reversed in core; a manager can invoice it back).

# Retail & Wholesale part 3b: statements (2026-12-19)

**Owner's answers:** statements go each month on the 1st to trade customers with a balance, by e-mail or a WhatsApp
link, showing the balance, what is overdue and rebate progress. There is also a "Send statements now" button and a
setting to switch the monthly run off. Free, in the edition.

- **A link, not an attachment, on WhatsApp/SMS.** It follows the purchase-order sender: a signed link to that customer
  and period only, valid 30 days. The PDF is made when opened, so it is never stale. E-mail carries the same link
  rather than a file, so one message wording serves all three channels.
- **The statement itself stays core** (any industry prints one). Modules add sentences through a `StatementPart` hook,
  so core never names the wholesale rebate code.
- **The monthly run is "first ten days, once each"** rather than exactly the 1st. A server that is off on the 1st still
  sends, and `statement_sent_for` keeps it to once a month. Bulk sends go through the message relay (`later`), so one
  slow provider does not hold up the page. Each customer is sent in its own savepoint, so one failure does not undo
  the rest.
- **Only customers with a balance** (owing or in credit) at the period's end; the button names those who could not be
  reached (no phone or e-mail).
- **The SMS leaves out the rebate sentence** to stay short; WhatsApp and e-mail carry it.
- **Who may send:** people who can see what customers owe and either manage trade accounts or collect payments. No new
  permission.

## Supplier invoices: VAT, discounts, corrections (2026-12-19)

**Found:** a posted purchase was higher than its paper. The invoice's headings said "Excl. VAT", but its total was the
lines less a 5% discount: no VAT was charged. "Prices include VAT" had been ticked, so VAT was claimed that is not on the
paper, and there was no place for the discount. Leaving the box unticked would have been wrong too: it would have added VAT.

**Owner decisions:**
- Three VAT choices, with a suggestion to confirm; only VAT shown on the paper is claimed.
- Discounts on the whole invoice, per product, as free goods, and for paying early.
- Posting stops until the total agrees; someone who did not enter it may accept a difference with a reason.
- A **Correct** button for posted ones; quantities still go through a return to the supplier.

**How we built it, and why:**
- **The printed total decides, not the headings.** A heading says how prices are quoted, not whether VAT was charged.
- **Trade discounts lower the cost; early-payment discounts are income.** The first is the price of the goods; the second
  is a reward for how the bill is paid, known only later.
- **A correction is a new bill with the difference.** Posted documents are never edited. The cost difference goes to
  stock still held, and to cost of sales for what is sold.
- **Money really paid above the right total stays as supplier credit,** because it did leave the account.
- **Nobody raises what is owed on their own entry,** nor accepts a difference on it.
- **Old purchases are listed, not changed.** Only someone with the paper can tell what is right.

# Clock-in devices (HR part 3), 2026-12-20

**Found**
- Clock events belonged to a sign-in (`attendance_events.user_id` NOT NULL). The demo alone has 34 employees with no sign-in, and staff such as cleaners and guards usually have none, so they could not clock in.
- No test device exists yet and no client needs one soon (owner, 2026-12-20). ZKTeco's push protocol document is only on distributors' sites. Two copies refused automated reading, and a third held only the introduction (it confirms HTTP and the device families). Hikvision's ISAPI pages need its partner portal. The owner is registering SyncLytics there.

**Decided**
- Paid add-on `clock_devices` (owner). Also added to SES Licensing (PR washeeb/SES-Licensing#11).
- Clock events belong to the employee: `employee_id` added and filled for every event (one-time fill in the migration, with the append-only trigger paused for it). `user_id` is optional. The timesheet reads by employee, and by sign-in for events made before the employee was linked. A branch server that sends events without the column gets it filled at head office.
- One clock-in number per employee, the same on every device (`employees.clock_no`, unique per company).
- Scans are kept as they came (`clock_scans`: number, time, the device's in/out and code) and then counted:
  - the in/out pressed on the device, else the order of the day (first in, next out, up to 16 hours for night shifts);
  - a repeat within 2 minutes is kept but not counted;
  - an unknown number waits until HR gives it to someone;
  - a time more than 5 minutes ahead is kept as "device clock fast".
  - The same scan sent twice is kept once.
- No fingerprints or faces are ever stored. ZKTeco is told to send attendance logs only. Photos in Hikvision events are dropped.
- **ZKTeco:** `/iclock/cdata` (handshake and ATTLOG, answered `OK: n`), `/iclock/getrequest` (no commands) and `/iclock/devicecmd`, at the root without sessions (the device's path is fixed).
  - An unknown or switched-off serial number gets 404, so the device keeps its scans for later.
  - The serial number is not secret. The optional "only from this address" setting closes that gap where the branch has a fixed address.
  - Old firmware needs plain http: the guide adds `/iclock/*` to the plain-http block.
- **Hikvision:**
  - Push goes to `/api/v1/clock/hikvision/{40-character secret}`, as JSON or multipart; heartbeats only mark the device alive.
  - Fetch uses `POST /ISAPI/AccessControl/AcsEvent?format=json` with digest auth: major 5, all minors, 30 per page, from 10 minutes before the last fetch.
  - "Test the connection" reads `/ISAPI/System/deviceInfo`.
  - A scan is an access-control event (major 5) with `employeeNoString`. Events without a person (a door opening, a face not recognised) are not counted. The device's code is kept on each scan to check this on a real device.
- **Proven-on-a-device switch:** `CLOCK_DEVICE_BRANDS` (empty by default). Each brand's live connection stays off for clients until it has been tested on a real device. File import works with the add-on alone.
- **Head office only**, like the rota: employees and their numbers live there. Fetching runs `erp:clock` every 5 minutes.
- **Access:** HR sets devices up (new permission `clock.manage`, HR manager and owner). Branch managers see their branches' devices and scans (`attendance.manage`). IT Admin gets nothing implicitly.

**Not done yet**
- Proof on real devices. Sending names and numbers to the devices (Hikvision UserInfo, ZKTeco DATA UPDATE USERINFO). Suprema, Anviz and Dahua (part 4).

## 2026-12-20 HR lists and payslips
- **Owner's decisions:** filters, exports and payslip printing are free. Branch managers handle time (staff list, shifts, clock-ins, overtime) and never see pay. Overtime will be paid only after a manager approves it.
- **Payslips are printed by the browser**, not made as a PDF on the server: the page sets its own paper size, and a long payslip is set a little smaller until it fits. Checked as real PDFs with 5 and 14 lines in all nine paper and direction choices: one page a person (or one sheet for two), nothing cut off.
- **Filtering a payroll uses the payslip, not the employee today:** branch, department and payment method are as they were that month. Employment type was not kept before; older payslips use today's.
- **Ticked people go in the page address**, so at most 150 at a time; more than that is done with the filters.
- **SSNIT and Ghana Card numbers** are exported only for people who manage HR.

## 2026-12-20 Details behind report figures
- **Owner's decisions:** details open in a side panel, not on a page of their own; every report that adds things up gets it, not only Spend analytics.
- **The panel adds up the same lines as the report**, through the same class and the same branch limits, so its total is always the figure that was clicked.
- **A month still running is compared with the same days of the month before**, not with the whole of it.
- **Supplier bills are listed only for people who may see supplier bills.** Others get the totals and a line saying why.
- **% sign:** the server keeps an ordinary space, because the same text goes out by SMS, where a no-break space makes the message cost double. The screens join the number and its sign.
- **Found on the way:** Spend analytics did not apply branch limits, so a manager of one branch saw the whole company's spend. It now shows the branches where the person may see payables or approve purchases.
- **Found on the way:** Print on report exports downloaded the PDF, because only list exports knew about printing. The exporter itself now handles it.

# Shifts, rota, overtime approval and lateness (HR part 2, 2026-12-20)

**Asked:** set up shifts and overtime; look everywhere for the same need. Owner's answers: free; a manager approves
overtime before it is paid; lateness and absence are only reported unless HR chooses to suggest or make deductions;
fixed weeks plus a rota per branch; branch managers handle time, never pay.

**Decided, and why**
- The plan for a day: published rota → the person's weekly hours → the department's → none. With no plan nobody is late
  or absent: a company that sets nothing up sees no false alarms. A draft rota counts for nothing.
- Shifts and weekly hours keep their earlier times (`versions`, from a date), so a change never rewrites a month already
  worked. Assignments have a start date for the same reason.
- Overtime is what goes beyond the person's standard day (or the weekly limit), not beyond the shift: the standard day
  is what their hourly pay is worked out from. On a planned day off all hours count; on a holiday only if HR says so.
- A decision on overtime keeps the hours it was made on. If a clock correction changes them, it waits again.
- `overtime_from` is set to the day after the last approved payroll when updating, so no hour is paid twice. Later
  approvals go into the next payroll as their own line ("from an earlier month").
- Payroll cannot be approved if overtime was decided after it was calculated: recalculate first.
- A deduction costs basic pay ÷ the minutes planned that month, so a month of absence is never dearer than the month's
  basic. The Labour Act limits deductions: the page says to check the contracts first, and the standard is report only.
- Nobody approves their own overtime. Managers decide for the branches of their `attendance.manage` scope; the setup
  needs `hr.manage`.
- The break is taken off after six hours of work, unless the person clocked out for it.
- More than 20 hours between in and out is a missing clock event, not a very long shift.

**Known limits**
- Someone who left and whose overtime is approved after their last payroll must be paid by hand.
- Someone without a sign-in cannot clock in yet; the clock-in devices (part 3) will need that.

# Demo clock-in devices, 2026-12-21

- **Asked:** the owner asked for a sample device and scans in the demo (2026-12-21).
- **Decided:**
  - Two devices, one per brand, at branches whose staff work away from the till (a factory and a warehouse). The scans come only from staff without a sign-in, so the page shows what tills cannot do.
  - One waiting number gives the presenter something to do on the spot.
  - Both brands are on in a demo copy by default, because a demo never talks to a real device. Real installs stay off until each brand is proven.
  - The demo's every-minute task keeps the devices in touch. Otherwise every device would show "Quiet" a day after the nightly build, and the menu would show a warning.

# Allowances and deductions

- **Found:** only transport and meal existed, as two columns on the employee, always taxed, with no dates. Union dues or a credit union could only be put under staff welfare.
- **Decided (owner, free for every client):** the company makes its own types. Whoever prepares payroll adds a type; HR gives it to people; the approver sees every change since the last payroll.
- **Whole months:** payroll is monthly, so an item counts from the first day of its first month to the last day of its last. The same item twice for one month is refused.
- **% of basic** means the monthly basic salary, before unpaid leave. An allowance shrinks with unpaid leave only where the type says so (off by default, as transport and meal always worked).
- **Deductions never take pay below zero:** they take what is left after tax, SSNIT, Tier 3 and welfare, and come before loans. A shortfall is not carried to the next month.
- **What a type is** (allowance or deduction, amount or %) cannot change once people have it: their amounts would change meaning. Name, tax and account can.
- **Kept apart:** welfare and Tier 3 stay their own fields, since they have their own accounts and tax rule. Benefits in kind (car, housing) come later.
- **Accountants:** confirming the rules used to need the permission to approve payroll, which also shows pay. It is now a permission of its own; people who approve payroll still have it.

# Bonuses and 13th month pay

- **Found:** GRA (gra.gov.gh, PAYE) taxes "total bonus payments … in a year of assessment" at 5% up to 15% of the annual basic salary, and adds the excess to income at the graduated rates. The page does not mention a 13th month or SSNIT on bonuses.
- **13th month is treated as a bonus**, the usual reading, and no SSNIT is taken because SSNIT is on basic salary. The accountant can set the rate and limit in the rules.
- **Annual basic** is 12 × the basic salary of the month the bonus is paid, also for people who joined during the year. GRA's page does not say otherwise.
- **The year's limit is counted from approved payrolls.** If another month is approved after a draft was worked out, the draft must be recalculated, so the limit cannot be used twice.
- **Non-residents** (20% on bonuses and overtime, per the same page) are not handled: payroll does not record residence. Left for later.
- **Paid with the month's payroll**, not as a run of its own: payroll has one run per month, so there is one payslip, one approval and one payment. A bonus for a month already approved goes with a later month.
- **Two people:** whoever enters or changes a bonus cannot approve that payroll, even if someone else prepared it.
- Bonuses earned but not paid until later are not accrued month by month; the cost is booked in the month they are paid.

# Demo till in one click; duplicate demo tills (2026-12-24)

**Found.** Setup → Devices in the demo listed every till twice. `DemoPairings` treats any active device enrolled after the last build as the presenter's; the build's own tills once matched, and each restore stamps `enrolled_at = now()`, so they were copied into every rebuild. The presenter's real pairings are the only ones that have called in (`last_seen_at`).

**Asked.** Can the existing demo tills be used without making a new one? No: an enrolled device never enrols again (that is what stops a copied browser posing as a till), and the build throws their keys away.

**Decided (owner, 2026-12-24).** A one-click "Open this branch's till" on the demo sign-in page, demo only, on the pages that already hand out the demo's sign-ins. The till accepts `#pair=CODE` anywhere (it is only the code typed for you), but forgets an existing pairing only in the demo with nothing unsent.

# Your own lists

- **Found:** ten lists people choose from were fixed in code, and types of leave could only be changed in the database. A company with a reason of its own chose *Other* and wrote a note, which reports cannot group.
- **The system's entries stay in code.** Rules depend on some of them (damaged goods go to quarantine, a stock received with a cost needs one), so they cannot be renamed. They can be hidden, except those that forms or services start from.
- **An own entry says how it behaves.** Without that, a loss under an own reason would skip the photo the company asks for.
- **Nothing is deleted.** Records keep the code of their entry, so an entry is hidden instead.
- **Company-wide permission.** Every branch chooses from the same list, so a branch's manager cannot change it. Each list follows the permission of its own area.
- **No colon in a name.** Stock movements keep "reason: note" and the shrink report groups by what is before the colon.
- **Paid or unpaid cannot change once a type of leave was taken:** it would change what payroll works out for a month still open.
- **Own ticket types are not shown to customers** on the web form unless the company says so.
- **Left as they are:** lists whose every entry has its own rules or accounts (payment methods, account types, statuses), and the rider's reasons, which already take any text under *Other*.

# Payroll rules by date

- **Found:** payroll still used the 2024 PAYE bands. GRA's PAYE page lists new ones from 1 September 2026 (Act 1178). The page could only overwrite the one set, so a correction would also have changed the rules of earlier months. SSNIT's maximum insurable earnings were not applied at all. The payroll page warned about unchecked rules, but nothing said so when approving.
- **Decided:** rules are sets with a first month. The two known changes ship with the product and are left unchecked, so each company's accountant still confirms them. Unchecked rules warn and do not block: a payroll must not be stopped because the accountant is away.
- **SSNIT maximum:** applied to the whole 18.5 %, Tier 2 included, since both tiers are shares of the same contribution. The accountant can change or clear it.
- **Sources:** gra.gov.gh (Pay As You Earn), SSNIT public notice of January 2026 (GHS 69,000 a month; highest contribution GHS 9,315). Some payroll blogs print other band widths; GRA's own table was used.
- **Not built:** a report of tax overpaid since September 2026. The owner confirmed no client has run payroll for those months.

# Payslip sending and two more clock-in brands (2026-12-24)

**Found.** dompdf can only lock a PDF with RC4, which is broken. BioStar 2's local API (login → `bs-session-id`, `POST /api/events/search`) and Anviz CrossChex Cloud (`authorize.token`, `attendance.record/getrecord`) are documented publicly; Dahua's HTTP API is under NDA.

**Decided (owner, 2026-12-21).**
- Payslips: HR presses Send (all or ticked) on a paid payroll; e-mail with a PDF locked with AES-256 by qpdf; the notice by WhatsApp/SMS carries no amounts. Free.
- Password: each person sets their own; until then their date of birth (DDMMYYYY). Stored encrypted (qpdf needs it back), never shown; the e-mail names which password, never the password.
- No qpdf → no e-mail (never an unlocked payslip), and the sent list says why. Installers add qpdf on Docker, Ubuntu and Windows (Windows checks qpdf's published SHA-256).
- Suprema and Anviz now, off until proven on a real device (as Hikvision and ZKTeco). Dahua waits for the partner programme; files work meanwhile.

**Why.** Pay is private: a payslip forwarded by mistake or read on a shared mailbox cannot be opened, and a phone's lock screen shows no amounts. Asking the vendor server (BioStar 2, CrossChex Cloud) works with any of their terminals without touching each device.

# Dated salaries and employee import

- **Found:** the employee held one salary figure. A rise agreed for next month had to be typed after this month's payroll, and the old figure was only in the audit log. There was no way to enter many employees at once.
- **Whole months:** payroll is monthly, so a salary holds from the first of a month. A rise from the 15th is entered as the next month, or the difference is given as an allowance for one month.
- **Paid months do not change.** A change starts after the last approved payroll. Back pay is given as an allowance (for example *Salary arrears*) for one month, so it is taxed as salary; a bonus would be taxed at the bonus rate.
- **History before the upgrade is not known.** Each person starts with one row, from the month they joined, whose reason says the history began with the upgrade.
- **Bank and MoMo details of existing employees are refused in a file.** Changing them on the page asks the person to prove who they are, because redirecting wages is a common fraud; a file would get round that. New people's details are taken.
- **Matching:** employee number, else Ghana Card, else SSNIT number. A name alone never matches; the same name again is refused unless the row shows another card, SSNIT or phone number.
- **Found on the way:** import history listed every kind of import to anyone who could import anything. With pay in files that matters more, so history, results and error reports now follow the permission of each kind.

# Sales demo without the DEMO bar

- **Owner 2026-12-25:** the bar got in the way of how the product looks when presenting. Removed from every screen.
- The protection does not depend on the bar: outside systems, messages and real payments stay blocked by `DemoMode`.
- The sign-in page still shows that it is the demo. A hosted demo should use a web address that says so, because its online shop no longer does.

# Till usernames in the demo's sign-in list

- **Found:** the list showed the till PIN but not the username the till asks for first, so the presenter had to look it up.
- **Decided:** both are shown together, for people with a till PIN only. Others sign in to the back office, where choosing the name fills everything in.

# Payslip locking checked on every install route

- **Found:** payslip locking was tested only on the development PC. The Docker image, Ubuntu and Windows each bring their own qpdf version, and older ones had already behaved differently (warnings, and argument files that are not read).
- **Decided:** a command that uses the same code as sending, run by the packaging tests on each route. It also gives support one line to run on a client's server.
- `qpdf --show-encryption` answers even with a wrong password, so the check uses `--check`, which refuses.
- **Found by the check's first run on Ubuntu 26.04:** its AppArmor profile for `/usr/bin/qpdf` allows only `.pdf` and `.json` files under `/tmp`, `/var/tmp`, home and mounted folders. Locking failed under `/var/www`, `/opt` and `/srv`.
- **Decided:** work in a private temporary folder instead of changing the server's AppArmor rules: no security rule is loosened, nothing to install, the same on every system.

# The till's idle lock survives a reload

- **Found** while testing offline mode in Chrome and Edge: the lock lived only in the open page, so F5 or reopening the browser opened a locked till without a PIN.
- **Decided:** keep the lock on the device. localStorage, because it is read before the first screen is drawn, so the sale never shows for a moment. It holds no secret; clearing the browser's data also removes the till's pairing and sign-in.
- **A reload while someone is working does not ask for the PIN.** Only the idle time counts, so nothing changes for a cashier in the middle of a sale.
- A clock set back by more than a minute locks the till, because the idle time cannot be known.
