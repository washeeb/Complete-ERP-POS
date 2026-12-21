# Resume note: clock-in devices (HR part 3), 2026-12-20

Branch `hr-clock-devices`.
- **Server**
  - Domain: `app/Domain/Clock/` (ClockService, Zkteco, Hikvision, ClockFile).
  - Models: ClockDevice and ClockScan.
  - Migration: `2027_02_10_100001_clock_devices`.
  - Device routes: `routes/clock.php` (loaded in `bootstrap/app.php`) and `api/v1/clock/hikvision/{token}`.
  - Office: ClockDevicesScreen, ClockDevicesController, ClockDevicesRules (menu order 185; Logistics and Wholesale moved up by 1).
  - Scheduled command: `erp:clock`.
  - Config: `config/clock.php` (`CLOCK_DEVICE_BRANDS`).
- **Front end:** `pos/office/src/pages/ClockDevicesPage.tsx`, plus the Clock-in number field on the employee form.
- **Tests:** `tests/Feature/ClockDevicesTest.php` simulates both brands and files.
- **SES Licensing** PR 11 adds `clock_devices`, waiting for the owner to merge.
- **Next:**
  - prove each brand on a real device, then add it to `CLOCK_DEVICE_BRANDS` at that site (and as the default once proven);
  - Hikvision partner-portal documents, once the owner's registration is approved;
  - part 4: Suprema, Anviz, Dahua and payslip sending.
