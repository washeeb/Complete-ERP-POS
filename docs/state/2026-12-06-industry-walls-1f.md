## Industry walls, part 1f (branch `industry-walls-1f`, from main after PRs 336 and 337)
- **Back office:** 48 files (45 pages plus MfgParts, RestaurantParts, ServicesParts) moved from
  `pos/office/src/pages` to `pos/office/src/modules/<Name>/`. Each module has `routes.ts` (keys, addresses, classic
  equivalents, list titles, classic redirects) and `pages.tsx` (key → screen).
- **Shared:**
  - `moduleKit.ts` holds the types plus `APP` and `UUID`; `paths.ts` re-exports `APP`.
  - `paths.ts`:
    - globs `routes.ts`;
    - `Route` gains `{ page: 'module'; key; id }`;
    - `routeOf` tries the module pages last;
    - `adminEquivalent` and `appPathFor` use the module entries;
    - new `modulePage(key)`.
  - `App.tsx` globs `pages.tsx` and renders them with `<ModulePage key={key:id}>`; `listTitle` replaces
    `LIST_TITLES[route.page]` for module pages.
- **Wall:** `pos/codeRules.test.ts` fails when a shared file imports a module file, or one module imports another.
  Proven both ways (a shared import and a cross-module import each failed it). Covers `office/src/modules` and
  `src/modules`.
- **Proof:**
  - a temporary test compared the old and new `routeOf` / `adminEquivalent` for all 47 module addresses (with and
    without a trailing slash, plus near misses): identical;
  - `office-routes.json` test unchanged and passing;
  - tsc and all front-end tests pass (120 + 68);
  - office build OK;
  - every module list page opened in a real browser with its title and no page errors;
  - layout check passed (2 looks × 4 sizes × 13 pages).
- **Next (owner 2026-12-06):** edition builds. The till's industry code stays in `pos/src` for now: each till feature
  shows only when the server sends that module's data, so editions already behave correctly. The till split waits,
  ideally for a till rewrite. Moving the industry types and calls out of the office `api.ts` is also still to do.
