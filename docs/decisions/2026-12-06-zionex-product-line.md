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
   - Church: **ZionEX Ecclesia** (name to be checked for domains and existing products before launch).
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
   - New private repos: `zionex-platform` and `zionex-ecclesia`.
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
   4. ZionEX Ecclesia.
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
- **Data protection:** church records include religious belief, a special category of personal data under Ghana's Data Protection Act 2012 (Act 843). Ecclesia therefore needs consent records, need-to-know access, an export or delete-on-request process, and masked names for any cloud AI, as the Suite does.
- **Brand checks before launch:** domains, social handles and a trademark search for ZionEX Ecclesia and the edition names.
