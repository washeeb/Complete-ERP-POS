# 9. Setting up tills and other devices

## 9.1 How devices are set up

Every till, handheld and kitchen screen is set up the same way:

1. **Register** it in the back office: **Setup → Devices → Register a device**. You get a **one-time enrolment code** (valid 24 hours by default).
2. On the device, open the till app address in Chrome or Edge and **enter the code**.
3. People **sign in** on it (cashiers with username and PIN; kitchen screens need no sign-in).

**Why:** only devices you registered can sell or see your data. Each device creates its own security key when it is enrolled, so a copied browser cannot pretend to be your till. A lost device is switched off with one click (**Revoke**).

### Register a device

**Setup → Devices → Register a device**:

| Field | What to enter |
|---|---|
| Branch | Where the device is used |
| Till (for POS devices) | The till it sells on (e.g. *Till 1*). Each selling device needs a till. |
| Name | Something you will recognise: *Front counter PC*, *Waiter tablet 2*, *Handheld 1* |
| Kind | **POS till** (tills and waiter tablets) or **Handheld scanner** (warehouse). **Kitchen display** (kitchen or bar screen) is offered only at a branch running the Restaurant module. |

![Registering a device](img/device-new.png)

Click **Create**. The code is shown **once**: write it down or keep the page open while you set up the device. If it expires, use **New code** on the device's row.

![The list of devices](img/devices.png)

## 9.2 The till app address

| Setup | Address to open on the device |
|---|---|
| A (on the server PC itself) | `https://localhost/pos/` |
| B (Windows server on the shop network) | `https://<server-address>/pos/` (e.g. `https://192.168.1.10/pos/`). Trust the server first (4.9). |
| B/C (Ubuntu server on the network, no domain) | `https://<server-address>/pos/`. Trust the server first (4.9). |
| D (cloud, with HTTPS) | `https://<your-domain>/pos/` |
| E (branch server) | the **branch server's** address, as in B |

## 9.3 Trust the server's address

Browsers allow a web app to use its **security functions** (the till's own signing key, the offline PIN check), to **work offline** and to **install as an app** only when it comes from a secure address: `https://…` or `localhost`. **This is required**: without it the till cannot even enrol.

- **A server without an internet name** (Windows or Ubuntu): it is reached over `https` with its own certificate. Each device trusts it once, as in **4.9**. Nothing else is needed.
- **Setup D and servers with an internet name:** nothing to do. The certificate is a public one.
- **Only for a server you set up by hand without https** (not recommended): each till, tablet, handheld and kitchen screen must be told once that the plain `http://` address is trusted:

1. In Chrome, open `chrome://flags/#unsafely-treat-insecure-origin-as-secure` (in Edge: `edge://flags/#unsafely-treat-insecure-origin-as-secure`).
2. In the box, type the server address **without** `/pos/`, e.g. `http://192.168.1.10`.
3. Set the option to **Enabled** and click **Relaunch**.

**Why:** the till proves it is your device by signing with a key it creates and keeps itself, and checks PINs offline; browsers only offer these functions to trusted addresses.

**Check:** the till app shows *Set up this device* and enrolling with the code works.

**Note:** This is safe on your own shop network. Never use plain `http://` over the internet; use HTTPS (Chapter 5).

## 9.4 Till PC (Windows)

1. Install **Google Chrome** or use **Microsoft Edge**. Set the PC's clock to update automatically (as in 4.1, step 2).
2. Do 9.3 if your setup needs it.
3. Open the till address (9.2).
4. **Install it as an app:** in Chrome, menu **⋮ → Cast, save and share → Install page as app…**; in Edge, menu **… → Apps → Install this site as an app**. A *POS* icon appears on the desktop and Start menu; use it from now on.
   **Why:** the app opens full-screen without the address bar and starts even when the server is off.
5. Enter the **enrolment code** and click **Enrol this device**:

   ![The till asks for its enrolment code the first time](img/till-enrol.png)

6. A cashier signs in with **username and PIN**, counts the drawer and **opens the shift**.

**Check:** sell an item and print the receipt. Then pull out the network cable (or switch off Wi-Fi): the bottom shows *No network — selling continues*, and you can still sell. **Why the till says so little:** tellers and customers see the screen and the receipt, so connection details, licence details and technical errors stay in the back office. Plug it back in: the yellow banner disappears as the sale is sent.

## 9.5 Tablet (Android)

1. Update Chrome from the Play Store. Do 9.3 if needed (Chrome on Android has the same flags page).
2. Open the till address, then Chrome menu **⋮ → Add to Home screen → Install**.
3. Enrol and sign in as on a PC.

**Tip:** waiter tablets in a restaurant are registered as **POS till** devices on a till of their branch.

**Van reps:** register the rep's Android phone as a **POS till** on the **van's till** (each van has one, created with the van). Allow the app to use the phone's **location** when asked, so visits record where they happened. On the phone the till shows **Route (F3)**, **Take order** and **Empties returned**. Install it as an app (step 2) so it opens without signal.

## 9.6 Choosing light or dark

Every till, handheld and kitchen screen has a **Theme** switch at the bottom left: **System** (follows the device's own setting), **Light** or **Dark**. The choice is remembered on that device. Dark is easier on the eyes in a dim bar or kitchen and saves battery on phones.

## 9.6a The selling screen: tiles and favourites

The till shows **product tiles** beside the cart: press a tile to add it, or scan, or type a name in the search. The tiles are grouped by category; the first tab, **Favourites**, holds what the branch sells most.

- **Choose the favourites:** **Sales → Till favourites** → the branch → add products by name, SKU or barcode (up to 48), put them in order with the up and down arrows → **Save**. Every till of that branch shows them at its next start (or within a minute when it is online). **Why:** the cashier finds the everyday items in one press, without scanning or typing.
- **Prefer a plain list?** On the till, **⚙ Settings → Selling screen → Search list and the cart** (a manager's PIN). **Why:** a till used mostly with a scanner may not need tiles.

![Sales → Till favourites](img/till-favourites.png)

## 9.6b The customer screen (second monitor or rear screen)

A screen facing the customer shows your logo and name (the branch's, see chapter 7, *Your brand*), each item as it is rung up with its price, the total, then what was paid and the change, then *Thank you!*. Between sales it shows *Welcome to …*. **Why:** the customer checks the prices and the change as the cashier works, which settles most "that is not the price on the shelf" talks before the receipt is printed.

What you need: a second monitor (HDMI or VGA) turned to the customer, or a POS terminal with a built-in rear screen. Windows sees both as a second monitor.

- **Desktop till (0.31 or later):** connect the screen, then on the till **⚙ Settings → Customer screen**: tick **Show the customer screen when the till starts**, choose **On which screen** (or leave *The first screen that is not the till's*), and **Save** (a manager's PIN). **Show it now** tries it straight away. It opens full screen on that monitor every time the till starts; the cashier keeps working in the till window.
- **Browser till:** **⚙ Settings → Customer screen → Open the customer screen**. Chrome and Edge may ask to *manage windows on all your displays*: allow it and the window opens on the other screen; otherwise drag it there. Click it once and press **F11** for full screen. Allow pop-ups for the till if the browser blocks it.

It needs no sign-in and works offline: it only shows what the till on the same computer sends.

**Promotion slides and the mobile money QR code: Sales → Customer screen.** Choose *Every branch* or one branch:

- **Add a slide:** a picture (JPEG, PNG or WebP; landscape 16:9, e.g. 1920×1080, fills the screen best), with an optional caption under it. Up to 12 per branch. Between sales the customer screen shows them one after another (about 8 seconds each), with your logo and name at the bottom; **Shown / Hidden**, the up and down arrows and **Remove** manage them. A branch shows its own slides first, then those for every branch. **Why:** the screen advertises your offers while the till waits.
- **Mobile money QR code:** a photo or scan of the merchant QR sticker from your network (MTN MoMo, Telecel Cash, AT or GhQR), with a caption such as your merchant ID. When the cashier chooses **Mobile money** in the payment window, the customer screen shows the code large, with the amount to pay; the customer scans it and types that amount. A branch without its own uses the one for every branch. **Why:** the customer pays the right merchant without asking for the number.

The tills receive the pictures when they start (and keep their own copies, so the slides also show offline).

**Pole display (two lines, desktop till 0.31 or later).** A small display on a pole (2 lines × 20 characters, VFD or LCD) on a serial or USB-serial port. Connect it, then on the till **⚙ Settings → Pole display (2 lines)**: choose its **Port** (COM3…) and **Speed** (usually 9600, see its label), **Save** (a manager's PIN), then **Test the pole display**: it should read *Pole display works*. During a sale it shows the item just rung up with its price and the total; while paying, what is still to pay, or what was paid and the change; then the change and *Thank you!*; between sales your name and *Welcome*. Amounts show as *GHS* (these displays have no ₵). It works with or without a customer screen. **Why:** a cheap way for the customer to see the price and the change at small counters.

## 9.7 Receipt printer and cash drawer

1. Install the printer's **Windows (or Android) driver** from the manufacturer, and print a Windows test page.
2. In the printer's **Printing preferences**, choose paper **80 mm** (or 72 mm) receipt roll. For a cash drawer connected to the printer, switch on the driver's **cash drawer / open drawer before printing** option.
3. Make it the **default printer** on that till PC.
4. The first time you click **Print receipt**, in the browser's print window choose the printer, set **Margins: None**, **Scale: 100**, and untick **Headers and footers**. The browser remembers it.
5. **Print without the print window** (recommended): edit the desktop shortcut of the till app (right-click → **Properties**), and at the end of **Target** add a space and `--kiosk-printing`. Start the till from that shortcut.

**Why:** `--kiosk-printing` sends receipts straight to the default printer, which is faster and avoids mistakes at busy times.

**Check:** a sale prints a full-width receipt and the drawer opens.

### The desktop till app (silent printing, cash drawer, scale)

**Name:** the desktop till is **ZionEX Till**. Until version 0.29 Windows listed it as *SES Labs Till*; installing 0.30 or later removes that copy by itself and keeps the server address, the printer, drawer and scale settings and any unsent sales. **Why:** one app on each till PC, under the product's name.

For a Windows till PC with a receipt printer, a cash drawer or a weighing scale, install **ZionEX Till** (`ZionEX Till_<version>_x64-setup.exe`, from SyncLytics) instead of using the browser:

1. Install the receipt printer's Windows driver (or note the IP address of a network receipt printer).
2. Trust the server on this PC (4.9). Then run the ZionEX Till setup. On first start it asks for the **server address**: exactly what you type in a browser to open the back office, without `/office`. For a cloud server that is its name, e.g. `https://erp.clientdomain.com`, **never its IP address** (the security certificate is for the name, so the IP is refused). For a server in the shop it is the address used in 4.9, e.g. `https://192.168.1.10`.
3. **Receipt printer:** choose it from the list (or type `tcp://<printer-ip>:9100` for a network printer); **Open the cash drawer** (after a sale paid at least partly in cash) is ticked on a new install from version 0.30.6: untick it only if there is no drawer. Then **Print a test receipt** and press **Open the drawer (test)**. **Why:** the desktop till sends receipts straight to the printer, past the printer driver, so the driver's own *open drawer* option does not apply; the till opens the drawer itself. Before 0.30.6 the box started unticked, and the drawer stayed shut until someone ticked it.
4. **Scale:** choose its COM port and speed (usually 9600), then **Read the scale** with something on it.
5. **Save and open the till.** The app first checks that the server answers. If it does not, it says so and stays on this page: correct the address and save again. (**Use this address anyway** keeps an address that cannot be reached yet, for example when the server is not switched on.) Then enrol and sign in as with any till (9.1).

The app also tells the server **which computer it is** (its name, network card and address on the shop network), so the audit log and **Setup → Devices** (*Last used from*) show which till did what (12.1). **Open the back office** on its set-up page opens the back office in the app, so changes made there are recorded with the computer's details too.

Receipts then **print by themselves** the moment the sale is done, without a print window, the drawer opens after cash sales, and items sold by weight show a **Weigh** button. **Printer and scale set-up** on the receipt screen opens these settings again.

**Till settings (desktop till 0.28 or later):** the **⚙ Settings** button at the top of the till. Anyone can look and press the test buttons; **Save** needs a manager's username and PIN (permission *Change a till's printer, drawer, scale and screen settings*; general manager, branch manager, IT Admin), and the change is recorded in the audit log against that till.
- **Receipt printer:** the receipt printer is picked for you (e.g. *EPSON TM-T20III Receipt*). Printers that only save files (*Microsoft Print to PDF*, *XPS*, *OneNote*, fax) cannot be chosen. **Why:** a receipt sent to them makes Windows open a "Save as" window after every sale. **Print a test receipt** prints a ruler across the paper: check it fits and the paper is cut.
- **Paper** 80 mm (48 characters a line) or 58 mm (32); **copies** of each receipt (2 when the shop keeps one); **company logo** on or off.
- **Dosage labels** on their own label printer, or on the receipt printer.
- **Cash drawer:** open after cash sales; **Open the drawer (test)** needs a manager's PIN, like opening it without a sale.
- **Weighing scale:** port and speed, and **Read the scale**.
- **Barcode scanner:** scan into the box to see exactly what the scanner sends; a **beep** after each scan (high: found, low: not found).
- **Screen:** light, dark or like the computer; text size normal, larger or largest; and the **selling screen**: *product tiles and the cart* (the standard: the categories as tabs and each product as a large tile to tap, beside the cart) or *search list and the cart* (scanning and typing only, as before the new look). **Why:** tiles are quickest on a touch screen and for items without a barcode; a shop that scans everything may prefer the plain list.
Saving needs the server (so the change is approved and recorded). Printer, drawer and scale are kept on the till computer itself.

**Starting the till (0.28 or later):** a till already set up opens straight on the till: the window stays hidden until the till is drawn, so there is no white window and no set-up page in between. The set-up page appears only on first start, from *Till set-up*, or when the server never answered. To print only when the cashier presses **Print receipt**: **Setup → Settings → Tills and cash → Desktop till prints each receipt by itself** (on by default).

**A slip when a shift closes (optional).** **Setup → Settings → Tills and cash → Print a slip when a shift closes** (off until you switch it on). When on, closing a shift prints an end-of-shift slip on the receipt printer (or opens the print window in a browser): the sales by payment method, the notes and coins counted, the cash expected and over or short, the mobile money and card checks, and lines for the teller and the manager to sign; **Print the close slip again** makes another copy. On a vault the count is blind, so the slip shows the count alone. **Why:** a signed slip goes into the cash bag or the day's file, so the count is on paper the moment the shift ends, also when the till is offline.

**Slow network:** every till (desktop or browser) waits at most a few seconds for the server to accept a sale. If it has not answered by then, the sale is kept on the till, the receipt shows and prints at once (marked *Recorded on this till while offline*), and the sale is sent from the till's queue moments later; the server never records it twice. No other call to the server waits longer than 20 seconds. **Why:** a customer should never wait for the network; the receipt number and the sale are the same either way.

**Why:** the app sends the receipt to the printer in the printer's own language (ESC/POS), which is faster and more reliable than a browser print window, and can talk to the drawer and scale, which a browser cannot.

**Note:** the app only opens your ZionEX server — no other website — so the printer and drawer cannot be reached from anywhere else.

**When the till starts:** a till already set up shows only *Opening the till…* for a moment, then the till (version 0.26 or later; older versions showed a white window and the set-up page first). It opens the server straight away if it answers. If the server has worked on this PC before but cannot be reached now (internet down), the till still opens and sells offline. If the saved address has **never** worked, the set-up page comes back with a message, so a wrong address can always be corrected.

**Updating the app:** install the new `ZionEX Till_<version>_x64-setup.exe` over the old one (also over *SES Labs Till*, the earlier name). The server address, printer, drawer and scale settings are kept.

#### Starting the desktop till again from scratch

Uninstalling the app keeps its settings (the server address, printer and scale), so a reinstall comes back with the same settings. To clear them:

1. Close ZionEX Till (also from the system tray, if it shows there).
2. Open **PowerShell** (Start → type *PowerShell*) and run these two lines:

   ```powershell
   Remove-Item "$env:APPDATA\app.seslabs.till" -Recurse -Force -ErrorAction SilentlyContinue
   Remove-Item "$env:LOCALAPPDATA\app.seslabs.till" -Recurse -Force -ErrorAction SilentlyContinue
   ```

3. Open ZionEX Till again (or reinstall it). It starts at the set-up page with empty fields.

**Why:** the first folder holds the till's settings; the second holds what the till app saved for working offline. Clearing both makes the PC behave like a new till. Then delete the old entry under **Setup → Devices** in the back office and enrol the till again (9.1).

**Note:** sales not yet sent to the server are in the second folder. Clear it only when the till shows nothing waiting to send, or when the till never worked.

## 9.8a The ZionEX Suite desktop app (office computers)

Office staff can use the back office in **ZionEX Suite**, an app installed on the computer, instead of a
browser tab. It is free with every licence. **Why:** the back office gets its own icon and window (no address bar or
tabs to close by mistake), the server address is remembered, exports go straight into *Downloads*, and the audit log
records which computer each change was made from.

1. Trust the server on this computer first if it is on the shop network (9.3). A cloud server with a name needs
   nothing.
2. Run `ZionEX Suite_<version>_x64-setup.exe` (from SyncLytics). It installs for every user of the computer.
3. On first start it asks for the **server address**: what you type in a browser to open the back office, without
   `/office` — for a cloud server its name, e.g. `https://erp.clientdomain.com`, **never its IP address**. Click **Save
   and open**, then sign in with your usual username and password (and your second step, as in the browser).

**Using it:**
- Everything works as in the browser: the same pages, menus, look and rights. New features appear in it by themselves.
- **Export** files and documents are saved in your **Downloads** folder and open by themselves; a file of the same name
  is never overwritten (*report (2).xlsx*).
- **Print** opens the normal print window.
- Links to other sites (help pages, WhatsApp, a supplier's website) open in your normal browser; the app only ever
  shows your own server.
- **F5** reloads the page; **Ctrl + / Ctrl −** zoom; **Ctrl+Shift+S** goes back to the set-up page to change the
  server address.
- **When the server can't be reached** (at start, or while working: the internet drops, the server restarts or is being updated), the app shows its own **reconnect screen** instead of an error page. It says what is wrong (this computer is offline, the server is busy, or it isn't answering), tries again by itself (sooner as soon as the network is back), and returns to the page you were on once the server answers. **Try now** checks straight away. After 5 minutes it shows how to reach support, with WhatsApp, phone and e-mail, and **Copy the details** to send them. The server's address is never shown. **Why:** staff see a calm, clear screen and need do nothing; anything typed on the page and not saved may need entering again. Version 1.0.3 or later.

**Updating:** install the new `ZionEX Suite_<version>_x64-setup.exe` over the old one; the server address is kept. Version 1.0.2 replaces *ZionEX Back Office* (the earlier name) by itself, so there is one app on the computer. From 1.0.5 the installer also refreshes Windows' icon cache, so the new icon shows at once. From 1.0.8 (and ZionEX Till 0.30.5), buttons that open a page in a new window, such as **Print preview** and **Print copy**, open it in the same window, where you can print; the page's **Back** button returns to where you were. Earlier versions ignored them. From 1.0.6 (and ZionEX Till 0.30.3) the app shows the ZionEX loader, the logo's squares coming together, while it opens, so you can see it is working and not frozen. If a taskbar pin still shows the old icon, it points to the old app: unpin it and pin ZionEX Suite again from the Start menu.

**The menus (office computers and browsers):** the top bar (search, industry, **+ New**, your name) and the menu band under it stay at the top of the window while you scroll, so the menus are always one click away. Inside each menu, related pages are grouped under small headings, for example under *Sales*: *Till* (till sales, till shifts, till drawer, review queue), *Orders & invoices*, *Returns* and *Customers*. **Why:** pages that belong together are found together.

## 9.8 Barcode scanner

**Tablets and phones without a scanner** use the camera: the 📷 button beside the till's search box (Chrome on Android). Hold the barcode steady in the frame; the item is added as if scanned.


1. Plug it in (USB) or pair it (Bluetooth).
2. Open Notepad and scan a product: the number appears and the cursor moves to a **new line**.
3. If it does not move to a new line, scan the **"Add Enter / CR suffix"** setting barcode from the scanner's manual.

**Why:** the till adds the product when the scanner "presses Enter" after the code.

## 9.9 Handheld (warehouse)

1. Register a device of kind **Handheld scanner** for the branch.
2. On the phone: Chrome, do 9.3 if needed, open the till address (9.2), enrol with the code.
3. Storekeepers sign in with **username and PIN**. They need a warehouse role (Storekeeper, Warehouse Manager…), not till access.

**Working offline:** the handheld keeps working when the Wi-Fi or the server drops, like a till. Receiving deliveries, moving stock between bins, receiving transfers and counting are saved on the handheld and sent by themselves when the server is back (*Working offline* and *N action(s) waiting to be sent* show at the top). Scans are recognised from the handheld's own copy of the products and shelf labels, refreshed every 30 minutes while connected. The person can even sign in offline, as long as they signed in on that handheld while it was connected before. Each action is done once on the server, even if it is sent twice. What the server refuses (e.g. a count already closed in the back office) is listed on the menu under *Refused by the server* with the reason: **Send again** after fixing the cause, or **Discard** what was done again correctly.

**What needs the connection:** the list of what is in a bin (Put away), and products or orders created since the handheld last connected. **Why:** warehouse Wi-Fi is often weakest at the back of the store, where the work is.

4. **Install it as an app:** in Chrome, menu (⋮) → **Add to Home screen** (or **Install app**). It then opens full screen from its own icon. To keep staff in it, use Android's **screen pinning** (Settings → Security → App pinning) or the brand's kiosk launcher (e.g. Zebra Enterprise Home Screen).

### Which handhelds work

Any Android handheld with **Android 10 or later** and **Google Chrome**, and any phone. The system does not need a special app or driver from the maker: the built-in scanner only has to **type the code like a keyboard and finish with Enter** (Tab also works). Phones and tablets without a scanner use the **camera**: the 📷 button beside each scan box (Chrome on Android).

What to look for when buying:

| | Recommended |
|---|---|
| Android | 11 or later, with Google Play (so Chrome stays up to date) |
| Memory | 3 GB or more |
| Scanner | a **2D imager** (reads shop barcodes, QR codes and codes on screens) |
| Wi-Fi | dual band (2.4 and 5 GHz) |
| Battery | a full shift; a spare or swappable battery for long days |
| Build | drop-rated (1.2 m or more) for warehouses |

Well-known models that fit: **Sunmi** L2s / L2H, **Urovo** DT40 / DT50, **Newland** MT90 / N7 (good value); **Honeywell** EDA52 / CT30 XP, **Zebra** TC22 / TC27 (mid-range); **Zebra** TC58 / MC33, **Honeywell** CT45 / CT60, **Datalogic** Memor 11 (rugged, for large warehouses). A Bluetooth or USB ring / pocket scanner paired with an ordinary phone or tablet also works.

### Setting up the scanner, by brand

On each handheld, open the maker's scanner settings once and set: **output as keyboard (keystrokes)** and **Enter after the code**. Then test in the handheld's scan box: the item should be found and the device beeps.

| Brand | Where | What to set |
|---|---|---|
| **Zebra** | **DataWedge** app → Profile0 (or a new profile for Chrome) | *Keystroke output*: on. *Basic data formatting* → *Send ENTER key*: on. *Intent output*: off |
| **Honeywell** | Settings → Honeywell Settings → Scanning → Internal scanner → Default profile → Data Processing | *Wedge*: on, method *Keyboard*. *Suffix*: `\n` (Enter) |
| **Sunmi** | Settings → Scanner (or the *Scanner* app) | *Output mode*: simulate keyboard / keyboard input. *Add suffix*: Enter |
| **Urovo** | Settings → Scanner settings | *Output mode*: keyboard. *Send Enter key* (or suffix Enter): on |
| **Newland** | Scan Settings (*Quick Setting*) | *Output mode*: simulate keystroke. *Suffix*: CR / Enter |
| **Datalogic** | Settings → Scanner settings → Wedge | *Keyboard wedge*: on. *Formatting* → *Label suffix*: Enter |
| Bluetooth / USB scanner | The scanner's own setting barcodes (in its manual) | *HID keyboard* mode, and the *Add Enter / CR suffix* barcode |

**If a scan does nothing:** tap the scan box and scan again; if the code appears but nothing happens, the Enter suffix is missing. The handheld also catches a scan when the cursor is not in the box, so a code is not lost after tapping a button.

**Why keyboard output:** it works the same on every brand and model, with nothing to install or update from the maker; changing brand later needs no change to the system.

## 9.10 Kitchen screen (Restaurant)

1. Register a device of kind **Kitchen display** for the branch.
2. On the screen's PC or tablet: Chrome, do 9.3 if needed, open the till address, enrol with the code.
3. Choose the **station** it shows (e.g. *KITCHEN* or *BAR*). No one signs in.
4. Press **F11** (PC) for full screen.

**Check:** send a dish from a till: it appears on the screen within a few seconds.

## 9.11 Counting stock with a handheld

During a stock count (Chapter 14.4) storekeepers scan the bin, then each product, and type the quantity. Counts from several handhelds go into the same count.

## 9.12 Label scale (Grocery)

Set the scale to print **EAN-13** labels starting with `21` (see Chapter 8, Grocery). The scale's own software holds each item's **PLU** (5-digit code) and price per kg; keep its PLU codes the same as the products' **scale codes**.

## 9.13 When a device is lost, stolen or replaced

- **Lost or stolen:** **Setup → Devices → Revoke** at once. Its access and every sign-in on it end immediately.
- **Replacing a till that still has unsent sales:** on the old till press **Export unsent sales** (in the yellow banner). In the back office: **Setup → Sync Center → Import till file**. Then register and enrol the new device.
- **Automatic copy (desktop till 0.27 or later):** while any sales are waiting, the desktop till saves the same file by itself every 15 minutes in **Documents → ZionEX Till → Unsent sales** on that PC (*SES Labs Till* on tills older than 0.30), keeping the newest 48 (12 hours). **Why:** if the till PC breaks or its data is wiped before the sales reach the server, the newest file there is loaded with *Import till file*, even if nobody pressed the button. Loading a file twice is safe: sales already received are skipped.
- **A shift left open overnight:** the till shows *This shift was opened on … and not closed*, and **Sales → Till shifts** marks it *left open since …* in red. Close it on the till (count the cash) and open a new shift. **Why:** otherwise today's sales and cash run into yesterday's shift, and neither day balances on its own.
- **Re-installing the same device:** register it as a new device (it gets the next receipt series letter, so receipt numbers never repeat).
- **A till wiped, reinstalled or replaced while a shift was open:** the shift cannot be closed on the old till any more. Two ways out:
  - **Continue it on the new till.** When the teller signs in on the till added in its place, it shows *A shift was left open on this till* (who, since when, how many sales). A manager types their username and PIN and the teller presses **Continue this shift**: the float and the sales stay in that shift, and it is counted and closed on the new till as usual. This is offered once the old till has been revoked, or has been silent for 15 minutes. **Why:** the drawer still holds that shift's cash; continuing it keeps one count for one drawer.
  - **Close it in the back office.** **Sales → Till shifts →** the shift **→ Close shift**: enter the cash actually in the drawer and why. With cash control (vaults) the count is blind (the expected figure is not shown); your count stands for the teller's and the cashier then receives the vault as usual on **Sales → Shifts and vaults**. **Why:** a shift nobody can count would otherwise stay open for ever and its cash would never reach the books.
  - **Revoking** the old till on **Setup → Devices** reminds you of its open shift, with a link to close it.

## 9.14 Device health and remote fixes

Every till and handheld tells the server how it is doing every few minutes: its version, sales waiting to be sent, the connection to the server, free storage and the printer. **Setup → Devices** shows it in the **Health** column — *OK*, or what is wrong in plain words (hover for the details) — and IT is told once a day per problem: a till not heard from during trading hours, sales stuck for more than 30 minutes, items refused by the server, storage nearly full, an old till version.

With the **Remote access** add-on, someone allowed to control devices can **Send a fix** to a till: reload it, send waiting sales now, refresh the catalogue, clear its cache (catalogue and pictures — never unsent sales) or collect its logs. The till does it within about five minutes and the result shows under **Fixes**. **Why:** most till problems are solved by one of these, without anyone travelling to the shop.

**SyncLytics support** never needs the add-on: the owner opens **Setup → Support access** for a few hours or until a problem is closed (see Chapter 13).

**Seeing and controlling the screen:** once the remote support relay is set up (Chapter 20) and the agent is installed on a device (**Setup → Devices → Install remote support**), the device shows **View screen** and **Take control**. Who may connect, and whether the person at the device must accept, follow the same rules as above; every connection is in the audit log and recorded on the relay.


## 9.15 Clock-in devices (face, fingerprint and card)

Staff can clock in on a face, fingerprint or card terminal instead of the till. Each scan goes to **People → Timesheets** by itself. This is a **paid add-on** ("Clock-in devices" on the licence). **Why:** people who never use a till (cleaners, guards, drivers, the warehouse) can clock in too, and nobody types times by hand.

Only the person's number on the device and the time are kept. Fingerprints and faces stay on the device. **Why:** that is all the timesheets need, and it keeps people's biometric data out of the business software.

**Which devices work**
- **Hikvision** face and fingerprint terminals: the device sends each scan to the server, or a server in the same building asks the device every 5 minutes.
- **ZKTeco**, and devices built on it (eSSL and others), that have **ADMS** or **Cloud server** in their menu: the device sends its scans to the server.
- **Suprema** terminals run by a **BioStar 2** server (2.7.14 or newer): this server asks BioStar 2 for new scans every 5 minutes.
- **Anviz** terminals on **CrossChex Cloud**: this server asks CrossChex Cloud for new scans every 5 minutes.
- **Dahua:** bring in a file of scans for now. The direct connection needs Dahua's partner programme first.
- **Any other brand:** export the scans from the device's own software (Excel or CSV) and bring the file in. **Why:** this works for every device, even one with no network.

The connection to each brand is switched on only once it has been tested on a real device of that brand. Until then, **Add a device** offers only the brands that are switched on, and files of scans work for every brand.

**1. Give each person a number.** On the device, each person has an *Employee No.* or *ID*. In **People → Employees**, open the person and type the same number in **Clock-in number**. **Why:** the number is how a scan finds its person. Use the same number on every device.

**2. Add the device.** **People → Clock-in devices → Add a device**: its name, its branch and its brand.
- **ZKTeco:** type its serial number (on the label, or Menu → System Info → Device Info).
- **Hikvision:** choose how scans arrive. *The device sends each scan* works anywhere with internet. *This server asks the device* needs the server in the same building, plus the device's address (such as `192.168.1.64`), a user and a password. An operator account is enough; the password is kept encrypted.
- **Suprema:** type the BioStar 2 server's address (such as `192.168.1.30`), its port (usually 443), and a BioStar 2 user and password this server signs in with. Make a user in BioStar 2 just for this, allowed to see events only. **Why:** this server only reads the scans; nothing in BioStar 2 can be changed from it. A BioStar 2 server in the same building may use its own certificate; one on the internet needs a proper certificate.
- **Anviz:** ask Anviz to switch **Developer mode** on for your CrossChex Cloud account, then copy its **API key** and **API secret** into the device's form. Leave the API address empty unless Anviz gives you another one. **Why:** CrossChex Cloud gives scans to other programs only with that key, and the secret is kept encrypted.

Suprema and Anviz need no step 3: press **Test** on the device's row. It shows the BioStar 2 or CrossChex Cloud answer, or what was refused.

**3. Type the server into the device.** On the device's row, open the menu and choose **What to type into it**. It lists the steps for that brand, with copy buttons.
- **ZKTeco:** Menu → Comm. → Cloud Server Setting: the server address and port.
- **Hikvision:** in the device's web page, HTTP Listening (on some models Alarm Server): the server's address and the device's own secret path. **Why:** the secret path is how the server knows the scans really come from your device. If it ever leaks, choose **Make a new address** and type the new one in.

Within a minute the device shows **Working**. Scan a face or finger and it appears under **Scans**.

**Older ZKTeco devices need plain http.** Many cannot use https. On a server set up as in chapters 4 and 5, let the device's path through on plain http by adding this to the `http://…` block of the Caddyfile, before `handle {`. Use the folder and the `php_fastcgi` line from your own Caddyfile (they differ on Windows).

```
	handle /iclock/* {
		root * /var/www/seslabs/server/public
		php_fastcgi unix//run/php/php8.4-fpm.sock
	}
```

**Why:** only the device's scans (a number and a time) travel this way. Everything else still goes over https.

**Optional safety.** If the branch has a fixed internet address, type it in **Only from this internet address**. Scans from anywhere else are then refused.

**In or out.** The standard is *the in / out pressed on the device, else the order of the day*. If people forget to press in or out, choose *the order of the day*: the first scan is in and the next is out. A night shift's out the next morning still counts. A second scan within two minutes is kept but not counted. **Why:** people often scan twice to check it worked.

**Numbers nobody has yet.** A scan with a number no employee has waits under **Scans → Numbers nobody has yet**. Press **Give to an employee**: that person's waiting scans then count, in order.

**Bringing in a file.** **Clock-in devices → Bring in a file**: choose the branch and the file, then press **Look at the file**. The usual column names (AC-No., Person ID, Time, Date, State and so on) are recognised. If your file uses its own names, choose its columns. Then press **Bring in**. A file brought in twice is kept once. **Why:** looking first shows any lines that cannot be read before anything changes.

**When a device goes quiet.** If a device has not been heard from for half an hour, it shows **Quiet** and the menu shows a number beside **Clock-in devices**. Check the device's power and network. Scans made while it was offline arrive when it is back.
