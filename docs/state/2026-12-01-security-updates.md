## Security updates (on `customer-display-1`, merged up to `-2` and `-3`)
- CI's `composer audit` and `npm run audit` failed on new advisories (2026-11-28). `composer update "filament/*" --with-dependencies` → Filament 5.12.3 (Livewire and other dependencies moved with it); `npm update cross-spawn` → 7.1.2.
- Filament 5.12 added `?Model $relatedRecord` to `getTooltip`, `getCharacterLimit`, `getCharacterLimitEnd`, `getCopyableState`: `App\Filament\Support\CleanTextColumn` updated (the only class extending a Filament component). `ListExportsTest` called `resetTable` directly; it now presses *Show all products*.
- Full PHP suite in one process: 1171 passed, 94 skipped, then the one fixed test passes. Till vitest 115, builds pass.
