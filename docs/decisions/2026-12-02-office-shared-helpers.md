## Shared helpers out of the classic back office (classic removal, part 2)
- **Found:** 23 helper classes in `app/Filament/Support`; 13 were used outside the classic screens (`Erp` alone in 103 places). Several mix plain lookups with Filament form parts.
- **Decided:** split by method instead of copying: the plain part becomes a base class in `App\Support` (`Erp`) or `App\Support\Ui` (the rest), and the classic class extends it. One copy of each rule, the classic screens keep working unchanged, and part 4 deletes the classic classes without touching the new back office.
- **Same names kept** (`Erp`, `Fields`, `FinanceUi`…), so only import lines changed in 250 files; renaming would hide the move in a much larger diff.
- `App\Support\Erp::user()` reads the `web` guard directly: that is the guard the panel used, so nothing changes for anyone signed in.
