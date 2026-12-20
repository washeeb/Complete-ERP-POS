# HR part 2: shifts, rota, overtime (2026-12-20)

- Server: `app/Domain/Hr/{Timesheet,WorkPlan,WorkTimeService,Holidays}.php`, `app/Domain/Office/WorkTimeScreen.php`,
  `WorkTimeController`, migration `2027_02_09_100001`. Payroll reads `Timesheet`; `PayrollService::decideDeductions`.
- Screens: `TimesheetsPage`, `RotaPage`, `WorkingHoursPage`, the attendance panel on `PayrollRunPage`, `MyHrPage`.
- Tests: `WorkTimeTest` (night shifts, rota, holidays, approval once, weekly limit, deductions, branch scope).
- Next: part 3 clock-in devices (paid licence option, like Sensors): hub, Hikvision, ZKTeco and lookalikes, file import;
  `attendance_events.user_id` is NOT NULL, so staff without a sign-in need a way in. Part 4: Suprema, Anviz, Dahua,
  payslips by e-mail, WhatsApp or SMS notice.
