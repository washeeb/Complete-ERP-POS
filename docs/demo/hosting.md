# The sales demo: on your computer and on a server

For SyncLytics only. Never turn the demo on in a client's copy.

## On your computer

Run both commands from the project folder. `-ExecutionPolicy Bypass` is there because Windows blocks script files by
default; it applies to this one run only and changes no setting.

Start it (the window stays open while you present; closing it stops the demo):

```powershell
powershell -ExecutionPolicy Bypass -File .\demo\start-demo.ps1
```

Make a new demo up to today. It takes about an hour. The demo you have stays in place until the new one is ready, and
stays if the new one fails:

```powershell
powershell -ExecutionPolicy Bypass -File .\demo\start-demo.ps1 -Rebuild
```

The sign-in page lists everybody and fills in the password. The owner also needs the demo authenticator: open
`server/storage/app/demo-owner-authenticator.html` and scan it once. It keeps working after every rebuild. So does a
till or tablet you have paired.

To open a till, use **Demo: open a branch's till** on the sign-in page: choose the branch and press **Open this branch's
till**. It pairs the browser with that branch's spare till (*Presenter till* under Setup → Devices) in a new tab, with no
code to type. Only the sign-in page that lists the people has the button (this PC, or `ERP_DEMO_SHOW_SIGN_INS`).
A tablet or phone needs the demo on `https://` to pair.

## On a SyncLytics server

Use a server that holds no client. Why: the demo is open to visitors and is made again every night.

1. Install a copy of its own (installation guide, Chapter 5), with `--instance demo --domain <its internet name>`.
   **When it asks to create your company, stop it with Ctrl+C.** Why: the demo makes its own company, and refuses a
   database that already holds one.
2. In `/var/www/seslabs-demo/server/.env` set the lines below. Why a password of its own: the usual demo password can be
   read in the program's public source, so the demo refuses to build on the internet with it.

   ```
   ERP_DEMO=true
   ERP_DEMO_PASSWORD=<choose one>
   ERP_DEMO_LICENCE_FILE=/var/www/seslabs-demo/server/storage/app/demo-licence.txt
   ERP_DEMO_ALLOW_HOSTS=api.anthropic.com,api.openai.com,127.0.0.1,<licence server name>
   ```

3. `php artisan optimize`, so the new settings are read.
4. `php artisan license:status` shows the installation code. Issue a licence for it in SES Licensing with every paid
   option, and save the key in the file named above. The code stays the same after each rebuild.
5. Build it the first time, as the copy's own user, and leave it running (about an hour):

   ```
   sudo -u seslabs-demo nohup php artisan erp:demo-build --swap > /tmp/demo-build.txt 2>&1 &
   ```

After that a new demo is made at 01:00 every night. The sign-in page of a hosted demo does not list the people or the
password; give them to the visitor yourself. `ERP_DEMO_SHOW_SIGN_INS=true` shows them to anyone who opens the page.

## What the demo never does

It sends nothing to GRA, customers, banks, online stores or phones, and calls no outside system except those in
`ERP_DEMO_ALLOW_HOSTS`. Mobile money is played out: the payment is approved after a few seconds, and a number ending in
**00** is refused, to show what the teller sees. Every page, the till and the online shop say that it is a demo.
