## Details behind report figures (2026-12-20)
- Server: `App\Domain\Office\ReportDetail` is the one shape for every panel (cards, tables, previous / next, links, note); controllers send it with the `SendsReportDetail` trait as `…/detail?detail=month:2026-08` and `…/detail/export`. A table is cut at 200 rows on the screen, never in the file.
- A row of a `ReportTables` table opens a panel when it has `drill: {detail: '…'}`.
- Front end: `list/DetailsPanel.tsx` with `useDetail()` (the open figure lives in the address). To add a report: a `…Detail()` method in its screen class, the two routes, and `<DetailsPanel>` on the page.
- Percentages: write them with `percent()` (`home/format.ts`); `percent.test.ts` fails on a plain `{n} %`. Text from the server keeps an ordinary space and is joined on the screen by `keepMoneyTogether`.
- Next: part 2 of the HR and time plan (shifts, rota, holidays, overtime approval, lateness, Timesheets filters and export).
