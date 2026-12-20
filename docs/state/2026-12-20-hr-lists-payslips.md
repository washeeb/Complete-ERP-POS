## HR lists and payslips (part 1 of the HR and time plan, 2026-12-20)
- `PeopleFilter` (branch, department, type) is shared by every People list; `PayslipList` filters, sorts and groups one month's payslips for the screen, the export and the printouts; `PayslipPaper` chooses the paper.
- Front end: `list/PeopleFilters.tsx` (fields, panel, chips) and `pages/payslipPrint.ts`. `ExportMenu` has **Print** (`&print=1` serves the PDF inline).
- Payslip snapshots now keep `employment_type`; older payslips fall back to the employee record.
- Next: part 2, shifts, rota, public holidays, overtime approved by a manager, lateness rules, and filters and export for Timesheets. Then clock-in devices (paid option), then more brands and sending payslips.
