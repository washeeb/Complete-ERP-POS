# Presenting the demo: 15 minutes per business

Start with the visitor's own kind of business. Open the back office as its **manager** in one window and the till in
another. The sign-in page lists the people with their till usernames and PINs.

A name such as **Wholesale → Pick lists** is the group and the page in the menu. Managers have a tab for their own
business; the owner finds them all under **Industries**. Deliveries are under **Sales**, vans under **More**. Or type the
page's name in the search box at the top.

## Before the visitor comes

- [ ] Start the demo and open the back office and the till once (the first opening is the slowest). If a page was already
  open before a new demo was made, press **F5** on it, and close and reopen the till.
- [ ] The screens look exactly like a client's: no bar says it is a demo. Tell the visitor at the start that the names and
  figures are made up. Nothing is sent to GRA, customers or banks.
- [ ] Check the date under **Sales → Till sales**: the last sales are from today or yesterday. If not, make a new demo.
- [ ] Sign in once as the owner with the authenticator.
- [ ] Pair a till at the branch you will show: on the sign-in page, under **Demo: open a branch's till**, choose the
  branch and press **Open this branch's till**. The till opens in a new tab, paired. It stays paired after a rebuild;
  press the button again for another branch (the same browser then becomes that branch's till).
- [ ] Sign in at that till and open its shift now, not in front of the visitor. It says **A shift was left open on this
  till**, because the demo leaves today's shift open at every branch. Press **Open a new shift instead** and enter an opening
  amount. If it asks for a manager, use that business's manager from the sign-in list (for example `mgr.grocery`) and any reason.

## The same opening for everybody (4 minutes)

1. **Insights → Today** as the owner: every business and branch on one page. Choose one business at the top.
2. **Sell something at the till.** Pay by mobile money with any number: it is approved in a few seconds. Then use a number
   ending in 00: it is refused, so a false payment message cannot pass.
3. Back in the office the sale is under **Sales → Till sales**, the stock has moved, and the books follow by themselves.
4. Still as the owner, **Insights → Check entries** and **Alerts**: one teller in the restaurant is often a little short. Ask the visitor how
   they would find that today.

## When the internet goes, and when the teller walks away (3 minutes, good for everybody)

1. Have the till signed in with its shift open, and sell one item. Then **stop the demo:** close the window that started it.
   Say: this is the server or the internet going down.
2. The till says **Working offline**. Sell twice more: the receipts carry on with the next numbers. Press **F5**, or close
   the browser and open the till again: it still opens and sells, and the sales wait on the till.
3. Start the demo again. In about 15 seconds the waiting sales are sent by themselves. Show them under **Sales → Till sales**:
   each one is there once.
4. **The till locks by itself** after five minutes without use, with the teller's name on it. Press **F5**: it still asks for
   the PIN, so nobody can sell in someone else's name. Leave the till alone while you show the back office, then come back to it.

## Pharmacy

1. **Sales → Online orders:** an order waits with a photo of a prescription. Sign in as the pharmacist
   (`till.phosu`), look at it, fill in the prescriber and accept.
2. Still as the pharmacist, **Pharmacy → Prescriptions** and **Controlled-drug register:** the sale is in the register by itself.
3. As the manager, **Stock → Expiry & returns:** what runs out of date, and what to do with it.
4. **Stock → Stock counts:** a count waits for someone else to approve it.
5. As the accountant, **Pharmacy → NHIS claims:** what was claimed, paid and refused.
6. If they buy on paper invoices: the supplier's invoice under *Grocery*.

## Restaurant

1. **Restaurant → Floor plan**, then open a table at the till and send the order to the kitchen.
2. **Restaurant → Bookings:** tables booked for the days ahead.
3. **Restaurant → Tips & voids**, then **Sales → Close the day:** notes and coins counted at each close.

## Grocery

1. **Purchasing → What to order:** suggested from what sells.
2. **Stock → Alarms** (sensors): a freezer alarm is open; show when it began and who was told.
3. **Grocery → Markdowns**: near their date, sold cheaper instead of thrown away.
4. **Stock → Transfers:** goods on the road to another branch.

### A supplier's invoice with a discount and no VAT (3 minutes, good for any business that buys on paper invoices)

1. **Purchasing → Direct purchases → Enter a supplier invoice.** Supplier *DEMO GROCERY SUPPLIES*, any invoice number not
   used before, **On credit**.
2. One product: *MILO 400G*, quantity 10, unit price 50.
3. Under **Totals on the invoice** choose **VAT added on top of the prices**: the usual mistake. Discount *5%*, invoice total
   *475*. The system works out 570.01, says it is 95.01 too much, and adds: *This looks like “No VAT charged”*. Press
   **Use it**: it now agrees with the invoice.
4. **Save**, then **Post**. It can be posted only when it agrees with the paper, so VAT the supplier never charged is not
   claimed by mistake.
5. Now say the discount was really 10%. Press **Correct**, change the discount to *10%* and the total to *450*, say what was
   wrong, and **Post the correction**. The original stays as it was; the change, the reason and the person are kept below it.

Choose the VAT line yourself in step 3 even if it is already filled in: the system remembers each supplier's last choice.
Medicines carry no VAT, so show this as the grocery's manager, also to a pharmacy.

## Fashion

1. **Fashion → Styles:** one style with its sizes and colours.
2. **Fashion → Alterations:** what is promised for which day.
3. **Fashion → Sell-through & consignment.**

## Electronics

1. **Electronics → Serial numbers:** who bought which phone, and until when its warranty runs.
2. **Electronics → Repairs:** from handing in to collecting.

## Retail and wholesale

As the manager of the wholesale business:

1. **Wholesale → Trade accounts:** each customer's tier, rep and minimum order. **Tiers & deals:** cheaper by the mixed carton.
2. **Wholesale → Pick lists:** one list is being picked bin by bin, one is packed and waits for the van. **Back-orders:**
   what could not be found is sent with the next.
3. **The trade portal:** on **Trade accounts**, open **Portal** for Kasoa Mini Mart and follow the address in another
   window. Sign in with the phone number shown there; the demo shows the code on the screen. Search for *milo* or choose
   *Household*, and order four cartons or more: the mixed deal comes off by itself. **Statement & payments** takes mobile money.
4. Back in the office, **To-do → Review queue**: an order from the portal waits because it is below the customer's
   minimum. Open it and press **Release order**.
5. **Wholesale → Rebates:** last month's are worked out and wait for the manager's yes.
6. **Sales → Aged receivables:** who owes, and since when. **More → Van settlements:** one van's day waits.

## Manufacturing

1. **Manufacturing → Work orders:** a run is on the line. Then **Bills of materials:** what one batch costs.
2. **Manufacturing → Production planning (MRP):** what to make and buy next.

## Services

1. **Services → Staff calendar** and **Appointments.**
2. **Services → Memberships** and **Prepaid passes**, then **Commissions.**

## Deliveries (pharmacy, grocery, fashion, electronics and wholesale)

All of it is in the menu **Sales**, under *Logistics*.

1. **Logistics → Dispatch:** as the pharmacy's manager, deliveries still to send. As the grocery's, a rider is on the road.
2. **Logistics → Runs:** the pharmacy's rider is back with cash. Count it in; a difference has to be explained.
3. **Logistics → Deliveries:** open one that was delivered: who received it, when, and their code or signature.
4. **Logistics → Vehicles:** fuel and cost per kilometre; the insurance or roadworthy paper that runs out soon is marked.
5. **In the online shop:** order for delivery, choose the area and the time. The fee is added by itself.

## For the accountant or the owner's finance person

Sign in as the accountant: **Finance → Reports** (profit and loss, balance sheet), **Bank & cash** (this month's statement
is left to match), **Month-end.** As HR: **People → Payroll** and **Leave.**

## Clock-in devices (for HR, or any business with staff who never use a till)

Sign in as the HR manager: **People → Clock-in devices.**
1. The factory's face terminal and the warehouse's fingerprint reader are both **Working**, with today's scans.
2. **Scans:** cleaners, loaders and machine operators clock in without a sign-in. A second scan within two minutes is kept but not counted.
3. **Numbers nobody has yet:** a new casual (number 1099) has scanned for three days. Press **Give to an employee** and choose anyone: those days now count on the timesheet.
4. **Bring in a file:** works for any brand's Excel or CSV export. Say: only the number and the time are kept, never a fingerprint or a face.

## Sending payslips (for HR, or any owner who still prints them)

Sign in as the HR manager: **People → Payroll**, open last month's payroll (it is paid).
1. Press **Send payslips**. Say: each person gets their payslip by e-mail as a **locked PDF**. It opens only with their
   own payslip password, or their date of birth until they set one. A WhatsApp or SMS says it is ready, **without amounts**.
2. **Payslips sent** lists everyone: the e-mail, the message, and what the PDF opens with. A few people have no e-mail
   address, and the list says so: they still get the message. In the demo nothing really goes out, so each line says
   *Not sent (practice company)*. On a real server it says *Sent*.
3. Sign in as a member of staff (any teller): **My leave & payslips → Set payslip password**. Say: HR never sees it, and
   it is not the sign-in password. A payslip forwarded by mistake cannot be opened by anyone else.

## Payroll the client can shape (for HR, or any owner who works salaries out in Excel)

Sign in as the HR manager.
1. **People → Payroll → Allowances and deductions:** beside transport and meals the group has its own *Housing allowance*
   and *Staff union dues*. Press **New allowance or deduction** to show how quickly another is made. Say: you decide
   whether it is taxed, and whether it shrinks with unpaid leave.
2. **People → Employees**, open Kojo Asante, who had a rise after the first month: the allowances and deductions, each
   with its first and last month. The table under **Change salary** shows every salary and the month it started. Say:
   enter a rise the day it is agreed, and payroll starts paying it in the right month.
3. **People → Payroll → Bonuses → 13th month:** one full month's basic salary for everybody, already filled in. **Give a
   bonus** beside it is for any other bonus. Say: it is taxed at the bonus rate, and whoever enters a bonus cannot approve
   that payroll.
4. **People → Employees → Import from Excel:** many people at once, checked before anything is saved.
5. **Setup → Your own lists:** add a type of leave, for example *Study leave*. A manager with company-wide access sees the
   other lists here too: reasons for stock changes and returns, lead sources, ticket types. Say: you never wait for us to
   add a reason.

## Questions that come up

- **"Is my money safe with mobile money?"** The till waits for the provider's answer. A message on the phone is not enough.
- **"What if the internet goes?"** The till keeps selling and sends the sales when the connection is back. Show it by
  switching off the Wi-Fi on the till.
- **"Are these real payroll rates?"** The calculation is real, and each set of rates has the date it starts, so a change in
  the law does not touch months already paid. The client's accountant confirms the rates (**People → Tax and SSNIT rules**)
  before the first payroll, and does not see anyone's pay.
