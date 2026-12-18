# Page-rules snapshot: no hidden errors (2026-12-18)

`tests/Feature/OfficeRulesTest.php` asks each question in its own savepoint, finds each page's sample record by the table's
real key, and fails when any answer is an error. `tests/fixtures/office-rules.json` was re-frozen: 0 errors (was 43),
15 record answers added. Re-freeze after a deliberate rule change with `OFFICE_RULES_FREEZE=1`, as before.
