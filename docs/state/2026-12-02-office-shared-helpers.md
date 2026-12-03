## Classic removal, part 2: shared helpers out of `app/Filament/Support` (branch `office-shared-helpers`, on top of part 1)
- Moved whole to `App\Support\Ui`: `FinanceUi`, `ServiceUi`, `ProjectUi` (no Filament in them).
- Split: the plain part moved to a base class and the classic class extends it, keeping only what needs Filament:
  `App\Support\Erp` (user, actor, can, canForIndustry, canAnywhere, companyWide, branchIds; signs in with the `web` guard, as the panel did) ← classic `Erp` keeps `run`, `askToReconfirm`, `sentForApproval`;
  `App\Support\Ui\Fields` (unitLabel, stockOf, serialised, warehouses, bins, qty); `CrmUi` (canView, canManage, scope, branches, people); `QuickCreate::existing`; `LocalAvatars` (initials, svgDataUri); `PanelBrand` (all but `colors`).
- Outside `app/Filament`, only classic-only uses still name the classic helpers: the panel providers (PanelBrand colours, avatar provider), `ReconfirmTest` (`Erp::run`), `IndustryConfinementTest` (`Fields::productUnit`), and tests of ArchiveUi, CashCountForm, CleanTextColumn, TableExport; all go with part 4.
- Done by a script (split by method, then imports rewritten); pint run on every changed file.
- Next: part 3, the rules borrowed from classic Resource/Page classes (canAccess, canCreate, reportContent…) moved into the domain or the Office screens; the menu registry then stops asking the classic classes.
