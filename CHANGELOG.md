# Changelog

## [Unreleased]
### Added
- **`php artisan erp:payslip-lock-check`** proves on a server that payslips sent by e-mail are locked: it locks a test PDF, checks that it opens with its password only, and deletes it. Every way of installing (Docker, Ubuntu, Windows, and the Windows offline pack) is tested with it before a release.
### Changed
- **Sales demo: the purple DEMO bar is gone** from the back office, till, rider pages, online shop and delivery tracking, so the demo looks exactly like the real product. Nothing else changed: the demo still sends nothing to GRA, customers, banks or online stores.
- **Sales demo:** the sign-in list shows each person's till username beside their PIN, so the presenter can sign in at a till without looking it up.
### Fixed
- **Payslips can be locked on Ubuntu 26.04.** That version lets the locking program (qpdf) work only in temporary and home folders, so payslips could not be locked and e-mailed there. The locking now happens in a private temporary folder that is deleted afterwards. Ubuntu 24.04, Docker and Windows were not affected.
### Security
- **A locked till stays locked.** Reloading the page (F5), or closing the till and opening it again, lifted the idle lock without a PIN and gave new PIN tries. The till now remembers the lock and the wrong PINs on the device, online and offline. A till opened again after the idle time asks for the PIN too.
### Documentation
- **Presenter script:** a scene for selling while the server is down and for the till lock, and what to say now that the demo has no DEMO bar.
- **Presenter script:** how to open the till's shift before the visitor comes, when the till says a shift was left open.
### Added
- **Clock-in devices** (paid add-on "Clock-in devices"): face, fingerprint and card terminals send each scan to the timesheets. **Hikvision** terminals send each scan, or a server in the same building asks them every 5 minutes; **ZKTeco** and devices built on it (ADMS / cloud server) send their scans. **Any brand:** bring in an Excel or CSV file of scans, look at it first, choose the columns when the file uses its own names. Only the person's number and the time are kept, never a fingerprint or a face.
- **People → Clock-in devices:** each device with how it is doing (working, quiet, cannot reach it), its last scan and today's count, and what to type into it, with copy buttons. The scans, with filters, Export and Print. Numbers nobody has yet wait until HR gives them to an employee; then those scans count, in order. The menu shows a number when a device goes quiet or numbers are waiting.
- **Clock-in number** on the employee form, the same on every device.
- In or out comes from the device, or from the order of the day (first in, next out, night shifts too); a second scan within two minutes is kept but not counted. Optional: refuse scans from anywhere but the branch's fixed internet address.
- Each brand's live connection is switched on only once it has been proven on a real device (`CLOCK_DEVICE_BRANDS`); files work for every brand.
- **Payslips print one person to a page.** Choose A4, A5, or two people on an A4 sheet to cut apart, upright or sideways (automatic picks the way that suits the payslip). Each payslip has its own heading, with the person's branch, and the year so far. Print everyone, the people shown, or only those ticked.
- **Payroll by department, branch, employment type, status and how people are paid**, with sorting, search and totals for each group. The pay sheet, the bank / MoMo list and a new export follow the same choice. A bank list that is not everybody has "part" in its name.
- **Employees, Leave and Loans & advances** filter by branch, department and employment type, sort by any column, and export or print what they show. Employees also finds contracts that are ending, people without a sign-in and missing SSNIT or Ghana Card numbers. Payroll months and Users can be exported too.
- **Print** next to Export on every list: the PDF opens ready for the printer.
- **Click a figure in a report to see what is behind it.** A panel slides in with the key figures, a comparison with the time before, the figure split in other ways, and the bills or sales it adds up from. Each of those opens its own page, and Back returns to the panel. Arrows go to the month before and after. Export and Print give everything in the panel.
- It works in: **Spend analytics** (months, suppliers, categories, departments, how it was bought, and the figures at the top), the **monthly trend on Home**, **Shrink**, **Insights** (customer groups, the cash-flow weeks, cashiers), **Rep performance** and **Tips & voids**. Top items, customers on a van route and commission receipts now open their own pages.
- **Shifts, weekly hours and a rota.** HR sets the shifts (night shifts too, with the unpaid break) and the weekly hours of a person or a department. Branch managers plan each week on the new **Rota** page: pick days, choose the shift, copy the week before, publish, print. It warns when someone is on leave or has under 8 hours of rest.
- **Lateness, leaving early and absence** on the timesheets, worked out from the rota or the weekly hours. HR chooses what payroll does with them: only show them, suggest a deduction HR accepts or removes in the draft, or deduct automatically. Only showing them is the standard.
- **Overtime rules:** the rates for days off and public holidays, a weekly limit, and the shortest overtime that counts.
- **Public holidays** are filled in for Ghana; add Eid or move a day under **Working hours**.
- **My leave & payslips** shows your shifts for the next two weeks, your hours this month and any clock-out that is missing.
- **The sales demo has clock-in devices:** a Hikvision face terminal at the factory and a ZKTeco fingerprint reader at the wholesale warehouse. Staff there without a sign-in scan in and out each day, with the odd double scan. A new casual's number waits for HR to give it to someone. The devices stay "Working" while the demo runs. The presenter script has the walk-through.
- **Your own allowances and deductions (free for every client).** Payroll → **Allowances and deductions**: add housing, fuel, phone, risk… or union dues, credit union… as an amount or a % of basic salary. An allowance is taxed or not, and may get smaller with unpaid leave. A deduction names the account it is owed on until it is paid over. Transport and meal are the first two in the list.
- **On the employee's page:** give any of them, with a first and last month, so a rise or an end date is entered once and payroll follows it.
- **Pay changed since last month** on each payroll: every salary, allowance and deduction that differs, who is new and who has gone, for the person who approves.
- The payslip spreadsheet has a column for each allowance and deduction.
- **Accountants can open and confirm the tax and SSNIT rules** (new permission *See and confirm the PAYE and SSNIT rules*) without seeing anyone's pay.
- **Bonuses and 13th month pay (free for every client).** Payroll → **Bonuses**: give one to everyone, to a branch, department or employment type, or to people you choose, as an amount or a % of a month's basic salary. People who joined this year can get the share of the months they worked. It is paid with the payroll of the month you choose.
- **GRA's bonus tax:** a year's bonuses are taxed at 5% up to 15% of the annual basic salary, added up across all the payrolls of the year. The rest is taxed in the PAYE bands. No SSNIT is taken, since that is on basic salary. The payslip shows the bonus and its tax on their own lines.
- **For the approver:** the payroll lists the bonuses in it. Whoever entered one cannot approve that payroll, and a payroll must be recalculated when a bonus changed after it was worked out.
- The bonus rate and limit are part of the **Tax and SSNIT rules**, and the payslip spreadsheet has a bonus column.
- **Sales demo: Open this branch's till.** The demo sign-in page (on the presenter's own PC) pairs the browser with a branch's spare till in one click, in a new tab, with no code to type. A browser already paired with another branch becomes that branch's till when nothing is waiting to be sent. Real installs have no such button.
- **Sales demo: payslips by e-mail.** Demo staff have made-up e-mail addresses (a few have none), so **Send payslips** shows the locked PDF, the notice and the "why not" list. The presenter script has a *Sending payslips* section.
- **Your own lists (free for every client).** **Setup → Your own lists** adds your own entries to the lists people choose from: types of leave, stock adjustment and stock count reasons, customer and supplier return reasons, disposal methods, import cost types, lead sources, ticket types and sources, and equipment categories. Entries you never use can be hidden. Nothing is deleted, so old records keep what was chosen.
- An entry of your own can behave like the system's: an adjustment reason can be a loss that needs a photo, a return reason can send goods to quarantine, a supplier return reason can count in the supplier's score, a ticket type can look up the warranty or show on the web form.
- **Types of leave:** HR sets the working days a year, whether it is paid and whether it needs a document.
- **Tax and SSNIT rules by date.** Each set of rules starts in a month, and payroll uses the set in force for the month it pays. **New rules** (Payroll → Tax and SSNIT rules) copies the set on screen so the accountant changes only what the law changed; earlier months keep theirs.
- **SSNIT's maximum insurable earnings:** contributions stop at a basic of GHS 69,000 a month from January 2026 (SSNIT public notice), and the limit can be changed on the same page.
- **Send payslips** (free): on a paid payroll, HR sends to everyone or the people ticked. Each person gets an e-mail with their payslip as a PDF locked with AES-256 by their own payslip password (or, until they set one, their date of birth as DDMMYYYY), and a WhatsApp or SMS that it is ready, without amounts. **Payslips sent** lists each person, whether each message went and why not (with no SMS provider yet, the message is kept and shows *Not sent (no provider set up)*).
- **My leave & payslips → Set payslip password**: kept encrypted, never shown to HR; only that it was set goes in the audit log.
- Message wording *Payslip sent to a member of staff* (e-mail, WhatsApp, SMS) under Messaging → Templates.
- **Clock-in devices: Suprema** (through the BioStar 2 server, 2.7.14 or newer) and **Anviz** (through CrossChex Cloud): this server asks for new scans every 5 minutes, and **Test** shows the answer. Both stay off (`CLOCK_DEVICE_BRANDS`) until proven on a real device. Dahua: files of scans until the partner programme gives its API.
- **Pay rises from a month (free for every client).** On an employee's page, **Change salary** takes the new basic salary, the month it starts and the reason. Enter it as soon as it is agreed: payroll switches by itself, and the page keeps the history.
- **Employees and pay from Excel (free for every client).** People → Employees → **Import from Excel**: add everyone at once, or download the current list, change salaries and allowances, give the month they start, and import it again. Every one of your own allowances and deductions has its column.
### Changed
- **Staff without a sign-in** can clock in (on a device or by a manager's correction) and are listed on the timesheets. Clock events now belong to the employee; every event so far was given its employee.
- **Payroll pays overtime only after a manager approved it** (Timesheets, one day or all at once; not your own). What is approved after the month is paid comes with the next payroll. Months already paid are not touched. Waiting overtime shows in To-do and on the draft payroll.
- **Timesheets** filter by branch, department, employment type and problem (late, absent, overtime waiting, clock-in or -out missing), for a month or any dates, and export or print as totals or day by day.
- **Leave days** follow the person's weekly hours and no longer use up public holidays.
- A clock-in and -out on two sides of midnight, or of the end of a month, counts as one shift on the day it started.
- Transport and meal allowances moved from the employee's pay fields into the list, with the same amounts. Payslips already made are unchanged.
- A new account, *Other deductions from pay payable* (2234), holds deductions with no account of their own.
- The cash flow forecast leaves bonuses out when it uses the last payroll to estimate the coming ones.
- Stock adjustment files accept the reason's name as well as its code.
- The entry checks show the name of an adjustment's reason instead of its code.
- **PAYE follows the Income Tax (Amendment) Act, 2026 (Act 1178) from September 2026:** first GHS 588 free, then 5, 10, 17.5, 25, 30 and 35 % above GHS 50,000 (gra.gov.gh). Months up to August 2026 keep the 2024 bands. The new set waits for an accountant to check and confirm it.
- Rules an approved payroll used can be confirmed but no longer changed; a change is a new set from a later month.
- A draft payroll worked out on rules that have changed since must be recalculated before it can be approved. Approving on rules no accountant has checked shows a warning.
- The installers add **qpdf** (Docker image, Ubuntu packages, Windows download checked against qpdf's published SHA-256, and the Windows offline pack). Without it, payslips are not e-mailed and HR is told why (`ERP_QPDF`).
- A draft payroll must be recalculated when a salary changed after it was worked out.
- HR managers now see **Import data**, with the employee import only.
### Fixed
- The payslip heading showed only once for the whole set, and always the company's; it is now on every payslip, with the person's own branch.
- **The % sign no longer drops to the line below its number**, anywhere in the back office or on the till. Large amounts stay inside their cards too.
- On a phone, the figures in report tables show next to the names instead of off the edge of the screen.
- **Print** on a report opens the PDF ready to print instead of downloading it.
- **Sales demo:** each rebuild copied the demo's own tills as if the presenter had paired them, so Setup → Devices showed every till twice. Only devices that have called in are carried over now.
- The import history, results and error reports are shown only to people who may run that kind of import. Before, anyone who could import one thing could open the results of all.
### Security
- Printing payslips or the pay sheet, and downloading the bank list, are now in the audit log (who, which month, how many people, which filters).
- **Spend analytics shows branch managers only their own branches' spend.** It showed the whole company's before. It also follows the industry and branch chosen at the top of the page.
- An import cannot change the bank or MoMo details of someone already employed; that is done on their page, with a check of who is making the change. Employee files are deleted from the server once imported, or after two days if they never are.
### Added
- **Supplier discounts, free goods and delivery.** On direct purchases and supplier bills: a discount on the whole
  invoice or on one product (an amount or a percentage), bonus goods, and delivery on the same invoice. They go into
  what each product really cost.
- **Discount for paying early.** Set it on the supplier; *Pay a supplier* suggests it in time and books it as income.
- **Correct** on a posted purchase or bill: VAT, discounts, prices and what was paid. Only the difference is posted; the
  original and the reason are kept.
- **Find purchases to check:** filters on Direct purchases for totals that differ from the paper, and for VAT claimed
  with none printed.
### Changed
- **VAT is now one of three choices:** no VAT charged, added on top, or already in the prices. The system suggests the
  one that gives the printed total, and remembers it for the supplier. Only VAT the supplier charged is claimed.
- **An invoice is posted only when it agrees with its printed total.** Someone who did not enter it can accept a
  difference, with a reason.
- The invoice scanner reads discounts, free goods, charges and the VAT amount.
- The demo's notice no longer explains how the demo is made.
### Added
- **The licence server names the newest version in check-ins.** SyncLytics lists each released version per product in
  the SES Licensing app (**Releases**); once published and synced, the check-in answer carries the newest one, so a
  ZionEX Zoe copy can say "a new version is out". Plans carry a product (ZionEX or ZionEX Zoe), and the sync tells the
  app Zoe's paid extras so it can issue Zoe keys.
- **SyncLytics SMS and WhatsApp credit on the licence server (off until set up).** Besides their own provider account,
  clients can buy SMS and WhatsApp credit from SyncLytics. Credit is added in the SES Licensing app once the bundle's
  invoice is paid. A client's installation then sends through SyncLytics' provider accounts and is charged per SMS
  part or per WhatsApp message. Switched on with `MESSAGE_CREDIT=true` once SyncLytics has its provider accounts.
- **The closing money count in the till reports** (owner 2026-12-17, free). The notes and coins counted at a shift's
  close are on its shift report (screen, PDF, Excel), beside the manager's recount of a vault. **Close the day** lists
  each till's close and adds the day's notes and coins up for the bank bag. The report builder has **Till shift
  closes** (expected, counted, over / short, shortages and overs by teller, till or day). A vault still waiting for
  the manager's blind count stays out of all three until it is counted.
- **End-of-shift slip on the till** (setting *Print a slip when a shift closes*, off until switched on): sales by
  payment method, notes and coins, expected and over / short, the MoMo and card checks, and signature lines.
- **Sales demo, part 1 of 6** (SyncLytics only, never on a client's installation): `php artisan erp:demo-build` builds
  "ZionEX Demo Group" in a database set aside for it (`ERP_DEMO=true`): eight businesses (Pharmacy, Restaurant,
  Grocery, Fashion, Electronics, Retail & Wholesale, Manufacturing, Services), each with two or three branches and its
  own books, the Online Storefront and Sales & Distribution add-ons, a licence with every module and paid option
  (CRM, Projects, Service desk, Sensors, Integrations, Remote access, Off-site backups), and sign-ins for the owner, a
  manager per business, a till person per branch (with PIN), an accountant and HR. Names: `config/demo.php`.
  `--fresh` wipes the demo database and builds it again.
- **Sales demo, part 4 of 6: the books and the people** (SyncLytics only). Beside the six months of trading,
  `erp:demo-build` now keeps the office's work day by day:
  - **Money:** opening balances, weekly banking of cash, MoMo and card takings, card charges, rent, electricity and
    internet bills, supplier payments on Fridays, petty cash and expense claims, equipment with depreciation, budgets
    for every branch, VAT paid over each month.
  - **Bank:** a statement imported each month and matched line by line; month-end closed.
  - **People:** 78 employees in four departments, hours clocked at the till, leave, salary advances and a staff loan,
    monthly payroll with PAYE, SSNIT and pensions, prepared by HR, approved and paid by the owner.
  - **Left open for the presenter:** the newest bank statement to match, the last month to close, three leave requests
    and the newest expense claims to answer, and one shop whose supplier is overdue.
- **Sales demo:** two people share each branch's till, mornings and afternoons, each counting their own drawer;
  at three branches they work straight days in turn (two covered by the salary, one paid as overtime).
- **Prescriptions in the online shop** (every pharmacy, free). Prescription-only medicines are marked *Prescription needed*;
  the customer sends a photo or PDF with the order, and a pharmacist checks it before the order is accepted. The same holds
  for orders from WhatsApp and connected web shops. Online sales now appear in the prescription and controlled drugs registers.
  Pharmacists can now see online orders.
- **Sales demo, part 5: every paid feature in use.** Customers, trade accounts and orders; transfers, counts and returns;
  four online shops; leads, deals and message campaigns; projects and timesheets; service desk, machine servicing and
  fridge sensors; van routes; production runs; repairs; alterations; salon appointments and memberships; table bookings;
  prescriptions and NHIS claims. Each manager has a till PIN to approve returns and discounts. The demo never sends a message.
- **Sales demo, part 2 of 6: each business's range** (SyncLytics only). `erp:demo-build` now stocks every branch:
  40 medicines in batches (prescription-only, controlled and NHIS-priced lines, drug interactions); a restaurant
  menu whose recipes take ingredients off stock, with kitchen, grill and bar stations, 14 tables a branch and menu
  choices; produce, meat and fish sold by weight with PLU codes, short-life dairy and bread; 9 clothing styles in 79
  sizes and colours; phones, laptops and TVs by serial number with warranties; everyday trade goods by the piece and
  carton with wholesale prices; a factory and bakery with work centres and five active bills of materials; spa and
  salon treatments with commission, prepaid packs and memberships. One product in six has a batch close to expiry.
  The demo owner keeps the same authenticator across rebuilds (a QR page to scan once).
- **Sales demo, part 6: ready to present** (SyncLytics only). Every screen says it is a demo, and the sign-in page on the
  presenter's computer lists the people. Mobile money requests are played out. Nothing leaves the demo. A new demo is made
  every night beside the one in use and takes its place when it is finished; paired tills stay paired. A starter for the
  presenter's computer, a guide for the hosted copy, and a 15-minute script for each kind of business.
- **Sales demo, part 3 of 6: six months of trading** (SyncLytics only). `erp:demo-build` now runs every branch's
  first till day by day through the till's own services, with the clock set to that day: a float in the morning,
  sales through the day (busier at lunch and after work, on Fridays and Saturdays, around payday and in December, and
  growing month by month), paid by cash, MTN or Telecel MoMo and card, then counted note by note at night. One
  restaurant branch's till is often a little short, so the shortage reports and checks have a true story to tell.
  Each Monday the business's manager buys back what ran low on credit (phones and laptops by goods receipt with
  their serial numbers); the owner approves what is over the buying limit. The same demo comes out every night;
  only the dates move. `--days` and `--density` make shorter builds.
- **Logistics & Delivery, part 1** (paid add-on; on each licence). Off until switched on at a branch.
  - **Dispatch board:** online orders still to send, deliveries from a delivery note, and errands; late ones stand out.
    Tick them, choose the rider and the order of the stops, and send them out.
  - **Delivery zones:** the places in each zone and the usual time. An address that names one of them gets the zone and
    the promised time by itself.
  - **Proof of delivery:** the customer's own code, a photo or a signature, with who received it, when and where. Five wrong
    codes lock it. Who looks a code up is on the audit log.
  - **Cash at the door:** it is with the rider in the books until someone else counts it in. They are not told the amount; a
    difference needs a reason, goes to cash over or short, and appears in the review queue.
  - A delivery that fails leaves the order open and can be sent again.
- **Logistics & Delivery, part 2: the rider's phone.** Register the phone under Setup → Devices as a delivery rider's
  phone; the rider signs in with their PIN and sees only their own runs.
  - Stops in order, with call, directions, what to hand over and what to collect.
  - Proof at the door: the customer's code, a photo or a signature, and the place.
  - Cash or mobile money taken, with the change to give back, and the cash to hand in.
  - Works without a signal: the work is kept on the phone and goes by itself later.
  - A wrong code given without a signal, next to a photo or signature, is kept as delivered and goes to the review queue.
- **Logistics & Delivery, part 3: delivery from the online shop, and the customer kept informed.**
  - **Delivery fee per zone**, free from an amount you choose. It is charged as its own line, with its own tax.
  - **Delivery times** customers can choose: days, hours, how long before to order, and the most deliveries each time takes.
  - The shop's checkout offers **Collect** or **Deliver to me** once a branch has Logistics on and a zone. Payment is at the door.
  - **Tracking page** for the customer, from a private link: how far it is, stops before theirs, what to pay, and the
    rider's place once they are next. It never shows the address, phone number or code, and ends after 7 days.
  - **Messages** by WhatsApp or SMS: on its way (with the code and the link), delivered, and not delivered. The last two are
    off until you switch them on.
- **Logistics & Delivery, part 4: vehicles, outside couriers and the order of the stops.**
  - **Vehicles** with their insurance, roadworthy certificate and permits. Whoever sets up deliveries is told 30 days before
    one ends and again when it has ended.
  - **Fuel**, added in the office or on the rider's phone, also without a signal. Fuel from someone's own pocket becomes an
    expense claim by itself.
  - **Cost per kilometre** and litres per 100 km, from fuel, papers and servicing. Servicing comes from the service desk when
    the vehicle is linked to its equipment record there; servicing planned by kilometres then comes due by itself.
  - **Outside couriers** with a charge for each delivery, and what their bill for a period should come to.
  - **Suggest the order** of a run's stops, from the places of earlier deliveries. No map service to pay for.
  - A warning when a run is planned with a vehicle whose papers have ended.
- **Straight-day staff** (free, every client). Each employee can have their own **Standard hours a day** (empty = the
  company's) and an **Overtime is paid** switch, for someone whose salary already covers a long day. Overtime and the
  hourly rate follow their own hours; timesheets show the extra hours, marked *(not paid)* when they are not.
- **Retail & Wholesale, part 1: trade accounts, tiers and mixed deals.** The module was a placeholder until now.
  - **Trade accounts:** which customers buy on trade terms, who looks after them, what they ordered in 90 days and what they owe.
  - **Tiers** (for example Retailer, Wholesaler, Distributor), each with a price list, a discount and a minimum order.
  - **Mixed deals:** buy 10 cartons in any mix and each gets 5% off, 20 and each gets 8%. A line gets the tier's discount or
    the best deal, whichever is more, never both.
  - Quotations, orders, deliveries and invoices use the agreed price, and show the normal price and the reason beside it.
  - **Minimum order:** a smaller quotation becomes an order only when someone with the permission accepts it and says why.
- **Retail & Wholesale, part 2: pick lists, packing and back-orders.** Wholesale → *Pick lists* gathers several confirmed
  orders into one walk through the store, shelf by shelf in walking order, oldest order first. Stock on an open pick list
  is held for it. Staff write what they found, pack each order into cartons, pallets, bags or crates (A4 labels: customer,
  order, "Carton 2 of 3", contents), and deliver: each order gets its own delivery note and invoice, with the stock taken
  from the shelves it was picked from. Printable pick sheet.
- **Back-orders:** Wholesale → *Back-orders* lists what customers are still waiting for after a part delivery, and says
  when it can go. A trade account can say the customer takes no back-orders: the rest is then let go at the first delivery.
- **Let the rest go** on a partly delivered order (any industry): the order is complete with what was delivered; credit,
  planning and back-orders no longer count the rest.
- **The sales demo now shows Logistics and Retail & Wholesale.**
  - **Deliveries:** pharmacy, grocery, fashion, electronics and wholesale bring orders home, with four riders (and an
    outside courier for fashion), areas with fees, delivery times, vehicles with papers and fuel, codes and signatures
    at the door, and cash counted in. The last working day is left unfinished on purpose, so there is something to
    send, something on the road and cash to count.
  - **Wholesale:** tiers, reps, mixed-carton deals, a store with bins, carton orders picked, packed and sent, short
    goods as back-orders, monthly and quarterly rebates, monthly statements, and two customers on the trade portal.
- The presenter script has the steps for both.
- **Forgot your username / Forgot your password** on the back-office sign-in page (free).
  - **Username:** sent to the e-mail and phone on the account.
  - **Password:** a 6-digit code goes to the phone (WhatsApp, else SMS) and e-mail. People with an authenticator app
    enter its code too; owners must. Then they choose a new password. The person gets an e-mail that it changed. When
    an owner does it, the other owners and IT Admins are told (bell, phone, e-mail).
  - The page answers the same whether an account exists or not. The code is blanked in the message log. It is off in
    the sales demo.
  - **Setting** Setup → Settings → Security → *Forgotten passwords*: a code (default), or *they ask; someone who
    manages users sets a new password* (those people are told).
- **Choose your own password at the first sign-in:** a password someone else sets works once. The person then chooses
  their own. This is a toggle on the user form, on by default.
- New message wording: *Code to choose a new password* and *Your username*.
- **Retail & Wholesale, part 4: the trade portal (paid add-on `trade_portal`).** Trade customers order online at their
  own prices (price list, tier and mixed deals), from the stock there is.
  - **Signing in:** people added by staff sign in with a six-digit code sent to their phone (WhatsApp, else SMS) or
    e-mail. There are no passwords.
  - **Orders:** an order within the customer's minimum and credit is confirmed at once; otherwise it waits on hold for
    a manager. Their rep is told (bell, phone and To-do), else the branch's managers. The person gets a message that
    the order arrived.
  - **What they can see:** their orders and deliveries, with the delivery notes, invoices and printed order. Any order
    can be placed again.
  - **Statement and payments:** their balance, what is overdue, rebate progress and rebates given, and the statement
    PDF. They can pay by mobile money through the company's own Paystack or Hubtel account; the payment goes on their
    account by itself.
  - **Back office:** **Portal** on each row of Wholesale → Trade accounts shows the portal's address, where orders come
    from, and who may sign in (add, send the address, take off).
- New message wording: *Trade portal sign-in code*, *Trade portal invitation* and *Trade portal order received*.
- Modules can add their own group to To-do.
- **Retail & Wholesale, part 3a: volume rebates.** Wholesale → *Rebates*: schemes give a trade customer a percentage
  back on everything bought before tax in a month, quarter or year once they reach a step. Rebates are worked out
  each night after a period ends and wait for a manager, who issues each one as credit on the account, money paid out
  (cash, MoMo, bank, cheque) or credit kept for goods on the next orders, or cancels it with a reason. Each scheme
  either lowers VAT (a part-credit note on each of the period's invoices, sent to GRA E-VAT) or sits outside VAT (one
  credit with no tax), as the company's accountant advises.
- **Part credit notes** (any industry): a credit note can now cover part of an invoice, with its tax in the invoice's
  proportion, or no invoice at all. A later full credit note credits only what is left.
- **Paying credit back** (any industry): credit on a customer's account can be paid back, with its own number (RFD)
  and a line in the books.
- **Credit kept for the next invoices:** such credit is used on the customer's next invoices, not their older debts.
- New account *Rebates allowed to customers* (4150, under income), added to existing charts.
- **Retail & Wholesale, part 3b: statements for trade customers.** Statements go by WhatsApp or SMS and e-mail, with a
  link to the PDF that works for 30 days without signing in. Each shows the balance, what is overdue and how close the
  customer is to their next rebate step.
  - They go by themselves in the first days of each month to every trade customer with a balance, once each. A setting
    (Setup → Settings → Wholesale) switches this off.
  - **Send statements** on Trade accounts sends them now; **Statement** on a row sends one.
- Printed statements (any industry) can carry lines from an industry module; wholesale adds rebate progress.
- New message wording *Customer statement* (SMS, WhatsApp template `statement_ready`, e-mail).
### Changed
- **Backups are now made by the ZionEX Platform's backup engine**, shared with ZionEX Zoe. Nothing changes for users:
  the same encrypted file format (every backup already made still opens, proved by a test), the same System → Backups
  page, commands, destinations (USB drive, S3, Google Drive; off-site copies are still the paid add-on) and messages.
- **SyncLytics SMS and WhatsApp credit: bundles and provider decided.** SMS goes through Arkesel (fallback mNotify),
  in bundles of 500, 2,000, 5,000 and 20,000. WhatsApp comes in bundles of 100, 500 and 2,000 messages. Credit
  never runs out. Still off until the licence server is up.
- **Calmer colours in light and dark.** The back office, the till and the customer screen now use the ZionEX slate
  surfaces: a soft blue-grey page with white cards in light mode, and deep slate (never pure black) in dark mode. The
  company's own colour is unchanged and is still checked so its text and buttons stay readable.
- **ZionEX Platform 0.9.0** (was 0.7.1). Backup copies (folder, S3-compatible storage, Google Drive, SFTP) now run on
  the Platform's engine. Settings, messages and paid add-on rules are as before.
- The setup wizard no longer suggests an industry for head office. Head office belongs to no industry unless you choose one.
### Fixed
- **Two backups started in the same second** (one asked for while the nightly one was ending) no longer clash: the
  second is named `…-2.synbak` instead of failing.
- **Lists and dialogs read properly.** Columns size to their content, so a long summary is no longer squeezed. Badges
  and buttons keep their words on one line, and dialog buttons that don't fit move to a second row. An amount never
  splits from its "GH₵". The review queue's dialog puts *Open the sale* and *Count the stock* on the left and *Close*
  and *Resolve* on the right, and says when a product was renamed after it was flagged.
- **Bank reconciliation for an earlier date** (every client). An item in one month's books that the bank showed in the
  next month made the earlier month's reconciliation show a difference as soon as it was matched. It is now counted as
  outstanding at that month end for good, so a reconciled month stays reconciled.
- **Sales demo:** orders to suppliers follow what each branch sells (stock went below zero on fast sellers); goods
  received by serial number are billed; electronics, wholesale and factory goods have real costs and margins.
- **Damaged goods returned at a branch with a long code** (every client). The quarantine store's code was too long to save,
  so the return failed; a new store of such a branch had the same fault. Codes are now shortened to fit.
- **Online shops in a company with several businesses** (every client). A shop listed, and sent to a connected web shop,
  the products of all the company's businesses. It now sells its own business's products and the shared ones.
- **Rating a ticket** (every client with the service desk). Choosing the stars from the link in the message showed the
  customer an error page, although the rating was kept; it now says thank you and is recorded.
- **Sales demo:** shop tills used the cash-office "Cashier" role, which cannot ring sales; they are Tellers now.
- An online order with a service on it, such as a fee, was marked as short of stock and sent to the review queue.
- **Damaged goods no longer used by mistake** (every client). After a branch's first damaged return, its quarantine store
  came first in lists. A branch's first WhatsApp order, orders made from a won deal or through the API, and kitchen waste
  then took goods from it. *What to order* opened on it, buyers were told to restock it, and its damaged goods could be
  suggested for another shop. It is now listed last and never used unless someone chooses it.
- **Till: "Connected" no longer covers the Pay button** when a notice (a licence message, the demo's) shows at the top:
  the selling screen now fits in the height that is left. On a phone the buttons at the top wrap instead of running off
  the side.
- **Page-rules test:** 43 of its saved answers were database errors rather than real answers, so it could not have noticed a
  change in who may open about 30 back-office pages (stock requests and transfers, suppliers, users, vans, work orders and
  others). They are now real answers, and 15 record checks (who may change, view or delete a tax group, unit, user or van)
  that were silently skipped are checked too. Tests only: nothing changes for clients.
- Clearing test trading before go-live also clears pick lists.
- **Trade portal, found by walking through it as a customer:**
  - Searching no longer ends in an error, and a scanned or typed barcode finds the item.
  - Customers see and order only what your wholesale business sells, in groups that have something in them. Products of
    your other businesses (a bakery, a factory) no longer show.
  - After signing in, the customer always lands in the portal, also when the back office was opened in that browser.
  - After a wrong code, the page still says where the code went.
  - A number or e-mail nobody added gets the same answer as a customer's, so nobody can find out who buys from you.
  - Adding an item keeps you at that item, marked *In your order*. On a phone, the quantity and its button stay together.
- **Pages for customers and suppliers are the same for everybody.** In a browser where staff of another business were
  signed in to the back office, the portal, the online shop and links from messages could leave out groups and deals.
- **Recent pages** belong to the person: on a shared computer nobody sees what someone else opened.
- **Pick lists** and **Dispatch** open on the branch with work waiting. Vans and quarantine are no longer offered for
  picking.
- **Orders on hold** are called that, not *on credit hold*: many wait because they are below the customer's minimum
  order. The button is now **Release order**.
- **Health checks are for people of a pharmacy.** A branch manager of another business could open the page and read every
  patient's results. It now needs a pharmacy branch, and shows and takes readings of the person's own branches only.
- A nurse or manager of one branch can now record a reading; before, only people with the right for the whole company could.
### Security
- The customer's delivery code is no longer readable in the audit log.
- The live-updates server (Laravel Reverb) goes from 1.12.0 to 1.15.0, which closes four published weaknesses. One of them
  (rated high) could stop live updates on installs that run several live-updates servers together.
### Note
- Where Retail & Wholesale was *reserved* for a branch, switch it on in Setup → Modules when you want to use it.
### Added
- **Setup → Settings → AI → Ask a busy AI service again** (on by default): switch the automatic retry and lighter model off to see the busy message at once.
- Ask your business shows what it is doing (*… is reading the sales figures*), draws a chart of each table (bars, or a line by day/week/month; **Show the table** for the figures), saves a table for Excel (CSV), copies an answer, and offers two or three questions to **Ask next**.
- **A busy AI service is asked again by itself.** When Google Gemini, another cloud service or Claude answers that it is busy ("high demand", overloaded), the ERP waits 2 and then 5 seconds and asks again (sooner when the service says when). With Gemini, a lighter model (*gemini-3.5-flash-lite*) answers if the chosen one stays busy; the AI usage log names the model that answered. Limits and refused keys are not retried. Error messages name the service properly ("Google Gemini", not "gemini").
- **Insights → Check entries:** each morning, fixed rules look at the last 7 days for:
  - till shifts short or over, and a person often short;
  - the drawer opened without a sale, and money paid out without approval;
  - refunds without a receipt or soon after the sale, and large discounts;
  - kitchen voids, and cashiers with an unusual pattern;
  - large stock adjustments and count differences, stock below zero, and expired batches sold;
  - sales out of hours, backdated journals, many reversals, and documents entered and approved by the same person.
- **On each finding:** mark it checked (with what was done) or fine. **What should I look at first?** has ZionEX Business Intelligence rank the open findings, with staff names masked for a cloud AI.
- **Morning bell:** a summary goes to everyone who sees the page (new notification topic *Entries to check*). Ask your business answers from the same checks (*Entries to check* quick question).
- **Access:** new permission *See Check entries* (General, Finance and Branch managers). The owner can switch a person off; the owner and SyncLytics support always see the page. Limits are in Setup → Settings → Entry checks.
- **Editions, part 2a:** SyncLytics can build one product per industry, for example ZionEX Pharmacy:
  `php artisan release:build --edition=pharmacy --addons=storefront`.
  - The copy holds the core, that industry and the add-ons named. Every other module's code is left out, both on the
    server and in the back office.
  - Its signed release file names the edition.
  - It refuses a licence without its industry, in plain words.
  - It warns when the licence has modules it does not contain yet.
- The editions and add-ons are listed in `config/editions.php` (guarded like the licensing code).
- Nothing changes for current installations: a copy built without `--edition` is the Suite, as before.
- **Editions, part 2b:** an edition copy carries its own product name, for example **ZionEX Pharmacy**:
  - on the sign-in page and in the back office, in licence texts and in messages to customers and staff;
  - on receipts: "ZionEX Pharmacy · Powered by SES Labs";
  - in the till's and back office's window titles and home-screen names ("ZionEX Pharmacy Till").
- **Each edition has its own colour** of the ZionEX logo and app icon, so the products are told apart at a glance:
  - Suite: teal; Pharmacy: green; Restaurant: red; Grocery: lime;
  - Fashion: pink; Electronics: blue; Retail & Wholesale: amber; Services: violet.
  - The app icon's whole tile takes the edition's colour, so the icons differ on the taskbar too.
  - The shape and the navy "Zion" lettering stay the same for the whole family; the Suite keeps its navy icon.
- A reseller's own product name (`BRAND_NAME`, white label) is kept as before.
- Nothing changes for current installations: a copy built without `--edition` is ZionEX Suite.
- **Editions, part 2c:** each edition has its own guide, Windows installer and first-run layout.
  - **Guide:** `npm run manual -- --edition=pharmacy` writes *ZionEX Pharmacy — Installation & Setup Guide*. It has
    that product's name and logo colour, and leaves out the other industries' set-up sections.
  - **Windows installer:** `/DEdition=pharmacy "/DDisplay=ZionEX Pharmacy"` gives `SESLabs-pharmacy-server-setup-<version>.exe`,
    with the product's name and icon colour. It installs into the same folder, so the Suite's setup can later install
    over it as an update.
  - **First-run wizard:** on an edition copy it suggests a head office and one branch of that industry only, instead of
    the Suite's mix of grocery, restaurant and pharmacy branches.
  - `release:build --edition` prints the commands for the edition's guide and installer.
- **Licences per product:** a licence key can now say which product and edition it opens, such as *ZionEX Pharmacy*.
  - A key for another product (for example the church app) makes the copy read-only, with a message naming the
    product the key is for. So does a key for one edition on another edition's copy (a Restaurant key on Pharmacy).
  - A *ZionEX Suite* key still opens every ZionEX copy, and an edition key opens the Suite with its modules only.
    Keys issued before have no product and read as *ZionEX Suite*, so no client needs a new key.
  - The licence page shows **Licensed for**.
  - The licence generator and `license:issue --edition=…` choose the edition and always include its industry; the
    generator keeps it on renewal.
  - The sync sends the list of products and editions to SES Licensing.
### Changed
- **The AI settings show what an empty box means.** With *Another cloud model*, the model and address boxes show, greyed, the model and address the chosen service uses when they are left empty, and change with the service. Google Gemini now uses *gemini-3.8-flash* (Google retired *gemini-2.5-flash* on 1 December 2026 and was answering with a smaller model in its place).
- **"Powered by" sits at the very end of each back-office page**, seen when scrolled to the bottom, instead of staying fixed at the foot of the window over the page.
- Each cloud service now has a lighter model for busy moments: Groq *openai/gpt-oss-20b* (questions), OpenRouter *google/gemma-4-26b-a4b-it:free*, Mistral *ministral-8b-latest*; Gemini keeps *gemini-3.5-flash-lite*, and invoice photos use a lighter model that reads pictures.
- **Ask your business** speaks as **ZionEX Business Intelligence**: *Asking ZionEX Business Intelligence…* while it works, and its messages no longer name the AI service behind it (Setup → Settings → AI and the AI usage log still do).
- **"Powered by ZionEX" moved to the top of the back office**, small and greyed under the company name (right-aligned, with the ZionEX lettermark; it opens the SyncLytics website). The line at the foot of the pages is gone. The sign-in page, receipts and documents are unchanged; white-label licences show none.
- Every bar pinned to the top or bottom of a page (save bars, the Ask box, the Settings bar) now uses one shared rule, and the layout check measures each of them, so a bar that hangs is caught before release.
- **Groundwork for single-industry editions (ZionEX Pharmacy, ZionEX Restaurant…):** industries and add-ons are moving into their own module folders (`server/modules/<Name>`), each with its own code, routes and tests. Manufacturing is the first to move. Nothing changes for users: same menus, pages, search, archiving and sync.
- **Automatic wall test:** the build now fails if shared code names a module's classes, if one module uses another it does not require, or if a module names a class that does not exist.
- **Release builds:** the hidden build stamp now also goes into module code.
- **Single-industry editions, part 1b:** Sales & Distribution and Electronics now live in their own module folders
  (`server/modules/Distribution`, `server/modules/Electronics`), and Grocery's shelf-label relay and menu in
  `server/modules/Grocery`. Shared code reaches them only through connection points: the till sale (trade-ins), the
  till's offline work (visits, orders), the till's start-up data (the van's day), the relay loop (shelf labels), plus
  menus, search, sync, archiving and routes. Nothing changes for users: the same pages, menus, search and till screens.
- Near-expiry markdowns and waybills stay shared features (Grocery and Pharmacy both use markdowns; every stock
  document uses waybills); their code moved from `App\Domain\Grocery` and `App\Domain\Logistics` to `App\Domain\Inventory`.
- **Single-industry editions, part 1c:** Fashion and Services now live in their own module folders
  (`server/modules/Fashion`, `server/modules/Services`). This covers their services, models, screens, rules,
  controllers, routes, tests, and the Services commands (`erp:appointment-reminders`, `erp:bill-memberships`) with
  their schedules.
- **New connection points for the till sale and the rest of the ERP:**
  - each cart line (alteration charges, prepaid-pass sessions, who did a service)
  - returns
  - the till's catalogue and receipt
  - product fields (prepaid packs)
  - merging duplicates (memberships, styles)
  - module commands and schedules
- **Stay shared, now in neutral places:**
  - consignment stock (Purchasing), which any shop can use
  - commissions (HR), which a van's rep earns too
  - the SMS gateway (Messaging), which Restaurant bookings use too
  An edition without Services therefore still pays a van rep's commission.
- Nothing changes for users: the same pages, menus, search, till screens and receipts.
- **Single-industry editions, part 1d:** Restaurant now lives in its own module folder (`server/modules/Restaurant`).
  This covers its services, models, screen, report, rules, controllers, routes (till, back office and kitchen
  screens), tests, and the `erp:reservation-reminders` command with its schedule.
- **New connection points for the till sale and the rest of the ERP:**
  - the service charge line
  - tenders a module handles itself (booking deposits)
  - the till's live-update channels
  - online orders a module takes in itself (delivery apps)
  - pick lists on the product form (kitchen stations, modifiers)
  - reasons a module's record cannot be archived yet (a table with an open bill)
  - a sale step now sees the sale's lines and can save columns on the sale (the bill it pays) and name who gets the tip
- **Stay shared:**
  - recipes: a dish, or anything made to order, uses up its ingredients when sold, in every edition
  - the booking-message relay, which Services' appointment messages use too
- An edition without Restaurant refuses a "deposit" payment in plain words instead of failing.
- Nothing changes for users: the same pages, menus, search, till screens, kitchen screens and receipts.
- **Single-industry editions, part 1e:** Pharmacy now lives in its own module folder (`server/modules/Pharmacy`).
  This covers its services, models, screens (Pharmacy, NHIS claims, Health checks), reports, rules, controllers, routes
  (back office and printouts), tests, and the `erp:refill-reminders` and `erp:pharmacy-signoffs` commands with their
  schedules.
- **New connection points for the till sale and the rest of the ERP:**
  - sale rules checked after payment (prescriptions, the pharmacist's approval)
  - checks on a payment method (NHIS)
  - extra details in the till's customer list (allergies, NHIS card)
  - day-close checks (medicine sales still to sign off)
  - steps when merging duplicate customers (the patient record)
  - sections on the back office customer page (Patient)
  - markdown pages (near-expiry medicines)
  - sample records for demo companies
  - printout routes
- Health checks moved off the shared "counter" page into Pharmacy; Grocery's scale items stay shared.
- An edition without Pharmacy refuses an "NHIS" payment in plain words instead of failing.
- Nothing changes for users: the same pages, menus, search, till screens, printouts and receipts.
- **Single-industry editions, part 1f:** the industry pages of the new back office moved into module folders
  (`pos/office/src/modules/<Name>`), 45 pages in all:
  - Distribution, Manufacturing, Fashion, Electronics, Restaurant and Services
  - Pharmacy, including Health checks
  - Grocery's Scale items
- Each module now brings its own page addresses, its old `/admin` addresses and its list titles. The shared back
  office finds them by itself, so an edition built without a module has none of its pages.
- A new code rule stops shared screens from importing a module's screens, and stops one module from importing another.
- Nothing changes for users: the same pages, addresses, titles, menus and favourites.
- **The church app is now called ZionEX Zoe** (it was ZionEX Ecclesia). A licence key for the church app now names
  the product `zoe`. A Suite copy given such a key turns read-only and says the key is for *ZionEX Zoe*. No church
  app keys had been issued, so no client is affected.
- **Review queue items say exactly what to deal with.** An offline sale at an old price names the product, the line of
  the receipt, the quantity and unit, the price charged and the price now (it used to say "1 line(s) sold at a price
  different from the current one"). A product below zero shows its code and the quantity in its unit ("-2 BOX", not
  "-2.000"). Expired batches sold offline name each product, batch and date. Items already in the queue are reworded
  by the update.
- **Open an item to act on it.** **Details** shows the lines in a table, each time it happened, links to the sale, the
  product and its stock ledger, and **Count it**, which starts a count of only that product in that warehouse.
- **Repeats are grouped.** A product that keeps going below zero in one warehouse is one open item that shows how many
  times it happened, not a new line for every sale.
  Entries already open from before this update are merged the same way: the newest stays open with the times added
  up, the others close saying where they went.
- **Stock ledger: stock card and empty searches.** With one product chosen the ledger shows on hand at the start and
  end, what came in and went out, and the balance after every line. A search for a product that has never moved now
  says so, with what it has on hand, instead of "No movements match".
- **No more "(s)" anywhere.** Every message, notice, printout and page says "1 line" or "3 lines", with the verb to
  match ("1 row has errors", "3 rows have errors"), on the server, the till and the back office. Tests stop "(s)"
  coming back.
# Installing without GitHub or internet (backup route)
- **The release ZIP carries the PHP libraries** (`vendor/`, exactly the tested versions, no testing tools). Installing
  or updating no longer downloads about 130 libraries from GitHub and Packagist: `composer install` finds them in place
  and finishes even with no internet. The ZIP is about 15 MB bigger.
- **Offline pack for Windows** (`installer/windows/offline-pack.ps1`): made beforehand on any PC with internet, it holds
  PostgreSQL, PHP, Caddy and Composer, each checked against its maker's fingerprint. Put the `offline-pack` folder
  beside the setup file and the installer uses it by itself; `install.ps1 -OfflinePack <folder>` does the same.
  This is the backup route for when there is no internet at the installation or the download sites cannot be
  reached; the usual online installation is unchanged.
- When a download fails, the Windows installer says which site could not be reached and points to the offline pack,
  instead of a PowerShell error.
- The Ubuntu script copies the libraries from the ZIP too (Ubuntu's own packages still come through `apt`).
- A new packaging check installs from a release and the offline pack with every download site blocked.
- Free (owner 2026-12-11).
# The Suite uses ZionEX Platform, kept in its own repository
- The Suite now uses the shared ZionEX Platform for its counted wording ("1 line", "3 lines"), the same rules as
  every ZionEX product. Nothing changes on screen.
- The platform's package files are kept in this repository (`server/packages`, `pos/packages`): client servers,
  installers and CI never need access to the private platform repository, and installs stay offline-capable.
- The platform's own audit and outbox tables are switched off (`config/zionex.php`): the Suite has its own.
- A weekly **Platform update** job opens a pull request when a newer platform release exists, with its changes in the
  description and the checks started; merging it is the only step. It needs the `PLATFORM_READ_TOKEN` secret.
- Free (owner 2026-12-11).
### Fixed
- **A long message on the sign-in page ran out of its card** (e.g. "What you just did may not have gone through…" on the two-step step). It now wraps inside the card.
- **"No answer from the server" on Ask your business** when the AI service took more than a minute. The page now shows *Asking Google Gemini…* (or the service in use) and keeps waiting; after about 2½ minutes the ERP stops asking and shows the figures found so far.
- **Groq and OpenRouter could not answer at all.** Their built-in models had been retired (Groq's Llama 3.3 and Llama 4 Scout, OpenRouter's free Llama 3.3 and Gemma 3). Groq now uses *openai/gpt-oss-120b* (invoice photos: the preview *qwen/qwen3.8-27b*), OpenRouter the free *google/gemma-4-31b-it*. OpenAI moves from *gpt-4o-mini* (shutting down 14 January 2027) to *gpt-6-luna*.
- **"Function call is missing a thought_signature"** with Google Gemini 3: the signature Gemini attaches to a report request is now sent back with it.
- A model's **daily limit** (Gemini's free *gemini-3.8-flash*: 20 requests a day) or a model that **hangs** now hands the question to the lighter model straight away, instead of failing; a hang says *took too long* instead of *check the internet connection*.
- **Ask your business:** the question box no longer hangs above the bottom of the window with the answers showing beneath it; it sits flush with the bottom and both sides, and on a phone the box takes the whole width.
- The **progress card** (*Asking ZionEX Business Intelligence…*, imports, bulk changes) had no inner padding; it now has padding and a border, and it rises above a save bar or the Ask box instead of covering their buttons.
- **Sales & Distribution: visits and orders a van recorded offline are now accepted when it syncs.** The van's till
  queued them correctly, but the server refused them as "malformed", so they never reached the back office (Visits
  page, rep performance, customer orders). Resending is still safe: nothing is counted twice.
- The installation guide's page footer showed `${brand.name}` instead of the product name.
- The Windows installer's last page named the old product name ("SES Labs") instead of the product.
- Licences issued from the licence generator could not include the department modules (online store, logistics).
### Added
- **Why a count is short or over.** Each line of a stock count takes a reason from a list (miscounted earlier, damaged, expired, sold but not recorded, theft suspected, supplier delivered short or over, other) and an optional note, with the name of who gave it. A line that is short or over needs a reason before the count is posted: on a count that shows the expected figures, before it is submitted; on a blind count, once it is submitted and the differences show.
- The reason and note go into the stock ledger with each count movement, and can be given in the count's CSV (`reason`, `note` columns).
- **Find by item** on Till sales and every list of documents with items on them (invoices, stock adjustments, the stock ledger, counts, requests, transfers, purchase orders, goods received, direct purchases, supplier bills, quotes and orders, returns): type part of a name or SKU, or scan a barcode.
- Till sales can also be found by **batch number** and by the **customer's phone** (spaces don't matter), and sorted by **Paid by** again.
- The export log records the name each PDF was printed under.
- **The support console is back**, in two places. Each client installation's hourly health report (backups, disk, scheduler, tills with problems, open problem reports, support access) can be read again:
  - **On the licence server:** **System → Support console** in the back office, for SyncLytics staff only. It lists every client worst first (Needs attention, Not reporting for 3 hours, Warning, No reports, OK), can show only the clients who need a call, and opens one client's whole report. The menu shows how many clients need a call.
  - **In the SES Licensing app:** **Dashboard → Client systems** shows the counts and the clients who need a look. **Licences** has a **System** column, and each licence page shows its client's state with a link to the details on the licence server. The summary comes with every sync.
- Only system health is shared, never business figures. Each client can still switch it off.
### Fixed
- **The Filters panel ran past the right edge of the screen and Apply was out of view.** Filters now open as a side panel the same on every list; it fits any screen or phone, scrolls when long, and keeps Clear all and Apply always in view.
- **The stock ledger blamed the approver.** An adjustment typed by a storekeeper and approved by a manager showed only the manager, as if the manager had made it. The stock ledger now has two columns:
  - **Prepared by:** who made the entry. For an adjustment, whoever typed it. For a count, whoever counted that product. For a transfer, receipt, return to a supplier, work order or van settlement, whoever started it. For a direct purchase, whoever entered it.
  - **Posted by:** who approved and posted it.
- When one person did both, both columns show the same name.
- The change also reaches:
  - the stock ledger export;
  - a product's recent movements;
  - a serial number's history;
  - "Losses larger than usual" on My day, which now names whoever made the loss and adds who approved it.
- Entries made before this update are covered too.
- **The renamed-person hint is back.** Records keep the name a person had at the time. When an account has been renamed since, a small person icon shows beside the old name, and hovering over it (or tabbing to it) gives today's name.
- The old back office had this hint, but the new one had lost it. It is back on every list and document that keeps the person's account:
  - sales and money: till sales, shifts, the cash drawer, returns, customer orders, expense claims, payroll and restaurant bills;
  - stock: the stock ledger, adjustments, counts and requests;
  - buying: purchase orders, goods received, supplier bills and returns, and direct purchases;
  - pharmacy and field work: prescriptions, van settlements, visits and health checks;
  - system: computers, AI use, problem reports, IT activity and the audit log.
- Prescriptions no longer write "(now …)" after the pharmacist's name. They show the same icon instead.
- **Reports showed the group's name instead of the branch's.** A pharmacy's shift report, for example, carried "the group" on top. Every PDF report and list now carries the brand of what it is about:
  - **One branch:** its trading name and logo, the branch, address, phone and TIN.
  - **One industry:** the industry's brand.
  - **Every branch:** the company's.
- The legal name and TIN are in small print at the foot of each page.
- Shift reports, count sheets, stock sheets, stock adjustments, return slips, van settlement sheets and job cards always use their own branch.
- Messages to suppliers (purchase orders, requests for quotes), the pharmacy's refill reminders, a branch's payment alerts and the temperature log of a fridge now use the branch's trading name.
- **SyncLytics support (and IT) could be sent straight back to the sign-in page after entering the authenticator code** (found on a client server). The browser still remembered the last click of an earlier visit, and the server took that as the last use and signed the account out at once for being idle. A private window worked. Signing in now counts as use, on the server and in the sign-in page.
- **An Ubuntu update could stop at "views … FAIL" with `Unable to locate a class or view for component [filament::icon]`** (found updating a client server). The installer unpacks each release into a temporary folder and never emptied it, so files that a newer release deleted came back from older releases. It now empties that folder first. If an update stopped this way, empty the folder and run the same install command again (Chapter 13).
### Added
- **The product form rebuilt in the new back office (release 3, part 2).** **New product** and **Edit** now open the new form.
  - **Sections:** the product, then only the sections of the modules in use (medicine, serial numbers and warranty, returnable containers, consignment, health check, services and prepaid packs, restaurant station, choices and recipe), barcodes and units, and prices with the pricing rule's note.
  - **Adding without leaving the form:** **+** adds a missing category, brand or unit; one already there under that name is picked instead.
  - **Barcodes** are scanned or typed into the box.
  - **Write description (AI)** drafts the online-shop description.
  - **Saving:** the same rules as before, so anything refused is explained at the top and nothing is saved.
  - **Classic form** stays one click away.
- **Products rebuilt in the new back office (release 3 begins).** **Stock → Products** now opens the new screen.
  - **The list:** SKU, name (with the medicine schedule and the shelf), category, industry, the standard price, the stock on hand in the branches you may see, and whether it is for sale.
  - **Finding products:** search by SKU, name or shelf, or scan a barcode into the search box; filters for industry, category, for sale, medicine schedule and out of stock. The cards show how many products there are, how many are for sale, and how many are out of stock.
  - **Actions on ticked products** (or on every product the search and filters pick): print labels, export prices, change category/brand/tax, change the unit, switch on batches and expiry, set the medicine schedule, move to an industry, work out cost from selling price. Products that cannot be changed are listed with the reason.
  - **One product on its own page:** details, medicine, units and barcodes, prices (with the pricing rule and a below-cost warning), stock in each warehouse, batches with expiry dates, and the latest stock movements; **Print labels** and **Change the unit** from there.
  - **New product, Edit and the file imports** still open the current form inside the new back office for now.
- **Till sales rebuilt in the new back office** (release 2 begins). **Sales → Till sales** now opens the new screen:
  - **Search:** by receipt, teller or walk-in customer.
  - **When:** Today, 7, 30 or 90 days, or All.
  - **Filters:** branch, teller, how it was paid (several at once), amount, dates, sales or returns only. Each filter in use shows as a chip that takes it off.
  - **Totals:** the count, the total and the two biggest ways of paying, for what is shown.
  - **Sorting and pages:** sort by any heading; choose rows per page.
  - **One sale:** a row opens it in full, with Print preview, Print copy and Save as customer for a walk-in.
  - The search and filters stay in the address, so Back and bookmarks work. **Classic version** opens the old screen.
- **Till shifts rebuilt in the new back office.** **Sales → Till shifts** now opens the new screen.
  - **The list:** each shift with its till, who opened it (and who else sold in it), opened and closed, sales and their total, the float, the cash expected, counted (a corrected count shows the corrected figure) and over or short, and the MoMo, card and voucher checks.
  - **Warnings:** a shift left open overnight is marked in red.
  - **Finding shifts:** Today, 7, 30 or 90 days, or All; **Open now**; filters for open or closed, branch, teller, over or short, dates, and vaults waiting for the manager's count. The cards show how many shifts, how many are still open, and the over or short together.
  - **One shift:** a row opens it with the shift report's own figures and tables (sales by payment method, the cash drawer, the MoMo/card checks, the drawer, coupons).
  - **Actions:** **Shift report** (PDF), **Correct the count**, and **Close shift** for a shift no till can close. Counting a vault stays on the classic screen for now.
- **Till drawer rebuilt.** **Sales → Till drawer** lists the expenses paid out (with the receipt photo), pay-ins, cash drops, drawers opened without a sale and cash-limit warnings, with who did it and who approved it. Cards show the totals of each kind; a row opens its shift.
- **Count the vault in the new back office.** On a shift *waiting for the manager's count* (each teller's own vault, with a manager recount), **Count the vault** now opens a form in the new back office instead of the classic screen.
  - The manager types how many of each note and coin are in the tray. The total adds up as they type; the teller's figure is never shown.
  - If the count differs from the teller's, the boxes clear and the manager counts once more; that second count is booked, with the over or short worked out from it. The same rules as the classic screen.
- **Stock adjustments rebuilt in the new back office (release 3, part 4).**
  - **The list:** search, period, filters for status, type, reason and warehouse; a card counts those waiting for approval; Export.
  - **The form:** each line shows what the warehouse holds, what it will hold after, and the value at average cost, and warns when the same product is on two lines. A line's details hold batch, expiry, cost, reason, note and a **photo** (the camera on a phone).
  - **One adjustment:** its lines and value, with Edit, Submit for approval, Post / Approve and post, Send back, Cancel, the voucher (PDF or CSV) and Add lines from CSV.
  - **Same rules as before:** approval above the limit by someone else, photos of losses when the company asks for them, disposals by a second person.
- **Stock counts rebuilt in the new back office (release 3, part 4).**
  - **The list:** status, warehouse and period filters; cards for counts being counted and waiting for approval; the difference value once posted; Export.
  - **Start a count** for a warehouse or one bin, blind or not.
  - **On a count:**
    - **Enter counts** takes several products at once, each in any of its units, and warns when a product is on two lines (a recount replaces the earlier count).
    - The count sheet (PDF or CSV) and the CSV import; Submit, Approve and post by someone else, and Cancel.
  - A blind count keeps the expected figures hidden from counters until it is submitted.
- **Export on the new back office's lists.** Till sales, Till shifts, Till drawer, Products, Stock on hand and the Stock ledger now have **Export**, as every list of the classic back office has.
  - Excel, CSV or PDF of what the list shows: its search, filters and order, all pages.
  - Over about 800 rows the PDF is greyed out with the reason; Excel and CSV take everything.
  - Each export is in the audit log, with the same licence rules as before.
- **Stock requests rebuilt in the new back office (release 3, part 5).** Release 3 (products and stock) is now complete.
  - **The list:** status, "for" and "asked of" warehouse filters, plus **Waiting on you** and **Between industries**; cards for open requests, those waiting on you, and those sent but not yet received; Export.
  - **Ask for stock:** each line shows what you have and what the warehouse asked has; it warns when a product is on two lines, or when you ask for more than they hold.
  - **On a request:**
    - Says whose turn it is.
    - **Approve** (between industries: the asking side, then the supplier).
    - **Send:** what can be spared per line; between industries, your own product for each line. It creates and dispatches the transfer, which the request links to.
    - **Reject** and **Cancel request**, each with a reason, and **Print**.
- **Stock on hand and the stock ledger rebuilt in the new back office (release 3, part 3).**
  - **Stock → Stock on hand:**
    - Every product in each warehouse you may see. Search by SKU, name or a scanned barcode; filter by warehouse, category, and in, out or negative stock.
    - Cards count the lines in stock, out of stock and negative.
    - **Stock sheet** (PDF or CSV, blind or not), **Opening stock / adjustment** and **Update stock from CSV** work as before.
  - **Stock → Stock ledger:**
    - Every stock movement, newest first, with who and why.
    - Filter by period, product, kind, warehouse, category, brand, person and dates.
    - A product's page links to its own ledger.
- **Transfers rebuilt in the new back office (release 3, part 4).**
  - **The list:** status, from and to warehouse, and "differences only" filters; cards for transfers in transit, yours to receive, and drafts; Export.
  - **The draft form:** each line shows what the sending warehouse has to send and warns when you ask for more, or when a product is on two lines; serial numbers for serialised items.
  - **On a transfer:**
    - **Dispatch**, and **Receive** with what actually arrived per line, the bin and a note. A difference goes to the review queue.
    - **Cancel** a draft, **Print**, and **Make a waybill**.
- **Customers rebuilt in the new back office (release 4, part 1).**
  - **The list:** search by code, name, contact or phone (024… also finds +233…); filters for type, **Owes money**, **Credit customers**, and in use / archived / both; cards for those who owe and how much; sort by name, code or balance; Export; Import customers (CSV).
  - **A customer:** balance, overdue, credit limit, available credit and terms; details and patient details; open items, each opening its invoice or sale.
  - **Buttons, as on the current page:** Record payment, Statement, Credit, Patient details, Edit; under More: Opening balance, Follow-up, New deal, Archive and Restore.
  - **The form:** who they are, marketing consent with how they agreed, and credit when adding at head office.
- **Direct purchases rebuilt in the new back office (release 5, part 4).**
  - **The list:** search by number, invoice or supplier; filters for status and how it is paid; cards for what is posted, waiting for approval and drafts; Export.
  - **Enter a supplier invoice:** the invoice and its pages, how it is paid (on delivery, on credit, on consignment), and each product with batch, expiry and a new selling price (margin and short-dated batches shown beside it). **Scan the invoice** fills it with the AI; a missing product is added on its line.
  - **A purchase:** what to check before posting, its lines with margins, and the goods received, bill and payment it made. Buttons as now: Post, Send for approval, Correct (while waiting for approval), Cancel, Edit, the invoice pages, Print labels.
- **Expense claims rebuilt in the new back office (release 6, part 1).**
  - **The list:** search by number, description, who claimed or who was paid; filters for status and Only mine; cards for what waits for your approval and what is approved to pay; Export.
  - **New claim:** branch, date, what for, amount, description, who was paid, project, and the receipt photo.
  - **A claim:** its details and receipt; Approve, Reject (with the reason) and Pay (from cash, bank or MoMo; confirm it's you above the limit), as on the current page.
- **Goods received rebuilt in the new back office (release 5, part 3).**
  - **The list:** search by note, order, supplier or delivery note; filters for status and warehouse; cards for the value received and deliveries waiting for a manager; Export.
  - **A note:** order and supplier (each opens its page), warehouse, who received it, and each line with cost, bin and serial numbers.
  - **Buttons, as on the current page:** Print, Print labels, Supplier waybill, Accept delivery, Refuse delivery, Reverse.
- **Invoices rebuilt in the new back office (release 4, part 2).**
  - **The list:** search by invoice number, customer or their reference; filters for status, **Still owed**, **Past due date**, when issued (today, 7, 30, 90 days or your own dates) and the total; cards for what is invoiced, still owed and past due; sort by issue date, due date, number, total or what is still owed; Export.
  - **An invoice:** total, still owed, issued and due; customer (opens the customer), reference, branch; lines and taxes; what settled it (payments, credit notes, till returns); its credit notes.
  - **Buttons, as on the current page:** Print / PDF, and Credit note (reason, and the warehouse if goods came back).
  - **Confirm it's you** opens inside the back office when a write-off asks for it, as for till approvals in To-do.
- **Purchase orders rebuilt in the new back office (release 5, part 2).**
  - **The list:** search by number or supplier; filters for status (several), supplier and warehouse; cards for orders waiting for approval and on their way; Export; **Order from a file** (Excel/CSV list or a supplier's pro-forma read by the AI).
  - **An order:** totals, supplier (opens the supplier), store, who made, approved and sent it, the supplier's confirmation, and the lines ordered and received.
  - **Buttons, as on the current page:** Submit for approval, Approve, Send back, Send to supplier, Receive goods (bins, batch and expiry with the pack-code scan, serial numbers), Confirm delivered, Print, Edit; under More: Order again, Close short, Cancel order, Goods received.
  - **The draft form:** supplier (add a missing one), store, date, department, and product or service lines with the supplier's pack rule and the store's stock shown.
- **Reorder levels, What to order and Suggested levels rebuilt in the new back office (release 5, part 6).** Purchasing is now complete in the new back office.
  - **Reorder levels:** own figures and smart levels per store in the buying unit, with what is on hand; Own figure for a product (one store or every store), Change, Use the default; Export.
  - **What to order:** what is at or below its minimum, with supplier, unit, quantity, cost and stock another store can spare; change a line (kept until ordering, with Undo) or its levels; Ask other stores to send; Create draft purchase orders, one per supplier.
  - **Suggested levels:** levels worked out from sales, to accept; Work them out now.
- **Supplier bills rebuilt in the new back office (release 6, part 2).**
  - **The list:** search by number, their invoice or supplier; filters for status and supplier; the difference from order prices; cards for posted and waiting for approval; Export.
  - **Enter a bill:** goods received (add everything still to bill from a goods received note, or line by line), services confirmed on orders, and other charges to an account; add a missing supplier.
  - **Scan an invoice** (AI) opens the form filled in, with what to check; **Enter as bill** and **Read with AI** on Invoices from suppliers now open this form.
  - **A bill:** its lines with the order price where it differs; Approve (with why the difference is accepted) and Reject.
- **Invoices from suppliers and Consignment to pay rebuilt in the new back office (release 5, part 5).**
  - **Invoices from suppliers:** what suppliers sent from their portal, To enter first; search by their invoice number or supplier; each one opens with Open the invoice, Read with AI, Enter as bill (both on the current bill form), Mark entered and Turn back.
  - **Consignment to pay:** what each supplier is owed per branch for consigned goods sold, and Settle (a supplier bill with their statement number).
- **Supplier payments and Aged payables rebuilt in the new back office (release 6, part 3).**
  - **Supplier payments:** search by number, reference or supplier; filters for method and supplier; what each settles, the withholding tax kept back with its certificate, and what was paid out; cards; Export.
  - **Aged payables:** what is owed to each supplier by how late, the largest first, with totals; Pay on each row.
  - **Pay a supplier** on both, with the withholding tax worked out as the amount is typed; confirm it's you above the limit.
- **Suppliers rebuilt in the new back office (release 5, part 1).**
  - **The list:** search by code, name, contact, phone or email; filters for status, **Bank details not checked**, **We owe them**, and in use / archived / both; each row shows what documents are missing, the scorecard grade, terms, products and what we owe; cards for those waiting for approval, blocked, and what we owe; Export; Import suppliers (CSV).
  - **A supplier:** details, how they are paid (and who checked the bank details), the products they supply, and their documents (add with a scan or photo, open, mark checked, remove).
  - **Buttons, as on the current screen:** Approve, Verify bank details, Portal link, Scorecard, Edit; under More: Block, Unblock, Opening balance, Archive and Restore.
  - **The form:** who they are, how they are paid, and the products they supply; new bank details ask to confirm it's you, inside the back office.
- **Bank & cash, reconciliation and money moved rebuilt in the new back office (release 8, part 3).** Accounts with their balance and lines to match (add, change, archive, Import statement from CSV), Move money, the reconciliation of an account (summary at a date, tick and match, suggestions, post a charge, ignore with a reason, earlier lines, undo), and the Money moved list.
- **Batches & expiry rebuilt in the new back office (release 7, part 4b).** Expiring soon with the suggested markdown (Apply, print the stickers), markdowns on the shelf (Withdraw), expired stock, every batch on hand, Correct expiry, and Add or move a batch as a draft stock adjustment.
- **Chart of accounts, month-end and budgets rebuilt in the new back office (release 8, part 2).** The chart with balances, purposes and sub-ledgers (add with the next free code, change, archive, restore, open the ledger); the year's months (close when ready, reopen with a reason, set up a year); budgets per account, month and branch with Spread.
- **Financial reports rebuilt in the new back office (release 7, part 1).** Trial balance, profit and loss, profit by industry, balance sheet, account ledger, budget vs actual, VAT return and the ledger check, with the same dates, branch, books and industry filters; an account on the trial balance opens its ledger, a journal on the ledger opens the journal; Share head office costs; Export (Excel, CSV, PDF) of exactly what is shown.
- **Insights rebuilt in the new back office (release 7, part 2).** Forecast and reorder, stock health, customers, pricing, cash flow and loss prevention, one tab each, with the warehouse choice and the same access as now; Export of the tab shown.
- **Journals rebuilt in the new back office (release 8, part 1).** The list (search, kind, dates, export), a journal with its lines and what it reverses or was reversed by, New journal, Opening balances, Reverse and Post now.
- **Report builder and saved reports rebuilt in the new back office (release 7, part 3).** Data, period, branch, filter, group by, figures and order; a line opens the rows behind it; save, share and schedule (e-mail, WhatsApp, back-office notification), send now, delete; Export of what is shown.
- **Returns rebuilt in the new back office (release 7, part 4c).** Till and back-office returns with who took and approved each, the reason, items, shelf or quarantine, the refund and how it was paid; the 30-day summary; filters by period, person, reason, product and approval; the return slip; Export. Release 7 (reports) is complete.
- **Shrink and Slow & dead stock rebuilt in the new back office (release 7, part 4a).** Shrink: losses at cost by reason, product, month, category and person, and products lost again and again. Slow & dead stock: unsold stock per store with a suggestion and Move (a draft transfer). Both export.
- **Withholding tax rebuilt in the new back office (release 6, part 4).** One month's tax kept back from supplier payments (last month first), with each certificate, the supplier's TIN (missing ones flagged), the base, rate and tax; the total and the day to pay GRA; Download for GRA (CSV). Release 6 (expenses and payables) is complete.
- **Company-wide access, Who can do what, IT and support activity, and Staff cards rebuilt in the new back office (settings and admin, part 3).** Company-wide access with Give a branch; the access review with risky combinations, notes and everyone's access (CSV); IT and support activity from the audit log with who and when filters, a row opening in full; Staff cards with tick, Print new cards and Card lost.
- **GRA E-VAT and Export to QuickBooks / Xero / Sage rebuilt in the new back office (release 8, part 5).** GRA E-VAT lists what was reported to GRA with GRA's answer (search, status, type, counts), opens one report with what was sent and what GRA answered, and offers Send again and, in daily mode, Send the waiting sales now. The export makes the journals file for a period in the chosen program's layout.
- **Fixed assets rebuilt in the new back office (release 8, part 4).** The register with cost and book value (search, status, kind, export), one asset with its depreciation month by month, Register an asset, Dispose of, and Kinds of asset (useful life and accounts).
- **Devices and computers rebuilt in the new back office (settings and admin, part 6).** Devices: status, code expiry, last seen, health in plain words, where last used from; Register a device (the enrolment code shown once, large), New code, Revoke, Send a fix and its history, View screen and Take control (remote support), Install remote support, Archive and Restore. Computers: every computer that used the back office, Name it, What it did.
- **Messaging rebuilt in the new back office (settings and admin, part 5).** Messaging set-up (SMS provider and sender ID, WhatsApp Business, the e-mail server in use, test messages), Message templates (wording, on or off, the approved WhatsApp template; archive and restore) and the Message log (search, status and channel; a message opens in full; Try again for a failed one). Saved passwords and keys are never sent to the screen: it only shows that one is saved.
- **Pricing rules and Prices to review rebuilt in the new back office (catalog and pricing setup, part 8).** Pricing rules: the rules that work out selling prices from the latest cost (whole company, a category or one product, on a price list), New rule and Change with a worked example, Apply the rules to all products now, Archive and Restore. Prices to review: prices the rules worked out that wait for a manager, Approve or Keep current, one or many at once.
- **Categories, brands, units of measure, tax rates, tax groups and price lists rebuilt in the new back office (catalog and pricing setup, part 7).** Each list with Add and Change in a dialog; per list Move products, Merge into (units), Delete when unused, Record accountant check (tax groups), and Archive and Restore.
- **Roles and access requests rebuilt in the new back office (settings and admin, part 2).** Roles (search, in use or archived; level, permissions, technical, seeded), one role with its permissions by area (find one, show only the ones it has), Add a role, Change and Save with a reason, Archive and Restore. Access requests: what IT Admin asked for, with Approve, Turn down (with a reason) and Withdraw.
- **Settings and Modules rebuilt in the new back office (settings and admin, part 4).** Settings: every setting by group, groups closed as a short list, a search box that opens the groups with matching settings, greyed settings showing who changes them, one Save with a reason (only what changed is sent). Modules: one branch at a time, each industry and department module Enabled, Reserved or Off. Both warn before leaving with unsaved changes.
- **Users rebuilt in the new back office (settings and admin, part 1).** The list of everyone who signs in (search, in use or archived; level, two-step sign-in, how they sign in, till PIN), Add a user, and one user with Change, Set till PIN, Staff card, Card lost, Reset two-step sign-in, Archive and Restore, their access (Grant access with place, limits and an end date; Revoke) and their name history. A change made by IT is sent to the owner or SyncLytics support to approve, as now.
- **`php artisan erp:demo-records --as=<owner-email>`** (test installations only): adds a sample of each kind of record a demo or training company has none of yet, through the same services as the screens: a bank account with a statement to reconcile and money moved, an expense claim, a supplier bill, payment and invoice, a fixed asset, a direct purchase, a stock adjustment and request, a return, a saved report, a markdown and a return to a supplier, the drug-interaction list, the health-check services (HB, HIV, typhoid, wound dressing) with a reading each, pharmacy sales with a prescription, a controlled medicine, an NHIS claim and a refill reminder, a till paid-out, a closed shift and a cash handover, a float issued, a message and a closed day. Run again, it adds nothing twice.
- **More health checks at the pharmacy:** HB (haemoglobin, in g/dL), HIV and typhoid rapid tests (the result: non-reactive / reactive / invalid, negative / positive / invalid) and wound dressing (what was done). Set up as a fee service with its "Reading taken", sold at the till, kept on the patient's history. A reactive HIV test prompts private counselling and a confirmatory test; an invalid test, a retest.
- **The Cash area rebuilt in the new back office (part 14).** Close the day: whether the day is wrapped up (tills closed, cash counted and handed over, sales received, approvals, backup…), then close it with the cash taken to the bank (and its slip) or kept in the safe; close it again after a fix; the recent closes. Cash desk: issue each vault's float to its teller, take it back, receive each counted tray with a blind count, hand the trays over. Income control: count each handover blind, decide each difference (cash over/short or charged to the staff member), the reconciliation per vault, record the deposit. Shifts and vaults: the shifts, each till's vault per shift and its standard float, or each teller's own vault and lending it for today.
- **Price list and Shared products rebuilt in the new back office (catalog and pricing setup, part 10).** Price list: every product in every unit with its price on the chosen list (before tax, VAT and levies, what the customer pays), filtered by category, brand, supplier, product, status, in stock and priced, with stock, cost and margin for people who set prices, and Export to Excel, CSV or PDF. "Export prices" on the Products list opens it with only the ticked products. Shared products: products in no industry with where they have stock or sales and the suggested industry; move the ticked ones to their suggestion, or all to one industry.
- **Branches, Industries, Legal entities, Branding, Health checks and Scale items rebuilt in the new back office (part 20).** Branches: the list, a new branch (with how many tills to start with), and one branch with its details, the settings it may set for itself (Pharmacy rules where it runs Pharmacy, Tills, Remote connections), its stores and tills (add, rename, archive, restore) and Archive / Restore. Industries and Legal entities: the lists, add and change, archive and restore. Branding: the logos and icon (upload, replace, remove), the brand and menu colours (one taken from the logo offered), the logo on receipts and a preview. Health checks: every reading with filters and a patient's history, Record a reading and Add a fee service. Scale items: the weighed products with their scale code and price, with Export.
- **Landed costs, Cost runs, Estimated against real costs and Spend analytics rebuilt in the new back office (part 19).** This finishes the Stock and Purchasing menus. Landed costs: the list, each landed cost's share per product, and Spread freight and duty. Cost runs: the list, the new run form (products ticked on the products list come already chosen), and one run's preview with its products, Work it out again, Replace their costs too, Send for approval, Approve and post, Cancel and Undo this run. Estimated against real costs: products costed by a run against their first real delivery since. Spend analytics: the figures, month by month, by supplier, category, how it was bought and department, with Export.
- **Near-expiry markdowns and Expiry & returns rebuilt in the new back office (part 13).** Grocery → Markdowns and Pharmacy → Near-expiry markdowns: the same work as Batches & expiry (suggested markdowns, stickers, what is on the shelf, what has expired) for that industry's stores, without the full batch list. Expiry & returns: expired and near-expiry batches by period, store, supplier, controlled drugs and what the supplier still takes back; tick them and Dispose (with the method, witness and certificate the company asks for), Return to supplier or Mark down; the disposal register to print.
- **NHIS claims and Sales to sign off rebuilt in the new back office (pharmacy, part 12).** NHIS claims: the list by status, Prepare a claim (branch and last day, with what is not claimed yet), and each claim with its sales, Download the list (CSV), Mark as sent, Record what the NHIA paid and Withdraw. Sales to sign off: medicines sold without a pharmacist by status, branch and period, Sign off the ticked ones with a note, Download (CSV).
- **Pharmacy records rebuilt in the new back office (part 11).** Prescriptions: every prescription dispensed at the tills, searchable, opening to the prescriber, the paper prescription, the pharmacist, the medicines and the warnings the pharmacist saw (with a link to the sale). Refill reminders: who runs out of a daily medicine soon, by status, with Send now and Cancel. Drug interactions: the table the till warns from, with New, Change and Add the starter list, and how many medicines cannot be checked yet. Controlled-drug register: each controlled medicine's movements in a warehouse over a period with the balance, Print register and NHIS claims (CSV).
- **Purchase requests, Requests for quotation and Contracts and blanket orders rebuilt in the new back office (part 18).** Purchase requests: the list, the form (products with what the store holds, or services with an estimated price), and one request with its budget check, Order (a draft purchase order), Ask for quotes, Reject and Cancel. Requests for quotation: the list, the form, and one request with Send to a supplier, Supplier links, Ask another supplier, Enter a quote, Close and compare, the side-by-side comparison with scores, Award (draft purchase orders) and Cancel. Contracts and blanket orders: the list, the draft form with the signed agreement as a file, and one agreement with Put in force, Order against it, Close and Edit.
- **Promotions rebuilt in the new back office (catalog and pricing setup, part 9).** The list of promotions and coupons (search by name or code, kind, running or switched off, in use or archived), New promotion and Change with the same fields as now (the numbers each kind needs, what it applies to, when and where, happy hours), Archive and Restore. The classic New and Change links open the new form.
- **Till requests, Back-office returns, Review queue and Gift cards & credit rebuilt in the new back office (part 16).** Till requests: what tills ask a manager for, kept fresh every few seconds, Approve (confirming it is you) or Decline with why, and Turn on notifications for this phone. Back-office returns: the list, one return with Approve and refund, Cancel and the return slip; **Return goods** on a sale's page starts one. Review queue: open, resolved or all, by type, the sale behind one, Resolve. Gift cards & credit: balances, history, Sell gift card.
- **Quotes & orders, Payments received and Aged receivables rebuilt in the new back office (part 15).** Quotes & orders: search and filter by status, total and who entered it; a quote or order on its own page with Turn into order, Release credit hold, Deliver (raises the invoice for what is delivered), Print, Waybill, Invoices and Mark lost / Cancel order; the quotation form with the customer (add a missing one there), the store, how long it holds and the lines with what the store has. Payments received: every payment on account, filtered by method, who received it, amount and dates, with the receipt to print. Aged receivables: what each customer owes by how late. Both lists export.
- **Returns to suppliers, Waybills, Bins and My day rebuilt in the new back office (part 17).** Returns to suppliers: the list (status, settlement, supplier) and one return with Approve and send, Record the supplier's settlement (credit note, replacement, or a refund with its amount and account), Cancel, Waybill and the Return note. Waybills: the list, New waybill from a delivery, transfer, return or goods received, and one waybill with Dispatch, Mark delivered (with the signed copy or a photo), Cancel and Print. Bins: what each holds, New bin with the next code suggested, Move stock between bins, Archive and Restore. My day: today's cycle count (start it there), what needs doing in a store, and the checks.
- **API clients, Mobile money, Support access and Sync Center rebuilt in the new back office (part 23).** API clients: the list, New API client, New key, Add webhook and Revoke (a key or signing secret is shown once, with Copy). Mobile money: every payment request from the tills with search, status, dates and "Paid, not on a sale", and the Payment provider (saved secrets never shown). Support access: who may reach the devices and until when, Give support access and Withdraw now. Sync Center: each server with its status and waiting changes, Sync now, Review incoming, Choose what syncs, Export sync file, Disable / Enable, Full resync, Add branch server, Import sync file and Import till file.
- **CRM rebuilt in the new back office (part 25).** Pipeline: the open deals as cards per stage with totals and weighted values; drag a card to another stage or onto Won / Lost (or use "Move to…"), and "My deals only". Leads: the list, New lead and one lead with its consents, follow-ups, Make customer (and maybe a deal) and Lost. Deals: the list, New deal (also from a customer) and one deal with its follow-ups, Make / Open quotation, Won, Lost and Reopen. Follow-ups: what to do and when, mine and to do by default, with Done and Another time. Campaigns: the list with what was sent and delivered, the form with how many it reaches, Send now / Schedule, Cancel and Copy. Pipeline stages: add, change, archive and restore.
- **Go-live and Import data rebuilt in the new back office (part 24): every System page is now on the new back office.** Go-live: the plan, the checklist (Done / Not needed / Undo), the figures against the old system (enter them, Post and check again), the parallel run's days, the practice company, the pilot report (show, send), the go-live backup, Start the parallel run, Go live (with the reason while steps are open) and Go back. Import data: what to import (source, industry, as-of date, count or adjustment), the template, column guide and current data, upload with a preview and column matching, Check file, Import (a large file runs in the background with its progress), the result with the error report, Import this file from a checked one, and the history. The Import buttons on products, customers, stock, counts and adjustments now open it.
- **HR & payroll rebuilt in the new back office (part 21).** Employees: the list (status, branch, archived), Add employee and one employee's form (person, job, pay, how they are paid), End employment, Archive and Restore. Timesheets: hours by employee for a branch and month, their clock events, add a missing clock-in or clock-out and cancel a mistake (with the reason). Leave: every request, Approve, Refuse, Cancel, and Record leave for someone with a document. Payroll: each month, Prepare payroll, and one month with Recalculate, Approve, Record payment, the payslips, pay sheet and bank / MoMo list. Loans & advances: the list and Give a loan or advance. My leave & payslips: leave left, your requests (request and cancel) and your payslips.
- **Ask your business, Alerts and the AI usage log rebuilt in the new back office (part 29).** Ask your business: the quick questions (they work without AI) and the chat, answering with the figures it used; New chat. Alerts: what the nightly insights found, open by default, with Dealt with, Not a problem and Refresh now. AI usage log: every AI call with its cost and this month's spend against the budget; a row opens what was sent, the answer and the reports used.
- **Maintenance rebuilt in the new back office (part 31).** Equipment: your own and customers' equipment with status, warranty, meter and next service; one piece of equipment with its details, servicing plans (with a checklist) and work orders, Report a breakdown, New meter reading, New work order, archive and restore. Work orders: open only by default (mine, kind); New work order; one work order with its cost, checklist and parts, and Start, Log time, Use parts, Parts back, Waiting for parts, Done, Invoice the customer and Cancel.
- **Online rebuilt in the new back office (part 33).** Online orders: open by default and refreshed every 30 seconds, with payment and whether the stock is reserved; one order with its items, Mark ready, Hand over (asking how it was paid when not paid online) and Cancel order. Channels: the shop page and connected stores with their updates and address; one channel with its branch, warehouse, price list, safety stock, the shop page's address and texts or the store's address and secrets (never shown again), Activate, Pause, Compare with store, Retry failed updates, archive and restore. WhatsApp orders: new by default; one message with its photos, Make the order, Reply, Decline and Make a ticket.
- **Projects rebuilt in the new back office (part 27).** Projects: the list (in progress by default) with cost against budget and due date, New project, and one project with how it is doing (cost, invoiced or hours, not yet invoiced, profit or tasks done), its tasks, milestones (fixed price) and the costs collected. Issue and return stock, invoice time and materials (everything, or only the costs ticked), invoice a milestone, finish, cancel and reopen. My time: the week with a start / stop timer, Add time, Change, Remove and Send this week. Time to approve: by person, approve or send back one entry or those ticked. Hourly rates: what an hour of each person costs and is billed at.
- **The restaurant rebuilt in the new back office (part 30).** Bookings: from today by default, with New booking, Change, No-show, Cancel and Keep deposit. Bills: open tables and tabs and every order, with voids; a row opens the bill. Floor plan: tables per branch with area, seats and place on the floor view (the next number is suggested). Kitchen stations: screen or printed tickets. Modifiers: choice groups with how many must or may be chosen and the product a priced extra is charged as. Floor plan, kitchen stations and modifiers can be archived and restored. Tips & voids: tips per person and voided items for a period.
- **Sensors rebuilt in the new back office (part 32).** Sensors: what each reads now, refreshed every minute; one sensor with its reading, the last 24 hours drawn, its settings, alarms and signed checks, Record a check, Sensor address and New address, archive and restore. Alarms: not closed by default, with Acknowledge (what was done). Temperature log: a month for one sensor with its daily figures, checks and alarms, printable for inspections. Sensor clouds: SensorPush and Tuya accounts, Read now; saved passwords and secrets are never shown again.
- **Service desk rebuilt in the new back office (part 28).** Tickets: the list (open only by default; given to me, late, kind, priority) with the time left to answer and to fix each, New ticket and, for managers, where tickets come from. One ticket with its details, deadlines and the conversation; Reply (WhatsApp, SMS or e-mail, maybe waiting for their answer), Note, Pass on, Work order, Resolve (maybe telling them) and Reopen. Staff who may only ask for help see My requests and Ask for help. Deadlines: answer and fix times per priority.
- **Services rebuilt in the new back office (part 26).** Staff calendar: one day at a branch, a column per staff member who takes appointments, with Book appointment and Arrived, No-show, Change and Cancel on each booking. Appointments: the list (from today by default) with the same actions. Prepaid passes: packs and membership periods with sessions left, their history and Void. Memberships: the list, Sign up a customer (first period invoiced at once), Invoice due periods, Pause, Resume and Cancel. Membership plans: add, change (price, how often, invoiced-as product, sessions included), archive and restore. Commissions: per staff member for a period, with the lines behind it. Licence keys: the list (last characters only), Load keys, Hand out keys still owed, Show key and Void.
- **Health, Backups, Licence, Audit log, Problem reports and Integrations rebuilt in the new back office (part 22, the first half of System).** Health: the live checks and the slowest pages. Backups: destinations (each tested with a copy when saved; secrets never shown again), recent backups, Back up now, Check the newest backup and Download. Licence: state, use against what is allowed, what it covers, the installation code with its QR, Enter licence key and Check in now. Audit log: every change in words with search and filters, one entry in full, and Verify chain. Problem reports: open reports first, one in full, Close and Send again. Integrations: one card per connection.
- **One industry and branch picker at the top of the back office** (free; replaces the industry box): it shows where you are, e.g. *Grocery › All branches*. Industries on the left, the chosen industry's branches on the right (all of them, or one), a search, and the places used lately. An industry where the person has one branch needs no branch choice. Shown to anyone whose access covers two or more branches, with only the industries and branches they cover.
- With a place chosen, every list, report, the Business Portal and To-do show only it, and new documents start with its store filled in.
- **The choice is remembered for the person** and comes back at the next sign-in on any computer; a place they can no longer reach falls back to all.
- Switching asks first when a form has unsaved changes. On a phone the picker is one button.
- **"Confirm it's you" rebuilt in the new back office (part 40).** Before money leaves, the new back office asks right where you are: the code from your authenticator app, a passkey (fingerprint, face or your phone, confirmed without signing in again), a code sent by WhatsApp or e-mail, or your password if you have none of these. Five tries a minute; it lasts five minutes, as before. Only signing in and the two-factor set-up and challenge pages still use the current look.
- **Sales & distribution rebuilt in the new back office (part 34).** Vans: new van (a warehouse with its own till), change, Load van, Unload to warehouse, Start end-of-day settlement, archive and restore. Van settlements: the list, and one settlement with its cash and stock on the van; Enter counts, Submit, Approve and settle (someone other than who submitted), Cancel and the settlement sheet (PDF). Routes: customers in visiting order (add, remove, move up or down), the days they run, van and rep; archive and restore. Visits: every visit with its outcome and location. Rep targets: per rep and month. Rep performance: reps against target, customers not visited and empties held.
- **Fashion and Electronics rebuilt in the new back office (part 36).** Styles: the list (season, in use or archived), new style and change (sizes and colours in display order; those with products cannot be removed), one style with its size × colour grid (on hand and sold in 30 days), Create sizes and colours, One price for all, archive and restore. Alterations: new alteration, Update (where it stands and the tailor) and Hand over a free one. Sell-through & consignment: sell-through by style for a period and season, and what consignors are owed, settled as a supplier bill. Repairs: new repair job (a serial number we sold shows its warranty), one job with parts and labour and its progress; Update progress (back to the supplier with the RMA number), Parts and labour, Hand over without charge. Serial numbers: the list, one number with where it is, who bought it, its warranty and history, and Register numbers for stock on hand.
- **Departments, Tax and SSNIT rules and the setup wizard rebuilt in the new back office (part 38).** Departments (from Employees): new, rename, archive and restore. Tax and SSNIT rules (from Payroll): the PAYE bands, SSNIT and pension rates, Tier 3 relief, junior staff overtime and the standard day; Check and confirm by an accountant; export to Excel, CSV or PDF. Set up your company: the first-run wizard (how the system runs, the company and legal entity, logo, icon and colour, branches with tills and modules); until a new company is set up, the new back office opens it first.
- **Manufacturing rebuilt in the new back office (part 35).** Work orders: the list (open only, or by status), New work order (warehouse, product with a bill of materials in use, how many, needed by, customer order), and one work order with its cost, materials, operations, time and quality checks; Release (with sub-assemblies), Report output, Quality check, Issue and Return materials, Record time, Finish, Cancel and the job card (PDF). Bills of materials: the list, one BOM with today's estimated cost per unit, the form (lines with expected loss and backflush, by-products, operations on work centres), Put in use, New revision, Make… and Stop using. Production planning: what to make and buy for one warehouse, the work centre load, and Raise work order (one or all, as drafts). Work centres: new, change, archive and restore.
- **My profile rebuilt in the new back office (part 39).** Photo, name and e-mail; the look (of the new and the classic back office); preferences; notifications; password (with its strength, and the current password to change it or the e-mail address); two-factor sign-in with the authenticator app (set up with the QR code, new recovery codes, turn off with a code or a recovery code); and passkeys (add on this computer or phone, remove). Every page of the back office is now in the new look, apart from the sign-in pages.
- **Signing in is now in the new look (part 41).** The sign-in page (e-mail or username, password, "Keep me signed in", or a passkey), the two-step sign-in (the code from your authenticator app or a recovery code, or the code sent by WhatsApp or e-mail, with "Send a new code" and "Send it by e-mail instead") and "Set up two-factor sign-in" for accounts that need it. Signing out goes back to the new sign-in page.
- **Today rebuilt in the new back office (part 37).** The owner's phone view of the business today: sales against last week, how it was paid, till closes and cash, what needs attention (each linked to the page that deals with it) and each branch, refreshing every minute, with Yesterday one tap away. "Add to Home screen" on a phone now opens the new Today like an app.
- **Duplicates** (owner, 2026-11-28): the customer, supplier and product forms warn when a new record looks like one already there (same or nearly the same name, same phone however written, e-mail, TIN or barcode); **System → Possible duplicates** groups the look-alikes per kind; **Merge into…** on customers, suppliers, products, categories and brands keeps one. What is current moves (barcodes, supplier links, till favourites, loyalty points, gift cards and store credit, memberships, patient record, CRM, refill reminders, documents, a category's or brand's products); the copy is archived, marked *Merged into …*, and its past documents stay on it, linked from the kept record. Stock on hand, money owed either way and open purchase orders are settled first, as the dialog says.
- **Each industry's own brand** (owner, 2026-11-28): on **Company → Branding**, *Brand for* an industry sets a trading name, logo, dark logo, icon, brand colour, menu colour and the receipt logo, each falling back to the company's. Used on that industry's tills (screen, sign-in, receipts printed by the browser or the desktop till, slips, dosage labels), invoices and other printed documents, its online shop, receipts and invoice/payment messages to its customers, and the back office when that industry is chosen. The legal name and TIN stay beneath the trading name.
- **A till added in place of a wiped one continues the shift left open on it** (owner, 2026-11-28). After sign-in it shows *A shift was left open on this till* (who, since when, how many sales); a manager approves by username and PIN, and the shift (float and sales) carries on and is closed on the new till. Offered once the old till is revoked or silent for 15 minutes; what the old till still sends lands in the same shift. Or *Open a new shift instead*.
- **Devices:** a device with an open shift shows it (with a link), and revoking it reminds you the shift stays open and how to close it.
- **Till favourites (Sales → Till favourites):** choose the products a branch's tills show first, as large tiles on a **Favourites** tab, in the order you set (up to 48): add by name, SKU or barcode, move up or down, take off. A branch manager sets their own branch's (the permission to change till settings). Free.
- **Each branch's own brand** (owner, 2026-11-29): **Setup → Branding → Brand for** a branch sets its trading name, logo, dark logo, icon, colours and receipt logo; each falls back to its industry's, then the company's (inherited logos are shown faded). Used on that branch's tills and receipts, documents, online shop and customer messages, and in the back office when the branch is chosen.
- **Customer screen for the till** (owner, 2026-11-29; free): a second monitor or a POS terminal's rear screen shows the branch's logo and name, each item as it is rung up, the total, what was paid (handed over) and the change, then *Thank you!*, and a welcome between sales. Desktop till: **⚙ Settings → Customer screen** (on at start, which screen, *Show it now*), full screen on that monitor. Browser till: *Open the customer screen* (placed on the other screen where Chrome/Edge allow it). Works offline; no sign-in.
- **Customer screen: promotion slides and the mobile money QR code** (owner, 2026-11-29; free). **Sales → Customer screen** (every branch or one branch): up to 12 slides with captions, shown or hidden, in order, crossfading between sales with the shop's logo and name; and the merchant QR code (MTN MoMo, Telecel Cash, AT, GhQR) with its caption, shown large with the amount to pay when the cashier chooses mobile money. Pictures are cleaned and resized on upload; tills receive them at start and keep copies for offline; branch servers receive them like the brand images.
- **Pole display on the desktop till** (owner, 2026-11-29; free): a 2-line × 20 character customer display on a serial or USB-serial port (Epson/CD5220 command set). It shows the item just rung up and the total, then what is still to pay or what was paid and the change, then the change and *Thank you!*, and the shop's name between sales; amounts as GHS. Set in **⚙ Settings → Pole display (2 lines)** with a **Test** button.
### Changed
- **The build's security audit** now runs through `npm run audit`. It still stops the build on any serious advisory, except one listed with its reason and an end date. The first such waiver is a flaw in a build-only tool that has no fixed release yet (picomatch, until 31 December 2026); nothing in the till or the browser is affected.
- **Approve** is no longer offered on an order you made yourself (it was refused anyway: someone else approves it).
- **GRA E-VAT reports follow branch scope:** an accountant for one branch sees that branch's reports only (the current screen showed every branch's).
- **Controlled-drug register:** lists only the stores of branches with pharmacy on (new and current screens), so a company with a grocery or restaurant branch no longer opens it on a store where controlled medicines never move.
- **Back-office returns lists only the branches where the person enters or approves returns** (the current page showed every branch to anyone who may do either anywhere).
- **Release credit hold is not offered to the person who entered the order** (the rule already refused it; the button no longer appears for them).
- **New waybill offers only the documents of branches where the person may make that waybill** (the current form listed every branch's recent documents).
- **What to order opens on the store My day's "Low stock" points at.**
- **Everything the server sends now opens the new back office (part 42).** Notifications (approvals, CRM, sensors, purchasing, the service desk, maintenance, payments, health, pharmacy), Home and To-do tiles, report links, the menu, search and Quick create, go-live steps and the links on the rebuilt pages lead to the new pages. Your favourites, home page, Home tiles and links in notifications you already have were moved to the new addresses. After signing in, a home page of Today or a favourite now opens the new page (it opened the old one inside the new look).
- **The classic back office is switched off (part 43).** The new back office is the only one: any old address, bookmark or shortcut (`/admin/…`, or `/office/a/…`) opens the same page in the new look, and the server's own address (`/`) opens it too. The *Classic version* links, the classic look choice and the user-menu switch are gone. Installers print the new address.
- **Notifications bell in the new look:** the unread count (fresh every half minute), the latest notifications (one opens its page and is marked read), *Mark all read* and *Clear*.
- **Industry switch in the new look:** people who cover several industries, or the whole company, choose *All industries* or one industry at the top; every screen then shows only that industry.
- **A server not licensed yet opens the licence page first** in the new look, as the classic one did.
- **`erp:page-timings` times the new back office:** every page's data (and, with `--deep`, the first record of each list), each call rolled back on its own; `--errors` lists only the calls that failed.
- **Home is now the Business Portal, and its Tiles are the Action Centre** (page title, house icon, side menu "Portal", search, My profile, the guide). Searching *home*, *dashboard* or *portal* finds it.
- **The save bar at the foot of every form sits flush with the bottom of the window** (it hung above it with the form showing underneath), edge to edge, on 31 forms; the Settings bar at the top likewise.
- **Unsaved work is not lost by accident:** leaving a form with unsaved changes (the menu, a link, Back) asks *Save and leave*, *Leave without saving* or *Stay*; closing the tab or reloading gets the browser's warning. The save bar says *Unsaved changes* and **Ctrl+S** saves.
- **The menu shows where you are on every page:** pages opened from another page (Departments, Tax and SSNIT rules, Kinds of asset) light their area; the house lights only on the Business Portal.
- **Phones always get the side menu** (the top menu's areas overlapped); its panels and the top row fit the screen.
- **Forms finish in one go** (owner, 2026-11-28: the stock adjustment page had no button to post). Stock adjustment: **Save draft** and **Save and post** (asks first), or **Save and submit for approval** above the approval limit; transfer: **Save and dispatch** (asks first); purchase order: **Save and submit for approval**. When the next step cannot be done, the draft is kept and its page says why. Greyed-out save buttons say what is missing ("Choose the warehouse.", or "Fill in the boxes marked *"). Ctrl+S saves only the draft.
- **The back link (← Stock adjustments, ← Till shifts…) is one shared piece, at the top left of every page** (76 pages); a sweep of 182 pages and 41 record pages found every one at the left.
- **Esc closes every till window** (Drawer, the camera scan, repairs, alterations, bookings, appointments, today's route, the slip, store credit issued, moving a table, manager and supervisor approvals), as Back or Cancel does; the innermost window only. It is on the teller card.
- **The till in the new look, part 1: the selling screen.** Product tiles beside the cart (the categories as tabs, each product a large tile with its price; tap to add), a cart filling the screen with a large total and a large **Pay** button in the company's colour. Typing or scanning shows the search list as before. Till **Settings → Selling screen** keeps the plain search list instead. Free.
- **Every till screen takes the new colours** (Fluent UI, the company's colour on Pay and the main buttons, readable in light and dark with the same contrast rules as the back office); their layouts follow in the next parts.
- **The till in the new look, part 2: payment and receipt.** The payment window shows the amount due large in the company's colour, the ways to pay as large tiles with icons (cash, mobile money, card, account, points, gift card, store credit) and the quick cash amounts as large buttons. The receipt screen shows the receipt as it prints on the left and *Sale complete* on the right: the total, the **change to give** in large figures, **New sale** first (focused: Enter starts the next customer), then print and send.
- **The till in the new look, part 3: drawer and closing the shift.** The Drawer window's actions are large tiles with icons and its fields sit in two columns; *Close shift* is wide enough for the cash count and the mobile money / card / voucher / coupon checks side by side, with its buttons kept at the bottom.
- **The till in the new look, part 4: returns and the customer.** The customer chosen for a sale (and *Customer (F4)*) is at the top of the cart instead of the top row, which no longer wraps onto two lines when a customer is chosen. The Return window shows the refund in large figures, with the items full width. Approval windows follow the new colours.
- **The till in the new look, part 5a: sign-in.** The sign-in screen shows the company on one side in its colour (logo, branch and till, time and date, from what the till kept from its last start, so offline too) beside the sign-in card with the PIN keypad. Readable in light and dark (WCAG AA).
- **The till in the new look, part 5b: the industry screens.** A fashion style is one tile, named after the style; pressing it opens the size-and-colour grid. Products the till adds by itself (a restaurant's service charge, the alteration charge) are no longer tiles. The prescription window's fields sit in two even columns. The other industry windows (tables and bills, bookings, deliveries, repairs and serial numbers, appointments and passes, the van's route, the handheld) keep their layouts and have the new colours.
- **Staff training guides follow the new back office:** menu paths and button names checked against the real menu (e.g. *Finance → Expense claims*, *Sales → Till sales*, *Finance → Bank & cash* for reconciling, *Insights → Insights* tabs, *Set till PIN*, *Add a user*, *Register a device*, *New purchase request*), the Business Portal, the industry and branch picker, search (Ctrl+K) and the unsaved-changes question. The installation guide and admin manual got the same button names, and the admin manual opens `/office`.
- **The installation guide and the training guides follow the new back office:** every menu path is written as the new menu shows it (*Tab → Page*, e.g. **Setup → Devices**; industry pages keep their industry: **Industries → Pharmacy → NHIS claims**), and the pictures are retaken from the new screens, with new ones for **Setup → Possible duplicates** and **Sales → Till favourites** and a real error in the import check. A new section (9.6a) explains the till's tiles and favourites.
- **The app's own messages, hints and notes name the new menu too** (e.g. "Unknown unit … (Stock → Units of measure)", "Post to the accounts first (Finance → Journals → Post now)").
- **Desktop till 0.31.0:** the customer screen on a second monitor or rear screen, and the 2-line pole display. Install it on each Windows till PC over 0.30.x (settings, server address and unsent sales are kept).
- **The new back office has its own menu** (removing the classic back office, part 1 of 6): its tabs, sections, page order, icons, counts and "+ New" list now come from its own list of pages instead of the classic panel's navigation. Each person sees exactly the same menu as before; a test compares the two for eleven kinds of staff.
- The house icon of the new back office always goes to its own Home.
- **Shared helpers moved out of the classic back office** (removing the classic back office, part 2 of 6): who is signed in and what they may do, money and finance lists, stock lookups and quantities, CRM, service desk and project rights, the duplicate check when adding, initials pictures and the company's brand now live in `App\Support` and are used from there by the new back office, printouts and the domain. Nothing changes on screen.
- **The classic back office's screens are gone** (removing the classic back office, part 4 of 6). Everything they did around each page is now in the new back office:
  - the notices across the top: the licence, the practice company, support connected, and the owner still doing IT's work;
  - "Powered by" at the bottom, now also on the sign-in page;
  - **Report a problem** (under your name), with a pasted or chosen picture and *Let SyncLytics support connect*;
  - the calculator;
  - the connection notices: *Could not reach the server*, *No answer from the server* and *Connected again*;
  - the progress of long work such as imports;
  - the ZionEX loader while the back office opens.
- **The search box has its own search.** Each person finds the same records as before. A short number (*00*, *100%*) no longer empties the search for people who may see customers.
- An old link or bookmark to a classic page still opens its page in the new back office.
- Nothing changes for staff:
  - Authenticator apps, recovery codes and passkeys already set up keep working; nobody has to set them up again.
  - Notices on the bell look and work as before, old ones included.
  - IT and SyncLytics support are still signed out after 15 minutes without a click or key.
- **The new back office has its own report figures** (removing the classic back office, part 3 of 6, second half): stock losses, slow stock, batches and near-expiry markdowns, scale items, fashion styles, production planning, restaurant tips and voids, the temperature log, the estimated-costs line and the licence page's usage now come from the new back office's own code. The figures are the same as before; the old pages use the same code until they are removed.
- The Home's "to approve" counts link straight to the new back office's lists.
- **The new back office has its own page rules** (removing the classic back office, part 3 of 6): who may open each page, add, change or delete a record, whether the page is in the menu, its count, and which records it lists, for all 189 pages the new back office uses. Each person gets exactly the same answers as before; a test compares every page for fourteen kinds of staff.
- The integration cards (Setup → Integrations) link to the new back office's pages through its own menu.
### Fixed
- **"The lock file is not up to date" warning during the server install** (seen while installing on a client server). The library list's checksum was not refreshed after the phone-notification library was added; no library version changed. CI now checks it on every change.
- **"Too many changes in a minute" on the favourite star** while using the new back office. Every request limit on the site shared one counter per person (or per address), so the new back office's own calls used up the star's allowance. For the same reason, adding many items to an online cart counted against checking out. Each limit now counts on its own.
- **Ubuntu updates keep the internet name.** An update run without `--domain` now keeps the internet name (and the certificate email) of the last install. Before, it switched the site to the server's own address, and browsers showed "This site can't provide a secure connection" (ERR_SSL_PROTOCOL_ERROR) until the update was run again with `--domain`. `--no-domain` moves a server back to its network address on purpose.
- **Patient details** can be saved by a pharmacist given the role at one branch. Before, only a company-wide pharmacist could; the others saw the button and were refused.
- **Reorder levels → Own figure** no longer fails for a product bought in packs. Quantities stored with six decimals (unit sizes such as 24.000000) are now shown as "24" everywhere instead of stopping the page.
- **Opening `/office` (or `/pos`) without the final slash** no longer ends in "redirected you too many times". The address now goes to `/office/` (and `/pos/`) as intended; signing in from the new back office also comes back to the right page.
- **Dev preview: /office and /pos addresses opened directly gave "Not Found"** (typed, reloaded or bookmarked on port 8010). Developer machines only; installed servers were never affected.
- **A till no longer waits for ever on "Starting the till…".** The product-list download has a time limit (two minutes); when it runs out, a till with a saved product list opens with it and fetches the changes later. If start-up still takes longer than two and a half minutes, the till says which step it is on, with Try again.
- **An IT Admin's "Give a branch" was lost.** The screen said it was sent for approval, but the request was rolled back with the change and never reached the owner. It is now kept as one request ("Limit company-wide access"), and approving it gives the branch and takes the company-wide access away together.
- **Staff cards listed people from every company on the server** (for example a practice company's staff). It now lists this company's people only.
- **An update stopped at step 1 with "File has unexpected size … Mirror sync in progress?" from packages.sury.org.** PHP's package source publishes about every hour, and its network then serves a new package list with the old index for up to an hour. When only that source fails and PHP is already installed, the installer now says so and carries on with the PHP the server has; a first install still waits for it.
- **The Ubuntu installer stopped at step 1 with "Repository … ondrej/php … changed its 'Label' value".** The Launchpad PHP PPA is frozen and renamed, and apt refuses it. The installer now takes PHP from packages.sury.org (the maintainer's own signed source) and removes the old PPA from servers installed earlier; the PHP packages keep their names, so nothing is removed or downgraded. Reading the package sources is now tried up to four times, because a source updating its mirrors briefly answers "Mirror sync in progress?". Re-run the installer as usual.
- **Opening an NHIS claim with sales on it stopped with an error in the current back office.** The list of its sales asked for each sale's customer, which sales did not offer; it now shows the patient as intended.
- **Windows servers: phone notifications (till requests) could not be turned on or sent.** PHP on Windows comes without an OpenSSL configuration, and without one it cannot make the keys notifications need ("Unable to create the key"). The notification key is now made with a configuration file shipped with the server, and the Windows installer points PHP at that file (`OPENSSL_CONF`) so each notification can be sent. Linux and Docker were not affected.
- **Bank reconciliation: "Recent matches" are truly newest first.** Matches made in the same second (an automatic match, a posted bank charge and "matched earlier" done one after another) could be listed in any order, so the top one was not always the last made. They now keep the order they were made in, on both the current and the new page. This also ends an intermittent failure of the banking test.
- **"What it did" on a computer now shows only that computer's activity** in the audit log (the filter was dropped).
- Choosing an industry hid **Export to QuickBooks / Xero / Sage** from the owner (since the industry box): pages that need company-wide rights now depend on the person's rights, not on the place being looked at.
- An audit log entry whose change held a list inside a list (saved preferences, e.g. the Business Portal layout or the recent places) did not open: "Array to string conversion". Such values are now written out in words.
- **Whole numbers kept their zeros on the rebuilt Maintenance, Projects, Restaurant and Sensors pages:** a value such as 30 minutes showed as 3 wherever it was stored without decimals.
- On a laptop-sized window (1280 wide) the search box covered the **Create** button since the industry box was added.
- The Favourites hint on the Business Portal still spoke of the classic back office.
- **Recent pages and Home's "Opened lately" now list the rebuilt pages too.** They listed only pages still on the current look, so they would have stayed empty now that every page is rebuilt.
- **A used-up list of recovery codes no longer gives an error:** typing a recovery code when all of them have been used now says it is not right (at sign-in and on My profile).
- **Words in the company's colour are readable in dark and light,** whatever colour the company chose: reminders, links, figures and labels were grey-blue on dark grey with a dark brand colour (and pale on white with a pale one). They now always reach the WCAG AA contrast for text (4.5:1).
- **Buttons filled with the company's colour stand out** (Create, Save, selected items): with a dark brand colour in dark mode they almost disappeared. They now reach 3:1 against the page, with white or black text on them, whichever reads.
- **A shift on a cash-control vault can be closed from the back office** (it could not be closed anywhere once its till was gone). The count is blind; the manager's count stands for the teller's and the cashier receives the vault as usual.
- **Till payment window: every way to pay fits the screen** (owner, 2026-11-28: only cash was laid out right). The window keeps one height; the amount due stays at the top, the ways to pay scroll, *Back to cart* and *Add …* stay at the bottom. Every till window now scrolls inside itself with its bottom buttons in view, and the till's corner buttons (theme, Report a problem, Connected) no longer sit on top of a window.
- **Back office:** the back link at the top of a page (e.g. *Till shifts* on a shift) sits on the left instead of the middle; a second line in a number column (the takings under the sales count on *Till shifts*) lines up with the column; a revoked device shows no health (it showed "OK"); a till's health report counts as the till being seen, so *Last seen* no longer reads older than *Health*.
- **Receipts printed by the desktop till now look like the receipt on screen** (owner's photos, 2026-11-28). With a receipt printer chosen, the desktop till prints silently in printer text; that layout had its own simpler form, and on some printers every amount printed on the line below its label and a long shop name broke in the middle of a word. It now follows the screen receipt: SN · Item · Qty · Price · Total with *Amounts in GH₵*, names wrapping in their column, the change and the taxes beside their labels; each line leaves one character spare; a long shop name is printed whole in bold.
- On a short form the save bar sat half-way up the window; it is now at the bottom.
- The selling screen's panels stopped half-way down the screen, leaving the lower half empty.
- **A scan made while the cursor was not in a box could be missed on a slow or busy till:** the till now times each key from when it was pressed, not from when the screen got round to it, and allows up to 50 ms between a scanner's keys (a person types far slower).
- **Ask for access is back** (lost when the old back office was switched off): when a page, or part of it, is refused, a notice says so and offers **Ask for access** with an optional note; the people who give roles are told on the bell, and the request is in the audit log.
- **The red count on the To-do icon and the bell shows whole** (owner, 2026-11-29: it was cut). Fluent's buttons hide what passes their edge, and the badge sits over the icon's corner; both buttons now let it show. Measured in both looks (tabs and side menu), on a wide screen and a phone, with "99+": no badge is clipped.
- **The back office shows the chosen branch's or industry's name** beside its logo: the trading name, else the legal entity it trades as (as the old back office did), else the group's name for all industries. Before, the new back office showed the group's name whatever was chosen.
- Till **⚙ Settings**: changing only the *Selling screen* now saves (it said *Nothing has changed*).
- **Product pickers follow the industry you are looking at** in the new back office: batches, cost runs, price-list export, pricing rules, promotions, reorder levels, recipe ingredients, production planning, serial-number products, restaurant extras, stock requests and the service pickers of maintenance and projects. Someone looking at one industry no longer finds another industry's products there (shared products still show everywhere), as in the old back office.
### Security
- **An HIV result never prints on the receipt** (only "HIV test done"), even when a till sends one, and is kept out of the audit log: only people who may see patients see it, on Health checks. A wound dressing's details stay in the patient's record, not on the receipt.
- **The new back office now asks for two-factor sign-in like the classic one.** Someone whose account needs it, and has none set up, is sent to set it up before using the new back office (a passkey sign-in counts, as before). Until now this was checked only on the classic pages.
- **Filament 5.12.3** (was 5.9.0): advisories published 2026-11-28 (mounted action authorization bypass, hidden pivot attributes exposed, and others in filament/actions, forms, tables, support). The back office's text column follows its new method signatures; calling a table method straight from the browser is now refused (the page's own button does it).
- **cross-spawn 7.1.2** (was 7.0.6, a build-tool dependency of the till): GHSA-ghv9-86vm-4v8m (command injection on Windows).
- **Laravel 13.45.0** (was 13.42.0): advisory GHSA-cq3g-fj94-c8p3 (2026-12-03), where empty array keys could get past validation. Same version line, nothing else changes.
- **A switched-off account stayed in the new back office until it signed out.** The new back office checked at sign-in only whether an account may use it. When the company switched the SyncLytics support account off, an open support session kept working, and so did the open session of an account switched off. The classic back office checked on every request. Now the new back office does too: the next click signs such an account out and opens the sign-in page.
- **Laravel updated to 13.45** (security advisory GHSA-cq3g-fj94-c8p3), as in the idle sign-out change.
- **IT and SyncLytics support stayed signed in to the new back office however long it was left alone.** The 15-minute idle sign-out only ran on the classic back office, which is switched off. Now the new back office signs them out after 15 minutes without a click or key, in every open tab. The page refreshing itself does not count as use. A page opened later goes to the sign-in page.
- **Computers were no longer recorded.** Each browser's lasting ID (Setup → Computers, the computer in the audit log) was only given out by the classic back office. The new back office and its sign-in page give it out again.
- **Laravel updated to 13.45** (security advisory GHSA-cq3g-fj94-c8p3, empty array key validation bypass).
### Removed
- The **/vendor** licence screens on SyncLytics' licence server (owner 2026-12-03): the SES Licensing app does that work. The licence server keeps the printouts and the app's sync. PCs for the app are added and stopped with `php artisan license:sync-device`.
- The classic dashboard's panels. The new back office's Home has its own.
- **The last of the classic back office is gone** (removing the classic back office, part 5 of 6): its sign-in page, profile, setup wizard, *Confirm it's you* page and licence page. The new back office has had its own of each since release 1, and signing in has gone there for everyone. Old links to the classic pages still open their new pages.
- **The classic back office's software is gone** (removing the classic back office, part 6 of 6): the server no longer installs Filament or Livewire, and 20 fewer packages are downloaded with each install and update. Nothing changes for staff: the back office at `/office` has done all the work since release 1.
- Installing and updating no longer run `php artisan filament:optimize`. Anyone updating by hand from an older copy of the guide leaves that line out (Chapter 12 says so).
### Checked
- **The till reads well in dark and light with the company's colour:** the automated WCAG 2.2 AA check now runs every main till screen (sign-in, sale, payment, receipt, drawer, till settings) in both, with the brand on. All pass: the till's own colours do not depend on the brand (it is only the thin line at the top).
### Added
- **A manager approves till actions from their phone** (owner request). Wherever the till needs a supervisor or manager (a return, a discount or price change, opening the drawer without a sale, a cash drop or pay-out, a restaurant void or refund), the cashier can press **Ask a manager**. Everyone allowed to approve it gets a notification on the bell and on their phone. They see the items, the amount and the reason, then approve (after confirming it is them) or decline with a reason. The till carries on by itself. A manager at the till can still approve there, now by **scanning their staff card** and typing their PIN. Requests lapse after 10 minutes; an approval works once, for that till, cashier and amount. All requests and answers are under **Sales → Till requests** and in the audit log.
- **Phone notifications** for the back office: **Sales → Till requests → Turn on notifications**, once per phone or computer. They arrive even when the back office is closed. Each person can switch them off per kind under Profile → Notifications.
- **Removing items from a sale can need a supervisor** (System → Settings → Tills and cash; off by default): taking items off, lowering a quantity before payment, or cancelling the sale, above an amount you choose.
- **The new back office, first part** (owner decision: a Windows-style app in React and Microsoft's Fluent UI, replacing today's screens step by step). At `/office/`:
  - the company's colours and logo;
  - two ways to show the menu: **across the top** (the default) or a **slim side menu** with Create at the top, chosen per person;
  - one search box (Ctrl+K) for pages and records;
  - **Create** for anything the person may add;
  - light or dark as the person chose.
- **Home, Recent and Favourites as icons at the start of the menu** (owner request), in both looks:
  - the clock lists the pages opened lately;
  - the star lists your favourite pages and adds or removes the page on screen; it is filled when that page is a favourite. It uses the same favourites as the classic back office.
- **A new Home**, after the owner's NetSuite-style template, with every panel:
  - **Reminders:** what waits for you, the urgent ones big;
  - **Tiles:** big coloured shortcuts, chosen under Personalize;
  - **Key performance indicators:** cards with a trend line, and the table of this period against the period before, with the change;
  - **KPI meter:** a dial for the figure you pick;
  - **Top 15 items by quantity sold:** donut, bars or table, for its own period;
  - **Monthly trend:** sales and buying over 12 months as columns, lines or a table, with a 3-month average;
  - **Shortcuts:** favourites, quick add, pages opened lately.
  **Viewing** sets the period, **Personalize** the panels and tiles, **Layout** two or three columns. Panels are dragged by their handle (or moved from their ⋯ menu); each person's arrangement is kept.
- The menu is exactly the current back office's for that person (permissions, modules, licence). Pages not yet rebuilt open inside the frame without their own menus, and the address bar, Back and bookmarks follow them. Signed out, it signs you in and brings you back. **Classic back office** goes back.
- **To-do in the new back office:** everything waiting for your decision, item by item, on one page (`/office/todo`), with its count on the menu (in the side menu just under Create, as in the owner's template).
  - **Till requests** come first and are approved or declined right there: Approve asks you to confirm it is you, inside the page; Decline asks why, and the cashier sees it.
  - Then purchase orders, stock adjustments, returns, direct purchases, cost runs, expense claims, leave, prices to review, access requests, the review queue and timesheets. Each item shows its number, who asked, the amount and how long it has waited, and opens its page to decide.
  - It refreshes by itself.
- **Staff card generator** (owner request). **People & access → Staff cards**:
  - Tick the people, press **Print new cards**, and the cards print straight away: on an A4 sheet (10 cards with cut lines) or on a PVC card printer (one card per page).
  - Each card has the company colour and logo, the person's photo or initials, name, role and branch, and a **barcode** (Code 128) that every till scanner reads, laser or camera.
  - The print page works once; card codes are never kept.
  - **Card lost: stop it** stops cards at once.
- **A staff card alone can sign in at the till** (System → Settings → Tills and cash; off by default). When on, scanning the card signs the person in without the PIN, offline too where the till already has their sign-in. Approvals always need the PIN or a manager's yes.
### Changed
- **Signing in opens the new back office** (owner decision for release 1): the new Home, or your own home page (Today, a favourite) inside it. A page you were going to (for example from a notification) still opens. **Classic back office** under your name goes back; **New back office** in the classic one's menu comes back.
### Fixed
- **Scanning a staff card on the till's sign-in screen:** the box switched to "Staff card scanned" as soon as the card's first characters arrived, so the rest of the code and the scanner's Enter may have been lost. Now the card is taken whole, then the PIN is asked for.
### Added
- **IT and support activity for the owner** (owner decision: "Owner sees all IT activity"). **People & access → IT and support activity** lists everything IT Admin and SyncLytics support did, and every technical change by anyone (users, access and access requests, roles, devices and computers, settings, sync, remote sessions, API keys, modules, backups, licence, sign-in security), newest first, in plain words with who, what, the details and the computer. Filters: who (IT and support only, or support only) and when (last 7, 30 or 90 days, or all). A row opens the full audit record. The menu shows how many in the last 7 days. Read-only.
- **"Confirm it's you" before money leaves** (owner decision, limit GH₵ 3,000). Paying a supplier, an expense claim, wages or a staff loan, moving money between accounts, or a credit note for returned goods above the limit asks the person at the screen to confirm it is them: authenticator code, passkey, a code sent by WhatsApp or e-mail, or (with none of these) their password. Writing off what a customer owes and new bank or MoMo details for a supplier or a member of staff always ask. A confirmation lasts 5 minutes. The limit is under Settings → Security; changing it asks too. A branch banking its cash takings, the API, the server and the tills are not affected.
### Changed
- **Release notes no longer collide between changes** (owner request: the notes and the guide clashed whenever two changes were open). Each change adds its own note files (`changes/`, `docs/state/`, `docs/decisions/`) instead of editing the same lines of the changelog and the state and decision logs; `npm run notes` folds them in before a release. The installation guide PDF is built from its chapters on each computer (`npm run manual`) and no longer kept in git.
### Fixed
- **Some list filters did nothing, and Customers → *Owes money* broke the customer list.** The audit log's *Computer* and *Sign-ins* filters, Sales *Today*, Customers *On credit*, Shifts, Products, Invoices *Overdue*, MoMo charges and the support screens' filters were ignored. They now filter as labelled.
### Fixed
- **Sales made below zero are costed when stock comes in** (found while loading SUPBOG's opening stock). A product sold before any stock with a cost was in went out at no cost, so cost of sales was too low and the books kept the value of goods already sold. When stock with a cost comes in (opening, delivery, direct purchase, transfer), the oversold quantity is costed at that cost: cost of sales rises and the stock value falls by the same amount; quantity and average cost stay. A cost run does not add them again. From this update on (earlier cases unchanged); free for every client.
- **Till sales refused because the shift was opened twice** (owner report: 146 sales on one SUPBOG till, "The shift for this offline sale was not received"). On a slow line, pressing **Open shift** again started a second shift seconds after the first: the server accepted the first, the till sold under the second, and everything in it was refused. The button now greys while the shift opens and the till opens one shift at a time (the same for **Close shift**). The server treats a second open by the same person on the same till within 10 minutes as the same shift, so **Retry refused** brings those sales in; sales that arrive after that shift was counted are listed for review.
- **Desktop till 0.30.6: the cash drawer opens after cash on a new install** (it started unticked, so the drawer stayed shut until someone ticked it; the web till opens it through the printer driver).
### Changed
- **Opening stock after selling has started** (owner request: SUPBOG counted before its first sale but loaded the count later; some products were sold below zero). Products that have only been sold or returned at the till still take their opening balance; stock on hand becomes the count less what was sold since. Products already received, adjusted or moved are still refused. A row with no cost takes the product's cost in ZionEX (average cost, else its supplier's last price).
### Changed
- **Sign-in protection** (owner decision). The owner, IT Admin and SyncLytics support always need a second step, whatever the company rule. IT and support sign in with the authenticator app or a passkey (not a code by message) and are signed out after 15 minutes without a click or key. The owner and IT are told, on the bell and by e-mail, when their account signs in on a new computer or phone, with **This wasn't me**: it signs the account out everywhere and (unless unticked) locks it until SyncLytics support calls; support is told at once.
### Security
- **Laravel 13.42.0** (from 13.34.0) and its supporting libraries: fixes advisory GHSA-63hm-g96r-2m2q (output injection in concurrent tasks).
### Changed
- **IT Admin asks; the owner or SyncLytics support approves** (owner decision). New users, new sign-in details or level, giving access, role changes, till PINs and two-step resets by IT Admin wait under **People & access → Access requests** (and on *My approvals*); the owner and support are notified, approve or turn down with a reason, and the change is made in the approver's name. Unanswered requests lapse after 72 hours. Taking access away happens at once. SyncLytics support changes access directly and the owner is told each time. Passwords and PINs in requests are stored only as hashes.
### Fixed
- **Clearing the test trading before go-live sometimes stopped** with "Nothing was cleared" (found by a test that failed about one run in four). Payments were looked up through whichever link the database listed first; through the mobile money link they were not found, stayed behind, and the sales could not be removed. They are now always found through their sale.
### Changed
- **The Owner runs the business; IT Admin and SyncLytics support do the technical side** (owner request: the system stays safe even if someone gets the owner's computer or password). The Owner role keeps every business permission and sees all users and their access, but no longer adds users, changes roles, enrols devices, changes technical settings, runs sync or controls devices remotely. This happens by itself in each company as soon as the SyncLytics support account or an IT Admin exists; until then the owner keeps it and a banner asks to hand it over. An owner's account cannot also hold IT Admin (and the other way round), and the last IT administrator cannot be removed. Settings are split: business ones by the owner (new permission *Change business settings*), technical ones by IT; *The SyncLytics support account may sign in* and *Remote connections* by SyncLytics support only. API keys and webhooks are now technical.
### Fixed
- **A stalled connection no longer freezes a form** (owner report: a direct purchase stuck at 5 lines; reloading worked but lost what was typed). A request that went out and got no answer held every later one on the page, so buttons stayed grey with no message. After a minute without an answer the page now stops waiting, keeps what was typed and says *No answer from the server*; work that reports its progress (imports, bulk changes) is never cut off while it reports. On every back-office page.
### Fixed
- **Direct purchases' selling prices were undone by the pricing rules** (owner report: Cytotec set to 10.00 a tablet, back to 5.00). The rules looked again at the same delivery's cost, suggested cost × 1.40, and approving the suggestions put the old figures back (a rule set to raise prices by itself would even have raised a lower price without asking). A price set on purpose (product form, price file, a direct purchase's new price) now stands until a newer delivery brings a new cost. The update puts back, once, every direct purchase price a rule undid from that purchase's own delivery (recorded in the audit log as *price restored*), and dismisses suggestions that would undo a price set by hand.
### Fixed
- **What to order** lists products by name (2 before 10). Before, the order came from the database and could change between visits, so a product could move to another page.
### Changed
- **A direct purchase waiting for approval can be corrected** (owner request: a mistake found when posting meant typing it all again). The person who entered or sent it, or an approver for the store, presses **Edit**, corrects it and saves; it stays waiting for approval, and the audit log records the correction. Posted and cancelled purchases stay locked.
### Changed
- **Price managers for a branch or an industry price their own industry** (owner request: a Price Manager for the supermarket branch could not see the price screens). They work on their industry's product prices, own price lists, pricing rules and prices to review. Company price lists, the default list and tax set-up still need the permission for the whole company.
- **Plain words instead of technical names:** role limits read *Approves orders up to GH₵ 20,000 · Gives discounts up to 25%* (not *po_approve_minor: 2000000*), and are entered in cedis and percent. The audit log shows actions, records, where from, and changes in words (*Price: GH₵ 4.00 → GH₵ 5.00*, *Yes/No*).
### Changed
- **Receipts:** the software maker's number and website are one line (*024 563 6889 · synclyticsenterprisesystems.com*) just above *ZionEX Suite · Powered by SES Labs*; no *Software by SyncLytics*. On the till's receipt, the receipt printer, the server's printed receipt and printed documents.
- **Menus grouped:** related pages sit together under small headings inside each menu section (Sales: Till, Orders & invoices, Returns, Customers; Purchasing, Stock, Pricing & tax, Finance and System likewise). A tab with one section shows its groups as columns. Same in the side-menu look.
- **The top bar is pinned too:** the bar with search, industry and your name now stays at the top with the menu band under it (the band used to slide over it).
### Fixed
- **The page flickered while scrolling** on pages a little taller than the window: the title banner turned slim, the browser shifted the scroll to make up for the lost height, and the banner switched back. The lost height now stays as space under the slim banner, so nothing moves.
- **A cost run for chosen products showed nothing to do** when those products already had a cost (it only fills in missing costs unless told otherwise). The preview now says so, and **Replace their costs too** works the run out again replacing them.
### Fixed
- **Print preview and Print copy still did nothing in ZionEX Suite 1.0.7.** The app's link-opening plugin caught every click on a link that opens a new tab and tried to send it to the normal browser, which is not allowed for the server's own pages, so the click was lost before the app's new-window rule saw it. ZionEX Suite 1.0.8 turns that off: the server's pages (print previews, printouts, statements, invoices) open in the same window, where Print works, and their **Back** button returns to where you were; other sites still open in the normal browser. ZionEX Till 0.30.5 does the same. Tested by driving the real app, not only a browser.
### Fixed
- **Archive did nothing:** the Archive button inside the dialog was a copy of the row's button, so pressing it only opened the dialog again. The dialog now has its own **Archive** button, on every list.
- **Print preview, Print copy and other links that open a new window did nothing in the desktop apps:** Windows' web view drops such links unless the app says what to do. ZionEX Suite 1.0.7 and ZionEX Till 0.30.4 open the server's own pages (print previews, printouts, statements, invoices, certificates) in a window of their own, where Print works; other sites open in the normal browser (Suite) or not at all (Till). In a web browser these always worked.
### Changed
- **Every industry on its own** (owner request: the supermarket's categories and users showed in the pharmacy). Customers, suppliers, categories, brands, promotions, styles, choice groups and campaigns now belong to an industry; suppliers, categories, brands and promotions can be shared on purpose. Every back-office list, pick list, import and till sees only the industries in view. The users list shows an industry's own staff, with company-wide people only under *All industries*. Branch-based lists that ignored the industry (CRM, projects, tickets, maintenance, supplier bills and payments, direct purchases, landed costs, stock movements, office returns, fixed assets, money transfers, service passes, work centres, sales channels, routes), lists that follow a product, customer or supplier, and journal entries now follow it too. Existing records were sorted by use: categories and brands used by both industries were copied, one per industry.
### Added
- **Archive everywhere** (owner request): devices (once revoked), stores and vans, tills, bins, products, categories, price lists, pricing rules, promotions, styles, users, employees (once they have left), departments, roles, customers, suppliers, accounts, bank accounts, tax rates, tables, kitchen stations, choice groups, membership plans, messages, sales channels, routes, work centres, equipment, sensors and CRM stages can be archived and restored, as branches, industries and legal entities can. Each needs a reason and refuses, saying what to do first, while still in use. An archived record leaves the lists people choose from and the tills, while its history stays. The *Active* / *In use* switches are replaced by Archive; switches with their own meaning (*For sale*, *Running*, *Offered*) stay. Records already switched off are shown as archived.
### Changed
- **Tills and receipts say only what tellers and customers need** (owner request). Nothing on a receipt, drawer slip or printed document says how the sale reached the server, and the licence reference no longer prints on them: it stays hidden in the company name, so a copy can still be traced. On till screens, connection messages are plain (*No network — selling continues*), without "server", queue figures, error codes or the audit log. A licence warning shows on the till only when selling is blocked (*This till cannot take sales right now. Tell your manager.*); everything else stays in the back office. Sending a digital receipt is simply not offered until an offline sale has been sent. The technical reason for a connection problem shows only on the set-up screen, where an administrator enrols the till.
### Fixed
- **A new desktop till could not enrol ("Cannot reach the server") although its internet worked.** The till sends the computer's name with each request; a name with a character a request header cannot carry (such as *’*) stopped every request before it left. The name is now sent in plain ASCII and arrives unchanged. The till also no longer needs a recent WebView2 (Windows' built-in web engine, which the desktop till runs on and which can be years old on a PC whose updates are off): its request time limit used a feature older versions lack, and every request failed the same way. *Cannot reach the server* now adds the browser's own reason in brackets, so support can tell a network problem from anything else.
### Added
- **Archive industries, legal entities and branches** created by mistake, never used, or closed. An archived one leaves every list people choose from, while its history stays complete. A reason is required. Archiving refuses, saying what to do first, while it is still in use: a branch with stock, transfers on the way, open shifts or enrolled devices; an industry with branches in use; a legal entity with industries or branches, or the head office company. A branch's stores and tills are switched off with it, and **Restore** brings back exactly those. Archived branches do not count towards the licence. The lists show only those in use unless the filter asks for archived ones. The old *Active* / *In use* switches are replaced by Archive.
- **ZionEX loader:** the Modules mark coming together, as the one loading animation everywhere. It shows in the back office when a page takes more than half a second to open (never for downloads or quick pages), on the sign-in page, on the progress card, while the till starts and on its loading lists, and on the opening screens of ZionEX Till 0.30.3 and ZionEX Suite 1.0.6. It follows light and dark, and stands still for people who ask their device for less motion.
### Fixed
- **Progress card popping up during a background import** with other figures than the page and "About 2 s left. Please keep this page open". The card now shows only work the page is waiting on; a background import shows on its own page. The time left is worked out on the server, so every place shows the same figure. The page no longer repeats the file name and shows the percentage.
- **Side-menu look: lists squashed and the title bar pinned halfway down the page** (since the pinned list headings). The top-bar measurement took the side menu's whole height; it now counts only bars across the top. The profile page's sticky contents list and jump links follow the same measurement.
- **Desktop apps showing the old icon** on the desktop and taskbar: Windows kept it in its icon cache. The installers now refresh the cache (ZionEX Suite 1.0.5, ZionEX Till 0.30.2).
### Added
- **Layout check** (`npm run check:layout` in pos): signs in to the dev server and checks every look at desktop and laptop sizes for squashed lists, misplaced title bars, sideways scrolling and menus outside the window.
### Changed
- **New ZionEX artwork:** the Modules mark (a grid of modules like an ERP dashboard, the Z's diagonal in teal) and the name in Sora Bold, in navy and teal. New favicons, browser and home-screen icons, installer icons, and icons for ZionEX Till 0.30.1 and ZionEX Suite 1.0.4. One-colour versions for receipts and print. The brand guide is in `branding/README.md`.
### Added
- **Reconnect screen in ZionEX Suite (desktop 1.0.3):** when the server can't be reached (no network, server not answering, busy while restarting or updating), the app shows its own screen instead of Edge's error page. It says why, retries by itself, returns to the page the person was on, and after 5 minutes shows the support contact (the server's own: SyncLytics or a reseller). It never shows the server's address.
### Changed
- **Off-site backups are a paid add-on** for clients licensed from now on: copies to S3-compatible storage (AWS, Backblaze B2, Wasabi), Google Drive or another server by SFTP need `offsite_backup` on the licence. A folder (USB drive, second disk, network share) stays included. Cloud copies set up before this change keep working.
### Fixed
- **After a background check there was no way to import the file:** the result now has **Import this file** (or *Import, skipping the rows with errors*), which uses the copy already on the server. *Import history* has **Open** for checked files. When a background import or check finishes, the page shows a message, and the bell's notification has an **Open** button to the result.
### Fixed
- **Large imports cut off with "Something went wrong on the server":** files of more than 500 rows now run in the background on the server. The import page shows their progress, and a notification says when they are done. A web request was limited to a few minutes, while 2,467 products take longer to check and import.
- **Errors in the server log during an update** ("bootstrap/cache must be present", "Class view does not exist"): the Ubuntu installer now pauses the scheduled tasks while it replaces the code, waits for running ones (a background import included) to finish, and starts them again at the end, or if the update stops.
- **Progress card:** the time left shows seconds only under a minute (*About 3 min 20 s left*), and the card says so when the server stops reporting, instead of freezing on the last figure.
### Changed
- **The same barcode in each industry:** the pharmacy and the supermarket can each have their own product for an item both sell, with the pack's barcode. Tills, handhelds, stock files and supplier order files read a barcode in their own shop's industry. A barcode is still unique within an industry, and a shared product's barcode stays on that product alone. Moving a product to another industry takes its barcodes along, or is refused if one is already used there.
### Changed
- **Opening stock as a count sheet:** the opening stock file finds each product by SKU, barcode or exact name, so a new shop's list works before products have SKUs. Rows with no quantity (not counted) are skipped instead of refused.
### Changed
- **Codes given by the system:** branches (Pharmacy Osu → PHAOSU), stores (PHAOSU-W2), tills (T03), vans (V01), departments, price lists and tax groups (STAFF_PRICE), kitchen stations, routes, work centres, recipes, styles, asset classes, membership plans, and the licence app's clients, plans and add-ons. The code field is read-only and never changes. Account numbers, shelf bins and table numbers stay typed, with the next one suggested.
- **ZionEX Suite:** the product's name everywhere: desktop app, browser tab, sign-in page, guide, e-mails and "Powered by". The desktop till is **ZionEX Till** (0.30.0) and the office app **ZionEX Suite** (1.0.2). Each installer removes the copy under its earlier name (*SES Labs Till*, *ZionEX Back Office*) and keeps its settings. Release and backup file names are unchanged.
- **Lists:** column headings stay pinned while scrolling, the first column stays put when a wide list scrolls sideways, the page title shrinks to a one-line bar with its buttons, the page controls stay on screen, and rows per page are remembered on each computer.
### Fixed
- **Pharmacy rules on a grocery branch:** the branch page shows *Pharmacy rules for this branch* only on branches that run Pharmacy. They were never required; they showed on every branch once Pharmacy was on anywhere.
- **Menu panels cut off at the window's edge** (e.g. Setup in a narrower window): a panel now moves sideways just enough to stay inside the window, and so does the + New menu.
### Fixed
- **A second shift on the same day needs a manager's PIN:** someone who closed their own shift on a till today must have a manager allow another one, whatever that shift is called and whether or not shift names are on. Before, closing Morning and then opening at 14:22 (Afternoon) was allowed, which left empty shifts on the report.
### Changed
- **Industry codes are automatic:** a new industry gets its code from its name (Bakery → BAKERY, then BAKER2 if taken), and it never changes. The code starts the industry's product codes.
- **Staff stay in their own industry:** the industry switcher shows only for company-wide people and those covering several industries. Everyone else is always in their own industry, and other industries' products no longer appear in their lists, links or product pickers.
- **Every product belongs to an industry:** Industry is now required, and only your own industries are offered. An empty field no longer means "All industries". Sharing a product is a deliberate choice for company-wide people, and can be switched off in Settings.
- **Company-wide access has a rule:** managers and above by default, or owner and SyncLytics support only (Settings → Security).
### Added
- **Shared products** (*Catalog*): products in no industry, with a suggested industry from their stock and sales. Move the suggested ones, or move all to one industry.
- **Company-wide access** (*People & access*): lists anyone who has it but should not, and gives them a branch or industry.
### Changed
- **Licence page in plain words:** what is in use beside what is allowed, "Limit reached" when a limit is full, and features, paid add-ons and industry modules by name. Head office counts as a branch, and the page now says so. A module that is not built yet says *not available yet*.
### Added
- **Expiry sheet** (*Stock → Batches & expiry*): download the stock still in batch OPENING, fill in dates and batches on paper or in Excel, and upload. Quantities and value do not change, and rows left empty wait for later.
### Added
- **Manager's approval of returns** (Settings → Returns): Require (default), Allow or Off, with a value limit; a reason from a list on every return; a return slip to sign.
- **Quarantine:** damaged and expired goods go to the branch's quarantine store, which no till sells from. Returned medicines go back on sale unless *Send returned medicines to quarantine* is switched on (Settings → Returns).
- **Returns from the back office** from a sale: store credit, the customer's account, or paid from a chosen account; approved by someone else; goods to any store. *Sales → Returns* reports every return, with a warning when one person's returns stand out.
- **Fee services and health checks** (*Pharmacy → Health checks*): a service with no stock, sold at the till; blood pressure, sugar, weight or temperature kept on the patient, printed on the receipt, with high, low and refer-now flags. Guide 14.3e and 14.3f.
### Fixed
- **"Command get_config not allowed by ACL" on the desktop till**: Tauri now refuses pages served from a server unless each of the app's commands is named. The till's commands that touch hardware are now allowed for the till page: silent receipts, slips, the cash drawer, the scale and the unsent-sales backup. Till 0.29.0 and Back Office 1.0.1: install the new version on each PC.
- **PDF export of a long list failing** (stock ledger): PDFs stop at 800 rows, measured on the server; a longer list says so and suggests filters, or Excel and CSV, which take everything. Scheduled report PDFs follow the same limit.
### Added
- **Stock ledger filters**: date range, product, type (all of them), warehouse, category, brand and person; Export follows them.
- **Price list** (*Pricing & tax*): every product and unit with price before tax, tax and what the customer pays, on a chosen list, by category, brand, supplier, product, status, in stock or priced; stock, cost and margin as columns (cost and margin only for those who set prices); Excel, CSV or PDF with the logo. *Export prices* on ticked products.
- **Batches and expiry dates switched on in bulk** on ticked products or all of them; those already on stay untouched, and stock on hand becomes batch OPENING.
### Changed
- **Errors say what really happened** (owner request): in place of "Something went wrong on the server", the back office names the field or rule that failed (e.g. *Payment terms days was left empty*, *Code is already used*, someone else changing the same thing), or the part of the program, with a reference to find it in the server log. The message stays until closed. Values and queries are never shown.
- **Supplier codes are always given by the system** on the form (imports can still bring their own).
### Fixed
- **"Something went wrong on the server" creating a supplier** with the *Code* left empty, the usual way: the number was taken before the save began. The tests could not see it, because they run inside a transaction of their own; they now can, everywhere numbers are taken.
- The same message with the supplier's *Payment terms* box left empty: empty now means 0 days.
### Added
- **Direct purchases** (free; owner request; *Purchasing → Direct purchases*, and *Enter a supplier invoice* on Stock adjustments): a supplier's invoice with no purchase order on one form: batch, expiry, prices with or without VAT per invoice, tax per line, printed total checked, the invoice's pages kept, supplier's codes remembered, new selling prices with their margin. Paid on delivery, on credit or on consignment; posting makes the goods received, the bill and the payment. Stock staff enter, a manager approves above a limit (Settings → Purchasing), not their own. Same invoice twice refused; short-dated and thin-margin warnings; scan every page with the AI invoice reader; add a product with its pack size on the spot; shelf labels.
- **Consignment at an agreed cost per unit**, in any industry, with *Purchasing → Consignment to pay*.
- **Stock adjustment reason *Received with a cost, no supplier invoice***, against a new account *Stock received, to be cleared*. Guide 14.3c.
### Added
- **Cost runs** (free; owner request; *Stock → Cost runs*): products loaded without a cost get one from their selling price (÷ a factor such as 1.4, or less a profit %, using the price the customer pays or with tax removed), for all products or a selection by product, category, brand, supplier or store, with a different factor per category or brand. Preview with every product and the skipped ones and why, Excel export, second-person approval (setting), posting as stock movements per batch and bin so quantities never change, against Opening balances or a chosen account; one catch-up entry for the cost of past sales, counted once; books brought up where a delivery arrived on no-cost stock; undo. *Stock → Estimated costs* compares estimates with real deliveries. Go-live checklist step. Selling prices never change. Guide 14.3b.
### Fixed
- **Ledger check failing after a landed cost** (Finance → Reports → Ledger check, `erp:gl-check`, month close, go-live reconciliation): the part of a landed cost that went into stock raises the average cost without a stock movement, so **Stock at cost** came out short of the inventory account by that amount, and the gap stayed after the goods were sold. Stock at cost now includes it. No data changes: existing installs tie as soon as they update.
- **Landed costs across servers:** only the heading of a landed cost reached other servers, so a branch with its own server kept selling at the old cost and its details were missing elsewhere. Its charges and per-product lines now travel with it, and the average cost rises on every server, once.
- **Sensor test failing in the hour before midnight UTC** (test only, no change to the product): `IotTest` now sets its clock to 12:00 before any test data is created, so its readings stay on one day whatever time the tests run.
### Added
- **SES Licensing sync** (licence server only; for the new desktop app in its own private repository): device registration by one-time code, signed pull and push with versions, conflicts returned for the app to settle, idempotent pushes, rate limits, audit rows, and **Set-up → Sync devices** in `/vendor` (`license:sync-device`). Records are customers, plans, add-ons, licences, invoices and payments. A licence from the app is accepted only with a key signed by a trusted key; revocation is final.
- **Invoices and payments sync with the app**, added but never edited: the server checks totals, refuses overpayments and works out "paid". Invoices from the app are numbered `SES-YYYY-NNNN`.
- **App updates through the licence server**: signed-in devices get short-lived links; the installer is checked against a key built into the app.
- **Licence page: QR code** of the installation code, to photograph or scan into the app.
### Security
- Symfony packages updated for the advisories published 2026-11-04 (serializer, http-foundation, http-kernel, routing, html-sanitizer).
### Changed
- **Shift report redesigned** (owner request): the branch's name, address and phone under the company; key figures at the top led by the **grand total sold** (all payment methods less returns), sales, average sale, returns, cash expected / counted / over-short, float; who and when; sales by payment method with sold, refunded, net and a grand total row; empty sections left out; signature lines. PDF exports can now carry a summary, total rows and signature lines.
### Changed
- **Lists: one line per row** (owner request): in every list the details under a value (payment breakdowns, who else sold, reasons) moved into the hover tip, long text and names are shortened with the full text on hover, and such values are underlined with dots. View pages and prints unchanged.
### Fixed
- **"Could not reach the server" popping up** in the back office (browser and desktop app): a background refresh (the bell every 30 seconds, self-updating lists) missing once on a shaky line no longer shows it; it shows once when the connection stays down, then *Connected again*; a click that did not reach the server says it may not have gone through; requests cut off by leaving the page are ignored; other server answers (e.g. not allowed, not found) no longer say "could not reach".

### Added
- **ZionEX Back Office desktop app** (free; owner request): the back office in its own installable Windows app (Tauri, like the till; `desktop/`, `npm run desktop:build`): server address asked once and checked, remembered; opens only that server (other sites in the normal browser); exports saved to Downloads without overwriting and opened; the computer's name, network card and address recorded in the audit log; Ctrl+Shift+S back to set-up. Updated by installing the new version over the old one. Guide 9.8a.
- **Sensors** (interface stage 5; paid add-on *iot*; the *Sensors* menu under *Stock*): fridges, cold rooms, freezers and rooms (temperature, humidity), mains power and doors. Readings **straight from the device** to its own secret address (JSON or a link; Shelly, Tasmota / ESP32, The Things Network understood) or from **SensorPush** and **Tuya** clouds every 5 minutes. Ranges by kind; **alarms** only after the delay out of range, for power off, doors left open and **silent sensors**; the people on duty told by **bell and WhatsApp / SMS**, reminded every 15 minutes until acknowledged, managers after 30; fridges' alarms open an **urgent breakdown work order**; acknowledged with what was done (stock checked, moved, discarded…). Every reading kept with a daily summary, **signed checks**, a 24-hour chart per sensor and a printable **monthly temperature log** for inspections; dashboard panel. Guide 8.3d.
- **Service desk and maintenance** (interface stage 4; paid add-on *service*). **Tickets** from the counter and phone, **WhatsApp** (*Make a ticket* on a WhatsApp entry; the customer's next messages join it), a **web form** (/help/…, hidden robot trap), **e-mail** (provider forwarding with a secret key; replies quoting the ticket number join it) and **staff** asking for help for themselves; kinds, priorities, warranty checked on the sale or the equipment. **Deadlines** to answer and fix by priority (*Deadlines*), clock stopped while waiting for the customer, warning at 75 %, managers told when missed, resolved tickets closed after 7 days; reply by WhatsApp, SMS or e-mail, notes, pass on, resolve with a **1–5 rating** link. **Maintenance**: equipment register (own and customers', warranty, service contract, meter, fixed asset), **servicing plans** by days or hours / km with checklists (work orders open by themselves), **work orders** (planned, breakdown, customer visit) with time, parts from stock (and back), outside technicians (*For work order* on bills), downtime; a breakdown API for sensor alarms (stage 5); chargeable customer jobs invoiced. Books: parts to *Repairs and maintenance* (now a system account), *Warranty and after-sales costs* (new, 6610) or cost of sales. Dashboard panel; settings group shown only with the add-on. Replaces the planned modules *Helpdesk* and *Assets & Maintenance*. Guide 8.3c.
- **Projects and job costing** (interface stage 3; paid add-on *projects*; the *Projects* menu under *Sales*): projects for a customer — **fixed price by milestones** or **time and materials** (hourly rate, markup on materials) — or **internal**; tasks; budget. Costs are collected by themselves: **stock issued** (and returned) from a store, **supplier bill and purchase order** service lines and **expense claims** charged to a project (*For project*), and **approved time** at each person's cost rate (*Hourly rates*). **My time**: start/stop timer, hours by day, *Send this week*; **Time to approve** (also under *Waiting for you*), never your own. **Invoicing**: a milestone, or all / selected unbilled time and materials, through the usual invoices. **The books**: journal lines carry the project; a billed project's costs wait in *Project work in progress* until invoiced or finished, then *Project costs*; invoices to *Project and service income* (three new accounts, added to every company). Figures on each project (cost v. budget, invoiced, profit, margin); a **Projects** dashboard panel. New rights: *projects.view*, *.manage*, *.time*, *.approve*, *.bill*. Replaces the planned module *Projects & Tasks*. Guide 8.3b.
- **CRM** (interface stage 2; paid add-on *crm*; the *CRM* menu under *Sales*): **leads** (where they came from, interest, value, who follows up, marketing consent; *Make customer* — linking to an existing customer with the same phone — or *Lost* with the reason); **deals** with value and expected close on a **pipeline** of stages with a chance of winning (drag cards between stages, onto Won or Lost; totals and weighted value per stage); *Make quotation* starts the deal's quotation, and **confirming that order wins the deal by itself**; **follow-ups** (calls, visits, tasks, notes) on a lead, deal or customer, with a reminder to the person when due and a *Follow-ups* page; **campaigns** by SMS, WhatsApp (approved template) or e-mail to customers chosen by tags, branch, last purchase, spend — only to those who agreed — scheduled or at once, with an unsubscribe link in e-mails (asks before it acts) and delivery counts; **pipeline stages** set up per company; a **Customers and deals** dashboard panel. New rights: *crm.view*, *crm.manage*, *crm.campaigns*, *crm.setup*. Guide 8.3a.
- **Pricing rules** (free; Pricing & tax → Pricing rules): selling prices worked out from the latest cost — the most recent delivery with its freight, duty and clearing — as cost × a number, markup %, margin % or cost + an amount, for the whole company, a category or one product, per price list; shelf price (tax inside) or before tax; rounded to 10 pesewas, 50 pesewas or a cedi, to the nearest or up. When a delivery or landed cost changes the cost, prices rise at once and drops wait for a manager (or always at once / always for approval). **Prices to review** lists them with Approve and Keep current (also under *Waiting for you* and in the bell). **Apply the rules to all products now** prices everything at once; an hourly run catches deliveries synced from branch servers. The product form shows the rule, the latest cost and a warning when a price is below cost. Guide 7, step 8b.
- **Dashboards** (interface stage 1b; free): each person's home page of panels — key figures, sales trend (7/30/90 days), how customers paid, sales by branch, best sellers, stock (below minimum, expired, expiring, value), buying, spend by month, customers owe by how late, cash, pharmacy, people, **Waiting for you** (approvals) and **Shortcuts**. Each role starts with its own set; **Arrange** switches panels on or off, drags them into order and sets their width; **Back to my role's** resets. Panels show only what the person may see, for their branches.
- **Preferences** (Profile; free): home page (dashboard, Today or a favourite — used after signing in and by the house icon), rows a list shows at first, how dates are written, light or dark, comfortable or compact lists.
- **Notifications** (Profile; free): each person turns notification topics (approvals, buying, stock, prices to review, cash, pharmacy, payments, daily summary, server and devices) and channels (bell, e-mail, SMS, WhatsApp) off for themselves; security notices always arrive.
- **Integrations** (Setup; paid add-on): one card per connection — e-mail, SMS, WhatsApp, mobile money, GRA E-VAT, online shops, API, branch servers, off-server backups, AI, accounting exports — set up or not, when it last worked, failures this week, link to its set-up and test.

- **The new look** (interface stage 1a; free), laid out like NetSuite and now the standard look: a white header with a wide **Search**, **+ New** (create any record the person may create) and the person's name and role; a steel-blue band with **Recent** (the page finder, also on **/**), **Favourites** (up to 20 pages, kept per person on the server) and **Home** icons, then the tabs, each opening a panel of its pages on hover. Denser lists and forms, matching dark mode. Also offered: **New look: side menu** — a dark navigation rail that folds to icons — and **Classic**. Chosen per person under **Profile**, or for everyone under **System → Settings → Appearance**; phones keep the side menu.
- **Colours from the client's brand:** the menu band, side menu and page banners take a dark shade of the brand colour (which can come from the logo), or the company's own **Menu colour** (Company → Branding, optional).
- **Page banners and cards** (new look): each page opens with a banner in the menu colour (its icon or the person's photo, title, buttons); sections are white cards with a tinted icon; pill-shaped search.
- **Side menu look redesigned:** full height, the company's logo at the top, one row per area (Dashboard, Insights, Sales…) opening to its pages; folds to icons.
- **Profile page** redesigned: its parts listed on the left (with support contacts), a card for each on the right — photo and details, the look as picture cards in the company's colours, password with a strength meter, two-factor sign-in, passkeys.
- **Profile photos** (free): on the Profile page, with a round crop; shown in the top bar and the list of users. The server keeps only a cleaned 256-pixel square copy (location and camera details removed), visible only to people signed in to the same company.

### Changed
- **Till sales** can be filtered and sorted by **teller**, **total** (from / up to) and **how they were paid**, and filtered by the days sold (owner request). The same filters on related lists: Till shifts (teller, days, over / short), Mobile money (cashier, amount, days), Customer payments (who received it, amount, days, several methods), Invoices, Online orders and Quotes & orders (total, days, who entered it), Till drawer (who); totals and amounts sortable there. Export takes the filtered list. Guide 12.
- **Till sales** can be filtered and sorted by **teller**, **total** (from / up to) and **how they were paid**, and filtered by the days sold (owner request). The same filters on related lists: Till shifts (teller, days, over / short), Mobile money (cashier, amount, days), Customer payments (who received it, amount, days, several methods), Invoices, Online orders and Quotes & orders (total, days, who entered it), Till drawer (who); totals and amounts sortable there. Export takes the filtered list. Guide 12.
- **Stock people of one branch can keep products up to date** (owner request): a Stock Controller or Warehouse Manager given a branch, a store or a till can now create and edit products, categories, brands and units; before, only a company-wide grant opened the catalogue, so it did not appear for them. Prices, price lists and tax set-up still need a manager role for the whole company.

### Fixed
- **Profile page:** the list on the left did not scroll to its parts (the page dropped their anchors); it now does, and marks the part in view.
- **Windows opened from a page banner** (e.g. *Arrange*) showed under the menu band; they now open above it.
- **Staff names were sent to an outside website:** the initials circle for people without a photo was fetched from ui-avatars.com on every page; it is now drawn on the server.
- **Uploads failed on the Windows development server** (`php artisan serve`): PHP was started without a temporary folder.
- The progress box no longer checks for progress on the sign-in page (it was refused there, filling the browser console).
- **"New" and "Edit" buttons shown to people who may not use them** (e.g. *New quotation* for a storekeeper), leading to a "no access" page: on every list and record page they now follow the same rules as the pages they open.
- **Passkeys box** on the profile page was unaligned: its layout used styles the back office does not include; it now has its own.

- **Spend analytics** (procurement stage 5; Purchasing → Spend analytics): spend from posted supplier bills (before VAT) by month, supplier, category and department, with the share bought on approved orders and under contracts, how much the biggest supplier and the biggest five take, bills above order prices, and what requests for quotation saved; by dates and branch; export to Excel, CSV or PDF. Manual 14.5h.
- **Smarter invoice reading** (stage 5): the AI also reads the order number on the invoice and matches lines to that order's deliveries first, then to services confirmed on orders. The bill form lists what to check: lines not adding up to the invoice total, the invoice already entered, the supplier not found, an order number that is not theirs, lines that matched nothing. Portal invoices: **Read with AI** and **Enter as bill**; creating the bill marks the supplier's invoice entered. Manual 15.
- **Buying services and non-stock items** (procurement stage 4): a purchase request or order line can be a service or non-stock item (description, kind of spending = expense or asset account, unit) instead of a product, with a **department** (cost centre) on the line, request or order. **Confirm delivered** on the order (no stock, hidden from goods received and the handheld); the bill is matched to the confirmed quantity (*Services and non-stock items on orders*), priced against the order, and charged to the line's account and department; the department now goes into the books (journal lines). *Order again* keeps these lines. Manual 14.5e.
- **Budget check** (Settings → Purchasing, off until chosen: *Warn and record* or *Over budget needs a second approval*): for service and non-stock lines, the year's budget for the branch and account against spent, already ordered and not billed, and this request or order. Requests show it; an order over budget is marked with the figures when submitted and, when set, approved only by someone with the new permission *Approve orders over budget* (General Manager, Finance Manager). Manual 14.5f.
- **Contracts and blanket orders** (Purchasing → Contracts and blanket orders): agreed prices per supplier for a period (products or services), with optional quantity per item and total value limits and the signed copy. Put in force by a second person; while in force an order takes the agreed price when none is typed, never pays more, and is refused past the limits; **Order against it** makes a draft order; *Ordered so far* and *Left* per item; bell notices before and at its end. Manual 14.5g.
- **Requests for quotation** (procurement stage 3; Purchasing → Requests for quotation, or *Ask for quotes* on a purchase request): one list sent to several suppliers, each on their own link (e-mail, WhatsApp, or WhatsApp from this computer), where they enter prices before VAT, quantities, delivery time, credit days and how long the prices hold, or decline; a buyer can enter a quote received on paper. Quotes are **sealed** until the closing time (or *Close and compare*, recorded). The comparison shows each item from each supplier (★ cheapest) and a score out of 100 (price, delivery, credit, past performance). **Award** whole or item by item into draft purchase orders at the quoted prices; an item not going to the cheapest needs the reason. Manual 14.5c.
- **Supplier portal** (Settings → Purchasing → *Supplier portal*, off until switched on; *Portal link* on a supplier): the supplier's own page, no password — open requests for quotation, orders to **confirm with a delivery date** and to mark **on the way** (the buyers and the store are told), their bills still open and payments with **withholding tax certificates**, and **Send an invoice** (PDF or photo). Accounts handles them under **Purchasing → Invoices from suppliers** (*Mark entered* with the bill, or *Turn back* with the reason the supplier sees). A new link stops the old one; a blocked supplier's link stops. Purchase orders show *Supplier confirmed* and *On the way*. Manual 14.5d.
- **Landed costs** (procurement stage 2c; Purchasing → Landed costs): freight, import duty, clearing and insurance — entered as a bill to the new account *Freight, duty and clearing to spread* (1360) — spread over chosen deliveries by value or by quantity, to the pesewa. The share for stock still on hand raises its average cost; the share for goods already sold goes to cost of sales; the books clear the account. Corrections by a negative charge. Manual 14.5b.
- **Withholding tax on supplier payments** (procurement stage 2b; Settings → *Withholding tax*, off until switched on): each payment keeps back the tax for what the supplier supplies (goods 3 %, services 7.5 %, works 5 %, editable), on the amount before VAT and only from GHS 2,000; suppliers with an exemption certificate in date are left out; the accountant's own figure can replace it. The bill is settled in full, the bank goes down by what was paid, and the tax goes to *Withholding tax payable* (2240). Numbered **WHT certificate** to print for the supplier; **Finance → Withholding tax** lists the month (supplier TINs, base, rate, tax), the total to pay GRA by the 15th, and a CSV. Manual 7 (Step 12).
- **Supplier onboarding and scorecards** (procurement stage 2a): supplier documents (TIN, VAT, business registration, FDA, Pharmacy Council, bank letter…) with scans, expiry and a second person's check; bell notices before and at expiry. Optional **supplier controls** (Settings → Purchasing, off until switched on): a new supplier is approved by someone other than who added it, with its TIN and the required documents; orders go to approved suppliers only and stop when a required document expires; new or changed bank / MoMo details are verified by a second person before any transfer or MoMo payment. **Block / Unblock** a supplier. **Scorecard** from the last 12 months: on time, fill rate, faults sent back, price changes, lead time, graded A–D. What a supplier supplies (goods / services / works) is recorded for withholding tax. New permission *Approve suppliers* (General Manager, Finance Manager). Manual 14.5a.

### Fixed
- **Spend analytics showed template code** in the *Saved by asking for quotes* box ("awarded@if (…)…@endif") instead of the number of quotes and replies.
- **Installation guide pictures were out of date** (taken before the ZionEX name, the industry switch and the newer menus): the screenshot script no longer signed in (the sign-in box became *E-mail or username*), so every picture is retaken. The licence picture had also shown the development PC's own installation code; it now shows a placeholder again.
- **Page titles** *Supplier Invoices* and *Agreements* now match their menu names: *Invoices From Suppliers*, *Contracts And Blanket Orders*.
- **Wording:** *Each teller sells from her own vault* is now *…from their own vault* (setting, its help, the cash screen, the till message and the guide).

### Added
- **Guide pictures** for cash shifts and vaults, online channels, GRA E-VAT, stock counts, what to order, new supplier, landed costs, requests for quotation, invoices from suppliers, purchase requests with services, budgets, contracts, spend analytics, new purchase orders and expiry & returns.

### Fixed
- **Printed receipts showed "?" for the middle dot** (e.g. *1 Nov 2026, 15:51 ? Efua*): the receipt printer's code page has it at another place; it now prints as "·".

### Changed
- **The product is now ZionEX** — *The central intelligence of business* (was SES Labs). New logo and icons; the name shows on the sign-in page (with the tagline), "Powered by SES Labs" beside the ZionEX logo in the back office, and "ZionEX · Powered by SES Labs" on receipts and printed documents, the till, licence messages and certificates, installers and the guides. Servers update in place: an older `.env` naming SES Labs shows ZionEX. Not renamed, so nothing has to be moved or reinstalled: server folders, services and scheduled tasks, local certificate names, and the desktop till's Windows name (*SES Labs Till*) and identity (its data and unsent sales stay). See branding/README.md.

### Changed
- **Receipt message on separate lines:** the message at the bottom of receipts prints each sentence, and each line typed, on its own line (e.g. *Thank you for shopping with us.* / *Goods sold are not returnable.*), on the till, the printed receipt and the back-office reprint. The setting is now a box of several lines. Manual 7.
- **Software maker's details in bold** at the foot of the receipt (screen, thermal paper and reprint), so they read clearly.

### Added
- **Each teller sells from her own vault:** new setting *Each teller sells from her own vault* (Tills and cash; off until switched on). Each teller is given her own vault (**Cash → Shifts and vaults → Add a vault**); at *Open shift* the till shows only her vault, so nobody sells in someone else's name. A manager can lend a vault for the day (on the till by PIN, or in the back office), recorded with the reason. Light flow (default when on): a manager recounts each closed vault blind in **Sales → Shifts → Count the vault** (one recount when the counts differ) before its over/short is booked; or the teller's own count stands. How cash is kept: own removable tray (default), own till each, or one shared drawer. Two drawers on one till comes later. Manual 7 (Step 13b).
- **Till locks when left idle** (default 5 minutes; *Lock the till after this many idle minutes*): the till shows the person's name and only her PIN unlocks it (checked on the till, so offline too); the sale on screen stays; *Not you? Sign out*; five wrong PINs sign her out.
- **Name band in each person's colour** at the top of the till, with her vault.
- **Staff cards:** **Users → Staff card** prints a card with a QR code; the teller scans it at sign-in instead of typing her username, then her PIN (works offline once she has signed in with it online). **Card lost** stops it at once; only a hash of the code is kept.

### Fixed
- **Wrong teller's name after signing in:** the till's sign-in and every manager's PIN box were ordinary password boxes, so the browser inside the till offered to *save* them and could fill in the last saved person's username and PIN on a shared till. PINs are now masked boxes that browsers never save or fill, and username boxes are never filled in. Who is signed in now shows on *Open shift* (with *Sign out* if it is not you) and above every manager's PIN.
- **Manager's PIN asked for a new teller's shift:** with automatic shifts on, a till opened only once per shift, so after one teller closed the Morning shift, the next teller taking over in the morning needed a manager. Now only the *same* person reopening their closed shift (or opening outside trading hours) needs a manager. Manual 7.

### Security
- **symfony/mime 8.1.10** (was 8.1.7): CVE-2026-45070, e-mail header injection through unusual characters in MIME parameter names.

### Added
- **Buying in packs:** each product's **usual buying unit** (e.g. Box; set to the largest unit bought on update), and each supplier's **order multiple** next to their pack and minimum. Purchase orders offer only units marked *Bought*, the usual one first, labelled *BOX × 100 (= 100 TAB)*, show the supplier's rule under the quantity, and refuse a unit not bought, a quantity below the supplier's minimum or off their multiple. What to order rounds up to the multiple. Receiving: **Scan the pack code** (GS1 DataMatrix / GS1-128) fills the batch and expiry. Manual 14.
- **Till settings (desktop till 0.28):** a **⚙ Settings** screen on the till: receipt printer (picked by itself; printers that only save files such as *Microsoft Print to PDF* cannot be chosen, the cause of a print window popping up after each sale), test print, 58 or 80 mm paper, copies, logo, dosage-label printer, cash drawer (test by a manager's PIN), scale (read test), scanner check and scan beep, light/dark and text size. Saving needs a manager's username and PIN (new permission *Change a till's printer, drawer, scale and screen settings*) and is recorded in the audit log. Manual 9, teller card.
- **Desktop till saves unsent sales by itself (app 0.27):** while any sales wait to reach the server, the desktop till saves the *Export unsent sales* file every 15 minutes in Documents → SES Labs Till → Unsent sales (newest 48 kept). Needs the new SES Labs Till installer. Manual 9.
- **Shift left open overnight:** the till shows a banner with a *Close shift* button, and Sales → Shifts marks the shift *left open since …* in red (a night shift past midnight is not flagged). Manual 9.
- **Opening the drawer without a sale needs a manager:** the till's *Open drawer (no sale)* asks for the username and PIN of someone with the new permission *Approve opening a till drawer without a sale* (Branch Manager, General Manager, owner); supervisors cannot approve it. Setting *Opening the drawer without a sale needs a manager* (Tills and cash, on by default). Offline, the PIN is checked on the till and an approval the person was not allowed to give goes to the review list. Manual 7.
- **Reset two-step sign-in:** for someone who deleted their authenticator app and lost the recovery codes. Users → the person → **Reset two-step sign-in** (someone who manages users, for people at or below their own level, never themselves); the owner, with nobody above, is reset on the server with `php artisan erp:mfa-reset --email=…`. Their authenticator and recovery codes are cleared, they are signed out, and they set it up again at the next sign-in. Kept in the audit log. Manual 13.
- **NHIS at the till (Pharmacy):** medicines get an *NHIS price (per base unit)* (form and products file `nhis_price`); with *Take NHIS at the till* on (Settings → Pharmacy, per branch) the till's Payment offers **NHIS pays …** for a patient with a valid NHIS card: each listed medicine at its NHIS price, never more than the line; the server checks the card and the amount. The NHIS part is owed by the NHIA (new account *Due from NHIS*). **Pharmacy → NHIS claims:** prepare a claim per branch up to a day (returns come off), download the list for the NHIA, mark it sent, record what the NHIA paid; the rest is written off (*NHIS claims not paid*). Permission *NHIS claims* (owner, managers, accountant, superintendent pharmacist). Manual 8.
- **Interaction starter list:** Pharmacy → Drug interactions → **Add the starter list** adds about 55 well-known interactions between common medicines (pairs already there are left alone), for the superintendent pharmacist to review. The page says how many medicines have no generic name or ingredients (warnings cannot check them).
- **Near-expiry markdowns for pharmacies:** Pharmacy → Near-expiry markdowns, and markdown stickers are recognised by every till, not only grocery ones. The markdown settings moved from Grocery to Stock. Pharmacists get the markdown permission (new installs).
### Fixed
- **A unit bought but not sold disappeared:** saving a product (form, labels, a products file) retired its units marked *Bought* only (e.g. a carton), because only *Sold* units were carried over.
- **Desktop till start-up (0.28):** the window stays hidden until the till itself is drawn (the local set-up page shows only when its form is needed), so a till already set up no longer shows a white window and then the set-up page before the till.
- **Tills switch to a new version by themselves:** after a server update a till kept the old version until its app was closed completely (often twice). Now it looks for a new version every 30 minutes and switches to it at the sign-in screen (not while someone is typing there), so the next sign-out or change of cashier brings it in without interrupting a sale. Manual 12.
- **One shift per person on a till:** a shift belonged to the till, so a cashier who signed in while a colleague's shift was still open sold in the colleague's shift: their sales and cash were counted (and shown on the till and on Till shifts) under the colleague's name. Now the till shows *<name>'s shift is still open* with **Close <name>'s shift** (count the drawer), then *Open shift* for the person signed in; the server refuses a sale into another person's shift (offline: flagged for review), and Till shifts shows *Sold by …* when more than one person sold in a shift. Setting *One shift per person on a till* (Tills and cash, on by default; off for tills shared by several people). Manual 7, teller card.
- **A till whose shift was closed elsewhere kept refusing sales:** after a shift was closed (by mistake, on another till or in the back office), the till still used its own note of the open shift, skipped *Open shift* and every sale was refused with *Open a shift on this till before selling*, even after signing in again. The till now drops that note when the server has no open shift for it (unless a shift opened offline is still waiting to be sent): signing in again shows *Open shift*, and a refused sale says to sign out and in. Manual 13.
- **Receipts delayed after every sale (online):** the till's catalog version included stock, so every sale made every till download the whole product list again (5 s on average on a pharmacy's server, up to 40 s), filling the server's few PHP workers so the next sale, and its receipt, waited. Stock now travels on its own (`/api/v1/pos/stock`, a few kilobytes, after each sale and on stock updates); the catalog is downloaded only when products, prices or promotions change. The Ubuntu installer sizes PHP's workers from the memory (8 to 32, was PHP's default 5) and the Windows installer starts 8 (was 4). Manual 13.
- **Shift close shows returns refunded:** *Sales this shift* on the till and *Sales total* on Till shifts list the refunds of the shift's returns by how the money went back (cash, each MoMo network…), in red, with the total net of them. A refund keyed but never paid out now explains a drawer or MoMo over at once. Teller card and manual 12.
- **Shift close shows all sales, not only cash:** after closing, the till shows *Sales this shift* with every way of paying (cash, each MoMo network, card, vouchers, NHIS, on account…) and the total; Sales → Till shifts has a *Sales total* column with the same breakdown. *Expected cash* stays what should be in the drawer. Not shown on a blind (vault) count. Manual 12; teller and supervisor guides.
- **"Error while loading page" now says why:** *Could not reach the server* (a connection drop: the page carries on when it is back), *You were signed out* (idle; press F5), *The server is being updated*, or *Something went wrong on the server*. Pages refresh parts of themselves, so a drop showed Filament's general message even when nobody was clicking; the client's server log had no errors. Manual 13.
- **Side menu keeps the current page in view:** since the menu search stays fixed, Filament's own scroll to the selected page had no effect; the list under the search now scrolls the page you are on into the middle.
- **Report builder:** till sales figures are named *Sales including tax* (what customers paid) and *Sales excluding tax* (tax taken off); the column headings of exported and scheduled reports change to match.
- **"Your licence allows 10 active users" with fewer people:** the count included the practice company's logins (copies of real staff for training). It now counts only the real companies, on the Licence page and the licence check-in too.
- **Suggested levels opens faster:** each row looked up the product's buying unit up to four times; the units are now read once for the whole list (on a pharmacy's list, about 350 database reads down to about 55).
- **Insights opens about ten times faster:** the demand forecast worked out the same calendar (weekdays, paydays, public holidays) again for every product; it is now worked out once and shared, with the same results. The sales history it reads is narrowed by date first, so it stays quick as sales build up. This also speeds up Alerts refresh, suggested reorder levels and the Copilot's stock answers.
- **"Changes not yet synced" (System → Health, Today):** counted every change ever made, so on a single server it grew forever, showed a false warning and slowed Today. It now counts only changes a branch server has not yet sent to head office after half an hour (0 on a head office or a single server).
- **Go-live page:** the figures check against the old system ran twice per page and the sub-ledger totals four times; now once each (about half the database reads).
- **Desktop till start-up (app 0.26):** a till already set up no longer opens as a white window and flashes the set-up page: the window appears once its first page is drawn, and shows only *Opening the till…* while it connects (the set-up form appears only on first start, from *Till set-up*, or when the server has never answered). The till page also takes its light or dark colours before anything is drawn. Needs the new SES Labs Till installer on each till PC.
- **Search the menu:** stays at the top of the side menu and only the list below it scrolls, so no menu item shows above or behind it; only the rounded box has a background.
- The side menu's **Search the menu** box sat against the page header; it now keeps a gap below it, before and after scrolling.
- **Clear test trading** also clears NHIS claims.
- Products **Download current data** left out the `daily_use` column, so the directions and prices after it were one column out and the file could not be uploaded again.
### Added
- **WhatsApp orders:** customers send a list or a photo of their prescription to the business WhatsApp number; it appears under **Online → WhatsApp orders** (messages from one number within two hours make one entry, photos shown on the page, matched to the customer by phone number). Staff **Make the order** (branch, pick up or delivery, items: stock is held and it is handled like any online order), **Reply**, or **Decline** with a reason; the customer is answered on WhatsApp at each step and told when the order is ready. Settings *Take orders by WhatsApp* (off) and *Automatic reply*; the WhatsApp provider gains the *App secret* and shows the address and verify token to enter at Meta. Permission: *manage online orders*. Manual 16.3a.
- **Who can do what (People & access):** the access review for the owner — risky combinations first (orders and also receives the goods, adds suppliers and pays them, collects customer payments and writes off debts, sells and approves till shortages, adds staff and pays wages, changes roles…) with what each risk means and what to do, who has it and where; then people switched off or not signed in for 60 days who still have access, and temporary access with its end date; everyone's roles and where they apply; **Download (CSV)**. For holders of *view the audit log* (owner, managers, auditor). Manual 7, Step 5.
- **Speed check tools:** `php artisan erp:page-timings` opens every back-office page for a person and lists the slowest with their database reads (`--deep` also opens a record and a New screen of each list; `--page=/admin/…` lists one page's repeated and slowest reads); nothing is changed. `erp:demo-scale` fills a test company to a client's size (products with batches in every store, sales over past days); refused on a live system. Manual 13.
### Changed
- **One scrollbar up and down:** lists scroll with the page again (no inner frame with a second scrollbar). A wide list's side-to-side bar is pinned to the bottom of the window while the list is on screen and its own bar is out of sight, so the far columns and row buttons are reachable from anywhere in the list. Replaces the window-high frame of the previous release.
- **Faster pages everywhere:** permissions and switched-on modules are read once per page instead of once per menu item (the dashboard went from 159 to 43 database reads), the chart of accounts and reorder levels work out each page's figures at once, and the company's currency is read once per page. Measured on a company of 1,500 products and 1,800 sales: median page 266 ms, none an error.
### Added
- **Changes not saved:** leaving a page with changes not saved asks first — every create and edit form in the back office and the licence generator, Settings, Modules, the set-up wizard, Messaging, Budgets and Close the day (reload, closing the tab or a menu link: "Leave site?"). On the till, a sale on screen; on the handheld, a delivery, transfer or count typed but not posted: the browser asks before reloading or closing, and **Sign out**, **Close shift**, **Menu**, **Back** and changing warehouse ask before throwing it away.
### Changed
- **Settings page:** opens as a short list of groups (each closed, with how many settings it holds); **Find a setting** shows only the settings whose name or explanation has the words typed, across every group; **Save settings** also at the top. Saving while searching leaves the hidden settings unchanged.
- **Every list and table of lines:** scrolls inside its own frame no taller than the window, so the side-to-side scrollbar is always on screen (not only at the bottom of the last page) and the column headings stay visible while scrolling down.
- **Side menu search** stays pinned at the top while the menu scrolls.
### Added
- **Move before buying:** What to order suggests moving stock another store of the business has above its own maximum (*From another store*), orders only the rest, and **Ask other stores to send** makes one stock request per store. Setting *Suggest moves between stores before buying* (on). Manual 14.
- **Deposits checked against the bank:** Close the day records the cash banked as money moved from the tills' cash to the chosen bank account (books and bank reconciliation), and shows for each deposit whether it is on the imported bank statement; a deposit missing for more than two days shows on the next close. Manual 12.1.
- **Today — the owner's phone view:** the day on one phone-sized screen that updates every minute (sales vs last week, payments, closes and over / short, attention items, branches with open tills, day closed and deposit status), Yesterday one tap away, and *Add to Home screen* opens it like an app. Manual 12.1.
- **Close the day (Cash → Close the day):** per branch, the checks before leaving — tills closed and counted, cash over / short by cashier, handed over and banked (cash control), sales all received from the tills, medicine sales signed off, approvals waiting, last night's backup — and the close with the cash banked (slip number) or kept in the safe; a red check needs a reason; closing again updates the record; recent days listed; the daily summary says who closed each branch's day. Permission *Close the day* (general manager, branch manager). Manual 12.1.
### Changed
- **Long lists a page at a time:** What to order, Suggested levels, Expiry & returns and Sales to sign off show 25 rows per page (50 or 100 to choose); ticks stay when moving between pages and the bulk buttons act on every ticked row of every page. **What to order opens much faster:** the best supplier for each product is found in one query instead of one per product, and per-row checks are done once. Pinned row buttons no longer wrap onto several lines (rows stay their normal height).
### Added
- **Offline handhelds:** receiving, put-away, transfers and counting keep working without the server — saved on the handheld, signed and sent by themselves when it is back, done once on the server even if sent twice; scans recognised from the handheld's own product and bin list (`wms/catalog`); handhelds receive an offline sign-in like tills; counts can be started offline; refused actions listed on the handheld with Send again / Discard. Manual 9.8.
### Security
- **Livewire 4.4.8:** fixes an authorization bypass published on 2026-10-23 (GHSA-mhf7-xp6r-6qrc). Install this release on every server.
### Fixed
- **Mobile money page** said requests were off when only the provider was missing; it now says exactly what is missing (the provider, or the setting), and System → Health warns when requests are chosen without a provider. The preview script now also adds new permissions (`db:seed`), as every installer does — the *Payment provider* button was hidden on test installs for that reason.
- **What to order:** no more Change / Undo buttons at the far right — each value that can be changed (min / max, supplier, order quantity, cost) has a pencil beside it and opens its own small window; *Undo my changes* is in those windows.
- **Till sign-in refused at the wrong till** now says where the person *is* set up (e.g. *You are set up for Till 1 at Head Office, not Till 1 at Branch A*) and what a manager can change.
- **Faster till updates:** the till's libraries are in their own files, so an update downloads about 60 KB instead of about 200 KB (compressed); the handheld and kitchen screens load only on those devices. Everything is still stored for offline use.
### Added
- **First-week check** (`docs/training/12-first-week-check.md` and PDF): the checklist for the visit one week after a client goes live.
- **Shift reports and other PDFs** could fail with "Path must not be empty" where the system temp folder is not usable (Windows services, locked-down servers): every PDF now uses the app's own `storage/app/pdf-tmp`.
- **Row buttons in wide lists and line tables** stay pinned to the right edge while the rest scrolls sideways, on every list and table of lines.
### Changed
- **Stock left on the till is on for every company** unless switched off (System → Settings → Tills and cash).
- **Sample data** now includes five medicines with batches and expiry dates (one expiring soon), dosage, schedules and daily use, so pharmacy features can be tried on any test company.
### Added
- **Mobile money through any other provider:** *Other provider (custom gateway)* under System → Mobile money — the gateway's https address and a shared secret; a small service a developer builds to the contract in `docs/momo-custom-gateway.md` connects Flutterwave, ExpressPay, Korba, Theteller, MTN's MoMo API or a bank. Signed callbacks, and the gateway is always asked before a payment counts. Manual 11.6.
- **Website copiers refused:** HTTrack, WebCopy, Offline Explorer, wget and similar tools get *Copying this site is not allowed* from the web server (Ubuntu and Windows Caddy, Docker nginx) and the application; visitors not signed in are limited to 120 pages a minute; every page says *noindex, nofollow, noarchive* and robots.txt disallows everything. Manual 13.
- **One-command preview:** `node pos/scripts/preview.mjs` (or *ERP preview* in the Claude app) builds the till into the server, updates the database and serves back office and till on port 8010. Manual 12.6.
- **GRA E-VAT, API version 8.2:** reporting now uses GRA's VSDC as GRA publishes it (company reference in the address, `security_key`, levies A–E per item, returns and credit notes as partial refunds of the original); receipts print GRA's signature block (SDC ID, receipt number, time, internal data, signature, MRC) with the QR code; System → Health checks GRA's VSDC; separate legal entities report with their own GRA account (`GRA_EVAT_ACCOUNTS`). New `.env` key `GRA_EVAT_COMPANY_REFERENCE`. Manual 11.5.
- **Support console (SyncLytics):** each installation sends an hourly health report to the licence server (System → Health checks, tills with problems, open problem reports, support access — never business figures; *Share system health with SyncLytics support*, on by default, can be switched off). On the licence server, **Licences → Support console** shows every client worst first (Needs attention, Not reporting for 3 hours, Warning, OK) with the details; red and silent servers also appear under *Needs attention* on the dashboard. Manual 6.3.
- **Mobile money that confirms itself:** with a Paystack or Hubtel merchant account (System → Mobile money), the till sends a payment request to the customer's phone (MTN MoMo, Telecel Cash, AT Money), waits while they approve with their PIN (or type the code they got), and adds the payment only once the provider confirms it; the sale shows it as *verified* with the provider's transaction ID, and a paid request can be used once. Setting *How the till takes mobile money*: typed ID (as before), request with typing allowed, or request only (typing only offline). Signed Paystack callbacks and Hubtel status checks; *Paid, not on a sale* for money that arrived after the till stopped waiting. Permission *Set up mobile money payment requests* (finance manager). Manual 11.6.
- **Refill reminders (Pharmacy):** a medicine taken every day gets *Used a day*; a sale of it to a named customer who agreed to texts becomes a reminder sent by WhatsApp or SMS a few days before it runs out (one message for every medicine due; buying again replaces it). **Pharmacy → Refill reminders** with Send now and Cancel; settings under *Refill reminders* (off until switched on); products file column `daily_use`.
- **Remote support relay (any VPS):** `installer/remote-relay/install-relay.sh` installs MeshCentral on any Ubuntu 22.04/24.04 or Debian 12 server with HTTPS, two-factor sign-in, no self sign-up and session recording. In the ERP, with `REMOTE_RELAY_URL` set: **View screen** and **Take control** on System → Devices (staff with the Remote access add-on and permission; SyncLytics support only while Support access is in force), each connection in the audit log, and **Install remote support** with the client's agent link (setting *Remote support agent install link*). Manual chapter 20.
- **Handhelds of every brand, and phones:** scan with the **camera** (📷 beside the scan box on the handheld and the till; Chrome on Android) where there is no scanner; a scan typed while the cursor is outside the box is still caught (handheld and till, never behind an open window); scanners ending with Tab as well as Enter; a beep and buzz on each scan. Manual 9.9: which handhelds to buy, and scanner set-up for Zebra (DataWedge), Honeywell, Sunmi, Urovo, Newland, Datalogic and Bluetooth/USB scanners.
- **The server tells you when it needs attention:** every hour the health checks run, and a failed or late backup, a failed restore check, a missing backup passphrase, a nearly full disk or memory, an overloaded server or a read-only licence is sent to the owner and IT Admin on the bell and by e-mail (once a day per problem). **System → Health** shows server load and memory on Linux.
- **Daily summary of the business** (System → Settings → Daily summary, off by default): each evening, sales by branch against the same day last week, cash / mobile money / card, cash over or short, low / expired / expiring stock, losses and unusual losses, and approvals waiting — to holders of the new *receive the daily summary* permission (Owner, General Manager), on the bell, by e-mail and optionally a short WhatsApp.
- **The company can switch the SyncLytics support account off** (System → Settings → Security).

### Changed
- **The till no longer waits for a slow network.** A sale waits at most 4 seconds for the server; then it is kept on the till, the receipt shows and prints at once, and the sale follows from the till's queue (the server ignores a second copy). Sales with a supervisor's PIN still wait for the server. No till call waits longer than 20 seconds.
- **The desktop till prints each receipt by itself** on its receipt printer the moment the sale is done (setting *Desktop till prints each receipt by itself*, on by default), instead of waiting for **Print receipt**. Asked for by the first client.

### Added
- **Slow & dead stock** (Stock Controller release 4): what has not sold in a store for 60/90/180 days, its value at cost, and a suggestion — **Move** to the store where it sells (draft transfer in one click), supplier take-back, or mark down.
- **Shrink report:** the last six months month by month, by category, by who recorded it, and products lost three times or more.
- **Smart checks on My day:** losses larger than usual (3 × the store's usual loss line, at least GHS 100), products written off three times or more in 30 days, and possible duplicate products.

### Fixed
- *Stock → Shrink* no longer shows another branch's losses when that store is typed into the address.
- **Barcode and shelf labels** (Stock Controller release 3): **Print labels** on the products list (ticked products), on a product and on a goods received note — shelf labels or barcode stickers, on A4 label sheets (24, 21 or 65 a sheet; skip labels already used) or a label printer (50 × 25, 38 × 25, 58 × 40 mm), with prices from a chosen list. Products without a barcode can be given an in-store EAN-13 first (prefix setting, default 20). EAN-13 or Code 128 bars (picqer/php-barcode-generator).
- **Photos on stock adjustment lines** (Details → Photo of the goods), shown on the adjustment to people who may see that store's stock; setting *Photos on stock adjustment lines*: optional (default), required for damaged / expired / spoiled / missing stock, or not used.

### Fixed
- Two broken characters in the manual (*batch_no*, *expires_on* in chapter 7).
- **Stock → My day** (Stock Controller release 2): per store, today's cycle count, low stock, expired and expiring batches, negative stock, never counted, adjustments waiting for a manager, transfers and orders on the way; each opens its page.
- **Cycle counting:** a few products per store each day (setting *Cycle count: products per store per day*, default 20), chosen by value moved in 90 days (A every 30 days, B 60, C 120), never counted first, *often wrong* products twice as often; **Start today's count** makes a normal blind count.
- **Training: New features — switch on and check**, a one-hour checklist for the session after an update (receipts, dosage, payment alerts, automatic shifts, sign-in, menu search, batches).

### Fixed
- Settings help and the manual named three screens wrongly (*System → Messaging*, *System → Import data*, *Cash → Shifts and vaults*).
- **"You can't open this page" says why:** the permission that is missing (in words, and where), who can give access, and **Ask for access**, which tells them on the bell (audited). Every link the back office shows was checked for every role, company-wide and at a branch, with sample data (menu, dashboard, list rows, New and Print): the ones that failed are fixed. Asked for by the first client.
- **Search the menu** at the top of the side menu (`/` to jump there): matching pages stay with their sections opened; Enter opens the first. Asked for by the first client.

### Changed
- **Receipts and documents carry the company the branch trades as** (its industry's legal entity, e.g. Asante Pharmacy Ltd), not the group; the receipt top is shorter: name, branch · phone, TIN / VAT (no address, no second name). Same name on dosage labels and drawer slips, and at the top of the back office for people who work in one industry. Asked for by the first client.

### Fixed
- *Grocery → Markdowns* failed for branch staff where Grocery runs at another branch (now hidden for them), and *Batches & expiry* no longer shows a store the person may not see when its address is typed in.
- The report builder's *Stock on hand* failed to open its rows.
- The sample-data commands (`erp:demo-catalog`, `erp:demo-purchasing`, `erp:demo-sales`) failed or skipped products since names are kept in capitals.
- **Dosage at the till:** each medicine's *usual dosage* (product page or the `dosage` column), shown under the medicine on the sale and changeable for the patient; printed on the receipt and on a **dosage label** per medicine (pharmacy, patient, medicine and quantity, directions, date, receipt number, *keep out of reach of children*) — by itself on the desktop till's receipt printer, *Print dosage labels* in a browser. Shown on the sale in the back office. Asked for by the first client.
- **Mobile money and card payment alerts** (System → Settings → Payment alerts, off by default): each payment and/or a daily summary, to holders of the new *receive payment alerts* permission (Owner, General Manager, Finance Manager, Accountant) on the bell, and by e-mail, SMS or WhatsApp when switched on; minimum amount for single alerts; summary time. Sent through the relay, so a till never waits. Asked for by the first client.
- **Automatic shifts** (Settings → Tills and cash, off by default, per branch): each till session is named by its shift (Cash → Shifts and vaults), a session of 10 hours or more is a *Straight day*; a till opens only within the trading hours (default 07:00–23:00) and once per shift, otherwise with a manager's username, PIN and reason (new permission *let a till open outside hours or again*, Branch Manager and above), shown on Till shifts. Shifts may overlap by at most an hour. Asked for by the first client.

### Changed
- Default shifts are now Morning 07:00–15:00 and Afternoon 14:00–23:00 (owner); companies still on the first defaults (07:00–14:00, 14:00–21:00) are moved to them, changed times are kept.
- **Correct an expiry date, add or move a batch from the screen** (Stock → Batches & expiry): *Correct expiry* on any batch (with the reason, audited; the stock stays put); *Add or move a batch* for a batch the system does not have, or stock under a wrong batch number, as a draft stock adjustment to check and post. Asked for by the first client.
- **Sign in with the username** as well as the e-mail address (the same username as on the till).
- **Sign-in method per person**, set by the administrator on the user: the company rule, password + authenticator app, **password + a code by WhatsApp or e-mail** (6 digits, once, 10 minutes; the code is never stored or logged), or **password only** (staff up to supervisors). Users get a *Mobile (WhatsApp) number*; the list shows how each person signs in. New message wording *Sign-in code*. Asked for by the first client.
- **SyncLytics support account (Superadmin, L7):** added on the server with `php artisan erp:support-account` (the password is typed, never on the command line), never from the back office. Above the owner so it cannot be changed or locked out by mistake; always with the authenticator app; not counted as a licensed user; the owner and general manager are notified at every sign-in. Asked for by the first client.
- **Purchase orders from a file:** *Order from a file* on Purchasing → Purchase orders turns an Excel or CSV list (SKU, supplier code, barcode or name; quantity; optional unit and cost) or a supplier's **pro-forma invoice read by the AI** (photo or PDF) into a draft order to check and submit. Lines that cannot be matched, or have no cost, are listed, never guessed. **Order again** copies any earlier order into a new draft at the latest prices. Asked for by the first client.
- **Send purchase orders to suppliers** from the order: e-mail with the order as a PDF, WhatsApp opened on this computer with the message and a 30-day download link (no provider needed), or WhatsApp sent by the system when a provider is set up. The order shows when, how and to whom it was sent; every message is in the message log. New message wording *Purchase order sent to a supplier*. Asked for by the first client.
- **What to order: change before ordering.** *Change* on a line picks another supplier (the product's own suppliers first, with their last price), unit, quantity and cost, and — with the reorder-levels permission — the product's minimum and maximum for the store; *Undo change*; filter by supplier or *No supplier set up*. Asked for by the first client.
- **Progress you can see:** imports and long bulk changes (change the unit, move products, set the medicine schedule) show a card with *Checking products.csv — 150 of 2,000* and the time left, so nobody clicks again or leaves the page.
- **Print preview** for purchase orders, goods received, stock transfers, stock requests and purchase requests (Print opens it in a new tab: print or save as PDF), with signature lines.
- **Expiry at the till:** batch items show the expiry of the batch sold next in the search list and on the sale line, amber within 90 days and red once expired.
- **Supplier codes by the system** (SUP-HQ-000001) when left empty; a typed code still wins.
- **Device health and remote fixes (remote support phase 1B).** Tills and handhelds report every few minutes (version, unsent work, connection, storage, printer, catalogue age); **System → Devices** has a *Health* column in plain words, and IT is told once a day per problem (offline during trading hours, sales stuck over 30 minutes, refused items, storage nearly full, old till version, repeated errors). With the Remote access add-on, **Send a fix**: reload, send waiting sales now, refresh the catalogue, clear the cache (never unsent sales) or collect logs; the till runs it within about five minutes and the result is listed under *Fixes*. Audited.
- **Remote support, phase 1.** **System → Support access**: the owner lets SyncLytics support reach the company's tills and computers (*see only* or *see and control*; every branch or one; for a few hours or until a problem report is closed), free of charge, with a banner for everyone while it is open and *Withdraw now*; support is told by e-mail. **Remote access** for the company's own staff (training, IT) is a paid licence add-on (`remote_access`, not included in "all features"), with the permissions *see device screens* and *control devices*. **Consent per branch** (System → Settings → Remote access): unattended outside trading hours by default, always unattended, or always ask. The screen-sharing relay itself comes in phase 2.
- **Report a problem with a picture of the screen:** the till takes it by itself (it can be left out); in the back office paste it (Win+Shift+S, Ctrl+V) or attach it. It is e-mailed to support with the report and opens from the report. Whoever may give support access can let support connect until the problem is solved.
- **Change a product's unit, e.g. Pack or Strip to Tablet** (product page → *Change the unit*; ticked products on the list; or the *Unit changes* import with each product's pack size). *Convert by pack size*: stock in every store and batch × the pack size at the same value, cost and the new unit's price ÷ it, reorder levels × it, the old unit kept as a selling unit; recorded as stock leaving in the old unit and returning in the new one, so the history is never rewritten. *The label was wrong*: same numbers (now also when the product already had the new unit unused). Refused while the product is on an open document. Asked for by the first client.
- **Units of measure:** the code can be edited (products, tills and new documents follow; past documents keep theirs), and **Merge into…** joins a duplicate unit (PCS into PC), moving every product; files that still say PCS land on PC.
- **Purchase requests** (Purchasing → Purchase requests): the stock controller lists what a store needs (with what it holds now) and the buyers are told; a buyer **orders** it (a draft purchase order to the chosen supplier, priced from their last price or the average cost) or **rejects** it with the reason; the person who asked can cancel it. Numbered PRQ.
- **Stock Controller can now set reorder levels and accept suggested levels, create bins and shelf locations, and raise purchase requests**, and gets the morning low-stock alert. Three new permissions (*set reorder levels*, *bins and shelf locations*, *purchase requests*) so these no longer need the warehouse manager's or buyer's rights; switching a store to bins stays with the warehouse manager. A new training guide for the role. Asked for by the first client.
- **Drawer slip:** after a cash drop, pay-out or pay-in the till prints a slip (receipt printer on the desktop till; print window in a browser): amount, reference, time, till, what it was for, the cashier and the supervisor, with signature lines (cashier; supervisor for a drop or an approved pay-out; the person paid for a pay-out). *Print another copy* for the safe bag or the expense file.
- **Stock Controller role** (level 3): create and edit products, units, barcodes, categories and brands; opening stock and stock adjustments, stock counts, expiry, receiving goods, transfers and stock requests. No prices, approvals, selling, money, people or settings: adjustments above the approval limit and counts are posted by a manager. Give it for the whole company (products belong to every branch). Added to every company on update. Asked for by the first client.
- **The till drawer: expenses paid out, pay-ins, cash drops, no-sale opens and a cash limit.** A **Drawer** button on the till: *Pay out* an expense from the drawer (what it was spent on, who was paid, what for, receipt number and photo; a supervisor approves by PIN above the limit, default GHS 100), recorded as an expense claim paid from the till and posted to the books; *Pay in* cash with a reason; *Cash drop* to the safe with the supervisor's PIN; *Open drawer* without a sale with a reason. Each changes the cash expected at close. A *cash limit* (System → Settings; off by default) shows a bar on the till asking for a cash drop and notifies supervisors. Works offline. New **Sales → Till drawer** list; the Till shifts list and shift report show the drawer; loss prevention compares no-sale opens per cashier. Asked for by the first client.
- **Close shift also checks vouchers and coupons:** the value of gift vouchers and credit notes taken and the number of paper coupons collected, against the system; the shift report lists each coupon used and the discount given.
- **Close shift checks mobile money and card, not only cash.** The cashier types what the MoMo merchant phone shows for each network (MTN, Telecel, AT) and the card terminal's total, without seeing the system's figures first; the result shows each as entered, expected and over / short (on a vault too, since MoMo is not in the tray). Expected amounts include sales, returns, account payments taken at the till and booking deposits. **Sales → Till shifts** has a *MoMo & card* column and a **Shift report** (PDF: cash, takings by payment method, the MoMo / card check). Asked for by the first client.
- **Move products between categories, brands and tax groups, and delete empty ones.** Products list: tick products → *Change category, brand or tax*. Categories and Brands: *Move products* moves all of one to another (also how two duplicates are merged), and *Delete* removes a category, brand or unit that nothing uses — otherwise it says what still uses it. Each list shows its number of products. Deletions are audited and reach branch servers. Asked for by the first client.
- **Till: Details, comment and calculator.** *Details* takes a walk-in's name and phone without creating a customer (saved later with *Save as customer* on the sale), a comment that can be printed on the receipt, and industry details (pharmacy: age, sex, weight, pregnancy; restaurant: guests; services: next visit). A branch can require a name and/or phone before payment (Settings → Tills and cash, or per branch); offline sales are never refused, a missing detail goes to the review list. **Calculator (F1)** on the till (percent like a shop calculator, *Use as amount* on the payment screen) and in the back-office top bar; the payment screen shows the change in notes and coins.
- **Waybills** (Stock → Waybills, number `WB`): for deliveries to customers, transfers between branches and returns to suppliers, plus the supplier's own waybill on goods received. The goods are copied from the document; transporter, driver, vehicle, packages and weight; print with signature lines and a **QR code the receiver scans to confirm delivery** on their phone (name, optional photo, note); dispatch, mark delivered with the signed copy or a photo, cancel. Shortcuts on transfers, delivered customer orders, supplier returns and goods received.
- **Licence generator for SyncLytics** (`/vendor`, on the licence server only; never in client builds). Customers, plans and add-ons; issue licences from an installation code with a package (limits, industry modules, Finance / HR, length, price) or custom terms; renew, change package (a new key that replaces the old one at the next check-in), revoke, e-mail the key, print a licence certificate. Invoices with payments (ABSA, MoMo, Telecel Cash), balances and overdue. Dashboard: active / ending / ended / revoked, yearly revenue, money owed, and what needs attention from the daily check-ins (silent, modified, extra machines, over the limits). Renewal reminders by e-mail and WhatsApp 60, 30 and 7 days before the end. Authenticator app required; your password again before signing or revoking. CSV of the whole licence register.
- **How strictly prescription medicines are sold is now a choice** (Settings → Pharmacy, and per branch). For prescription-only and for controlled medicines: pharmacist approves with the prescription (default, as before), prescription details only, patient only, or sell freely. Controlled drugs can be locked to pharmacist approval; a quantity limit and major allergy or interaction warnings still need a pharmacist. Sales made without a pharmacist are listed on **Pharmacy → Sales to sign off** for a pharmacist to sign (or summarised daily), with a CSV for inspections. The till asks only for what the branch requires. Asked for by the first client.
- **Prescription-only and controlled medicines in bulk.** The products file now carries `drug_schedule` (otc / pom / controlled), generic name, strength, form, FDA registration number and active ingredients, in both the upload and *Download current data*. The products list shows each medicine's schedule, filters by it, and **Set medicine schedule** classifies the ticked products at once. A schedule switches on batches and expiry. Before, a medicine could only be classified one at a time on its product page. Asked for by the first client.
- **Every product has a minimum stock.** A company default of 5 of the unit each product is bought in (5 packs, not 5 tablets), ordered up to twice that, for new and existing products (System → Settings → Stock; 0 = off). Your own figure per product and store replaces it (Purchasing → Reorder levels, in any unit, for one store or all; or `min_qty` / `max_qty` in the products file). **Smart levels** worked out every Monday from 12 weeks of sales, delivery time and a safety margin: suggested on **Purchasing → Suggested levels** to accept (default), or applied automatically without touching your own figures. Optional: no default minimum for products not sold in 180 days. **Low stock**: dashboard count, a morning notification to buyers, and an amber **Low** mark on the till. *What to order* now covers every product. Asked for by the first client.
- **Expired stock in a few clicks: Stock → Expiry & returns.** Lists every batch that has expired or expires soon (days left in colour, quantity, value at cost, store, supplier, controlled drugs), with filters. Tick the batches and choose:
  - **Dispose** — method, date, witness and (if the company asks) a certificate; prints a disposal record with signature lines, and a **disposal register** per store and period;
  - **Return to supplier** — for a credit note, replacement stock, a cash / MoMo / bank refund or nothing; prints a return note for the supplier to sign; **Stock → Returns to suppliers** records the settlement;
  - **Mark down** — stickers for stock that can still be sold.
  Every disposal and return is approved by a second person with *approve stock adjustments*, whatever its value; approvers are notified. Controlled drugs always need a witness. New permission **See expiring stock and prepare disposals and returns** (`stock.expiry`, pharmacists, pharmacy technicians, storekeepers and managers). The accounts follow automatically (new account 1350 *Goods returned to suppliers*). New settings (Stock): **warning period** (90 days), **stop selling a batch N days before it expires** (0 = off) and the **evidence kept for disposals** (method and witness by default). Each supplier can have a **return window** (days before expiry). The pharmacy dashboard shows expired and expiring batches. Asked for by the first client.
- **Clear the test trading before go-live:** `php artisan erp:clear-test-trading` lists, and with `--apply --confirm="Company name"` removes, everything traded while testing (till shifts and sales, cash, stock movements and levels, stock and purchasing documents, invoices and payments, prescriptions, loyalty, all accounting entries), after taking a backup. Products, prices, customers, suppliers, staff, devices and settings stay; the audit log keeps the test period and records the clearing. Refused once the company has gone live, or with branch servers. Asked for by the first client before going live.
- **Stock sheet by batch and expiry date:** products tracked by batch (most medicines) get one row per batch with its number, expiry date and quantity. Importing it sets each batch's quantity, adds a new batch with its expiry, and corrects a mistyped expiry date (at once, audited). Before, batch-tracked products could not be updated from the sheet at all. Asked for by the first client.
- **Product location / shelf** ("Shelf B2"): on the product screen and list, in the products import and export, on the stock sheet, and in the till's search list. The stock sheet also shows the bins holding each product, in a warehouse that uses bins.
- **Till shifts: Close shift and Correct the count** (managers, cash set-up permission). Close a shift no till can close any more (till reinstalled or replaced) with the cash there and why; correct a mistyped count with the right amount and why. The shift keeps its original count, the correction is its own record (✎ on the list, hover for details), the difference is posted between cash and cash over/short, and both are audited. Found at the first client.
- **Reprint a till receipt from the back office:** Sales → Till sales → a sale → **Print preview (copy)** or **Print copy** (opens the print window straight away). An 80 mm receipt marked *COPY, not the original receipt* with who reprinted it and when; every reprint is audited (`sale.receipt_reprinted`).
- **Till: Print receipt and Show print preview.** Print receipt prints straight to the desktop till's receipt printer (and says so when none is chosen); Show print preview always opens the print window first.
- **System → Computers:** every computer (browser) that used the back office gets a lasting ID and is listed with who used it last, when and from which address; name it ("Front desk PC") and the audit log shows that name. Audit log filter by computer; click an address to see roughly where it is (ipinfo.io, opened by you, nothing sent automatically). The desktop till's set-up page can **Open the back office** in the app, which then also records the computer's name and MAC address.
- **Prices in the till's search list:** each item shows its price on the price list in use (and each pack size's on its button), beside the stock left, so a teller can check a price without adding the item.
- **Which computer did what:** the audit log records the browser and system for every change and, from the desktop till app (0.25.0), the computer's name, MAC address and address on the shop network. **Sign-ins** (back office: in, out and failed; tills) are in the audit log with a filter; **System → Devices** shows where each till was last used from. Browsers never reveal a computer's name or MAC address, so these come from the desktop till only.
- **Pharmacy and clinic roles:** Superintendent Pharmacist (L4), Medicine Counter Assistant (MCA, L2), Doctor / Medical Officer and Physician Assistant (L3), Nurse and Midwife (L2), Laboratory Technician (L2), beside Pharmacist (L4) and Pharmacy Technician (L2). Only pharmacists dispense prescription medicines; the others see patient records. Offered only where Pharmacy runs; added to existing companies on update.
- **Other AI models:** *System → Settings → AI → Another cloud model* uses Google Gemini, Groq, OpenRouter, Mistral, OpenAI or any OpenAI-compatible service (several have free plans), with its key in `.env` (`AI_CLOUD_API_KEY`). Masking and "keep personal data on your server" apply as for Claude; the monthly budget stays Claude's.
- **The software maker's contact on receipts:** under "Powered by", till receipts (printed and on screen) and printed documents show *Software by SyncLytics: 024 563 6889* and the website. Not shown with a white-label licence.
- **Show stock left on the till while selling** (setting, off by default; asked for by the first client). Each item in the sale and in the search list shows how many are left at the till's store in its base unit (*14 TAB left*), counting what is already in the sale and sales not yet sent; *None left* in red when the sale takes more than the system shows. With the setting off, the till shows no stock figures (the search list showed them before).
- **Pharmacy units:** Tablet, Strip, Ampoule, Vial, Tube, Bottle, Pessary, Suppository and Container (Pack already existed) are added when Pharmacy is switched on, and for companies already running it. Units the company already has (same code or name) are kept as they are. Imports accept a unit by code or name (`TAB`, `Tablet`, `Strips`, `Cont.`). Asked for by the first client.
- **Guide for setting up a new build PC** (`docs/training/09-new-build-pc.md`, internal): what to back up, the tools (including Rust and `npx tauri build` for the desktop till installer), restoring the signing key and client pack, releases and licences, and what to do when a PC is lost.
- Manual 9.7: the desktop till's server address is the server's name, never its IP; how to clear the till's settings and start again. Troubleshooting entry for *Could not reach*.
- **Case study:** installation guide Chapter 19, a real cloud installation (Contabo, Namecheap, Windows `scp`/`ssh`, install script, licence, checks) with the problems met on the way; training checklist *Cloud installation* for SyncLytics staff.
### Fixed
- **A purchasing officer for one branch can add suppliers** (suppliers serve the whole company; before, only a company-wide grant could).
- **Till: "No offline sign-in for you on this till" at payment.** A cashier's till sign-in ended 12 hours after signing in, even in the middle of a busy day; the till then tried to keep the sale offline and showed a misleading message. Now the sign-in lasts 12 hours from the *last use* (an idle till still ends), and if it does end the payment screen says so and takes the cashier's username and PIN, then completes the same sale. Found at the first client.
- **Move products now moves them all.** Moving every product out of a category or brand (e.g. *Others* into *OTHER*) stopped at the first older product that breaks a newer rule (such as a medicine without batches), so nothing moved. A move now changes only the category, brand or tax group (still audited and sent to branch servers), and moves more than 200 products without skipping any. Found at the first client.
- **Shorter stock lines.** On stock adjustment lines, expiry, reason and note sit under **More details** (opens with a click, and by itself when one of them is filled). Serial / IMEI numbers are asked only for serial-numbered products, on adjustments and transfers. The opening-stock *Unit cost* help no longer mentions "Phase 7": it says the cost values your stock and works out profit. Asked for by the first client.
- **Products that never had stock now show on Stock on hand** (at 0), in each store of their industry, from the day they are created; new stores list every product too. Before, a product only appeared there after its first movement. A *Stock* filter shows in stock, out of stock (0) or negative. The stock sheet lists only the store's own industry and shared products. Found at the first client.
- **No double posting.** After an import the page starts clean (the file picker is emptied); importing the very same file again is caught and needs *Import it again* ticked; while any button's action is running it cannot be clicked again (everywhere in the back office); the timesheet and bank reconciliation forms clear after posting. Asked for by the first client.
- **Editing a product no longer says its own barcode "already belongs" to it.** Changing a product's base unit (before stock) created a second base unit and left the barcode on the old one. Now the base unit is renamed in place, its prices and barcodes follow, a barcode moves between units of the same product, and a product never has two base units. A barcode on *another* product is still refused, now naming its SKU. Found at the first client.
- **Add a missing category, brand, unit, supplier, customer or department from the form you are on** (the "+" next to the list): products, styles, purchase orders, supplier bills, customer orders, appointments, memberships, gift cards, staff, returns to suppliers. Same rules, permissions and audit log as their own screens. If what you type already exists (same name, code or phone), the existing one is selected instead of a copy; categories, brands and unit codes can no longer be added twice in any letter case.
- **A wrong base unit can be corrected after stock has moved** (e.g. Pieces → Pack). *Correct the unit* on the product page (or a different `base_unit` in the products update file) renames the unit: 30 pieces become 30 packs; prices, barcodes, stock and history stay; it is in the audit log. To sell in packs as well as pieces, add the pack under *Other units* instead. Found at the first client.
- **The search bar at the top finds everything, not only products.** Customers (also by phone typed as 024…), suppliers, sales receipts, invoices, orders, payments, purchase orders, deliveries, supplier bills and returns, stock transfers, counts, requests and adjustments, prescriptions, expense claims, staff, users, accounts, categories, brands, price lists and more: 37 lists in all, each person seeing only what they may open. Each result shows its details (products: the **SKU** and category, found by name, SKU or barcode; documents: the customer or supplier and status). A record without its own page opens its list filtered to it. Product pickers in forms show the SKU everywhere. Found at the first client.
- **Update products: Download current data was empty.** The update page does not ask for an industry and fell back to shared products only; it now gives every product, or those of the industry chosen at the top. Found at the first client.
- **Opening stock takes several batches of one medicine.** Only the first batch of a product went in; each further batch row was refused as stock history. Now each batch has its own opening balance (with its expiry); the same batch twice, or a product already sold, received or adjusted, is still refused. Found while preparing the first client's go-live.
- **Ubuntu installer: updates no longer stop when Launchpad is unreachable.** Re-adding the PHP package source asks Launchpad's website; an update now skips it when the source is already there, and a first install tries three times. Found when updating the first client.
- **Product imports can no longer create duplicates.** One import used to create and update: a row without an SKU always made a new product, so importing a file again to update it created second copies. Now **Products — create new** refuses rows whose SKU or name already exists, and **Products — update existing** changes products by SKU and never creates. `php artisan erp:merge-duplicate-products` (show, then `--apply`) cleans up earlier duplicates: it keeps the first copies, moves barcodes onto them, removes unused copies and switches off used ones, all audited. Found at the first client.
- **Renamed accounts are traceable without cluttering records.** Records and prints keep the name used at the time. Where the account has been renamed since (shifts, till sales, the audit log, orders, prescriptions, stock documents and more), a small icon shows and hovering gives today's name. **People & access → Users → the person → Name history** lists every change of name and username, with when and who.
- **The new-user form no longer fills in your own sign-in.** The browser's saved username and password appeared in it; it and every other password, PIN and key field now tell browsers they are new details. Found at the first client.
- **The audit log now has the visitor's real address on servers behind the web server** (Caddy). It recorded 127.0.0.1 for everything.
- **SKUs no longer start with "SKU".** Products shared by every industry get a plain number from 100001 (no leading zero for Excel to drop); an industry's products keep its code (`PHARMA-000123`). Existing `SKU-000123` codes are renamed once when the update is installed (shared: `100123`; in an industry: its series), audited and synced. A product moved to another industry takes that industry's series if its SKU was given by the system; SKUs typed in from an old system never change.
- **Product imports go to the right industry.** Imported products had no industry, so they showed in every industry's catalogue. The import page now asks **For which industry?** (or *Shared by all industries*) and refuses to check or import until it is chosen; an optional `industry` column can name another for single rows, and *Download current data* gives the chosen industry's products. **Move to industry** on the products list fixes products already in the wrong one (stock and prices stay; system-given SKUs take the new industry's series). Found at the first client.
- **You can see where you are in the back office.** The current menu item has the brand colour, a bar on the left and a bold label, its menu group's heading is coloured too, and the current tab is underlined, in light and dark mode (before, dark mode showed a near-invisible tint). **File pickers** (*Choose File* on Import data and Branding) are now proper buttons with a hand cursor. One stylesheet, `public/css/seslabs/admin.css`, loaded on every back-office page.
- **A long import no longer holds up the whole system.** A file was imported in one transaction, holding the audit log for minutes, so exports, sales from the tills and every other change waited behind it (downloads "took forever" and the back office felt slow). Rows now go in batches of 50; all or nothing is kept by checking the whole file first. Opening balances and stock adjustments, whose rows make one document, stay in one piece. Found at the first client.
- **System → Health no longer fails with a server error.** The scheduler stored its last-run time in the cache as a date object, which Laravel 13 will not read back from a server's file or database cache. It is now a plain timestamp; an old value is ignored until the next run a minute later. Found on the first client server.
- **Faster back office over long or unsteady lines:** the Ubuntu installer opens 443/udp, so browsers can use HTTP/3 (fewer round trips, copes with lost packets). Found at the first client, whose shop reaches the server in Europe in 150–230 ms.
- **Importing a long product list no longer fails with "Error while loading page".** Checking or importing a few thousand rows takes minutes, and the server stopped every request after 30 seconds. Found at the first client.
- **Barcodes keep their leading zeros through Excel.** The template and current data download as Excel (CSV still offered), with codes as text; CSV downloads write such codes as `="0123…"` so Excel keeps them. On import, zeros Excel dropped are put back when the check digit proves them (EAN-8 and UPC-A), whole numbers Excel wrote as `6001067000123.0` or in full scientific form are turned back into digits, and a barcode Excel shortened (`6.00107E+12`) is refused with how to fix it.
- **Desktop till: a wrong server address can always be corrected.** The app now checks that the server answers before saving it, and starts on its set-up page, which opens the server when it answers. A server that has answered before still opens when it cannot be reached (selling offline); one that never answered (a mistyped address, an IP address instead of the name) brings the set-up page back with an explanation. Before, a wrong address opened a blank window with no way back, and reinstalling did not help because uninstalling keeps the settings. Found at the first client's shop.
- **Cash count by notes and coins laid out properly**, on the till's *Close shift* and in the back office's cash desk and income control. The boxes no longer overflow their columns. Notes and coins sit in their own groups (side by side on a PC, one under the other on a phone), each line shows what it comes to, and the running total sits underneath. Still blind: the expected figure is never shown.
- **Only what the business runs is offered** (owner: "for pharmacy, kitchen things should not show"):
  - device types: a kitchen display only at a branch with the Restaurant module; the self-checkout kiosk (not built) never;
  - roles: industry roles (pharmacist, waiter, kitchen staff, technician, tailor, stylist, sales reps, production roles, rider) only where the industry runs, and HR roles only with HR licensed. A role someone already holds stays listed;
  - settings: industry sections (Restaurant, Pharmacy, Grocery, Fashion, Services, Distribution) only where the industry runs. Saving no longer touches the hidden sections' values;
  - message templates: table bookings only with Restaurant, appointments only with Services.
- **Ubuntu installer no longer stops silently at step 9** on Ubuntu 24.04 (the SSH port lookup failed when SSH is started on demand). Any unexpected stop now names the line. Found on the first client installation.
- **The signed release manifest now reaches servers** (`bootstrap/release-manifest.json`). It was in `storage/`, which installers keep on updates, so the tamper check and the client build stamp were silently off. `release:build` also includes the server's built assets (the online shop's live updates).

## [0.34.3] — 2026-10-14 · Shared server option
### Added
- **Several small clients on one Ubuntu server** (owner: one server per client is the standard; sharing is an option for small businesses starting out).
  - `install.sh --instance <name> --domain <name's address>` installs a separate copy with its own folder, database and role, system user, PHP-FPM pool (on demand), live-updates port (8081 and up), cron, Reverb service, backups, licence and update timing.
  - Caddy now uses a main file importing `/etc/caddy/sites/*.caddy`, one site file per copy. The standard installation behaves as before.
  - Private storage (backups, uploads, sessions, logs) is closed to other users of the server.
  - CI installs a second copy beside the first, then checks both answer, the second cannot be read by the first, and an update keeps its port.
- **Docs:** Chapter 5.0 (shared server: install, update, sizing, moving a client out, removal); Contabo example in 5.1.

## [0.34.2] — 2026-10-13 · Speed and clean-up
### Changed
- **Names in capitals:** product, generic name, category, brand, unit, supplier and customer names (and contact names) are stored in capitals for one uniform list; addresses, notes, e-mails and passwords are never changed. Names already in the system are converted once when this version is installed.
- **After posting, approving, sending or cancelling a document its page opens again**, so it shows the new status and only the buttons that still apply (no Post / Edit left active). On every document page.
- **The menu section you are in stays at the top of the sidebar.**
- **Stock adjustment lines on one row, numbered:** product, change, quantity, **Available** (and of the batch, when given), **After** (red below zero) and **Value** at average cost, with the adjustment's total and a note when a manager must approve it. Batch, expiry, unit cost, reason and note sit behind a **Details** drop-down at the end of the line (open by itself for batch-tracked products; what is typed is kept while it is closed). A warning when the same product and batch is on two lines. **Transfers, stock requests, purchase orders and customer orders** show the stock available (both stores on a request) and the same warning; every line form in the back office numbers its lines. Asked for by the first client.
- **PHP code cache on Windows:** the installer now switches on OPcache, which was off, so PHP no longer recompiled the application on every request. It also sets a larger file-location cache. Ubuntu and Docker get the same tuning.
- **Screens cached at install and update:** `php artisan filament:optimize` runs after `optimize` in the Windows, Ubuntu and Docker installs (Blade components and icons).
- **Browser caching:** versioned files (till code, back-office styles, scripts and fonts) are kept by browsers for a year. Docker's nginx now compresses responses, as Caddy already did.
- **New installations:** `LOG_LEVEL=warning` and `CACHE_STORE=file`, saving a database round-trip on each rate-limited till request.
- **Database:** every foreign-key column now has an index (317 had none, 61 of them `tenant_id`, which nearly every query filters on). Composite indexes added for the newest-first sales, stock movement and invoice lists, plus a trigram index for customer-name search. A test (`DatabaseIndexesTest`) stops new tables from missing one.
- **Fewer queries:** price saves load units and price lists together; payroll loads departments with employees; the modifier list and the journal view no longer query once per row.
- **Till:** barcode scans and product search use an index built once per catalogue, instead of walking every product on each scan or keystroke. The search stops at the first page of results. The pay-on-bill effect now runs only when needed, not after every render.
### Added
- **Slow pages** (System → Health): every page or till call slower than `ERP_SLOW_REQUEST_MS` (1 s) is noted with its database reads, never with the query string. The Health page lists the worst of the last 7 days; kept 30 days.
- **Health checks:** *PHP code cache (OPcache)* (On or Off, from the web server), and *Slow pages (last 24 hours)*.
- **Updates back up first:** the Windows setup and `install.sh` take a backup with the installed version before replacing anything, and stop without changing anything if it fails (`-SkipBackup` / `--skip-backup` to override). Chapter 12.4 now leads with this one-step update.
- **`erp:load-test`** also times the trial balance, profit and loss, balance sheet, VAT return, product and customer search and the till catalogue on the real data, marks anything over a second *SLOW*, and shows the data size.
- **Sizing table** by business size (installation guide, Chapter 3).
### Changed (more)
- **Books within a minute:** automatic posting runs every minute (was every five).
- **Till code tidy-up:** screen files export only screens (`recordVisit` moved to `visits.ts`); clocks start from lazy initial values. 7 of 13 lint warnings left, all deliberate (load-on-open effects, today's date).
### Checked
- `composer audit` and `npm audit`: no known vulnerabilities. Type check, till tests and build clean. `php artisan optimize` and `filament:optimize` succeed on this code.

## [0.34.1] — 2026-10-13 · Industry menus, refused saves, system SKUs
### Fixed
- **Module menus follow the industry chosen at the top.** With an industry chosen, only its own menus show (Pharmacy, Restaurant, Electronics, …). With *All industries*, every installed industry's menus show. Pharmacy screens were shown on permission alone; they now need the module, like the others (`ModuleService::enabledAnywhere` follows `IndustryContext`).
- **A refused save on a custom screen** (for example switching a second industry module on for a branch under System → Modules) showed an error page. It now shows only *Not saved* with the reason, on every screen (Livewire exception hook for Filament's `Halt`).
### Added
- **Grocery menu** (shown where Grocery runs, and with Grocery or All industries chosen):
  - **Markdowns:** near-expiry markdowns, stickers and expired write-offs for the grocery stores' warehouses only;
  - **Scale items:** weighed products with scale code, SKU, unit and retail price, exportable to load the scales.
### Changed
- **SKUs are given by the system:** the industry's code and a six-digit number (`PHARMA-000123`, or `SKU-000001` for shared products). They are never typed and never change, so they cannot be duplicated.
  - The product import leaves SKU empty for new products, and keeps codes brought from a previous system so their prices and opening stock still match.
  - The service-charge and alteration settings now say to copy the SKU the system gave the product.

## [0.34.0] — 2026-10-13 · Separate books per company
### Added
- **Legal entities** (*Company → Legal entities*): the group's registered companies, with name, registration number, TIN, VAT number and address.
  - Exactly one is the head office company.
  - An entity cannot be switched off while in use.
- **Separate books per industry is the default** (owner, 2026-10-13; setting *Separate books for each industry*, on).
  - Each industry gets its own company when first switched on, named after it, plus a head office company if there is none. The owner fills in each one's TIN.
  - Switching the setting off returns all industries to the head office company's books; switching it on gives each its company again.
  - Installations already running keep one set of books (migration), because switching mid-year would split their figures.
- **Per industry:** the company can be changed under *Company → Industries → Books*. Two industries may share one company.
  - Its branches post into that company's books (`journal_lines.legal_entity_id`, backfilled).
  - Their receipts and invoices carry its name and TIN.
  - Their E-VAT submissions go under its TIN.
- **Automatic amounts owed between companies:** any entry touching two companies is balanced inside each one on the new account *1250 Due from / to group companies* (automatic, with the other company as the party). This covers expenses one company pays for another, shared head office costs and stock sent between them.
- **Finance → Reports → Books:** a filter for one company's own books (trial balance, P&L, balance sheet, ledger, profit by industry), or the whole group consolidated.
  - The VAT return is per company, for its own branches' sales.
  - The ledger check proves each company's books balance and that both sides agree on what they owe each other.
### Changed
- Goods received on a transfer clear the **sender's** stock in transit, so a transfer between industries or companies leaves nothing stranded on either side.
- Receipts fall back to the head office company, not merely the first one created.
- Docs: installation guide 8.0 (*Separate books*); accountant guide.

## [0.33.0] — 2026-10-13 · Industries (part C): accounts by industry
### Added
- **Industries as profit centres** (owner decision: one set of books first; separate books per industry later):
  - every journal line carries its branch's industry when posted (`journal_lines.industry_id`). Existing lines are tagged by a migration. Head office and shared costs stay company-level.
  - **Finance → Reports → Profit by industry:** income, cost of sales, expenses and net profit per industry, plus a *Company* column.
  - an **Industry** filter (or *Company*) on the trial balance, profit and loss, balance sheet, account ledger and budget vs actual. It starts on the industry chosen at the top.
- **Sharing head office costs between industries by sales:** off by default (owner); *System → Settings → Finance*.
  - When on, *Share head office costs* on Profit by industry posts one journal for the month, splitting each company-level cost account by the industries' sales, to the pesewa.
  - Each month is shared once; reversing the journal allows it again.
- Stock moved between industries at cost shows in each industry's stock value, through the existing transfer postings.
### Changed
- Reversals keep the original lines' industry.
- **Docs:** installation guide 8.0 (Accounts by industry); accountant guide.

## [0.32.0] — 2026-10-13 · Industries (part B): stock requests
### Added
- **Stock requests** (*Stock → Stock requests*, numbers `SRQ-`): a branch asks another for stock in its own catalogue's items.
  - Between sister branches of one industry (or head office), the supplier **sends** it (any line can be 0) or **rejects** it with a reason. Sending creates and dispatches the transfer; receiving it closes the request.
  - **Between two industries**, both sides approve first: a manager of the asking branch other than the requester, then a manager of the supplier. The supplier picks its own matching product for each item. The goods move at the sender's average cost, one base unit for one base unit, as the receiving catalogue's product, with batches of the same number and expiry.
  - The menu badge counts requests waiting on you, to send or to approve.
- **Permissions:** *Ask another branch for stock* (`stock.request`: storekeeper, supervisor, pharmacist, production, warehouse, branch and general managers) and *Approve stock requests between industries* (`stock.request.approve`: warehouse, branch and general managers). Core 0.16.0.
### Changed
- Transfers keep the industries apart. A direct transfer between branches of two industries is refused (use a request), and a branch cannot send or stock another industry's products.
- Stock requests replicate with transfers (*warehouse* group).
- **Docs:** installation guide 8.0; storekeeper and manager guides.

## [0.31.0] — 2026-10-12 · Industries (part A)
### Added
- **Industries** (owner decisions 2026-10-12): a level between the company and its branches.
  - Each branch belongs to one industry (Pharmacy, Grocery, …), and an industry has any number of branches.
  - Head office or a central warehouse may be company-level.
  - Switching an industry module on for a branch makes it a branch of that industry; the industry is created on first use, with a migration backfill for existing branches. A second industry module on the same branch is refused.
  - Sales & Distribution is an add-on that sits alongside any industry.
  - *Company → Industries* lists them (code, module, separate legal entity for later); branches have an Industry field.
- **Industry access scope:** a role granted at *Industry* covers all that industry's branches, for industry managers. Branch grants still limit a pharmacist to their own pharmacy.
- **Industry switcher** at the top of the back office (*All industries* / each industry), for people who see more than one. Every branch-filtered screen narrows to the chosen industry (`Erp::branchIds`), and products and price lists filter on it too.
- **Separate catalogues:**
  - products and price lists have an industry (default: the one chosen at the top), and existing ones are *shared* until moved;
  - a branch's till receives only its industry's products and lists (plus shared ones), with the catalogue cache key per industry.
- **Dashboards:**
  - *All industries* shows each industry's sales today and this month (*Industries*);
  - a chosen industry shows its own highlights: branches, stock value, prescriptions today and batches expiring in 90 days (Pharmacy), or batches expiring in 7 days (Grocery).
- **Only purchased and installed industries show:**
  - the set-up wizard, *System → Modules* and the industry pickers list only the modules in the licence;
  - the industry switcher and dashboards list only licensed industries that are switched on at a branch;
  - a module dropped from the licence keeps its records but its screens and fields are hidden.
- **Docs:** installation guide 8.0 (industries), 8.1 (licensed modules) and 7 (Step 4b).
### Changed
- A branch runs one industry module (the wizard test's "Food Court" no longer combines Restaurant with Grocery). The penetration-test copy now has one branch per industry (Branch A grocery, Restaurant, Pharmacy, Services), with head office company-level.

## [0.30.0] — 2026-10-12 · Cash control: vaults, Teller → Cashier → Income Controller
### Added
- **Cash control with vaults** (setting *Tills and cash → Cash control with vaults*, off by default; owner decisions 2026-10-12).
  - **Shifts:** *Morning* (07:00–14:00) and *Afternoon* (14:00–21:00) by default; they can be changed and more added (**Cash → Shifts and vaults**).
  - **Vaults:** each till has one vault (a cash tray with its own standard float) per shift.
  - **The chain:**
    - The **Cashier** issues the float and assigns the teller (**Cash → Cash desk**).
    - The **Teller** can only open the till on that vault, confirms counting the float, and closes with a count note by note and coin by coin. They are not shown the expected figure.
    - The Cashier receives and counts the tray **blind**, and hands the day to the **Income Controller** (**Cash → Income control**), who counts it blind again.
    - A count that differs from the previous person's gets one blind recount; the second count stands.
  - **Differences** are recorded against the person responsible and decided by the Income Controller: cash over/short, or charged to the staff member. A charge is recovered from pay as a staff loan of the new kind *Cash shortage*, over up to 12 months, and needs an employee record.
  - **Bank deposit:** the Income Controller records it with the slip number, as a money transfer the bank reconciliation ticks off.
  - **Separation of duties is enforced:**
    - nobody issues a vault to themselves or receives their own;
    - the Income Controller cannot receive a handover they made;
    - nobody decides their own difference.
- **Books:**
  - new accounts 1115 *Cash with cashiers* and 1125 *Cash differences awaiting approval*;
  - every move is an append-only `cash_movements` row (protected by a database trigger), posted by the auto-poster (new kind *cash*): office → till (float) → cashier → office → bank;
  - shifts on a vault no longer post their own over/short.
- **Roles:**
  - **Teller** is the former *Cashier* role, renamed by migration; existing grants keep working.
  - New **Cashier** (level 3) and **Income Controller** (level 4).
  - Eight `cash.*` permissions (Core 0.15.0), given to General Manager, Finance Manager, Branch Manager (set-up and view) and Auditor (view).
- **Till:**
  - the open-shift screen shows the vaults issued to the signed-in teller;
  - the close screen counts by notes and coins (GH₵200 to 1p), with a running total;
  - offline opens and closes carry the vault and the count.
- **Sync:** shifts and vaults travel with company set-up (down); vault sessions, handovers, differences and cash movements form the new *cash* group (both ways).
- **Docs:**
  - installation guide 7 (Step 14, cash control), 17.7 and 18.2;
  - new training guide *Cashier and Income Controller*; the quick card is now the *Teller quick card*;
  - user manual;
  - the penetration-test accounts now include a teller, a cashier and an income controller.
### Changed
- The person at the till is called **Teller** in reports, the sales list and the AI assistant (the data field is unchanged).

## [0.29.3] — 2026-10-12 · Granting roles on a licence without HR
### Fixed
- **"You can't grant Cashier here: you don't hold all of its permissions"** for the owner, on any installation licensed without HR & payroll (found on a test PC).
  - Cause: Cashier, like most built-in roles, includes HR's "request leave", which the licence switches off for everyone. The check that the granter holds each of the role's permissions therefore always failed.
  - Fix: that check now looks at the permissions the granter holds through their own roles (`Authorizer::holds`), whatever the licence switches off. What anyone can actually use is still decided by the licence.
  - The escalation rule is unchanged: someone without HR rights (e.g. IT Admin) still cannot hand out an HR role.

## [0.29.2] — 2026-10-12 · SyncLytics' licence signing key
### Added
- **SyncLytics' production signing key** (`syn-2026-1`):
  - its public half is now part of the software (`config/license.php`), so installations accept licence keys from SyncLytics;
  - until now only development keys existed, and an installer-built server could not be activated at all;
  - the private half is kept outside the repository.
### Fixed
- `license:issue --checkin=0` now issues a key without a check-in requirement, as documented (it silently became 30 days).

## [0.29.1] — 2026-10-12 · First-run fixes (found on a test PC)
### Fixed
- **A new owner could not set up two-step sign-in** ("500 Server Error" on *Set up two-factor authentication*).
  - Cause: an installation that is not yet activated is read-only, and saving the two-step secret and recovery codes was blocked like any other change. Two-step sign-in comes before the licence page, so the owner could reach neither.
  - Fix: securing one's own sign-in is now allowed before activation. It is still audited. Business data stays read-only until the licence is entered.
  - `FirstSignInTest` follows a real first sign-in: two-step set-up, then the licence page, then the setup wizard.

## [0.29.0] — 2026-10-12 · Ubuntu server: Caddy and HTTPS always
### Changed
- **The Ubuntu script (`installer/ubuntu/install.sh`) now always serves over HTTPS with Caddy** instead of nginx, which served plain http unless a domain was given. Caddy is installed from its official signed apt source; certbot is no longer used.
  - With `--domain`: a Let's Encrypt certificate, fetched and renewed automatically.
  - Without a domain: the server's own certificate authority for its IP address and host name. Devices trust it once via `http://<server>/ca.crt` (guide 4.9); the server trusts it too (`update-ca-certificates`).
  - Same rules as on Windows: only one handler per request; `.env` and other hidden files give 404; the till app's deep links fall back to its index; live updates are proxied at `/app`; the admin API is off; the `Server` header is removed.
- **Live updates** (Reverb) now listen on 127.0.0.1 only, where before they were reachable from the network on 8080. They are switched on by default, with keys created once and `REVERB_PUBLISH_*` set to the local service. They now also run in the test installation.
- **Firewall:** the script switches on `ufw` with only SSH (on its configured port), 80 and 443, and removes an old 8080 rule.
- **Updates:** re-running the script retires the old nginx site, and stops nginx if it served nothing else. It stops with a clear message if another program holds port 80 or 443. It moves `APP_URL` to https and sets `SESSION_SECURE_COOKIE=true`.
- **CI** installs over an nginx-based installation and checks:
  - nginx is retired;
  - the sign-in page answers over https;
  - `.env` gives 404;
  - the till deep link works;
  - Reverb is running and on loopback only;
  - an update run comes back up.
- **Installation guide:**
  - 5.0;
  - 5.4 (Caddy instead of nginx);
  - 5.6 (`APP_URL` is always https);
  - 5.7 (Caddy by hand), 5.8 (firewall) and 5.9 (live updates on loopback), rewritten;
  - 3, 4.9, 9.2–9.3, 12 and 18.4.
  - The browser-flag workaround is only for a server set up by hand without https.
- **Not changed:** the Docker image, which runs behind the host's own HTTPS proxy.
### Added
- **The publisher's contact details** (owner, 2026-10-12):
  - Hotline 024 563 6889; info@synclyticsenterprisesystems.com; synclyticsenterprisesystems.com.
  - The Licence page shows them next to the installation code. Licence messages that say whom to contact now read "SyncLytics (hotline …, e-mail …)" (`Branding::vendorContact()`).
  - "Powered by SES Labs" links to the website.
  - Problem reports and pilot reports go to SyncLytics support when the go-live plan names no address.
  - New `BRAND_SUPPORT_PHONE` and `BRAND_SUPPORT_EMAIL` settings. A reseller that sets `BRAND_VENDOR` gets none of SyncLytics' contacts by default.
- **Installation guide:**
  - "Who to contact" in About, with the address and office numbers;
  - 6 (licence) and 13 (getting help) show the contacts;
  - where the guide meant the company, it now says SyncLytics instead of SES Labs (chapters 1, 6, 7, 8, 9);
  - 18 lists the new settings.
- **Pentest documents:** the request for quote and the scope carry the company contacts.
### Fixed
- **A brand-new installation looped between the licence page and the setup wizard** ("redirected too many times", seen on a test PC). Before activation everyone was sent to the licence page, and before setup to the wizard, including from the licence page. The licence page is now left alone by the wizard redirect: activate first (guide chapter 6), then set up (chapter 7). Covered by `FirstSignInTest`.

## [0.28.0] — 2026-10-12 · Windows server: production web server and HTTPS
### Changed
- **The Windows installer no longer uses PHP's built-in development server over plain http on port 8010.** It installs:
  - the **Caddy** web server (version pinned, download checked against Caddy's published SHA-512 checksum);
  - four **PHP FastCGI workers**, which restart if they stop;
  - **HTTPS only**, by setup:
    - this PC only: `https://localhost`;
    - shop network: `https://<address>` and `https://<computer name>`, with the server's own certificate authority. Devices trust it once from `http://<server>/ca.crt`; the key is readable by administrators only;
    - internet name: a free Let's Encrypt certificate, fetched and renewed automatically (new optional wizard page and `-Domain` / `-Email`).
- **Only ports 80 and 443 are open to the network.**
  - Port 80 only redirects, and hands out the certificate on a shop network.
  - The PHP workers (9001–9004) and live updates (8080) listen on 127.0.0.1 only. Live updates are reached through `/app` on 443.
  - The Caddy admin API is off.
  - `.env` and other hidden files answer 404.
- **Live updates work out of the box.**
  - The installer creates the Reverb app keys.
  - The server publishes to Reverb on the same PC (new `REVERB_PUBLISH_HOST/PORT/SCHEME`).
  - Tills and shop pages are told the public https address (`broadcasting.connections.reverb.client`).
- **Running the installer again (an update)** stops the old tasks and processes, removes the old `SES Labs Web` task and the 8010/8080 firewall rule, and moves `APP_URL` to https with `SESSION_SECURE_COOKIE=true`.
- **Uninstalling** removes every task, the firewall rule and the server's certificate authority from the trusted list.
- **CI** checks the installed server:
  - it answers over https;
  - `.env` gives 404;
  - deep links into the till app work;
  - 8010 is closed and 8080 is local only;
  - a second (update) run comes back up.
- **Installation guide:**
  - 4.0 and 4.6;
  - 4.8 rewritten (Caddy by hand);
  - new 4.9 (trusting the server on PCs and Android);
  - 1, 2, 6, 7, 9.2–9.4, 13 and 18.4.
- **Other:** the browser-flag workaround (9.3) is now needed only for an Ubuntu server without a domain. The pentest scope describes the new layout.

## [0.27.0] — 2026-10-12 · Penetration test pack
### Added
- **`docs/pentest/`**: everything needed to have an outside firm test SES Labs before the first internet-facing pilot (owner decisions: test machine at the SyncLytics office, grey box, Ghana-based and international firms, certified testers).
  - Scope and rules of engagement: OWASP WSTG / ASVS level 2 / API Top 10, CVSS 3.1, forbidden actions, deliverables, free retest.
  - Request for quote: size table, tester certifications (OSCP/OSWE/CREST or equivalent), weighted evaluation.
  - Building the isolated test machine.
  - Findings handling: fix deadlines by severity; Critical and High block the pilot; contract clauses.
  - The two documents for firms are also in `docs/pentest/pdf/` (`npm run pentest`), marked Confidential.
- **`php artisan erp:pentest-setup --license=<key or file>`** fills a new, empty installation with:
  - two made-up companies, to test company isolation;
  - one sign-in per kind of role (owner, general manager, accountant, auditor, IT admin, branch manager, supervisor, cashiers), with till PINs;
  - sample data;
  - a till waiting to be paired;
  - a wide API key and a read-products-only one.
  It activates the test licence first and is all-or-nothing. Every secret goes to a private file, nothing to the screen. It refuses to run where a company already exists.
- Launch checklist line 21 and installation guide 17.9 (the independent security test); 18.5 lists the command.
### Changed
- `scripts/training.mjs` builds PDFs for any docs folder (`node scripts/training.mjs <folder> [pattern]`), with an optional footer note.

## [0.26.0] — 2026-10-31 · Product name and branding
### Changed
- The product is now called **SES Labs** — *Engineering Solutions. Empowering Businesses.* — with the owner's SES lettermark (traced as vector in `branding/product/ses-lettermark.svg`; app icon = the full SES on a white tile) (one setting: `config/brand.php` / `BRAND_NAME`; artwork in `branding/product`). The product name replaces the company name on screens, messages, installers (`C:\SESLabs`, `SESLabsDB`, `/var/www/seslabs`, Docker image `seslabs`), the desktop till ("SES Labs Till"), guides. Webhook headers are now `X-Webhook-Event`, `X-Webhook-Delivery`, `X-Webhook-Signature` (and `X-Webhook-Timestamp`, `X-Webhook-Id` for the generic REST shop). The installation guide is `SES-Labs-Installation-Guide.pdf`.
### Added
- **Product brand** files (mark, logo, dark logo, built by `branding/product/compose.py`) and `npm run brand`, which makes every favicon, home-screen icon (incl. maskable), the Windows `.ico`, the desktop till's icons and name, and the guide-cover logo from it.
- **Client branding** (Company → Branding, and a "Your brand" step in the setup wizard): logo, dark-background logo, square icon and brand colour, shown on the back office, the sign-in page of a single-company server, tills (icon, accent, receipt logo — printed as dithered black-and-white on thermal printers, cached for offline), invoices and other prints, PDF exports and the online shop. The colour is suggested from the logo, with a readability warning; a monogram (initials on the colour) stands in until an icon is uploaded. Uploads are checked and re-encoded; SVGs are cleaned and served with a locked-down content policy. Logos sync to branch servers and are in backups. Practice companies copy them.
- **Publisher**: SyncLytics is named as the company that makes and licenses SES Labs: licence messages, the installers' and desktop till's Publisher and copyright, and the guide cover (`BRAND_VENDOR` for a reseller).
- **White-label**: "Powered by SES Labs" in footers and on receipts and documents, removed by a licence that names `white_label`.

## [0.25.0] — 2026-10-30 · Phase 14 Pilot and launch
### Added
- **Data migration** from Excel/CSV, **QuickBooks** and **other till systems** (Loyverse, Square, Lightspeed, Odoo…): a "Coming from" choice on Import data matches the old system's column names; SKUs and supplier codes made from names when missing; QuickBooks sub-items and types understood. New imports: chart of accounts, opening trial balance (one opening journal; control-account lines skipped), customer balances (negative = store credit), supplier balances, loyalty points, gift cards and store credit — all posted against "Opening balances (to clear)".
- **System → Go-live**: the plan (data sources; parallel run / one day / one till first; one shop / several / internal dry run), an ordered checklist that ticks itself from the data, the figures check against the old system (with the ledger tie-out), the parallel run (old system's daily totals next to ours), the go-live backup, go live and roll back.
- **Practice company** for training: a copy of branches, tills, settings, products, prices and stock with made-up customers; staff keep their password, PIN and two-step code (e-mail with "+practice"); a PRACTICE bar everywhere; nothing is sent to GRA, customers, online stores or webhooks.
- **Report a problem** in the back office and on the till (with the page, versions and recent errors), e-mailed to support; System → Problem reports. **Pilot report** e-mailed every evening during the pilot (`erp:pilot-report`).
- **Training material** (`docs/training`, `npm run training`): cashier quick card, supervisor, storekeeper, accountant and manager/owner guides, video scripts. Installation guide chapter 17 "Going live" with the rollback plan (reference is now chapter 18).

## [0.24.0] — 2026-10-29 · Phase 13 Hardening
### Added
- **Automatic encrypted backups** every night (database, settings, uploaded files; Argon2id + XChaCha20-Poly1305) to a USB/second-drive folder, S3-compatible storage, Google Drive or SFTP, with retention per destination; weekly check (decrypt, read, restore drill into a scratch database); `erp:backup`, `erp:backup:restore`, `erp:backup:key`; System → Backups.
- **GRA E-VAT** with three selectable modes (each sale as it happens with the GRA code/QR on the receipt, a daily batch, or invoices only); retries; Finance → GRA E-VAT.
- **System → Health** / `erp:health` (scheduler, relay, backups and restore check, disk, live-site settings, HTTPS, e-mail, licence, stuck queues).
- **Installers:** Windows `setup.exe` (Inno Setup + `install.ps1`: PostgreSQL 17, PHP 8.4, Composer, start-up tasks), Ubuntu `install.sh`, Docker image + compose; all built and smoke-tested in CI.
- **Desktop till (Tauri):** silent ESC/POS receipt printing (Windows printer or network 9100), cash-drawer kick after cash, scale reading on COM ports, locked to the shop's server.
- Security headers on every answer; WCAG 2.2 AA automated checks of the till (contrast fix); `erp:load-test`; security review, performance results, launch checklist.

## [0.23.0] — 2026-10-28 · Phase 12 Reporting, notifications, integrations
### Added
- **Messaging:** SMS through Hubtel, Arkesel, mNotify or any gateway (webhook) — the client chooses; WhatsApp Business (Meta Cloud API, approved templates; off until keys); e-mail through any SMTP server. Editable templates with on/off per message; message log with automatic retries; test buttons.
- **Notifications:** back-office bell for approvals waiting (purchase orders, bills, stock adjustments, deliveries, counts, van settlements, expense claims); customer messages for invoices and payments (off by default); booking and appointment messages now through the chosen provider.
- **Digital receipts** from the till by SMS, WhatsApp or e-mail.
- **Report builder:** 8 datasets, group-by and figures, periods, branch and filters, drill-down to the rows and source documents, totals; saved and **scheduled reports** (daily/weekly/monthly) by e-mail with the file, WhatsApp or the bell.
- **Excel (.xlsx)** export everywhere and Excel import with preview and column matching.
- **Dashboard** headline figures by role.
- **Public REST API** (`/api/public/v1`) with scoped keys acting as a person, signed webhooks with retries, OpenAPI 3.1 description.
- **Accounting export** for QuickBooks Online, Xero and Sage 50 / Pastel.
- Permissions `reports.build`, `reports.schedule`, `messaging.view`, `messaging.templates`, `messaging.manage`, `api.manage` (Core 0.13.0); commands `erp:reports`; installation guide Chapter 16 (reference is now 17).

## [0.22.0] — 2026-10-27 · Phase 11 Insights and AI
### Added
- **Insights** (no AI needed): demand forecast with weekday, payday and Ghana public-holiday effects, reorder quantities and min/max; stock health (dead stock, overstock, expiry risk, transfers between branches); customers (RFM segments, regulars who stopped coming, bought together, next-best offer); pricing (low margins, markdowns, promotion uplift); 8-week cash-flow forecast; loss prevention (cashier risk scores).
- **Alerts**, refreshed nightly (`erp:insights`): running out, will expire unsold, low margin / below cost, unusual till patterns, cash shortfall; dealt with / not a problem.
- **AI assistant** (off by default): local model through Ollama or Claude within a monthly budget; **Ask your business** copilot over read-only reports within each person's access (quick questions work without AI); **Scan an invoice** into the supplier bill form; **Write description (AI)** for products; AI usage log with masked prompts and cost.
- Privacy: names, phones and e-mails masked before any cloud call; personal data kept on the server (setting).
- Permissions `insights.view`, `insights.loss_prevention`, `ai.copilot`, `ai.usage.view` (Core 0.12.0); settings under System → Settings → AI; `ANTHROPIC_API_KEY` in `.env` (optional).
- Installation guide: new Chapter 15 (insights, installing Ollama, switching the assistant on, safety); reference is now Chapter 16.

## [0.21.0] — 2026-10-26 · Phase 10f Manufacturing
### Added
- **Work centres** with cost per hour (labour + overhead) and hours per day.
- **Bills of materials:** multi-level (sub-assemblies), materials with expected loss, by-products, routing of operations, quality check flag; draft → in use → replaced with revisions; loop check; estimated cost per unit.
- **Work orders at actual cost:** release (copies the BOM; optional sub-assembly orders), issue and return materials, backflush of materials and operations on output, recorded time, scrap, quality checks by a separate inspector, finish (left-over cost to production differences), cancel, job card PDF.
- **Production planning (MRP):** what to make and what to buy, level by level, from customer orders, reorder levels and open work orders; raise draft work orders; work centre load.
- Accounts 1340 Work in progress, 5500 Labour and overhead charged to production, 5600 Production cost differences; automatic posting of production costs.
- Permissions `manufacturing.setup`, `manufacturing.produce`, `manufacturing.qc`; roles Production Manager, Machine Operator, Quality Inspector; module Manufacturing 0.1.0; sync group `production`.
- **Container deposits:** setting to book them as a liability (2340 Container deposits held, containers out as asset 1330) instead of sales.

## [0.20.0] — 2026-10-24 · Phase 10e Sales & Distribution, themes
### Added
- **Vans:** a van is a warehouse with its own till (the rep's phone sells fully offline); load and unload from the depot; end-of-day **van settlement** (expected vs counted, unload, cash from the shift, approval by another person, settlement sheet PDF).
- **Routes and visits:** routes with weekdays and customers in order; on the phone **Route (F3)** with Sell / Take order / No order / Closed and GPS; visits offline-queued; Visits list with map links.
- **Orders for delivery** taken on the phone (credit-checked, on hold over the limit), offline-queued.
- **Credit sales from the van** within the customer's limit (existing on-account tender and offline checks).
- **Rep targets and commission:** monthly targets; rep commission on van sales through payroll; **Rep performance** report (sales vs target, strike rate, orders, collections, missed customers, empties held).
- **Returnable containers (empties):** deposit lines added automatically; empties handed back as minus lines; deposit paid out in cash when only empties come back.
- **Themes:** System / Light / Dark on the till (every screen), in the back office (profile menu; custom pages fixed for dark) and in the online shop.
- Permissions `distribution.routes`, `distribution.settle`; Van Sales Rep can use the till; module Sales & Distribution 0.1.0.
### Fixed
- Released modules now switch on at branches that had reserved them in the setup wizard (missed in earlier releases).

## [0.19.0] — 2026-10-23 · Phase 10d Data import & export, stock adjustments
### Added
- **Export everywhere:** every back-office list and report page has **Export → CSV (Excel) / PDF** with the current search, filters and sort (all pages). PDFs carry the company, title, filters, who printed it, page numbers and the licence reference; CSVs have a UTF-8 byte-order mark and are protected against formula injection. Every export is audited; read-only licences block exports.
- **Import data (CSV)** (System menu, and shortcuts on Products, Customers, Suppliers, Stock adjustments, Stock counts): products (create/update by SKU, barcodes, a price column per list, categories and brands created on request), prices (tiers and dated promotions), customers (with credit), suppliers, opening stock, stock adjustment lines and stock count results.
  - Template, column guide (PDF) and "current data to edit" (round trip) per kind; **Check file** runs every row through the real services and undoes everything; import all-or-nothing or skipping bad rows; error report CSV; import history; audit log.
  - Reads Excel/Sheets CSVs: comma, semicolon or tab; UTF-8 or Windows encoding; loose headings; numbers with separators; DD/MM/YYYY dates.
- **Stock adjustments** (Stock → Stock adjustments): documents with any number of lines — increase (+), decrease (−) or set to a counted quantity — per warehouse and reason, with reference; draft, submit, approve and post; approval by another manager above a value limit (setting, default GHS 500); before/change/after preview with value; adjustment voucher PDF.
- **Stock takes:** stock sheet (current stock standing, with or without system quantities, PDF or CSV) on Stock on hand; count sheets (PDF/CSV) and "Import counted quantities" on stock counts; "Update stock from a CSV file" as a set-to adjustment that skips unchanged rows.
- Permission `stock.adjust.approve`; setting `stock.adjustment_approval_minor`; ADJ document numbers.
- Installation guide: new chapter 14 (exporting, importing, stock adjustments, stock takes); php.ini upload folder.
### Fixed
- Imports and exports now write their audit rows inside a transaction (found testing in a real browser).

## [0.18.0] — 2026-10-22 · Phase 10c Services & Packages
### Added
- **Services and staff:** bookable services with a duration; staff who take appointments; commission rates per person and per product.
- **Appointments:** booking without double-booking staff, arrivals, no-shows, cancellations, changes; a staff calendar (day grid) in the back office; the appointment book at the till (F10) with check-out; SMS confirmations and reminders through your own gateway.
- **Prepaid packs:** a pack product becomes a pass for the customer; sessions used at the till at no charge (Passes, per customer); returns give sessions back or void unused packs; passes can be voided.
- **Memberships and subscriptions:** plans with a price per period (1, 3, 6 or 12 months) and sessions included per period; sign-up, pause, resume, cancel; each period invoiced to the customer's account (`erp:bill-memberships`, head office, nightly).
- **Commissions:** per sale line for the person who did it (session value for passes), reversed by returns; Commissions report; paid through payroll as the earning *Commission* (commission-only staff included).
- **Software licence keys:** loaded per product and branch, one handed out per unit sold and printed on the receipt; returned keys are never resold.
- Role **Stylist / Therapist**; permissions `services.appointments`, `services.passes`, `services.memberships`, `services.commissions`, `services.licence_keys`; `services.*` settings.
- **Installation & Setup Guide (PDF)** — `docs/manual/`, built with `npm run manual` (in `pos/`): definitions, choosing a setup, requirements, Windows and Ubuntu installation, licence, first set-up, modules, devices, branch servers, online integrations, backups, updates, troubleshooting, reference; screenshots with `npm run manual:screens`.
- **The server hands out the till app at `/pos/`** (`npm run build:server`), so a production install needs no separate web server for tills; release builds include it.
### Changed
- Customer invoices are raised by one `InvoiceService` (deliveries and memberships).
- A till sale with nothing to pay (only prepaid sessions) is accepted without payments.

## [0.17.0] — 2026-10-21 · Phase 10b Fashion & Boutique
### Added
- **Styles** with sizes and colours, season and collection:
  - one product per size × colour, created with SKU, internal EAN-13 barcode and the style price;
  - one price for all;
  - a grid of stock and sales on the style page.
- **Size × colour picker at the till**, showing stock at that till; swing-tag barcodes add the exact variant.
- **Consignment:** a product's consignor and their share, stock received at no cost, the share recorded on each sale (returns take it back), settlement raising a supplier bill.
- **Alterations** (till F9 and Fashion → Alterations): agreed charge, ready-by date, progress, paid at the till at the agreed price or handed over free.
- **Sell-through by style and season;** what consignors are owed, with Settle.
- Role **Tailor**; permissions `fashion.alterations` and `fashion.consignment`; setting `fashion.alteration_sku`; adjustment reasons for consignment in and out.
## [0.16.0] — 2026-10-20 · Phase 10a Electronics
### Added
- **Serial / IMEI numbers** on products ("Serial / IMEI numbers"), kept in the stock ledger:
  - received by number (back office and handheld), sold, returned and transferred by number;
  - offline gaps are flagged;
  - numbers can be registered for stock already on hand.
- **Warranty** months per product. Each unit sold carries its warranty end date, printed on the receipt with its number.
- **Electronics → Serial numbers:** where every unit is, who bought it, its warranty and history.
- **Repair job cards** (till Repairs F7 and Electronics → Repairs):
  - warranty detected from the serial number;
  - progress log;
  - parts and labour from the price list, free under warranty;
  - return to the supplier (RMA);
  - collect and pay at the till, or hand over with parts written off.
- **Trade-ins** at payment: a used item taken as part-payment, approved by a supervisor, into stock at the value given (account 1180 Trade-ins awaiting stock).
- Role **Repair Technician**; permissions `electronics.repairs` and `electronics.trade_in`.
## [0.15.0] — 2026-10-19 · Phase 9d Restaurant extras
### Added
- **Bookings:** guest, phone, party size, time and table, with no double booking. Booked tables show on the floor (late after 15 minutes). Seat, no-show, cancel.
- **Booking deposits** taken at the till and held as customer deposits. They are used on the bill as a tender, refunded (supervisor PIN), or kept after a no-show (manager → Other income).
- **SMS hook:** booking confirmation and a reminder before the booking, posted to your SMS gateway's address.
- **Delivery apps (Bolt Food, Glovo, Chowdeck):** orders keyed in at the till or received by signed webhook. They go straight to the kitchen and are paid by the app on hand-over (account 1240 Due from delivery apps).
- **Kitchen waste log** at the till and on the kitchen screen (cook's PIN). Dishes count as their recipe's ingredients, and a manager approves above a value limit. Shown in Stock → Shrink.
- Back office: Restaurant → Bookings.
- Settings → Restaurant: waste limit, SMS gateway address, confirmations, reminder hours, hold time.
- Permission `restaurant.waste` (Kitchen Staff and up).
## [0.14.0] — 2026-10-18 · Phase 9c Restaurant
### Added
- **Restaurant module** (per branch). Set-up:
  - kitchen stations (screen, or print tickets);
  - floor plan with tables;
  - modifier groups (free or charged choices);
  - per-dish station, choices and **recipe**.
- **Table service and bar tabs** on the till and waiter tablets (Tables, F6):
  - open a bill per table or tab name;
  - add dishes with choices, course, seat and hold;
  - send to the kitchen, call courses, mark served;
  - void (supervisor PIN once the kitchen has it);
  - move table;
  - pay all or selected items (split by guest or seat).
- **Counter service:** dishes with choices are asked at the till; paid dishes go to the kitchen as a counter order; the order number is on the receipt. Offline, the till prints the kitchen ticket.
- **Kitchen screens** (Kitchen display devices, no sign-in): tickets by station, oldest first, with timers; ready, recall and collected. Stations without a screen print each new dish.
- **Service charge** line on table and tab bills (Settings → Restaurant); **tips** at payment, with even-split help.
- **Recipes:** ingredients come off stock when the bill is paid.
- **Tips** are owed to the waiter (account 2260 Tips owed to staff) and paid out with that month's payroll as a taxable earning.
- **Back office:** Restaurant → Bills, Floor plan, Kitchen stations, Modifiers, Tips & voids.
- **Roles:** Waiter / Bartender and Kitchen Staff.
- **Permissions:** `restaurant.serve`, `restaurant.void`, `restaurant.manage`.
## [0.13.0] — 2026-10-17 · Phase 9b Pharmacy
### Added
- **Pharmacy module** (per branch).
- **Medicine details on products:** schedule (OTC / prescription only / controlled), generic name, strength, form, FDA registration number, active ingredients. Medicines must track batches and expiry.
- **Patient details** on customers: allergies, conditions, NHIS number and expiry. Only pharmacy staff see them.
- **Prescription-only and controlled sales at the till** need:
  - the patient;
  - the prescription details;
  - a pharmacist's username and PIN, or a pharmacist signed in on the till. This works offline through the offline sign-in; unapproved offline sales are flagged for review.
- **Allergy and interaction warnings** before payment, from the local interaction table. Generic substitution at the till.
- **Pharmacy menu:**
  - Prescriptions (RX numbers, linked to the sale);
  - Drug interactions;
  - Controlled-drug register (from the stock ledger, printable);
  - NHIS claims export (CSV).
- Roles **Pharmacist** and **Pharmacy Technician**; permissions `pharmacy.dispense`, `pharmacy.patients`, `pharmacy.manage`.
- Settings → Pharmacy: premises licence number, superintendent pharmacist.
## [0.12.0] — 2026-10-16 · Phase 9a Grocery, batches and expiry
### Added
- **Batches and expiry dates** for any product ("Batches and expiry dates" on the product): received with batch number and expiry (back office and handheld), sold earliest expiry first, expired stock cannot be sold online (offline sales are kept and flagged). Batches follow transfers and returns; switching it on for stock already held puts it in batch OPENING.
- **Stock → Batches & expiry**: batches on hand by expiry; suggested markdowns to apply; expired batches to write off; active markdowns and **markdown stickers** (EAN-13) to print.
- **Grocery module** (per branch): **scale labels** with the weight in the barcode (item scale code / PLU on the product), **markdown stickers** scanned at the till at their own price, **electronic shelf label** price feed.
- **Stock → Shrink**: losses at cost by reason and product. New adjustment reason "Spoilage".
- Settings → Grocery: scale prefixes, sticker prefix, markdown rules, shelf-label gateway address.
### Changed
- `erp:stock-check` also proves batch levels.
## [0.11.0] — 2026-10-15 · Licensing and anti-piracy
### Added
- **Licence keys:** every installation must be activated with a key from Synclytics (Settings → Licence shows the installation code). Keys set the expiry date, the number of branches, tills and devices and active users, the industry modules, and whether Finance and HR are included.
- **Expiry:** banner from 30 days before; 14 days' grace; then **read-only**: view only, no changes, no sales, no printing or downloads. Data is never deleted, and tills keep unsent sales.
- **Daily check-in** with the Synclytics licence server: renewals arrive automatically; licences can be withdrawn; signed answers.
- **Tamper detection** in release builds (signed manifest of the licensing code) and **per-customer release builds** with a hidden stamp (`release:build`).
- **Hidden watermarks** on printed documents, till receipts and pages, readable with `license:trace`.
- Commands: `license:status`, `license:checkin`, `license:trace`; Synclytics only: `license:keygen`, `license:issue`, `license:revoke`, `release:build`.
- Docs: licensing guide.
## [0.10.0] — 2026-10-14 · Phase 8 HR, attendance and payroll
### Added
- **Employees** (HR & payroll): personal, job and pay details (basic, transport and meal allowances, overtime rate, Tier 3, welfare), paid by bank, MoMo or cash; departments; end of employment.
- **Clock in / out on the till** with username and PIN — no sign-in needed; works offline for people who have signed in on that till before.
- **Timesheets**: hours and overtime per person per month; managers add a missing clock-out or cancel a wrong one, with a reason.
- **Leave**: Ghana statutory types (annual 15 days, sick, maternity, paternity, unpaid), balances, requests by staff (self-service) or HR, approval by the line manager.
- **Staff loans and salary advances**, repaid automatically through payroll.
- **Monthly payroll** on a seeded, accountant-confirmable Ghana profile (PAYE bands, SSNIT Tier 1/2, Tier 3 relief, junior staff overtime tax): prepare → approve (someone else) → pay; payslips (A4), cash pay sheet, bank/MoMo payment list (CSV); posted to the books automatically.
- **My leave & payslips** page for every employee with a sign-in.
- Permissions: hr.view, hr.manage, attendance.manage, leave.request, leave.approve, loans.manage, payroll.prepare, payroll.approve, payroll.pay (Core 0.10.0).
- API: `POST pos/clock`; queued `clock` events.
### Changed
- The chart gains payroll purposes (salaries, employer SSNIT, PAYE, SSNIT, Tier 2, Tier 3, welfare, salaries payable, staff loans), added to existing companies automatically.
## [0.9.0] — 2026-10-13 · Phase 7b banking, expenses, assets, budgets, VAT
### Added
- **Bank & cash** (Finance): bank, MoMo and cash accounts; **statement import from CSV** with a remembered column mapping (money in/out or signed amounts, Ghanaian date formats, totals rows skipped, re-imports skipped); **reconciliation** with suggestions, many-to-many matching, posting bank charges from the statement, and the reconciliation summary against the statement balance.
- **Money moved** between your own accounts (bank the till cash, top up petty cash, sweep MoMo).
- **Expense claims** with receipt photo: approved by the branch manager up to GHS 500 and by finance above, never your own; paid from petty cash or another account.
- **Fixed assets**: register, kinds of asset with useful lives, straight-line monthly depreciation posted automatically, disposal with gain or loss.
- **Budgets** per branch, account and month (spread a yearly figure), and the **budget vs actual** report.
- **VAT return** report: taxed and exempt sales, output and input VAT, NHIL and GETFund, and what is due.
- Permissions: banking.manage, expenses.claim, expenses.approve (limit), expenses.pay, assets.manage, budgets.manage (Core 0.9.0).
### Changed
- The chart gains petty cash, accumulated depreciation, depreciation, disposal gain/loss and bank charges purposes (added to existing companies automatically).
- Tests run with a 512 MB memory limit.
## [0.8.0] — 2026-10-12 · Phase 7a finance: general ledger and payables
### Added
- **Chart of accounts** (Finance → Chart of accounts): Ghana SME template installed for every company; edit names and codes, add accounts, choose which account automatic posting uses for each purpose.
- **Automatic posting** from every module into a double-entry general ledger: till sales and returns, stock at cost, customer invoices, credit notes and payments, online orders, shift cash over/short, loyalty points, gift cards, supplier bills and payments, opening balances. Runs every 5 minutes (`erp:gl-post`) or on demand (Journals → Post now).
- **Journals**: typed journals, an opening trial balance for go-live, and reversals. The database refuses unbalanced entries, edits and postings into closed months.
- **Month-end** (Finance → Month-end): close months in order once everything is posted and ties; late documents land in the next open month; only the GM/owner reopens, with a reason.
- **Reports** (Finance → Reports): trial balance, profit and loss, balance sheet, account ledger (filter by branch) and the ledger check proving the ledger equals customers, suppliers, stock, gift cards and points (`erp:gl-check`).
- **Supplier bills** with a 3-way match against goods received and order prices (differences over 2 % / GHS 50 wait for a finance manager), expense bills (rent, utilities), **supplier payments** (oldest bills first), supplier opening balances and **aged payables**.
- Permissions: finance.view, finance.journal, finance.accounts.manage, finance.close, finance.reopen, payables.view, payables.manage, payables.approve, payables.pay (Core 0.8.0).
- Docs: finance guide.
### Changed
- Stock coming in without its own cost (returns, count gains) is valued at the current average; a goods-received reversal leaves at the cost it came in at.
## [0.7.0] — 2026-10-11 · Phase 6b promotions, loyalty, gift cards and returns
### Added
- **Promotions** (Pricing & tax → Promotions): percent or amount off, buy X get Y, bundles / mix & match, spend-X basket offers, coupons; by dates, days, happy-hour times, branch and price list. The best single promotion per item, then basket offer and one coupon on top.
- One promotion engine in PHP and on the till, proven identical by shared test vectors; works offline, and the server re-checks online sales.
- **Till discounts**: line discount or price override and a sale discount, within role limits (supervisor 10 %, manager 25 %); a supervisor approves by PIN, offline too.
- **Loyalty**: 1 point per GHS 1, pay with points from 500 (100 points = GHS 1), 12-month expiry; synced to every branch.
- **Gift cards and store credit** (Sales → Gift cards & credit) as till tenders; expire 12 months after last use.
- **Returns** at the till (F8): by receipt within 30 days, refunded to the original tenders; without a receipt, store credit with a supervisor PIN.
- **Take account payments** at the till (counted in the shift cash).
- Receipts show promotions, "You saved", points and RETURN/REFUND; new layout: logo space, numbered item columns (SN, Item, Qty, Price, Total) running margin to margin, and a QR code of the receipt number (scan it on the Return screen).
- Commands: `erp:expire-balances` (nightly); `erp:receivables-check` also checks points and card balances; `erp:demo-sales` adds sample promotions.
- Docs: promotions, loyalty and returns guide; till API for promotions, returns and account payments.
## [0.6.0] — 2026-10-10 · Phase 6a customers and order-to-cash
### Added
- **Customers** (Sales → Customers): profile, price list, recorded marketing consent (who, when, how), and head-office credit (limit, terms, hold, opening balance). The customer page shows balance, overdue amount, available credit and open items.
- **Quotations → orders**:
  - priced from the customer's price list;
  - the credit check puts an order on hold;
  - release by someone else within their override limit.
- **Deliveries**: partial or full; each one raises its **invoice** automatically, due after the customer's terms.
- **Payments**:
  - settle the oldest invoices first;
  - leftover money becomes account credit, used on the next invoice.
- **Credit notes**: optionally take the goods back.
- **Statements** and **aged receivables**.
- A4 print/PDF pages for quotation/order, tax invoice, statement and payment receipt.
- **Till**: customer lookup (F4, works offline) with the customer's price list, and the **On account** tender. A supervisor approves by PIN when a sale goes over the limit; offline credit sales are kept and flagged.
- Sync: *customers* group (field-level merge with a conflict log) and *receivables* group, both relayed between branch servers.
- Commands: `erp:receivables-check`, `erp:demo-sales`.
- Docs: customers, wholesale sales and receivables guide; till customer API.
### Fixed
- A newly installed owner now gets the owner role's approval limits (PO approval, credit override).

## [0.5.0] — 2026-10-09 · Phase 5 purchasing and warehouse
### Added
- **Suppliers**: contacts, terms, lead time; products supplied with purchase unit, supplier code, last cost, minimum order, preferred.
- **Purchase orders**:
  - draft → submit → approve or send back;
  - the creator never approves; tiered approval limits (officer GHS 5,000, managers GHS 20,000, finance/GM/owner unlimited);
  - receive, close short, cancel;
  - tax worked out from each product's tax group.
- **Goods received (GRN)**:
  - posts at cost (weighted-average stock valuation);
  - over-deliveries above 5 % wait for a manager (accept or refuse);
  - a posted GRN is reversed, never edited.
- **Bins**:
  - switched on per warehouse, with a receiving bin;
  - put-away and move stock;
  - pick order for sales and transfers;
  - bin contents shown.
- **Transfers**: dispatch, in transit, receive with differences flagged for review.
- **Stock counts**: blind by default, frozen expected quantities, entered on screen or handheld, posted by a second person.
- **Reorder levels** (min/max) and **What to order**: suggestions in supplier cartons that count open orders and transfers in transit; one-click draft orders per supplier.
- **Warehouse handheld**: enrol a scanner phone as a handheld; PIN sign-in for storekeepers; receive by scanning, put away, receive transfers, count.
- Document numbers per server: PO-HQ-000001, GRN-…, TRF-…, CNT-….
- Sync: new groups *purchasing* and *warehouse*; head office relays stock and warehouse events between branch servers.
- Settings: over-delivery tolerance (%).
- `erp:demo-purchasing` sample suppliers, head-office bins and reorder levels.
- Docs: purchasing and warehouse guide; handheld API.
### Changed
- The device enrolment screen says "device" (tills and handhelds).
- `erp:stock-check` also checks bin levels, and that bin-managed warehouses equal the sum of their bins.
### Fixed
- A timing-dependent test of the 72-hour offline sign-in boundary.

## [0.4.0] — 2026-10-08 · Phase 4 live updates and online store
### Added
- Live updates over WebSockets (Laravel Reverb). Tills pick up price and stock changes within seconds ("Connected · live"), with polling as a fallback.
- **Online → Channels**: built-in shop, WooCommerce, Shopify and generic REST connectors.
  - Encrypted secrets, never shown again; webhook address; safety stock per channel.
  - Activate, pause, compare with store (reconciliation), retry failed updates.
  - Marketplaces listed as planned.
- **Online → Online orders**: orders from every channel with reserved stock, Mark ready, Hand over (records payment and issues stock), and Cancel (releases stock); scoped by branch.
- **Built-in online shop** (Storefront module, per branch) at `/shop/{address}`: live prices and availability, order and pickup checkout, and a confirmation page.
- Store webhooks: signed, deduplicated, stored before processing. Store pushes: retry with backoff, then a review item. Reconciliation every 15 minutes.
- Review queue types: oversold online order, store total differs, store update failed, store order not processed.
- Permissions: `orders.view`, `orders.manage`, `channels.manage`, added to the standard roles (`php artisan db:seed` after upgrading).
- Commands: `erp:relay`, `erp:channels:reconcile`.
- Docs: online store and live updates guide; API for webhooks and live channels.

## [0.3.0] — 2026-10-07 · Phase 3 offline tills and server sync
### Added
- Tills keep working without their server: offline PIN sign-in (signed, expiring offline grants), cached catalog, offline shifts and sales in an ordered queue, receipts marked "recorded offline", automatic sending in device-key-signed batches, "Retry refused", "Export unsent sales".
- Offline sales are kept as they happened and flagged in a new **Review queue** (old price, expired or revoked sign-in, wrong clock, negative stock, refused items); resolved with a note.
- Branch servers: pairing with head office (`erp:node:add-branch`, `erp:node:join`), automatic two-way sync every minute (`erp:sync`), HQ-owned master data read-only on branches, per-group Automatic / Manual (preview) / Off, full resync, USB sync files.
- **Sync Center**: peer status, queues, errors, sync now, review incoming, export/import, disable/enable, add branch server, import till file.
- Receipt series letter per till device (HQ-T01A-000123) so numbers never collide after a reinstall.
- Settings: how long an offline till sign-in lasts.
- Docs: offline and sync guide, branch server install, cashier offline section, API for the queue and server sync, security notes.
### Fixed
- Starter data and seeded roles now reach branch servers (they were created without sync events).
- The till treats proxy errors (502/503/504) from a stopped server as "offline".

## [0.2.0] — 2026-10-06 · Phase 2 catalog, stock and first till sale
### Added
- Catalog: products with SKU, category, brand, base unit, extra units (carton = 24), barcodes per unit, tax group; categories, brands, units of measure.
- Prices: Retail and Wholesale lists, prices per unit, quantity tiers, dated promotions; tax rates and tax groups with a recorded accountant check (Ghana starter set marked unverified).
- Stock: append-only stock ledger, stock on hand per warehouse, opening balances and adjustments with reasons; `erp:stock-check`.
- Till app: enrolment by one-time code, PIN sign-in, open shift with float, scan/search, units, Retail/Wholesale switch, split cash / mobile money / card payments, 80 mm receipt, blind shift close with over/short; unsent sales kept on the till with retry.
- Sale API: idempotent posting with server-side recalculation of every price, tax and total.
- Back office: Till sales and Till shifts; settings for receipt footer and negative-stock blocking.
- `erp:demo-catalog` sample range (21 Ghanaian grocery/wholesale items).
- Docs: pricing and tax rules, cashier guide, catalog and stock guide, API for the till.
### Fixed
- Back-office columns that showed blank or zero values (Roles level, Devices kind/status, Tax rates) because their display callbacks did not receive the value.

## [0.1.0] — 2026-10-05 · Phase 1 core platform
### Added
- Company structure: companies, legal entities, branches, warehouses, tills, devices (UUIDv7 ids, origin node and version on every row).
- Access control: security levels L0–L7, 22 seeded roles, grants scoped to company / legal entity / branch / warehouse / till with numeric limits and optional expiry; anti-escalation rules; IT Admin technical-only.
- Tamper-evident audit log (HMAC chain, append-only at the database, secrets redacted) with *Verify chain* and `erp:audit-verify`; transactional outbox for sync.
- Module system (`server/modules/*/module.json`): Core plus 14 planned modules, enabled/reserved/off per branch.
- First run: `erp:audit-key`, `erp:install`, then a back-office setup wizard (deployment mode, company, branches, tills, modules per branch).
- Back office: Branches (warehouses, tills), Users (access grants, POS PIN), Roles, Devices (one-time enrolment codes, revoke), Audit log, Modules, Settings.
- Sign-in security: two-factor required from L3 (authenticator app with recovery codes, or passkeys with user verification); audited profile and 2FA changes.
- Till API: device enrolment, PIN sign-in on enrolled devices with lockout, `me`, logout.
- Docs: security, modules, API, administrator manual.

## [0.0.1] — 2026-10-05 · Phase 0 scaffold
### Added
- Monorepo: `server/` (Laravel 13, Filament 5 back office at `/admin`, Pest on PostgreSQL 17) and `pos/` (React + TypeScript PWA shell with connection status).
- CI workflow: formatting, dependency audits, server and POS tests, POS build.
- Docs: README, CLAUDE.md, STATE, DECISIONS, REQUIREMENTS.
