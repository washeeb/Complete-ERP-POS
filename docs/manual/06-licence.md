# 6. Activating the licence

Every installation needs a **licence key from SyncLytics** (hotline 024 563 6889, info@synclyticsenterprisesystems.com). Until it is activated, only the Licence page works.

## 6.1 What the licence controls

- How many **branches**, **tills and devices** and **active users** you may have. Logins in the practice company (copies of your staff, for training) and the SyncLytics support account do not count.
- Which **industry modules** you may switch on (Grocery, Pharmacy, Restaurant, Electronics, Fashion, Services…).
- Whether **Finance** (accounts) and **HR & payroll** are included.
- Until when it is valid.
- Which **product** it is for, such as *ZionEX Pharmacy*. A key for one edition opens that edition or the full ZionEX Suite, but not another edition: a ZionEX Restaurant key does not open ZionEX Pharmacy. A *ZionEX Suite* key opens every ZionEX copy. Why: one key per product keeps each client on the software they bought.

Parts that are not licensed are hidden from the menus.

**Reading the licence page (Setup → Licence):**

- **Licensed for** names the product the key is for. Older keys, issued before products were named, show *ZionEX Suite*: they keep working as before.
- **In use** beside **Allowed** shows how much of the licence you are using. **Limit reached** means nothing more can be added, so ask for a new key first. Why: a new branch, till or user is refused once its limit is full.
- **Branches** include head office. A company with head office and one shop is already using 2.
- **Features** and **Paid add-ons** list what is included. Anything not listed stays out of the menus.
- **Industry modules** list the kinds of business you may switch on. *Not available yet* means the licence covers it but it has not been built, so choose another module. A supermarket uses **Grocery / Supermarket**.

## 6.2 Activate

1. Open the back office at `https://<server-address>/office` (Windows) or `https://<your-domain>/office` (Ubuntu) and sign in as the **owner** (Chapter 7, steps 1–2 explain the first sign-in and two-factor set-up).
2. You are taken to **Setup → Licence**. It shows the **installation code** (also as a QR code), which starts with `SYNREQ-`.
3. Send that code to SyncLytics: copy and paste it into an e-mail to info@synclyticsenterprisesystems.com, or a WhatsApp message to the hotline 024 563 6889. The Licence page shows these contacts too. Tell them which modules and how many branches, devices and users you need.
4. You receive a **licence key** starting with `SYN1-`. On the Licence page click **Enter licence key**, paste it and confirm.

**Why:** the key is signed by SyncLytics and checked on your server without the internet. It is tied to this installation, so a copied server or database asks to be activated again.

**Check:** the Licence page shows **Active**, your company name, the expiry date and the limits:

![The Licence page of an activated installation](img/licence.png)

## 6.3 Daily check-in

Head office contacts the SyncLytics licence server once a day (03:15, by the scheduler). It collects renewals automatically, so you normally never paste a key again.

- If the server cannot reach the internet for **30 days**, a yellow banner appears; after another **14 days** the software becomes read-only until it checks in.
- **Branch servers** receive the licence from head office; they do not check in themselves.

### Hourly health report (support console)

Every hour head office also sends SyncLytics support a short **health report**: the checks on **Setup → Health** (backups, restore check, disk, memory, server load, scheduler, licence…), tills with problems, the numbers of open problem reports, and whether support access is open. **No sales, customers, prices, stock or staff details are sent.**

**Why:** support sees a failed backup, a full disk or a silent till on its console and can call you before it becomes a problem. To stop it, ask IT or SyncLytics support: **Setup → Settings → Security → Share system health with SyncLytics support** → off (the daily licence check-in stays).

**For SyncLytics (licence server):** the licence server keeps every client's latest hourly report. You can read it in two places.

- **SES Licensing app → Dashboard → Client systems:** a count of clients who *Need attention*, are *Not reporting* (no report for 3 hours), have a *Warning*, are *OK* or have sent *No reports*, and a list of the clients who need a look. **Licences** has a **System** column, and each licence page shows its client's state. The summary comes with every sync. **Why:** you see who needs a call where you already do the licence work.
- **Licence server → System → Support console** (in the back office, only for SyncLytics staff on the licence server): every client, worst first. Click a client to see every check, the tills with problems and the open problem reports. **Details** in the app opens this page for that client. **Why:** the app shows a summary, and the full report stays on the server that received it.

Only system health is shared, never sales, customers or prices, and each client can switch it off.

**For SyncLytics (issuing licences):** licences are made with the **SES Licensing** desktop app on the owner's PC, which works without internet. Its own guide is the README in the `SES-Licensing` folder. If the licence server is running, connect the app once so the two stay the same:

1. On the licence server, in its folder, run `php artisan license:sync-device "Owner PC"` (any name for the PC) and copy the one-time code it shows. **Why:** only a PC you allow can change licences, and the code works once, for 15 minutes.
2. In the app, open **Sync**, type the server's address and the code, and click **Connect**. **Why:** the app makes its own private key and sends only the public half, so no password travels or sits on the server.
3. To stop a lost PC from syncing, run `php artisan license:sync-device --list` to see each PC's number, then `php artisan license:sync-device --revoke=` followed by that number. **Why:** the lost PC's key stops working at once, and the other PCs carry on.

Customers, plans, add-ons, licences, invoices, payments and releases then stay the same in both places. **Why:** a payment recorded on either side shows on both, so nobody chases a client who has paid.

**Check:** `php artisan license:sync-device --list` shows the PC as *active* with a recent *Last seen*, and the app's **Sync** page says it is connected.

To update the app itself, copy `latest.json` and the installer that `npm run release` made into `storage/app/ses-licensing/` on the licence server. **Why:** connected copies of the app find the new version there and offer it under **Settings → Updates**.

**Telling clients a new version is out (ZionEX Zoe):** in the app, open **Releases**, click **+ Release**, choose the product, type the version (three numbers, such as 1.2.0), the date and a line on what is new, tick **Published** and save; it reaches the licence server at the next sync. **Why:** at its daily check-in each client's copy of that product asks the licence server, which names the newest published version, and the client's Licence page then says the update is out. Tick **Published** only once the release ZIP is ready to send, because clients start asking for it as soon as they see the notice.

**SyncLytics SMS and WhatsApp credit (licence server only, off for now):** clients can send through their own SMS
provider or WhatsApp Business account, or buy credit from SyncLytics. To sell credit, the licence server needs
SyncLytics' own provider accounts in its `.env`: set `MESSAGE_CREDIT=true`, the SMS provider
(`MESSAGE_CREDIT_SMS_PROVIDER` = hubtel, arkesel or mnotify, with its keys and `MESSAGE_CREDIT_SMS_SENDER`), and
the WhatsApp number (`MESSAGE_CREDIT_WA_PHONE_ID`, `MESSAGE_CREDIT_WA_TOKEN`, and an approved template named in
`MESSAGE_CREDIT_WA_TEMPLATE` whose text is `{{1}}: {{2}}`). Then restart the server's PHP.
**Why:** the credit is spent on SyncLytics' accounts, so they must be set up before any client relies on them; the
template puts the client's name before each message because they all come from SyncLytics' WhatsApp number.

Credit is added in the SES Licensing app once the client's invoice for the bundle is **paid in full**; free credit or
credit taken back needs a note. A client's own SMS sender name is used once SyncLytics' provider has approved it and
it is typed on the client's licence; until then messages come from SyncLytics' sender name.
**Why:** an unpaid invoice never turns into credit, and providers refuse sender names they have not approved.
At its next daily check-in, the client's copy learns it has credit and can send; a batch that needs more credit than
is left is refused whole, before anything is sent.

**Bundles** (decided 2026-12-17; prices in GHS before any VAT and levies). SMS goes through **Arkesel** (set
`MESSAGE_CREDIT_SMS_PROVIDER=arkesel`; if Arkesel fails, `mnotify` works the same way). Credit never runs out.

| SMS bundle | SMS | Price | | WhatsApp bundle | Messages | Price |
|---|---|---|---|---|---|---|
| Starter | 500 | 25 | | Starter | 100 | 60 |
| Standard | 2,000 | 90 | | Standard | 500 | 275 |
| Large | 5,000 | 200 | | Large | 2,000 | 1,000 |
| Bulk | 20,000 | 700 | | | | |

One SMS is one part of 160 letters (70 with non-Latin letters); a longer message uses more. One WhatsApp message
is one unit. **Why check the prices each quarter:** Arkesel's prices, Meta's WhatsApp rates and the exchange rate
change, and the bundles should keep at least a quarter of their price as margin.

## 6.4 Licence states

| State | When | What works |
|---|---|---|
| **Not activated** | New installation | Only the Licence page |
| **Active** | Normal | Everything you bought |
| **Attention** (yellow banner) | 30 days before expiry; no check-in for 30 days; software moved to another server | Everything |
| **Grace** | Up to 14 days after expiry | Everything, with a banner |
| **Read-only** | After the grace period; licence withdrawn; no check-in for 44 days; moved and not re-activated within 14 days; software modified; key for another product or edition | You can **view** everything, but nothing can be changed, sold or printed. Tills keep their unsent sales until the licence is renewed. **Nothing is deleted.** |

## 6.5 Renewing, adding branches or modules

Ask SyncLytics for a new key. If the Licence page says the key is for another product, tell SyncLytics which software you have (the name on the sign-in page); they send the key for it, and nothing is lost meanwhile. It reaches head office at the next daily check-in, or paste it on the Licence page straight away.

## 6.6 Moving to a new server

The licence is tied to the server it was activated on. After moving (Chapter 12), the Licence page shows *Attention: moved*. Send the new installation code to SyncLytics and enter the new key within **14 days**.

**Warning:** Do not try to copy or alter the software to get around the licence. Modified copies stop working and are reported at check-in; printed documents carry hidden references to the licence they were made with.
