### Changed
- **Single-industry editions, part 1f:** the industry pages of the new back office moved into module folders
  (`pos/office/src/modules/<Name>`), 45 pages in all:
  - Distribution, Manufacturing, Fashion, Electronics, Restaurant and Services
  - Pharmacy, including Health checks
  - Grocery's Scale items
- Each module now brings its own page addresses, its old `/admin` addresses and its list titles. The shared back
  office finds them by itself, so an edition built without a module has none of its pages.
- A new code rule stops shared screens from importing a module's screens, and stops one module from importing another.
- Nothing changes for users: the same pages, addresses, titles, menus and favourites.
