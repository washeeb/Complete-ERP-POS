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
