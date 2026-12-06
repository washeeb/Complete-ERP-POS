### Changed
- **Groundwork for single-industry editions (ZionEX Pharmacy, ZionEX Restaurant…):** industries and add-ons are moving into their own module folders (`server/modules/<Name>`), each with its own code, routes and tests. Manufacturing is the first to move. Nothing changes for users: same menus, pages, search, archiving and sync.
- **Automatic wall test:** the build now fails if shared code names a module's classes, if one module uses another it does not require, or if a module names a class that does not exist.
- **Release builds:** the hidden build stamp now also goes into module code.
