# Resume note: demo clock-in devices, 2026-12-21

Branch `demo-clock-devices`.
- `DemoPeople::clocks()`: where the add-on is on, a Hikvision device sits at the last manufacturing branch and a ZKTeco device at the last retail_wholesale branch. Their staff without a sign-in get numbers 1001 and up.
- `DemoPeople::scans()`: in and out every working day through `ClockService::record`. Number 1099 is left unlinked for the last three days.
- `erp:demo-live` sends heartbeats, so the devices stay "Working".
- `config/clock.php`: in a demo copy (`ERP_DEMO`) both brands are on by default.
- `DemoBuildTest` checks the devices, the counted scans and the waiting number.
