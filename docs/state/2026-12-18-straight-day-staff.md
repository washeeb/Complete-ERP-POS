# Straight-day staff (2026-12-18)

`employees.standard_day_hours` (null = payroll rules) and `overtime_paid` (default true). `Employee::dayHours($rules)` is
the one place that picks the hours; `PayrollService`, `PayrollCalculator` and `HrScreen::timesheets` use it. Nobody's pay
changes until someone sets them. The till's Straight day label (`pos.auto_shifts`, `pos.straight_day_hours`) is separate:
it names a long till session and does not touch pay.
