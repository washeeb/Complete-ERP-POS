# Clock-in devices (HR part 3), 2026-12-20

**Found**
- Clock events belonged to a sign-in (`attendance_events.user_id` NOT NULL). The demo alone has 34 employees with no sign-in, and staff such as cleaners and guards usually have none, so they could not clock in.
- No test device exists yet and no client needs one soon (owner, 2026-12-20). ZKTeco's push protocol document is only on distributors' sites. Two copies refused automated reading, and a third held only the introduction (it confirms HTTP and the device families). Hikvision's ISAPI pages need its partner portal. The owner is registering SyncLytics there.

**Decided**
- Paid add-on `clock_devices` (owner). Also added to SES Licensing (PR washeeb/SES-Licensing#11).
- Clock events belong to the employee: `employee_id` added and filled for every event (one-time fill in the migration, with the append-only trigger paused for it). `user_id` is optional. The timesheet reads by employee, and by sign-in for events made before the employee was linked. A branch server that sends events without the column gets it filled at head office.
- One clock-in number per employee, the same on every device (`employees.clock_no`, unique per company).
- Scans are kept as they came (`clock_scans`: number, time, the device's in/out and code) and then counted:
  - the in/out pressed on the device, else the order of the day (first in, next out, up to 16 hours for night shifts);
  - a repeat within 2 minutes is kept but not counted;
  - an unknown number waits until HR gives it to someone;
  - a time more than 5 minutes ahead is kept as "device clock fast".
  - The same scan sent twice is kept once.
- No fingerprints or faces are ever stored. ZKTeco is told to send attendance logs only. Photos in Hikvision events are dropped.
- **ZKTeco:** `/iclock/cdata` (handshake and ATTLOG, answered `OK: n`), `/iclock/getrequest` (no commands) and `/iclock/devicecmd`, at the root without sessions (the device's path is fixed).
  - An unknown or switched-off serial number gets 404, so the device keeps its scans for later.
  - The serial number is not secret. The optional "only from this address" setting closes that gap where the branch has a fixed address.
  - Old firmware needs plain http: the guide adds `/iclock/*` to the plain-http block.
- **Hikvision:**
  - Push goes to `/api/v1/clock/hikvision/{40-character secret}`, as JSON or multipart; heartbeats only mark the device alive.
  - Fetch uses `POST /ISAPI/AccessControl/AcsEvent?format=json` with digest auth: major 5, all minors, 30 per page, from 10 minutes before the last fetch.
  - "Test the connection" reads `/ISAPI/System/deviceInfo`.
  - A scan is an access-control event (major 5) with `employeeNoString`. Events without a person (a door opening, a face not recognised) are not counted. The device's code is kept on each scan to check this on a real device.
- **Proven-on-a-device switch:** `CLOCK_DEVICE_BRANDS` (empty by default). Each brand's live connection stays off for clients until it has been tested on a real device. File import works with the add-on alone.
- **Head office only**, like the rota: employees and their numbers live there. Fetching runs `erp:clock` every 5 minutes.
- **Access:** HR sets devices up (new permission `clock.manage`, HR manager and owner). Branch managers see their branches' devices and scans (`attendance.manage`). IT Admin gets nothing implicitly.

**Not done yet**
- Proof on real devices. Sending names and numbers to the devices (Hikvision UserInfo, ZKTeco DATA UPDATE USERINFO). Suprema, Anviz and Dahua (part 4).
