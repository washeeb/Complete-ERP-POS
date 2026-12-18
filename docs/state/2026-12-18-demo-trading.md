# Sales demo, part 3: trading (2026-12-18)

Done: `App\Domain\Demo\DemoTrading` (called by `DemoBuilder` after the ranges). The whole build runs with the clock
set to the group's opening day (`--days` + 1 ago); trading walks from there to the real now, which `DemoBuilder`
reads before freezing the clock. One enrolled device on each branch's first till; shifts closed with
`counted_denoms`; today's shifts stay open. Restock: `DirectPurchases` (credit) and `GoodsReceiptService` (serials).
Pace: about 60 s for setup and ranges, then about 17 s a trading day for all 17 branches (6 months ≈ 55 min);
`--days=7` for a quick look. Test: 3 days at density 0.2.
Next: part 4, books and people.
