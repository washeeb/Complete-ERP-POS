# 13. Troubleshooting

Find the symptom, then try the fixes in order.

## Installation

| Symptom | Cause and fix |
|---|---|
| The Windows installer stops with *Could not download … (no internet, or the site cannot be reached)* | The shop has no internet, or that site is down or blocked. Make the **offline pack** on a PC with internet and install with it (4.0.1). Nothing was changed yet, so just run the setup again with the pack beside it. |
| *… in the offline pack is missing or damaged (fingerprint differs)* | The copy on the USB stick is incomplete or damaged. Copy the `offline-pack` folder again (or make it again) and rerun. |
| `php` is not recognised | PHP is not on the path. Repeat 4.3 step 6, then **close and reopen** PowerShell. |
| `could not find driver` or `pdo_pgsql` missing | The extension is not switched on. Check `php.ini` (4.3 step 5) and that `extension_dir = "ext"`. Run `php -m` to confirm. |
| PHP does not start: *VCRUNTIME140.dll missing* | Install the Visual C++ Redistributable (4.3 step 1). |
| `SQLSTATE[08006] … password authentication failed for user "erp"` | `DB_PASSWORD` in `.env` differs from the one in 4.2/5.3. Fix `.env`, then `php artisan optimize`. |
| `SQLSTATE[08006] … Connection refused` | PostgreSQL is not running. Windows: Services → *postgresql-x64-17* → Start. Ubuntu: `sudo systemctl start postgresql`. |
| Ubuntu update stops at `views … FAIL` with `Unable to locate a class or view for component [filament::icon]` | Files left over from older releases in the installer's temporary folder came back. Empty it with `sudo rm -rf /tmp/seslabs-release`, then run the same `install.sh` command again (it is safe to repeat). **Why:** older installers never emptied that folder; newer ones do it themselves. |
| `composer install` fails with a PHP extension message | Switch on the extension it names in `php.ini` (Windows) or install `php8.4-<name>` (Ubuntu). |
| `ERP_AUDIT_KEY is missing` | Run `php artisan erp:audit-key` (only on a new installation — never replace an existing key). |
| The page shows *500 Server Error* | Look at the end of `server/storage/logs/laravel.log` for the reason. After changing `.env`, always run `php artisan optimize`. |
| Ubuntu: *Permission denied* in the log | `sudo chown -R www-data:www-data storage bootstrap/cache` |
| Uploading a CSV file does nothing, or *failed to upload* | PHP cannot write its temporary upload file. Windows: check `upload_tmp_dir` in `php.ini` points to an existing folder (4.3 step 5) and restart the server task. |
| `/pos/` says the till app is not installed | Build it: in `pos`, `npm install` then `npm run build:server` (4.7). |

## Back office

| Symptom | Cause and fix |
|---|---|
| Lost the authenticator phone, or deleted the app | Use a **recovery code**: type it where the 6-digit code is asked for. If those are lost too, someone who manages users (an owner or the IT Admin) opens **Users**, picks the person and presses **Reset two-step sign-in**, after checking by phone or in person that it is really them. **Why:** whoever can reset it can take over the account. Nobody can reset themselves, nor anyone above their own level. |
| The owner is locked out (no app, no recovery code) | Nobody in the company is above the owner, so SyncLytics support does it on the server after checking it is really the owner: `sudo -u www-data php artisan erp:mfa-reset --email=owner@example.com` (in the `server` folder). The owner then signs in with username and password and scans a new code. **Why on the server:** only the people who run the server can type it, and it is kept in the audit log. Afterwards, save the new recovery codes away from the phone. |
| A menu is missing | The module is off for your branches (Chapter 8), your licence does not include it (Chapter 6), or your role does not allow it (ask the owner). Type part of the page's name in **Search the menu** (top of the side menu, or press `/`) to check. |
| *You can't open this page* | The page says **why** (for example *it needs the permission "View users and their access"*) and **who can give access**. Press **Ask for access**: they get a notification with the page and your message, and decide. A link you cannot use should not show at all; if you find one, tell SyncLytics support. |
| *This is managed at head office* | You are on a branch server; change master data at head office (Chapter 10). |
| Everything is read-only, with a red banner | Licence expired, withdrawn or not checked in for 44 days (Chapter 6.4). Renew; nothing is lost. |
| Passkey button does nothing | Passkeys need HTTPS or `localhost`. Use the authenticator app. |
| A yellow note *Confirm it's you first* when paying, writing off or changing bank details | On purpose, for larger amounts (above GH₵ 3,000 by default) and for bank or MoMo changes. Press **Confirm it's you**, confirm in the new tab, come back and press the button again; it lasts 5 minutes. No authenticator? Press *Send me a code by WhatsApp or e-mail*. **Why:** a computer left signed in must not be able to send money away. |
| An e-mail or notification says *Your account signed in on a new computer* | If it was you (a new phone, another browser, cleared cookies), nothing to do. If not, press **This wasn't me** in it at once: the account is signed out everywhere and locked until SyncLytics support calls you. **Why:** someone may have your password. |
| IT or SyncLytics support was taken back to the sign-in page | After 15 minutes without a click or key they are signed out, on purpose, in every open tab. The page updating itself does not count as use. Sign in again. **Why:** an unattended screen with the technical side open is the easiest way in. |
| IT Admin added a user or gave access and a blue *Sent for approval* note showed, but nothing changed | It waits for the owner or SyncLytics support: **People → Access requests**. It happens when they press **Approve**; IT gets a notification either way. A request not answered in 72 hours lapses: ask again. **Why:** access changes by IT need a second person's yes. |
| A list filter seemed to do nothing (for example the audit log's *Computer* or *Sign-ins*, Sales *Today*), or Customers → *Owes money* showed an error | Fixed in the release of 2026-11-15 or later: update the server (Chapter 12.4). **Why:** those filters were being ignored by mistake; now every filter does what its label says. |
| `/office/` shows *not installed*, or a blank page | The release did not include the new back office. Update the server with the latest release (Chapter 12.4); on a server built from source, run `npm run build:office` in the `pos` folder. Signed out? It sends you to the sign-in page and back. **Why:** the new back office is built with the till app and copied to the server with each release. |
| A manager gets no notification on the phone when a till asks | On that phone, open **Sales → Till requests**, press **Turn on notifications** and allow them. If the browser blocked them, allow notifications for the site in the browser's settings, then press the button again. On an iPhone, add the site to the home screen first and open it from there. The request is always on the bell and under **Sales → Till requests** too. On a **Windows** server installed by hand, check the system variable `OPENSSL_CONF` (section 4.3) and restart the server; running the installer again sets it. **Why:** a phone shows notifications only for sites the person allowed, and PHP on Windows needs that settings file to send them. |
| A staff card does not scan, or says *This card is not known here* | The card was replaced or stopped: print a new one (**People → Staff cards**). If nothing appears when scanning, click in the *Username* box first; scanners type into the box that has the cursor. A card with a QR code needs a scanner that reads QR codes; the new cards have a barcode that every scanner reads. |
| The till says *Waiting for a manager* and nothing happens | Nobody allowed to approve it has answered yet. A manager at the till can press **Manager is here after all** and scan their card. After 10 minutes the request lapses; ask again. |
| The desktop till does not open the cash drawer (the web till does) | On the till: **⚙ Settings → Cash drawer**: tick *Open the drawer … after cash* and save (manager's PIN); **Open the drawer (test)** checks it. It opens after sales paid at least partly in cash. **Why:** the desktop till prints past the printer driver, so the driver's open-drawer option does not apply. |
| The owner cannot add a user, change a role, enrol a device or change a setting (it is greyed: *Changed by IT* or *Changed by SyncLytics support*) | That is on purpose: the owner runs the business, and the technical side is done by the IT Admin or SyncLytics support. Ask them. **Why:** someone who gets the owner's password cannot then give themselves access or switch security off. |
| Someone was suddenly taken to the sign-in page, and cannot sign in again | Their account was switched off, or, for SyncLytics support, the company switched the support account off (**Setup → Settings → Security**). It takes effect at once, also on pages already open: the next click signs them out. If that was not meant, the person who looks after users switches the account on again. **Why:** an account taken away must stop working straight away, not at its next sign-in. |
| Buttons stay grey and nothing happens (e.g. *Add a line* does nothing more) | The connection stalled: a request went out and no answer came back, so the page waited for it. After a minute the page stops waiting and says *No answer from the server*: what you typed stays, press the button again. If you were saving, look in the list whether it was saved before saving again. Do **not** reload the page while it waits, or what you typed is lost. **Why:** a line that stalls without breaking gives no error, and the page used to wait for it for ever. |
| *Could not reach the server* pops up | Parts of the back office refresh themselves (the bell, the dashboard, Today). One refresh missed on a shaky line is ignored; the message shows only when the connection stays down, once, and *Connected again* follows when it is back. When it appears right after you clicked something, what you did may not have gone through: check the connection and do it again. If it happens often, check the shop's internet or Wi-Fi. *You were signed out* means the back office was left unused for a while: press F5 and sign in. *This did not go through* says what failed: a detail left empty, a value already used, someone else changing the same thing, or a fault in the program. Correct it and try again, or send SyncLytics support the **reference** in the message, which finds the full error in the server log. The message stays until you close it. Personal details never appear in it. **Why:** the message names the cause, so you know whether to wait, sign in or call. |
| *Open a shift on this till before selling*, and signing in again goes straight back to selling | The till's shift was closed (by mistake, on another till or in the back office). Update the server (release of 2026-10-28 or later), then sign out and in on that till: *Open shift* appears; type the cash in the drawer as the float (a manager allows it with username and PIN when the till asks). **Why:** the till keeps its own note of the open shift so it can sell offline; it now drops it when the server says the shift is closed. |
| Receipts print several seconds after the sale, while online | Update the server (release of 2026-10-28 or later): before it, every sale made every till download the whole product list again, which kept the server busy and held up the next sale. Updating with the installer also gives the server more workers (from its memory, 8 to 32; it was 5). **Check:** under Setup → Health, *Slow pages* should no longer list `/api/v1/pos/catalog` many times a day. **Why:** a sale waits for a free worker; with the product list sent only when products or prices change, workers are free for sales. |
| Pages are slow | Open **Setup → Health**. *PHP code cache* must say *On* (if not, update with the simple way, Chapter 12.4). *Slow pages* lists what was slow, how often and how many database reads it made: send it to SyncLytics support. Run `php artisan erp:load-test --force` outside trading hours for a full speed check (it leaves nothing behind). For a page-by-page check, `php artisan erp:page-timings` (in the `server` folder) loads every back-office page's data as the owner and lists the slowest with their database reads; it changes nothing. Send its output to SyncLytics support. Its times are a little slower than in the browser (the code cache is usually off for commands), so a page with few, quick reads that shows about one second is normal there; *Slow pages* under Setup → Health shows what people actually waited. |

## Tills

| Symptom | Cause and fix |
|---|---|
| Till shows *Offline — selling continues* or *No network — selling continues* but the server is up | Network or Wi-Fi between till and server. Open `https://<server-address>/up` on the till's browser. On Windows servers, check the firewall rule (4.8, step 8). |
| The browser warns *Your connection is not private* | The device does not trust the server's certificate yet (4.9), or the server's address changed since installation (run the installer again, then 4.9 on each device). |
| The till does not work at all when the server is off | Offline was never enabled on that device: setups B/C/E need 9.3; then open the till once while the server is on. |
| Enrolling a till fails on a network address (`http://192.168…`) | The browser does not trust the address yet: do 9.3 on that device. |
| Enrolling a till says *No connection* although the internet works, and the bracket on the set-up screen says *Cannot convert argument to a ByteString* or *non ISO-8859-1* | The computer's name has a character the till could not send (for example *’* or a letter from another alphabet). Fixed in the server update of 8 November 2026. Before that update: rename the computer with plain letters, digits and dashes (*Settings → System → About → Rename this PC*), restart it, and enrol again. |
| Enrolling a till says *No connection* although Edge on the same computer opens the server, with *AbortSignal.timeout is not a function* (or similar) in brackets | Windows' built-in web engine (WebView2) on that computer is old, usually because updates are off. Fixed in the server update of 8 November 2026. Keeping Windows and Edge updated also updates WebView2. |
| Enrolling a till says *No connection* with *(Failed to fetch)* in brackets | The till really cannot reach the server: check the network, that the server's address opens in a browser on that computer, and that its date and time are right (a wrong date makes the secure connection fail). |
| Cashier cannot sign in offline | They must have signed in on **this** till while it was online within the offline period (Setup → Settings → Offline till sign-in lasts). |
| *Your sign-in on this till has ended* (payment screen) | The cashier's sign-in lasts 12 hours from the last time the till was used, so a till left idle (e.g. overnight) asks again. Enter your own username and PIN in the box; the sale completes and nothing in the cart is lost. **Why:** a till nobody is using should not stay signed in for anyone who walks up to it. Older tills showed *No offline sign-in for you on this till* instead; update the till (close and reopen it). |
| *PIN locked* | Too many wrong PINs. A manager resets it: People → Users → the person → **Set till PIN**. |
| Red banner: items refused | A supervisor opens **Sales → Review queue** (*sync failed*) to see why, fixes it, then presses **Retry refused** on the till. *The shift for this offline sale was not received* after *This till already has an open shift*: the shift was opened twice (Open shift pressed again while the first press was on its way). From this update the server treats a second open by the same person on the same till within 10 minutes as the same shift: press **Retry refused** and the sales go into it. Sales that arrive after that shift was counted and closed are listed in the Review queue (*after its shift was counted*): check that shift's count. A till that was revoked sends nothing: IT or SyncLytics support loads its file under **Setup → Sync Center → Import till file** (the copies are in *Documents\ZionEX Till\Unsent sales* on that PC). **Why:** the sales are real; only the shift they belong to was misnamed. |
| What a review queue item is about | Open it (**Sales → Review queue**, then **Details** or click the row). Each item now names what to deal with. An offline sale at an old price says which product, which line of the receipt, how many in which unit, the price charged and the price now; the details show every such line in a table. A product below zero says the product and its code, the quantity in its unit (for example *-2 BOX*, not *-2.000*) and the warehouse. If the same product goes below zero again before anyone resolves it, the same item is brought up to date and shows how many times it happened (*3 times*) instead of adding a new line each time. **Count it** starts a count of only that product in that warehouse; **Stock ledger** shows its movements with the balance after each. Items already in the queue were reworded the same way by the update, and several open items for the same product and warehouse were merged into the newest one (the others show *Merged into the newer item…*). **Why:** "1 line(s) sold at a price different from the current one" did not say which line, so nobody could act on it. |
| *The price … changed. Refresh the till* | The price changed at head office while the item was in the cart. Remove the line and add it again. |
| *Open a shift on this till before selling* | Open the shift (count the float). |
| *The till clock is ahead of the server* | Set the till's clock to automatic (Windows Settings → Time). |
| Receipt is tiny or cut | Printer paper size 80 mm, margins *None*, scale 100 %, headers off (9.7). |
| Scanner types the code but nothing happens | The scanner does not send Enter (9.8). |
| Desktop till: *Command … not allowed by ACL* when printing, or the drawer does not open | The till app is older than the server expects. Install the latest till app (9.7) over the old one; settings are kept. **Why:** the app decides which of its commands the till page may use, so this is fixed on the PC, not on the server. |
| Desktop till: *Could not reach …* on the set-up page, or a blank window | The server address is wrong. Use the server's name exactly as in the browser (`https://erp.clientdomain.com`), not its IP address. Correct it and click **Save** (9.7). Old app versions open the saved address with no way back: clear the settings as in 9.7, *Starting the desktop till again from scratch*. |
| Till stays on *Starting the till…* | From the update of 19 November 2026 it does not wait for ever: after about two and a half minutes it says *Starting the till is taking too long. It is still …* and offers **Try again**. What it is still doing tells you where to look. *Downloading the product list* or *checking the server for product and price changes*: the server is slow to send the product list (large shops have thousands of items). In the back office, **Setup → Health → Slow pages** shows how long *pos/catalog* takes; send that to SyncLytics support. A till that already has a saved product list now opens with it after two minutes and fetches the changes later. *Asking the server for this till's set-up*: the till cannot reach the server; see the first line of this table. *Opening this till's own storage on the PC*: the PC's browser storage is not answering; restart the PC. **Why:** a till that only spins gives nobody anything to act on; one that says where it stopped does. |
| Till did not pick up a new version | Close the till app completely and open it again (twice if needed). |

## Branch servers and online stores

| Symptom | Cause and fix |
|---|---|
| Sync Center: *Sync request time … off* | Server clocks differ by more than 5 minutes; set automatic time on both. |
| Changes *failed — update this node* | Update the branch server to the same version as head office (12.4). |
| A branch seems out of step | Sync Center → **Full resync from this peer**, then `php artisan erp:stock-check`. |
| Online store not updating | Is the scheduler running (4.8 / 5.9)? Is the channel **Active**? Look at the channel's failed updates and **Retry failed updates**. |
| No SMS arrive | Check the SMS gateway address in Settings and that the phone number is on the booking. Test your provider separately. |

## Products imported twice

If a product file was imported more than once with **Products — create new** before version 0.35 (when one import did both), each product may exist two or three times. On the server, in the `server` folder:

```bash
php artisan erp:merge-duplicate-products
```

This only **shows** what it would do: for each product, the copy created first is kept, and the later copies (same name, industry and unit, from a later import) are listed. Then:

```bash
php artisan erp:merge-duplicate-products --apply
```

Barcodes on the later copies move to the kept product; a later copy that was never used is removed; one that has stock, sales or orders is switched off instead (it keeps its history). Every step is in the audit log. Two different products with the same name in one file stay two products.

**Why on the server:** removing products is permanent, so it is a deliberate step by the person looking after the server, after the automatic backup the update takes.

## Health checks

**Setup → Health** shows the state of the server at a glance: database, scheduler, live updates, last backup and its check, disk space, live-site settings, HTTPS, e-mail, licence, PHP's code cache, slow pages, and anything stuck (messages, webhooks, GRA E-VAT, sync). Each line says what to do. Below the checks, **Slow pages** lists every page and till call that took over a second in the last 7 days, worst first.

![Setup → Health](img/health.png)

The same checks run with `php artisan erp:health` (useful for monitoring tools: it fails when something needs fixing).

### Individual checks (run in the `server` folder)

| Command | What it checks |
|---|---|
| `php artisan about` | PHP, database and settings in use |
| `php artisan erp:audit-verify` | The audit log is complete and untouched |
| `php artisan erp:stock-check` | Stock levels match the stock ledger |
| `php artisan erp:gl-check` | The accounts agree with sales, stock, customers and suppliers (Finance) |
| `php artisan license:status` | Licence state, limits and last check-in |
| `php artisan erp:load-test --force` | Speed: posts test sales and times the heavy reports, searches and the till catalogue on your real data, then undoes everything. Lines over a second are marked *SLOW* |

## Website copiers and robots

The system is a private business system. Tools that try to download a whole website (HTTrack, Cyotek WebCopy, Offline Explorer, wget and similar) are refused with *Copying this site is not allowed* — by the web server and again by the application — and anyone not signed in who asks for more than 120 pages a minute is told to wait a minute. Search engines and web archives are asked not to index or keep any page.

**What a copier could get anyway:** only the sign-in page and the till's screen code, which is compressed and does nothing without your server, an enrolled till and a valid licence. The system's code, the database, passwords and keys never leave the server. **Why:** copying the pages cannot copy the system, and the blocking keeps such tools from loading the server.

If a legitimate tool of yours is refused (for example a monitoring service), give it a normal browser name, or ask SyncLytics support.

## Getting help from SyncLytics

| | |
|---|---|
| **Hotline (support)** | 024 563 6889 |
| **Office** | 055 668 6975 · 050 693 8589 |
| **E-mail** | info@synclyticsenterprisesystems.com |
| **Website** | synclyticsenterprisesystems.com |
| **Address** | Puff Cl, Race Course St, Tabora, Accra (GhanaPost GPS GC-027-0884) |

The quickest way is **Report a problem** in the back office (click your name at the top right) or on the till: it attaches the technical details for you, and a picture of the screen (the till takes it by itself; in the back office press **Win+Shift+S**, then **Ctrl+V** in the box, or choose a saved picture). Whoever may give support access can tick *Let SyncLytics support connect* there.

**Support access (free).** **Setup → Support access → Give support access** lets SyncLytics support reach your tills and computers to help — *see only* or *see and control*, every branch or one, for a few hours or until a problem report is closed. Everyone signed in sees a banner while it is open, and you can withdraw it at any time. **Why:** support can fix things without travelling, and only when you say so. The company's own staff connecting to devices (training, IT) is the paid *Remote access* add-on.

**Remote connections and trading hours.** **Setup → Settings → Remote access**: by default a connection is unattended outside trading hours (07:00–21:00 unless changed) and must be accepted by the person at the device during them; a branch can choose differently (Setup → Branches).

Otherwise send: what you were doing, the exact message (a screenshot helps), the time it happened, and the last lines of `server/storage/logs/laravel.log`. **Never** send your `.env` file, passwords, PINs or recovery codes.
