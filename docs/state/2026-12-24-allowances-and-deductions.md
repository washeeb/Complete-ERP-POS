# Allowances and deductions (part 2 of the payroll items plan)

- `pay_items` (types) and `employee_pay_items` (who, how much, from and to), `App\Domain\Hr\PayItems`: `save()` needs `payroll.prepare`, `give()` needs `hr.manage`, `forMonth()` feeds `PayrollCalculator`. Migration `2027_02_16_100001` moves `employees.transport_allowance_minor` and `meal_allowance_minor` into rows and drops the columns; `down()` puts them back.
- Payslip `lines` of these carry `item`, `name` and `account`; `AutoPoster::payroll` posts deductions from them (`staff_deductions`, 2234, when no account was chosen).
- `HrScreen::payChanges()`: what differs from the payroll before it. Pages: `PayItemsPage`, `PayLines` (employee form).
- Permission `payroll.rules` (Accountant, Finance Manager, Owner): `PayrollProfileRules::canConfirm()`. The menu shows the rules only to people who cannot open Payroll.
- Tests: `PayItemsTest`, `PayrollCalculatorTest`.
- Next, all free: one-off pay (bonus, 13th month) with GRA's bonus rule; employee and pay import, dated salary changes; client-made entries for the fixed lists.
