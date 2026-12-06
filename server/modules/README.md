# Modules: industries and add-ons

Each folder here is one module of ZionEX Suite: the core, the 7 industries (Pharmacy, Restaurant, Grocery, Fashion,
Electronics, Retail & Wholesale, Services) and the 4 add-ons (Online Storefront, Sales & Distribution, Logistics,
Manufacturing). A single-industry edition such as ZionEX Pharmacy is built from this same code without the other
industries' folders. Decision: `docs/decisions/2026-12-06-zionex-product-line.md`.

## Inside a module folder

```
modules/Manufacturing/
  module.json         key, name, kind, requires, permissions (read by ModuleRegistry)
  Module.php          Modules\Manufacturing\Module: what it adds to shared lists (menu, search, sync, archiving)
  Domain/             services             Modules\Manufacturing\Domain\…
  Models/             Eloquent models      Modules\Manufacturing\Models\…
  Office/             back office screens, Rules/ (who sees which page), Reports/
  Http/               controllers
  routes/office.php   back office API routes; also api.php (till) and web.php (pages, printouts) when needed
  tests/              its tests (run with the rest by `php artisan test`)
```

## The walls (tests/Unit/ModuleWallsTest.php)

- Shared code (`app/`, `routes/`, `database/`, `config/`, `tests/`) never names a module's class. It asks
  `App\Modules\ModuleParts` for what the installed modules add. When a shared list needs a new kind of entry from
  modules, add a method to `App\Modules\Module` and a merge in `ModuleParts`; never `if (class_exists(...))`.
- A module names another module's classes only when its `module.json` `requires` that module.
- Every class a module names must exist. This catches an import lost when a class moved.

Text keys (permission names, setting keys, table names) are data, not walls. **Tables stay in `database/migrations`
and ship in every edition**, empty where the module is not used, so adding an industry later is only a licence change.

## Moving an industry here (part 1 of the product line)

1. Find what is its own: `app/Domain/<Industry>`, its models, office screens, rules, reports, controllers, commands
   and tests.
2. `git mv` them into the module folder, rewrite namespaces and references, add lost imports, and run
   `composer dump-autoload`.
3. Move its entries out of the shared lists (MenuRegistry, Search, Replication, ArchiveRules, routes) into its
   `Module.php` and `routes/`.
4. Run `php artisan test tests/Unit/ModuleWallsTest.php`, then the menu snapshot test and the module's tests. Then
   run the full suite.
