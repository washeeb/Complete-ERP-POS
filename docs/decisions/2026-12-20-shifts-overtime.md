# Shifts, rota, overtime approval and lateness (HR part 2, 2026-12-20)

**Asked:** set up shifts and overtime; look everywhere for the same need. Owner's answers: free; a manager approves
overtime before it is paid; lateness and absence are only reported unless HR chooses to suggest or make deductions;
fixed weeks plus a rota per branch; branch managers handle time, never pay.

**Decided, and why**
- The plan for a day: published rota → the person's weekly hours → the department's → none. With no plan nobody is late
  or absent: a company that sets nothing up sees no false alarms. A draft rota counts for nothing.
- Shifts and weekly hours keep their earlier times (`versions`, from a date), so a change never rewrites a month already
  worked. Assignments have a start date for the same reason.
- Overtime is what goes beyond the person's standard day (or the weekly limit), not beyond the shift: the standard day
  is what their hourly pay is worked out from. On a planned day off all hours count; on a holiday only if HR says so.
- A decision on overtime keeps the hours it was made on. If a clock correction changes them, it waits again.
- `overtime_from` is set to the day after the last approved payroll when updating, so no hour is paid twice. Later
  approvals go into the next payroll as their own line ("from an earlier month").
- Payroll cannot be approved if overtime was decided after it was calculated: recalculate first.
- A deduction costs basic pay ÷ the minutes planned that month, so a month of absence is never dearer than the month's
  basic. The Labour Act limits deductions: the page says to check the contracts first, and the standard is report only.
- Nobody approves their own overtime. Managers decide for the branches of their `attendance.manage` scope; the setup
  needs `hr.manage`.
- The break is taken off after six hours of work, unless the person clocked out for it.
- More than 20 hours between in and out is a missing clock event, not a very long shift.

**Known limits**
- Someone who left and whose overtime is approved after their last payroll must be paid by hand.
- Someone without a sign-in cannot clock in yet; the clock-in devices (part 3) will need that.
