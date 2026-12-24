# Payroll rules by date (part 1 of the payroll items plan)

- `HrBaseline::GHANA_CHANGES`: every change in the law since 2024 with its first month; `ensure()` adds the missing ones on top of the company's own figures, also on an update (migration `2027_02_14_100001`). A new law = a new entry, never an edit.
- `PayrollProfile::inForce($day)` replaces "the newest profile" everywhere; `usedBy()` locks a set once a payroll was approved with it. `PayrollRun::rulesChanged()` blocks approving a stale draft.
- `POST /office-api/payroll-rules` adds a set (`payroll.approve`); `?id=` reads, confirms or exports one set.
- Tests: `PayrollRulesByDateTest`, `PayrollCalculatorTest`.
- Next, all free: own allowances and deductions; one-off pay (bonus, 13th month) with GRA's bonus rule; employee and pay import, dated salary changes; client-made entries for the fixed lists.
