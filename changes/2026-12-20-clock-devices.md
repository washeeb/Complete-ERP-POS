### Added
- **Clock-in devices** (paid add-on "Clock-in devices"): face, fingerprint and card terminals send each scan to the timesheets. **Hikvision** terminals send each scan, or a server in the same building asks them every 5 minutes; **ZKTeco** and devices built on it (ADMS / cloud server) send their scans. **Any brand:** bring in an Excel or CSV file of scans, look at it first, choose the columns when the file uses its own names. Only the person's number and the time are kept, never a fingerprint or a face.
- **People → Clock-in devices:** each device with how it is doing (working, quiet, cannot reach it), its last scan and today's count, and what to type into it, with copy buttons. The scans, with filters, Export and Print. Numbers nobody has yet wait until HR gives them to an employee; then those scans count, in order. The menu shows a number when a device goes quiet or numbers are waiting.
- **Clock-in number** on the employee form, the same on every device.
- In or out comes from the device, or from the order of the day (first in, next out, night shifts too); a second scan within two minutes is kept but not counted. Optional: refuse scans from anywhere but the branch's fixed internet address.
- Each brand's live connection is switched on only once it has been proven on a real device (`CLOCK_DEVICE_BRANDS`); files work for every brand.
### Changed
- **Staff without a sign-in** can clock in (on a device or by a manager's correction) and are listed on the timesheets. Clock events now belong to the employee; every event so far was given its employee.
