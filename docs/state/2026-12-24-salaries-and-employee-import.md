# Dated salaries and employee import (part 4 of the payroll items plan)

- `employee_salaries` (employee, `starts_on` = first of a month, amount, reason) replaces `employees.basic_salary_minor`. Migration `2027_02_20_100001` makes one row for each employee from the month they joined; `down()` puts today's salary back.
- `App\Domain\Hr\Salaries`: `on(ids, day)`, `of(employee, day)`, `set()`, `remove()`, `openMonth()` (first month that can change), `changedSince(run)`. `HrService::saveEmployee` still takes `basic_salary_minor`: a new person's holds from when they joined, a different one starts in the first open month.
- `EmployeesImporter` (`employees` in `ImportService::TYPES`). `Importer` has `available()` (not on a branch server) and `confidential()` (uploads wait in `imports/confidential`; deleted after import, or after two days by `erp:imports`). `GoLiveScreen::importRecord()` limits results to the kinds a person may import.
- Pages: `SalaryPanel` on the employee form; the Employees list has **Import from Excel**.
- Tests: `SalariesAndImportTest`.
- Next, free: client-made entries for the fixed lists (part 5).
