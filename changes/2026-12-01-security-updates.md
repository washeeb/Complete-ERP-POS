### Security
- **Filament 5.12.3** (was 5.9.0): advisories published 2026-11-28 (mounted action authorization bypass, hidden pivot attributes exposed, and others in filament/actions, forms, tables, support). The back office's text column follows its new method signatures; calling a table method straight from the browser is now refused (the page's own button does it).
- **cross-spawn 7.1.2** (was 7.0.6, a build-tool dependency of the till): GHSA-ghv9-86vm-4v8m (command injection on Windows).
