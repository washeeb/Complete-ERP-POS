### Added
- **Sales demo, part 3 of 6: six months of trading** (SyncLytics only). `erp:demo-build` now runs every branch's
  first till day by day through the till's own services, with the clock set to that day: a float in the morning,
  sales through the day (busier at lunch and after work, on Fridays and Saturdays, around payday and in December, and
  growing month by month), paid by cash, MTN or Telecel MoMo and card, then counted note by note at night. One
  restaurant branch's till is often a little short, so the shortage reports and checks have a true story to tell.
  Each Monday the business's manager buys back what ran low on credit (phones and laptops by goods receipt with
  their serial numbers); the owner approves what is over the buying limit. The same demo comes out every night;
  only the dates move. `--days` and `--density` make shorter builds.

### Fixed
- **Sales demo:** shop tills used the cash-office "Cashier" role, which cannot ring sales; they are Tellers now.
