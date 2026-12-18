# Sales demo, part 4: books and people (2026-12-18)

Done: `App\Domain\Demo\DemoBooks` (finance), `DemoPeople` (HR) and `DemoClock` (the clock and repeatable dice), called
from `DemoTrading`'s day loop: people → books → restock → tills → nightly posting (`AutoPoster`, as `erp:gl-post` does
live). `finish()` imports this month's statement unmatched and writes the budgets. The build reports anything left out.
Calendar: 1st bills · 3rd statement · 4/11/18/24 claims · 10th close · 14th PAYE and SSNIT · 25/27/28 payroll ·
28th VAT · Mondays banking and restock · Fridays suppliers. A month closes only when it ended over a month ago.
Sign-ins: `till.<branch>` (PIN 24xx, mornings) and `relief.<branch>` (PIN 26xx, afternoons);
branches with `straight` in `config/demo.php` (RSAHO, FAMALL, ELTML) work straight days, one on and one off.
Tests: `DemoBuildTest` builds the whole group for 3 days, and one branch each of two businesses for 7 weeks from a fixed date.
Pace: no slow query; a sale is about 90 small queries through the real till service, so six months is about an hour.
The payroll profile is left "not verified": an accountant must check the PAYE and SSNIT rates before a real payroll.
Next: part 5, the paid features (the factory's finished goods are bought in until production runs make them).
