<?php

namespace App\Support;

use App\Domain\Fiscal\FiscalService;
use App\Domain\Inventory\ExpiryService;
use App\Domain\Org\IndustryService;
use App\Domain\Pos\SaleDetails;
use App\Domain\Support\Actor;
use App\Domain\Support\DomainException;
use App\Domain\Support\Recorder;
use App\Models\Branch;
use App\Models\Setting;
use App\Models\User;
use App\Security\Authorizer;
use App\Security\PasswordReset;
use InvalidArgumentException;

/**
 * Tenant settings with defaults declared here. The admin Settings page is generated from
 * DEFINITIONS, so adding a definition is all it takes to make a setting editable.
 * Only add a setting together with the code that reads it.
 *
 * 'who' says who may change it (owner decision 2026-11-13): business (the default, permission settings.business, the
 * owner), 'technical' (admin.settings.manage: IT Admin and SyncLytics support) or 'superadmin' (the SyncLytics support
 * account only: the switches over support's own access). Everyone who opens Settings sees them all.
 */
final class Settings
{
    /** How strictly prescription-only and controlled medicines are sold (Pharmacy, a setting per branch). */
    public const PHARMACY_LEVELS = ['approve' => 'Pharmacist approves, with the prescription (recommended)', 'details' => 'Prescription details only (the teller sells)',
        'patient' => 'Patient only (the teller sells)', 'free' => 'Sell freely'];

    public const DEFINITIONS = [
        'support.share_health' => [
            'type' => 'bool', 'who' => 'technical', 'default' => true, 'group' => 'Security',
            'label' => 'Share system health with SyncLytics support',
            'help' => 'Every hour this server tells SyncLytics support how it is doing: the checks on Setup → Health (backups, disk, memory, scheduler…), tills with problems and open problem reports — never sales, customers, prices or stock. Support then sees a problem before you have to call. Off: nothing is sent (the daily licence check stays).',
        ],
        'security.support_account' => [
            'type' => 'bool', 'who' => 'superadmin', 'default' => true, 'group' => 'Security',
            'label' => 'The SyncLytics support account may sign in',
            'help' => 'Off: the support account (People → Users, "SyncLytics support") cannot sign in until you switch it on again — for example while no support is needed. You are told each time it signs in.',
        ],
        'security.password_reset' => [
            'type' => 'choice', 'default' => 'code', 'group' => 'Security', 'options' => PasswordReset::MODES,
            'label' => 'Forgotten passwords',
            'help' => '"Forgot your password?" on the sign-in page. A code: it goes to the phone and e-mail on the account; anyone with an authenticator app (every owner) enters its code too, and owners are told when another owner does it. Ask: the people who manage users are told, set a new password, and the person chooses their own at sign-in.',
        ],
        'security.mfa_from_level' => [
            'type' => 'int', 'who' => 'technical', 'default' => 3, 'min' => 1, 'max' => 7, 'group' => 'Security',
            'label' => 'Require two-factor sign-in from security level',
            'help' => 'People at this level or above must set up an authenticator app before they can use the back office. Spec default: L3 (supervisors).',
        ],
        'security.reconfirm_above_minor' => [
            'type' => 'int', 'default' => 300000, 'min' => 0, 'max' => 100000000000, 'group' => 'Security',
            'label' => "Confirm it's you before paying out more than (pesewas)",
            'help' => 'Paying a supplier, an expense claim, payroll or a staff loan, moving money between accounts, or a credit note for returned goods above this amount: the person enters their authenticator code (or a passkey, or a code by WhatsApp or e-mail) first. Writing a debt off and new bank or MoMo details always ask. 300000 = GH₵ 3,000; 0 = every payment. Changing it asks too.',
        ],
        'security.pin_max_attempts' => [
            'type' => 'int', 'who' => 'technical', 'default' => 5, 'min' => 3, 'max' => 10, 'group' => 'Security',
            'label' => 'Wrong POS PINs before the PIN is locked',
            'help' => 'After this many wrong PINs in a row the person cannot sign in to a till by PIN until the lockout ends.',
        ],
        'security.pin_lockout_minutes' => [
            'type' => 'int', 'who' => 'technical', 'default' => 15, 'min' => 1, 'max' => 1440, 'group' => 'Security',
            'label' => 'POS PIN lockout (minutes)',
            'help' => 'How long a locked PIN stays locked. A manager can also reset it from the user record.',
        ],
        'security.offline_grant_hours' => [
            'type' => 'int', 'who' => 'technical', 'default' => 72, 'min' => 4, 'max' => 336, 'group' => 'Security',
            'label' => 'Offline till sign-in lasts (hours)',
            'help' => 'After signing in online, a person can keep using that till without the server for this long. Shorter is safer; longer suits branches with poor connections. Sales made after it runs out are still kept, and flagged for review.',
        ],
        'stock.block_negative_sales' => [
            'type' => 'bool', 'default' => false, 'group' => 'Stock',
            'label' => 'Stop sales when the system shows no stock',
            'help' => 'Off (recommended while stock counts are being set up): the till sells anyway and the shortfall shows as negative stock to investigate. On: the till refuses the sale.',
        ],
        'pos.show_stock' => [
            'type' => 'bool', 'default' => true, 'group' => 'Tills and cash',
            'label' => 'Show stock left on the till while selling',
            'help' => 'On: each item in the sale and in the search list shows how many are left at that till\'s store, counting what is already in the sale and sales not yet sent. Off: no stock figures on the till. On for every company unless switched off. Tills pick up the change when they next sign in.',
        ],
        'pos.require_details' => [
            'type' => 'choice', 'default' => 'none', 'group' => 'Tills and cash', 'branch' => true, 'options' => SaleDetails::REQUIRE,
            'label' => 'Before payment, the till asks for',
            'help' => 'Nothing: walk-ins buy without details (they can still be typed under Details). A name and/or phone: the cashier enters them, or picks a customer, before payment; useful for deliveries, credit or follow-up calls. Offline sales are never refused; a missing detail goes to the review list. A branch can choose differently (Setup → Branches).',
        ],
        'pos.no_sale_approval' => [
            'type' => 'bool', 'default' => true, 'group' => 'Tills and cash',
            'label' => 'Opening the drawer without a sale needs a manager',
            'help' => 'On: "Open drawer (no sale)" on the till asks for the username and PIN of someone allowed to approve it (managers, unless you change the roles); offline, the PIN is checked on the till and anything the person was not allowed to approve goes to the review list. Off: the cashier opens it with a reason only. On for every company unless switched off.',
        ],
        'pos.card_only_sign_in' => [
            'type' => 'bool', 'default' => false, 'group' => 'Tills and cash',
            'label' => 'A staff card alone signs in at the till (no PIN)',
            'help' => 'Off (the default): the card replaces the username and the person still types their PIN, so a lost or borrowed card alone cannot sign anyone in. On: scanning the card signs the person in straight away. Quicker, but whoever holds the card is that person at the till: stop a lost card at once (People → Staff cards). Approvals (returns, discounts, the drawer) always need the PIN or a manager\'s yes from their phone.',
        ],
        'pos.void_approval' => [
            'type' => 'bool', 'default' => false, 'group' => 'Tills and cash',
            'label' => 'Removing items from a sale needs a supervisor',
            'help' => 'On: taking an item off a sale, lowering its quantity or cancelling the whole sale on the till (above the amount below) asks a supervisor: from their phone (Sales → Till requests) or at the till with their staff card and PIN. Why: items taken off after the customer paid in cash are a common way to steal. Off (the default): the cashier removes items freely, as before.',
        ],
        'pos.void_approval_above_minor' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 100000000, 'group' => 'Tills and cash',
            'label' => 'Removing items: a supervisor approves above (pesewas)',
            'help' => '0 = every removal. e.g. 5000 = GHS 50: removing items worth up to GHS 50 needs nobody. Only when the setting above is on.',
        ],
        'pos.payout_approval_minor' => [
            'type' => 'int', 'default' => 10000, 'min' => 0, 'max' => 100000000, 'group' => 'Tills and cash',
            'label' => 'Expenses paid from the till: a supervisor approves above (pesewas)',
            'help' => '10000 = GHS 100. A cashier can pay an expense out of the drawer (transport, cleaning, water…) up to this amount; above it a supervisor approves with their PIN. 0 = every pay-out needs a supervisor. Each pay-out is also an expense claim, paid from the till.',
        ],
        'pos.drawer_cash_limit_minor' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 1000000000, 'group' => 'Tills and cash',
            'label' => 'Cash limit in a till drawer (pesewas)',
            'help' => '0 = off. e.g. 200000 = GHS 2,000: when the cash in a drawer goes above it, the till asks for a cash drop and supervisors are told. Less cash in the drawer means less to lose.',
        ],
        'ui.look' => [
            'type' => 'choice', 'default' => Look::DEFAULT, 'group' => 'Appearance', 'options' => Look::LOOKS,
            'label' => 'How the back office looks',
            'help' => 'For everyone who has not chosen for themselves (each person can choose under their profile, top right → Profile). The new look (the default) puts the menu in tabs across the top, like a desktop program, with denser lists; the new side menu is a dark menu that folds to icons; Classic is the original layout.',
        ],
        'remote.consent' => [
            'type' => 'choice', 'who' => 'superadmin', 'default' => 'outside_hours', 'group' => 'Remote access', 'branch' => true,
            'options' => ['outside_hours' => 'Unattended outside trading hours; during trading the person at the device accepts', 'unattended' => 'Always unattended (a banner shows who is connected)', 'ask' => 'Always ask the person at the device'],
            'label' => 'Remote connections to tills and computers',
            'help' => 'Who may connect without someone at the device clicking Accept. Every connection shows a banner on the device and is in the audit log. A branch can choose differently (Setup → Branches).',
        ],
        'purchasing.suggest_moves' => [
            'type' => 'bool', 'default' => true, 'group' => 'Stock',
            'label' => 'Suggest moves between stores before buying',
            'help' => 'On What to order: when another store of the same business has more than its own maximum of an item you are short of, the page suggests moving it first and orders only the rest. Moves between different industries (which need two approvals) are not suggested.',
        ],
        'momo.confirm' => [
            'type' => 'choice', 'default' => 'manual', 'group' => 'Mobile money',
            'options' => ['manual' => 'Cashier types the transaction ID (no provider)', 'prompt' => 'Payment request to the customer’s phone; typing the ID still allowed',
                'prompt_only' => 'Payment request only (typing the ID only when the till is offline)'],
            'label' => 'How the till takes mobile money',
            'help' => 'A payment request needs a provider account (Paystack, Hubtel or another gateway), entered under Setup → Mobile money → Payment provider; until then tills keep taking typed transaction IDs. The customer approves on their phone with their PIN and the sale shows the payment as verified, so a fake or wrong transaction ID cannot be used.',
        ],
        'refill.reminders' => [
            'type' => 'bool', 'default' => false, 'group' => 'Refill reminders',
            'label' => 'Remind customers to refill their medicines',
            'help' => 'For medicines with “Used a day” filled in: a customer who bought one gets a WhatsApp (or SMS) message a few days before it runs out. Only named customers who agreed to WhatsApp or SMS messages (the customer’s consent); one message lists every medicine due. See Customers → Refill reminders.',
        ],
        'whatsapp.orders' => [
            'type' => 'bool', 'default' => false, 'group' => 'WhatsApp orders',
            'label' => 'Take orders by WhatsApp',
            'help' => 'Customers send a list or a photo of their prescription to your WhatsApp Business number; it appears under Sales → WhatsApp orders for staff to turn into an order (stock is held for it) or decline, and the customer is answered on WhatsApp. Needs the WhatsApp Business provider with its app secret, and the address for incoming messages entered at Meta (both under Messaging → Providers).',
        ],
        'whatsapp.order_reply' => ['type' => 'string', 'default' => 'Thank you! We have your message and will confirm your order shortly. Your reference is {number}.', 'max' => 300,
            'group' => 'WhatsApp orders', 'label' => 'Automatic reply', 'help' => 'Sent once when a new order arrives, so the customer knows it was received. {number} is its reference. Leave empty to send nothing.'],
        'service.web_form' => [
            'type' => 'bool', 'default' => false, 'group' => 'Service desk and maintenance',
            'label' => 'Customers can report a problem on a web page',
            'help' => 'A web page where customers describe a problem with their name and phone or e-mail; it becomes a ticket. Its link is under Sales → Tickets → “Where tickets come from”: put it on your website, receipts or a QR code.',
        ],
        'service.email_key' => ['type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 64, 'group' => 'Service desk and maintenance', 'label' => 'Key for e-mails to tickets',
            'help' => 'To turn e-mails to your support address into tickets: type a long secret here (letters and numbers, at least 24), then have your e-mail provider (e.g. Mailgun, SendGrid, Postmark) forward incoming mail to the address shown under Sales → Tickets → “Where tickets come from”. Replies quoting the ticket number join its conversation. Empty: off.'],
        'service.close_after_days' => ['type' => 'int', 'default' => 7, 'min' => 1, 'max' => 60, 'group' => 'Service desk and maintenance', 'label' => 'Close resolved tickets after (days)',
            'help' => 'A resolved ticket the customer does not come back on closes by itself; until then, their reply reopens it.'],
        'maintenance.hourly_cost' => ['type' => 'int', 'default' => 0, 'min' => 0, 'max' => 100000, 'group' => 'Service desk and maintenance', 'label' => 'Technician time costs per hour (whole cedis)',
            'help' => 'Values the time logged on maintenance work orders (pay and overheads ÷ hours worked), so each asset shows what it really costs to keep running. 0: time is counted, not costed.'],
        'refill.days_before' => ['type' => 'int', 'default' => 3, 'min' => 0, 'max' => 14, 'group' => 'Refill reminders', 'label' => 'Days before it runs out', 'help' => 'Time to come back or send someone; 3 days suits most.'],
        'refill.send_at' => ['type' => 'string', 'default' => '09:00', 'max' => 5, 'group' => 'Refill reminders', 'label' => 'Send at (HH:MM)', 'help' => 'Morning, when the pharmacy is open to answer.'],
        'summary.daily' => [
            'type' => 'bool', 'default' => false, 'group' => 'Daily summary',
            'label' => 'Send a daily summary of the business',
            'help' => 'Each evening: sales by branch against the same day last week, cash / mobile money / card, cash over or short at the till closes, low, expired and expiring stock, losses, and what waits for approval. To everyone with "receive the daily summary" (owner and general manager by default), on the bell and by the channels below.',
        ],
        'summary.time' => ['type' => 'string', 'default' => '20:00', 'max' => 5, 'group' => 'Daily summary', 'label' => 'Send it at (HH:MM)', 'help' => 'After the last till usually closes.'],
        'summary.by_email' => ['type' => 'bool', 'default' => true, 'group' => 'Daily summary', 'label' => 'Also by e-mail', 'help' => 'To the e-mail address on each person’s user account.'],
        'summary.by_whatsapp' => ['type' => 'bool', 'default' => false, 'group' => 'Daily summary', 'label' => 'Also a short WhatsApp', 'help' => 'Needs a WhatsApp Business provider and the approved template daily_summary; goes to the mobile number on the user account.'],
        'alerts.payments' => [
            'type' => 'choice', 'default' => 'off', 'group' => 'Payment alerts',
            'options' => ['off' => 'Off', 'each' => 'Each payment', 'each_summary' => 'Each payment and a daily summary', 'summary' => 'Daily summary only'],
            'label' => 'Mobile money and card payment alerts',
            'help' => 'Told to everyone with "receive payment alerts" (owner, general manager, finance manager, accountant by default): in the back office (bell), and by the channels below.',
        ],
        'alerts.payment_methods' => [
            'type' => 'choice', 'default' => 'momo_card', 'group' => 'Payment alerts',
            'options' => ['momo_card' => 'Mobile money and card', 'momo' => 'Mobile money only', 'card' => 'Card only'],
            'label' => 'Which payments',
            'help' => 'Cash is never alerted: it is counted at the close of each shift.',
        ],
        'alerts.payment_min_minor' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 100_000_000_000, 'group' => 'Payment alerts',
            'label' => 'Single alerts only from (pesewas)',
            'help' => '50000 = GHS 500. Smaller payments are left out of the single alerts (they are still in the daily summary). 0 = every payment.',
        ],
        'alerts.by_email' => ['type' => 'bool', 'default' => false, 'group' => 'Payment alerts', 'label' => 'Also by e-mail', 'help' => 'To the e-mail address on the person’s user account.'],
        'alerts.by_sms' => ['type' => 'bool', 'default' => false, 'group' => 'Payment alerts', 'label' => 'Also by SMS', 'help' => 'To the mobile number on the person\'s user account. Needs an SMS provider (Setup → Messaging).'],
        'alerts.by_whatsapp' => ['type' => 'bool', 'default' => false, 'group' => 'Payment alerts', 'label' => 'Also by WhatsApp', 'help' => 'Needs a WhatsApp Business provider and the approved templates payment_alert and payment_summary.'],
        'alerts.summary_at' => [
            'type' => 'string', 'default' => '21:00', 'max' => 5, 'group' => 'Payment alerts',
            'label' => 'Daily summary time (HH:MM)',
            'help' => 'The day’s mobile money and card totals per branch and network are sent once, after this time.',
        ],
        'payables.wht' => [
            'type' => 'bool', 'default' => false, 'group' => 'Withholding tax',
            'label' => 'Keep back withholding tax from supplier payments',
            'help' => 'On: each payment to a supplier keeps back the withholding tax for what they supply (goods, services or works, set on the supplier), on the amount before VAT; the supplier gets a certificate, and Finance → Withholding tax lists what to pay GRA by the 15th of the next month. Suppliers with a withholding tax exemption certificate in date (a supplier document) are left out. Have your accountant confirm the rates below.',
        ],
        'payables.wht_goods_bp' => ['type' => 'int', 'default' => 300, 'min' => 0, 'max' => 3000, 'group' => 'Withholding tax', 'label' => 'Rate for goods (basis points)', 'help' => '300 = 3 %.'],
        'payables.wht_services_bp' => ['type' => 'int', 'default' => 750, 'min' => 0, 'max' => 3000, 'group' => 'Withholding tax', 'label' => 'Rate for services (basis points)', 'help' => '750 = 7.5 %.'],
        'payables.wht_works_bp' => ['type' => 'int', 'default' => 500, 'min' => 0, 'max' => 3000, 'group' => 'Withholding tax', 'label' => 'Rate for works / construction (basis points)', 'help' => '500 = 5 %.'],
        'payables.wht_threshold_minor' => [
            'type' => 'int', 'default' => 200000, 'min' => 0, 'max' => 100000000, 'group' => 'Withholding tax',
            'label' => 'No withholding tax below (pesewas, before VAT)',
            'help' => '200000 = GHS 2,000. A payment whose amount before VAT is below this has nothing kept back.',
        ],
        'purchasing.supplier_approval' => [
            'type' => 'bool', 'default' => false, 'group' => 'Purchasing',
            'label' => 'Supplier controls: approval, documents and bank checks',
            'help' => 'On (recommended with two or more people buying and paying): a supplier someone adds waits until another person (with "Approve suppliers") approves it, with its TIN and the documents below on file; orders go to approved suppliers only and stop when a required document expires; and new or changed bank / MoMo details are verified by a second person before money is sent there. Off: suppliers can be ordered from as soon as they are added (one-person businesses). Blocked suppliers get no orders either way.',
        ],
        'purchasing.supplier_documents' => [
            'type' => 'string', 'default' => 'tin_certificate,business_registration', 'max' => 255, 'group' => 'Purchasing',
            'label' => 'Documents every supplier must have on file',
            'help' => 'Separated by commas, from: tin_certificate, vat_certificate, business_registration, fda_licence, pharmacy_council, wht_exemption, bank_letter, ssnit_clearance, tax_clearance. A pharmacy usually adds fda_licence and pharmacy_council. Empty = none required.',
        ],
        'purchasing.document_warning_days' => [
            'type' => 'int', 'default' => 30, 'min' => 1, 'max' => 180, 'group' => 'Purchasing',
            'label' => 'Warn this many days before a supplier document expires',
            'help' => 'The people who approve suppliers or buy get a notice on the bell once when a document is about to expire, and again when it has expired.',
        ],
        'purchasing.budget_check' => [
            'type' => 'choice', 'default' => 'off', 'options' => ['off' => 'Off', 'warn' => 'Warn and record', 'approval' => 'Over budget needs a second approval'],
            'group' => 'Purchasing', 'label' => 'Budget check on service and non-stock buying',
            'help' => 'For lines that are services or non-stock items (charged to an expense account, not stock): the year\'s budget for the branch and account (Finance → Budgets) against what is already spent, what is already ordered and not yet billed, and this order. Warn: the request and the order show it, and an order over budget is marked and recorded when submitted. Over budget needs a second approval: such an order is also approved only by someone with "Approve orders over budget" (General Manager, Finance Manager). An account with no budget counts as over. Stock purchases are not checked.',
        ],
        'purchasing.supplier_portal' => [
            'type' => 'bool', 'default' => false, 'group' => 'Purchasing',
            'label' => 'Supplier portal',
            'help' => 'On: each supplier can be given their own secret link (Suppliers → Portal link) to confirm your purchase orders with a delivery date, say when goods are on the way, send invoices, and see what is still owed and what was paid (with withholding tax certificates). No password: anyone with the link sees that supplier\'s page, so send it only to the supplier\'s own e-mail or WhatsApp; a new link stops the old one. Requests for quotation work with or without the portal.',
        ],
        'pos.shift_per_person' => [
            'type' => 'bool', 'default' => true, 'group' => 'Tills and cash',
            'label' => 'One shift per person on a till',
            'help' => 'On: a cashier sells only in a shift they opened. When someone signs in on a till where another person\'s shift is still open, the till asks them to close it (count the drawer) and open their own, so each person\'s sales and cash stay apart. Off: everyone who signs in on a till sells in the shift that is open there (e.g. waiters sharing one till). On for every company unless switched off.',
        ],
        'pos.auto_print_receipt' => [
            'type' => 'bool', 'default' => true, 'group' => 'Tills and cash',
            'label' => 'Desktop till prints each receipt by itself',
            'help' => 'On the desktop till with a receipt printer chosen: the receipt prints the moment the sale is done (and the drawer opens for cash), without a print window and without waiting for the server. Off: the cashier presses Print receipt. Browsers always show their print window.',
        ],
        'pos.close_slip' => [
            'type' => 'bool', 'default' => false, 'group' => 'Tills and cash',
            'label' => 'Print a slip when a shift closes',
            'help' => 'On: when a shift closes, the till prints an end-of-shift slip (on the receipt printer, or the print window in a browser): the sales by payment method, the notes and coins counted, the cash expected and over or short, the mobile money and card checks, and lines for the teller and the manager to sign. On a vault the count stays blind, so the slip shows the count alone. Off: no slip; the same figures are on the shift report (Sales → Till shifts).',
        ],
        'pos.auto_shifts' => [
            'type' => 'bool', 'default' => false, 'group' => 'Tills and cash', 'branch' => true,
            'label' => 'Automatic shifts',
            'help' => 'Each till session is named by the time it opens (the shifts under Sales → Shifts and vaults: Morning, Afternoon…), and one over the straight-day length is a Straight day. A till cannot open outside the trading hours below, or open again in a shift after it was closed, unless a manager allows it with their PIN and a reason.',
        ],
        'pos.trading_hours' => [
            'type' => 'string', 'default' => '07:00-23:00', 'max' => 11, 'group' => 'Tills and cash', 'branch' => true,
            'label' => 'Till trading hours (automatic shifts)',
            'help' => 'e.g. 07:00-23:00. Outside these hours a till opens only with a manager\'s PIN and reason. Closing and counting are always allowed.',
        ],
        'pos.straight_day_hours' => [
            'type' => 'int', 'default' => 10, 'min' => 6, 'max' => 18, 'group' => 'Tills and cash',
            'label' => 'Straight day from (hours)',
            'help' => 'A till session this long or longer is a Straight day, whatever time it opened.',
        ],
        'remote.agent_link' => [
            'type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 500, 'group' => 'Remote access',
            'label' => 'Remote support agent install link',
            'help' => 'The invitation link of this company’s device group on the remote support relay (installation guide, chapter 20). It is shown under Setup → Devices → Install remote support, to open on each till, computer and handheld.',
        ],
        'remote.trading_hours' => [
            'type' => 'string', 'default' => '07:00-21:00', 'max' => 11, 'group' => 'Remote access', 'branch' => true,
            'label' => 'Trading hours (for remote connections)',
            'help' => 'e.g. 07:00-21:00, or 08:00-20:00 for a branch that opens later. During these hours the person at the device accepts each connection (with the default setting above).',
        ],
        'cash.personal_vaults' => [
            'type' => 'choice', 'default' => 'off', 'group' => 'Tills and cash',
            'options' => ['off' => 'Off', 'manager' => 'On: a manager recounts each closed vault (recommended)', 'teller' => 'On: the teller\'s own count stands'],
            'label' => 'Each teller sells from their own vault',
            'help' => 'On: each teller is given their own vault (Sales → Shifts and vaults) and a till opens only on a vault they hold, or one a manager lends them for the day, so nobody sells in someone else\'s name. With "a manager recounts", the manager counts each closed vault blind (Sales → Shifts and vaults) before its over/short is booked. Not used with the full cashier chain below.',
        ],
        'cash.vault_trays' => [
            'type' => 'choice', 'default' => 'tray', 'group' => 'Tills and cash',
            'options' => ['tray' => 'Own removable cash tray (any till of the branch)', 'till' => 'Own till and drawer each', 'shared' => 'One shared drawer (the vault is a record of whose cash is whose)'],
            'label' => 'How each teller\'s cash is kept',
            'help' => 'Tray: the teller puts their own tray in the drawer when they open and takes it out at close; it can go on any till of the branch. Own till: a vault belongs to one till. Shared: one drawer, counted at every change of teller.',
        ],
        'pos.idle_lock_minutes' => [
            'type' => 'int', 'default' => 5, 'min' => 0, 'max' => 120, 'group' => 'Tills and cash',
            'label' => 'Lock the till after this many idle minutes',
            'help' => 'After this long without a touch or a scan, the till locks with the person\'s name on it: they unlock with their PIN (the sale on screen stays), or someone else signs in. 0 = never.',
        ],
        'cash.vaults' => [
            'type' => 'bool', 'default' => false, 'group' => 'Tills and cash',
            'label' => 'Cash control with vaults (Teller → Cashier → Income Controller)',
            'help' => 'Off: whoever closes a till counts the drawer, and the difference is booked as cash over/short. On: each till has a vault (cash tray with its own float) per shift; the Cashier issues the float and assigns the teller, receives and recounts the vault blind, and hands the day to the Income Controller, who counts it blind again, decides any differences and records the bank deposit.',
        ],
        'distribution.deposits_as_liability' => [
            'type' => 'bool', 'default' => false, 'group' => 'Distribution',
            'label' => 'Book container deposits as money owed to customers',
            'help' => 'Off: deposits on crates, bottles and cylinders count as sales, and empties bought back reduce sales. On: deposits are held as a liability (Container deposits held) and the containers out with customers stay an asset until they come back. Change it only at the start of a month so a month is not split between the two methods.',
        ],
        'evat.mode' => [
            'type' => 'choice', 'default' => 'off', 'group' => 'GRA E-VAT', 'options' => FiscalService::MODES,
            'label' => 'Report to GRA (E-VAT)',
            'help' => 'Each sale as it happens: the GRA code and QR print on the receipt (when GRA answers within a few seconds; otherwise sent shortly after). Daily batch: till sales go together once a day, receipts carry no GRA code. Invoices only: till sales are not reported. Needs GRA_EVAT_URL and GRA_EVAT_KEY in the server settings (.env).',
        ],
        'evat.daily_time' => [
            'type' => 'string', 'default' => '23:30', 'max' => 5, 'group' => 'GRA E-VAT',
            'label' => 'Daily batch time (HH:MM)',
            'help' => 'In daily mode, the till sales are sent after this time each day (and anything left over is sent the next day).',
        ],
        'ai.provider' => [
            'type' => 'choice', 'who' => 'technical', 'default' => 'off', 'group' => 'AI', 'options' => ['off' => 'Off — built-in insights only', 'ollama' => 'Local model (Ollama on your server, free)', 'claude' => 'Claude (cloud, within the monthly budget)',
                'cloud' => 'Another cloud model (Google Gemini, Groq, OpenRouter, Mistral, OpenAI; several have free plans)'],
            'label' => 'AI assistant',
            'help' => 'Forecasts, alerts and insights always work without AI. The copilot, invoice scanning and product descriptions need a model: a local one (Ollama, nothing leaves your servers), Claude, or another cloud service chosen below.',
        ],
        'ai.cloud_service' => [
            'type' => 'choice', 'who' => 'technical', 'default' => 'gemini', 'group' => 'AI',
            'options' => ['gemini' => 'Google Gemini (free plan)', 'groq' => 'Groq (free plan)', 'openrouter' => 'OpenRouter (free models)', 'mistral' => 'Mistral (free plan)',
                'openai' => 'OpenAI', 'custom' => 'Other OpenAI-compatible service (address below)'],
            'label' => 'Other cloud model: service',
            'help' => 'Used when the AI assistant is "Another cloud model". Its API key goes in the server settings (.env: AI_CLOUD_API_KEY), never on screen. Free plans limit how many questions a day; the cloud budget below applies to Claude only.',
        ],
        'ai.cloud_model' => [
            'type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 120, 'group' => 'AI', 'empty_means' => ['ai.cloud_service', 'model'],
            'label' => 'Other cloud model: model name',
            'help' => 'Empty uses the service\'s usual model, shown greyed in the box. Services rename and retire models: to use another, copy its exact name from the service\'s model list. For the copilot it must support tools (function calling).',
        ],
        'ai.cloud_vision_model' => [
            'type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 120, 'group' => 'AI', 'empty_means' => ['ai.cloud_service', 'vision'],
            'label' => 'Other cloud model: model for reading invoices (images)',
            'help' => 'Empty uses the service\'s usual one, shown greyed in the box. It must read pictures.',
        ],
        'ai.cloud_url' => [
            'type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 200, 'group' => 'AI', 'empty_means' => ['ai.cloud_service', 'url'],
            'label' => 'Other cloud model: service address',
            'help' => 'Only for "Other OpenAI-compatible service": the address ending in /v1 (the part before /chat/completions). The services listed above have their own, shown greyed in the box.',
        ],
        'ai.busy_retry' => [
            'type' => 'bool', 'who' => 'technical', 'default' => true, 'group' => 'AI',
            'label' => 'Ask a busy AI service again',
            'help' => 'When the cloud service answers that it is busy ("high demand", overloaded), ask again after 2 and then 5 seconds, then let a lighter model of the same service answer where there is one. The AI usage log shows which model answered. Off: the busy message shows at once.',
        ],
        'ai.ollama_url' => [
            'type' => 'string', 'who' => 'technical', 'default' => 'http://127.0.0.1:11434', 'max' => 200, 'group' => 'AI',
            'label' => 'Ollama address',
            'help' => 'Where the local model runs (see the installation guide, AI chapter).',
        ],
        'ai.ollama_model' => [
            'type' => 'string', 'who' => 'technical', 'default' => 'qwen2.5:7b', 'max' => 80, 'group' => 'AI',
            'label' => 'Local model for questions and writing',
            'help' => 'Must support tools (function calling), e.g. qwen2.5:7b or llama3.1:8b.',
        ],
        'ai.ollama_vision_model' => [
            'type' => 'string', 'who' => 'technical', 'default' => 'qwen2.5vl:7b', 'max' => 80, 'group' => 'AI',
            'label' => 'Local model for reading invoices (images)',
            'help' => 'A vision model, e.g. qwen2.5vl:7b or llama3.2-vision.',
        ],
        'ai.claude_model' => [
            'type' => 'string', 'who' => 'technical', 'default' => 'claude-sonnet-5-5', 'max' => 80, 'group' => 'AI',
            'label' => 'Claude model',
            'help' => 'Used only when the AI assistant is set to Claude and the API key is in the server settings (.env: ANTHROPIC_API_KEY).',
        ],
        'ai.monthly_cap_usd' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 10000, 'group' => 'AI',
            'label' => 'Cloud AI budget per month (USD)',
            'help' => 'Claude stops for the rest of the month when this is spent. 0 = no cloud AI.',
        ],
        'ai.personal_data_local' => [
            'type' => 'bool', 'default' => true, 'group' => 'AI',
            'label' => 'Keep personal data on your server',
            'help' => 'On: questions that need customer or staff details are answered by the local model only (or without AI wording when none is set up). Names, phones and e-mails are always masked before anything goes to the cloud.',
        ],
        'insights.margin_alert_pct' => [
            'type' => 'int', 'default' => 10, 'min' => 0, 'max' => 90, 'group' => 'AI',
            'label' => 'Warn when a product’s margin is below (%)',
            'help' => 'Selling price before tax compared with average cost. Products sold below cost are always flagged.',
        ],
        'checks.cash_off_minor' => [
            'type' => 'int', 'default' => 2000, 'min' => 0, 'max' => 100000000, 'group' => 'Entry checks',
            'label' => 'Flag a till shift short or over by at least (pesewas)',
            'help' => 'Insights → Check entries lists each closed shift whose counted cash is this far from what it should be. 2000 = GH₵ 20. A shift short on three or more days in a month is flagged as a pattern too.',
        ],
        'checks.discount_pct' => [
            'type' => 'int', 'default' => 20, 'min' => 1, 'max' => 100, 'group' => 'Entry checks',
            'label' => 'Flag a receipt discounted by more than (%)',
            'help' => 'Of the price before discount. A discount nobody approved at the till is marked more serious.',
        ],
        'checks.stock_value_minor' => [
            'type' => 'int', 'default' => 50000, 'min' => 0, 'max' => 1000000000, 'group' => 'Entry checks',
            'label' => 'Flag a stock adjustment or count difference worth more than (pesewas)',
            'help' => 'At average cost. 50000 = GH₵ 500.',
        ],
        'checks.night_from' => [
            'type' => 'int', 'default' => 22, 'min' => 0, 'max' => 23, 'group' => 'Entry checks',
            'label' => 'Sales after this hour count as out of hours',
            'help' => '24-hour clock, in the company’s time zone: 22 = 10 pm. Set it to when your last branch closes.',
        ],
        'checks.night_to' => [
            'type' => 'int', 'default' => 5, 'min' => 0, 'max' => 23, 'group' => 'Entry checks',
            'label' => '… and before this hour',
            'help' => '5 = 5 am. Set it to when your first branch opens.',
        ],
        'purchasing.over_receipt_pct' => [
            'type' => 'int', 'default' => 5, 'min' => 0, 'max' => 100, 'group' => 'Purchasing',
            'label' => 'Over-delivery accepted without a manager (%)',
            'help' => 'A delivery may exceed the ordered quantity by this much. Above it, the goods received note waits until a manager with “approve deliveries” accepts it.',
        ],
        'loyalty.enabled' => [
            'type' => 'bool', 'default' => true, 'group' => 'Loyalty',
            'label' => 'Loyalty points',
            'help' => 'Customers on a sale earn 1 point per GHS 1 paid; 100 points are worth GHS 1 at the till.',
        ],
        'loyalty.min_redeem_points' => [
            'type' => 'int', 'default' => 500, 'min' => 0, 'max' => 100000, 'group' => 'Loyalty',
            'label' => 'Points needed before they can be used',
            'help' => 'A customer can pay with points once they hold at least this many.',
        ],
        'loyalty.expiry_months' => [
            'type' => 'int', 'default' => 12, 'min' => 0, 'max' => 120, 'group' => 'Loyalty',
            'label' => 'Points expire after (months)',
            'help' => 'Points not used within this many months of being earned expire (oldest first). 0 = never.',
        ],
        'stored_value.expiry_months' => [
            'type' => 'int', 'default' => 12, 'min' => 0, 'max' => 120, 'group' => 'Gift cards',
            'label' => 'Gift cards and store credit expire after (months unused)',
            'help' => 'A balance expires when the card has not been used for this long; any use resets the clock. 0 = never.',
        ],
        'returns.days' => [
            'type' => 'int', 'default' => 30, 'min' => 0, 'max' => 365, 'group' => 'Returns',
            'label' => 'Returns accepted within (days, with receipt)',
            'help' => 'Within this many days a cashier can take goods back against the receipt and refund to the original payment. Without a receipt (or later): store credit only, with a supervisor PIN.',
        ],
        'catalog.shared_products' => [
            'type' => 'choice', 'default' => 'deliberate', 'group' => 'Stock', 'options' => ['deliberate' => 'Allow: someone with company-wide access can choose it', 'never' => 'Never: every product belongs to one industry'],
            'label' => 'Products shared by every industry',
            'help' => 'A shared product shows on every industry\'s tills, so it is never the default. Allow it for things sold everywhere, such as carrier bags. Never means an item sold in two industries is created in each.',
        ],
        'access.company_wide' => [
            'type' => 'choice', 'who' => 'technical', 'default' => 'managers', 'group' => 'Security', 'options' => ['managers' => 'Managers and above', 'owner' => 'Owner and SyncLytics support only'],
            'label' => 'Who can have company-wide access',
            'help' => 'Company-wide access shows every industry and branch. Everyone else is given a branch or an industry. People → Company-wide access lists anyone who has it but should not.',
        ],
        'returns.manager_approval' => [
            'type' => 'choice', 'default' => 'require', 'group' => 'Returns', 'options' => ['require' => 'Require: a manager\'s PIN on every return', 'allow' => 'Allow: the cashier goes on, and a manager reviews it afterwards', 'off' => 'Off'],
            'label' => 'Manager\'s approval of returns',
            'help' => 'Returns are where money leaves with goods coming back, so a second person checks them. Returns without a receipt or past the period always need a PIN.',
        ],
        'returns.approval_above_minor' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 1000000000, 'group' => 'Returns',
            'label' => 'Only returns above this value need approval (in pesewas/cents)',
            'help' => '0 = every return. 5000 = GHS 50.',
        ],
        'returns.medicines_to_quarantine' => [
            'type' => 'bool', 'default' => false, 'group' => 'Returns',
            'label' => 'Send returned medicines to quarantine, not back on sale',
            'help' => 'Off: a returned medicine goes back on sale, unless it is damaged or expired. On: every returned medicine goes to the quarantine store, to dispose of or send back to the supplier, because one that has left the pharmacy cannot be vouched for.',
        ],
        'finance.year_end_month' => [
            'type' => 'int', 'default' => 12, 'min' => 1, 'max' => 12, 'group' => 'Finance',
            'label' => 'Financial year ends in month (1–12)',
            'help' => '12 = January to December (owner decision). Set this before the first posting: months already created keep their dates.',
        ],
        'finance.separate_books' => [
            'type' => 'bool', 'default' => true, 'group' => 'Finance',
            'label' => 'Separate books for each industry',
            'help' => 'On (default): each industry is its own company with its own books, created for you under Setup → Legal entities (fill in its registered name and TIN). What the companies owe each other is recorded automatically. Off: one set of books for the whole company, with each industry as a profit centre. Change it only at the start of a financial year.',
        ],
        'finance.share_head_office_costs' => [
            'type' => 'bool', 'default' => false, 'group' => 'Finance',
            'label' => 'Share head office costs between industries by sales',
            'help' => 'Off (default): each industry\'s profit and loss shows only its own costs, and head office costs stay in the Company column. On: at month end the accountant can share the month\'s head office costs between the industries in proportion to their sales (Finance → Reports → Profit by industry), with one journal that can be reversed.',
        ],
        'payables.match_tolerance_pct' => [
            'type' => 'int', 'default' => 2, 'min' => 0, 'max' => 100, 'group' => 'Finance',
            'label' => 'Supplier bill price difference allowed (%)',
            'help' => 'A bill whose prices differ from the purchase order by more than this (or more than the amount below, whichever is smaller) waits for a finance manager.',
        ],
        'payables.match_tolerance_minor' => [
            'type' => 'int', 'default' => 5000, 'min' => 0, 'max' => 100000000, 'group' => 'Finance',
            'label' => 'Supplier bill price difference allowed (pesewas)',
            'help' => '5000 = GHS 50.00 per bill.',
        ],
        'grocery.scale_prefixes' => [
            'type' => 'string', 'who' => 'technical', 'default' => '21', 'max' => 40, 'group' => 'Grocery',
            'label' => 'Scale label barcodes start with',
            'help' => 'EAN-13 labels from the scales: prefix (2 digits), the product\'s 5-digit scale code (PLU), the weight in grams (5 digits), check digit. Several prefixes: 21,22.',
        ],
        'grocery.markdown_prefix' => [
            'type' => 'string', 'default' => '29', 'max' => 2, 'group' => 'Stock',
            'label' => 'Markdown stickers start with',
            'help' => 'First two digits of the barcodes printed on near-expiry markdown stickers. Must differ from the scale label prefixes (Grocery).',
        ],
        'grocery.markdown_rules' => [
            'type' => 'string', 'default' => '7:30,3:50', 'max' => 60, 'group' => 'Stock',
            'label' => 'Suggested markdowns (days left : % off)',
            'help' => '"7:30,3:50" = 30 % off when 7 days or fewer are left, 50 % at 3 days. A manager applies them.',
        ],
        'grocery.esl_webhook_url' => [
            'type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 255, 'group' => 'Grocery',
            'label' => 'Electronic shelf labels: price update address',
            'help' => 'If you use electronic shelf labels, their gateway\'s web address. Price changes are sent there as they happen. Leave blank if you do not.',
        ],
        'pharmacy.pom_rule' => [
            'type' => 'choice', 'default' => 'approve', 'group' => 'Pharmacy', 'branch' => true, 'options' => self::PHARMACY_LEVELS,
            'label' => 'Selling prescription-only (POM) medicines',
            'help' => 'Pharmacist approves (recommended, Pharmacy Council practice): the patient, the prescription and a pharmacist\'s username and PIN. Prescription details only: the teller records the patient and prescription and sells. Patient only: the teller picks the patient. Sell freely: no questions. A branch can choose differently (Setup → Branches).',
        ],
        'pharmacy.controlled_rule' => [
            'type' => 'choice', 'default' => 'approve', 'group' => 'Pharmacy', 'branch' => true, 'options' => self::PHARMACY_LEVELS,
            'label' => 'Selling controlled drugs',
            'help' => 'As for prescription-only medicines. Controlled drugs always go in the controlled-drug register, whoever sells them.',
        ],
        'pharmacy.controlled_always_strict' => [
            'type' => 'bool', 'default' => false, 'group' => 'Pharmacy', 'branch' => true,
            'label' => 'Controlled drugs always need a pharmacist',
            'help' => 'On: controlled drugs need a pharmacist\'s approval and the prescription whatever "Selling controlled drugs" says, in every branch where this is on.',
        ],
        'pharmacy.max_qty_without_pharmacist' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 100000, 'group' => 'Pharmacy', 'branch' => true,
            'label' => 'A pharmacist must approve more than this many (smallest unit) of one medicine',
            'help' => 'Where tellers may sell prescription-only or controlled medicines, a line above this quantity (in the unit stock is counted in, e.g. tablets) still needs a pharmacist. Stops bulk sales of codeine, tramadol and the like. 0 = no limit.',
        ],
        'pharmacy.nhis_at_till' => [
            'type' => 'bool', 'default' => false, 'group' => 'Pharmacy', 'branch' => true,
            'label' => 'Take NHIS at the till',
            'help' => 'For NHIS-accredited pharmacies. When the patient has a valid NHIS card on their record, the till offers "NHIS pays" for the medicines that have an NHIS price; that part is claimed from the NHIA under Industries → Pharmacy → NHIS claims.',
        ],
        'pharmacy.major_warning_needs_pharmacist' => [
            'type' => 'bool', 'default' => true, 'group' => 'Pharmacy', 'branch' => true,
            'label' => 'A major allergy or interaction warning needs a pharmacist',
            'help' => 'Warnings always show to the person selling. On: when one is major (the patient is allergic, or the medicines must not be taken together), a pharmacist must approve the sale even where tellers may sell.',
        ],
        'pharmacy.after_sale_check' => [
            'type' => 'choice', 'default' => 'signoff', 'group' => 'Pharmacy', 'branch' => true,
            'options' => ['signoff' => 'A pharmacist signs them off afterwards', 'summary' => 'Daily summary to the superintendent', 'none' => 'Nothing (recorded on the sale)'],
            'label' => 'Medicine sales made without a pharmacist',
            'help' => 'Sign off: they wait on Industries → Pharmacy → Sales to sign off for a pharmacist to check and sign, and pharmacists are reminded each evening. Daily summary: people who manage the pharmacy get the day\'s list each evening. Industries → Pharmacy → Sales to sign off lists them either way, ready for an inspection.',
        ],
        'pharmacy.premises_licence_no' => [
            'type' => 'string', 'default' => '', 'max' => 60, 'group' => 'Pharmacy',
            'label' => 'Pharmacy Council premises licence number',
            'help' => 'Printed on the controlled-drug register and prescription receipts.',
        ],
        'pharmacy.superintendent' => [
            'type' => 'string', 'default' => '', 'max' => 120, 'group' => 'Pharmacy',
            'label' => 'Superintendent pharmacist',
            'help' => 'Name and registration number, printed on the controlled-drug register.',
        ],
        'restaurant.service_charge_bp' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 2500, 'group' => 'Restaurant',
            'label' => 'Service charge on table bills (basis points)',
            'help' => '1000 = 10 %. Added to table and bar-tab bills at the till as a line of the service-charge product below; 0 = none. The cashier can remove it.',
        ],
        'restaurant.service_charge_sku' => [
            'type' => 'string', 'default' => 'SERVICE', 'max' => 40, 'group' => 'Restaurant',
            'label' => 'Service-charge product (SKU)',
            'help' => 'Create a "Service charge" product that does not track stock, then copy the SKU the system gave it here. Its tax group sets the tax on the service charge.',
        ],
        'restaurant.tips_enabled' => [
            'type' => 'bool', 'default' => true, 'group' => 'Restaurant',
            'label' => 'Ask for a tip at payment',
            'help' => 'Tips are paid on top of the bill, owed to the waiter on the bill (or the cashier), and paid out with that month’s payroll.',
        ],
        'restaurant.waste_approval_minor' => [
            'type' => 'int', 'default' => 5000, 'min' => 0, 'max' => 100000000, 'group' => 'Restaurant',
            'label' => 'Kitchen waste needing a manager (pesewas)',
            'help' => '5000 = GHS 50.00. Waste worth more than this (at cost) is approved by a manager’s PIN when it is recorded.',
        ],
        'restaurant.sms_webhook_url' => [
            'type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 255, 'group' => 'Restaurant',
            'label' => 'SMS gateway address (booking messages)',
            'help' => 'Booking confirmations and reminders are posted here as {"to", "message", "reference"} for your SMS provider to send. Leave blank for no SMS.',
        ],
        'restaurant.sms_confirmations' => [
            'type' => 'bool', 'default' => true, 'group' => 'Restaurant',
            'label' => 'Text the guest when a table is booked',
            'help' => 'Needs the SMS gateway address and the guest’s phone number.',
        ],
        'restaurant.reminder_hours' => [
            'type' => 'int', 'default' => 3, 'min' => 0, 'max' => 72, 'group' => 'Restaurant',
            'label' => 'Booking reminder (hours before)',
            'help' => 'A reminder text this many hours before the booking; 0 = no reminders.',
        ],
        'restaurant.hold_minutes' => [
            'type' => 'int', 'default' => 30, 'min' => 0, 'max' => 240, 'group' => 'Restaurant',
            'label' => 'Show a booked table as reserved from (minutes before)',
            'help' => 'On the till’s floor view; a booking more than 15 minutes late is shown as late so the table can be released.',
        ],
        'wholesale.monthly_statements' => [
            'type' => 'bool', 'default' => true, 'group' => 'Wholesale',
            'label' => 'Send trade customers their statement each month',
            'help' => 'On the 1st (or the first morning after), every trade customer with a balance gets last month\'s statement by WhatsApp or SMS and e-mail, with a link to the PDF, what is overdue and how close they are to their next rebate step. Staff can also send statements from Wholesale → Trade accounts at any time.',
        ],
        'logistics.fee_sku' => [
            'type' => 'string', 'default' => 'DELIVERY', 'max' => 40, 'group' => 'Logistics',
            'label' => 'Delivery-fee product (SKU)',
            'help' => 'Delivery fees in the online shop are sold as this product at the zone’s fee. Create a "Delivery" product with stock tracking off, then copy the SKU the system gave it here; its tax group taxes the fee.',
        ],
        'fashion.alteration_sku' => [
            'type' => 'string', 'default' => 'ALTERATION', 'max' => 40, 'group' => 'Fashion',
            'label' => 'Alteration product (SKU)',
            'help' => 'Alterations are paid at the till as this product at the agreed charge. Create an "Alteration" product with stock tracking off, then copy the SKU the system gave it here; its tax group taxes the charge.',
        ],
        'stock.adjustment_approval_minor' => [
            'type' => 'int', 'default' => 50000, 'min' => 0, 'max' => 1000000000, 'group' => 'Stock',
            'label' => 'Stock adjustments above this value need a manager\'s approval (in pesewas/cents)',
            'help' => 'Worked out at average cost (increases and decreases added up). 50000 = GHS 500. 0 = every adjustment document needs approval by someone else.',
        ],
        'catalog.internal_barcode_prefix' => [
            'type' => 'string', 'default' => '20', 'max' => 2, 'group' => 'Stock',
            'label' => 'In-store barcodes start with',
            'help' => 'Products without a barcode can be given one when printing labels: an EAN-13 starting with these two digits (20–29 are for in-store use). Must differ from the scale and markdown prefixes (Grocery).',
        ],
        'purchasing.direct_approval_minor' => [
            'type' => 'int', 'default' => 50000, 'min' => 0, 'max' => 100000000000, 'group' => 'Purchasing',
            'label' => 'Direct purchases above this value need a manager\'s approval (in pesewas/cents)',
            'help' => '50000 = GHS 500. 0 = every direct purchase needs approval by someone else.',
        ],
        'purchasing.short_dated_months' => [
            'type' => 'int', 'default' => 6, 'min' => 0, 'max' => 60, 'group' => 'Purchasing',
            'label' => 'Warn when goods bought expire within this many months',
            'help' => 'Shown on a direct purchase before it is posted. 0 = no warning.',
        ],
        'purchasing.direct_min_margin_pct' => [
            'type' => 'int', 'default' => 10, 'min' => 0, 'max' => 95, 'group' => 'Purchasing',
            'label' => 'Warn when a new selling price leaves less than this margin (%)',
            'help' => 'Profit as a percentage of the selling price, on a direct purchase. A warning only.',
        ],
        'stock.cost_run_two_people' => [
            'type' => 'bool', 'default' => true, 'group' => 'Stock',
            'label' => 'Cost runs need a second person to approve them',
            'help' => 'A cost run changes the stock value in the books. Turn off only where one manager runs the company: they can then post their own run.',
        ],
        'stock.adjustment_photos' => [
            'type' => 'choice', 'default' => 'optional', 'group' => 'Stock',
            'options' => ['optional' => 'Optional', 'losses' => 'Required for damaged, expired, spoiled and missing stock', 'off' => 'Not used'],
            'label' => 'Photos on stock adjustment lines',
            'help' => 'A photo of the damaged or expired goods, attached to the line and kept with the adjustment. "Required" stops the adjustment from being submitted without one.',
        ],
        'stock.cycle_count_per_day' => [
            'type' => 'int', 'default' => 20, 'min' => 0, 'max' => 500, 'group' => 'Stock',
            'label' => 'Cycle count: products per store per day',
            'help' => 'Stock → My day lists this many products to count each day: fast-moving and valuable ones every 30 days, the next every 60, the rest every 120; products often wrong twice as often. 0 = no cycle counts.',
        ],
        'stock.default_min_qty' => [
            'type' => 'int', 'default' => 5, 'min' => 0, 'max' => 100000, 'group' => 'Stock',
            'label' => 'Default minimum stock (in the unit each product is bought in)',
            'help' => 'Every product, new and existing, keeps at least this many of its buying unit (the supplier\'s unit, e.g. 5 packs; the base unit if it has only one) in each store, and is reordered up to twice that. A product\'s own figure (Purchasing → Reorder levels, or min_qty / max_qty in the products file) or an accepted smart level replaces it. 0 = no default minimum.',
        ],
        'stock.default_exclude_slow_movers' => [
            'type' => 'bool', 'default' => false, 'group' => 'Stock',
            'label' => 'No default minimum for slow movers',
            'help' => 'On: products that have not sold in a store for 180 days (and are older than that) get no default minimum there, so dead stock is not reordered. Their own figures still apply.',
        ],
        'stock.smart_levels' => [
            'type' => 'choice', 'default' => 'suggest', 'group' => 'Stock',
            'options' => ['suggest' => 'Suggest from sales, I accept (recommended)', 'auto' => 'Update automatically from sales (never over an own figure)', 'off' => 'Off'],
            'label' => 'Smart reorder levels',
            'help' => 'Every Monday the system works out each product\'s minimum and maximum per store from the last 12 weeks of sales, the supplier\'s delivery time and a safety margin. Suggest: they wait on Purchasing → Suggested levels for you to tick and accept. Automatically: they replace the default and earlier smart levels by themselves; figures you typed are never changed.',
        ],
        'stock.low_stock_alerts' => [
            'type' => 'bool', 'default' => true, 'group' => 'Stock',
            'label' => 'Low-stock alerts',
            'help' => 'Each morning, buyers (permission to manage purchasing) get a notification for each store with products at or below their minimum. The dashboard shows the count all the time.',
        ],
        'stock.expiry_alert_days' => [
            'type' => 'int', 'default' => 90, 'min' => 7, 'max' => 365, 'group' => 'Stock',
            'label' => 'Warn about stock expiring within (days)',
            'help' => 'Stock → Expiry & returns lists batches expiring within this many days (amber under 30 days, red once expired), and the dashboard shows how many there are. Time to sell them, mark them down or send them back to the supplier.',
        ],
        'stock.block_sale_days_before_expiry' => [
            'type' => 'int', 'default' => 0, 'min' => 0, 'max' => 365, 'group' => 'Stock',
            'label' => 'Stop selling a batch this many days before it expires',
            'help' => '0 = sell until the expiry date (expired batches are never sold). For example 30: the till skips batches with less than 30 days left and takes the next batch, or refuses if there is none; useful where patients must finish a course before the expiry date.',
        ],
        'stock.disposal_evidence' => [
            'type' => 'choice', 'default' => 'method_witness', 'group' => 'Stock', 'options' => ExpiryService::EVIDENCE,
            'label' => 'Evidence kept when expired or damaged stock is disposed of',
            'help' => 'What the person preparing a disposal must record. Controlled drugs always need a witness, whatever is chosen. The FDA expects the method and a witness; a certificate from the waste company or the FDA officer can be uploaded as well.',
        ],
        'services.slot_minutes' => [
            'type' => 'int', 'default' => 15, 'min' => 5, 'max' => 120, 'group' => 'Services',
            'label' => 'Appointment times every (minutes)',
            'help' => 'The steps offered when booking an appointment and the rows of the staff calendar.',
        ],
        'services.day_start' => [
            'type' => 'string', 'default' => '08:00', 'max' => 5, 'group' => 'Services',
            'label' => 'Calendar day starts at (HH:MM)',
            'help' => 'The first time shown in the staff calendar and offered for bookings.',
        ],
        'services.day_end' => [
            'type' => 'string', 'default' => '20:00', 'max' => 5, 'group' => 'Services',
            'label' => 'Calendar day ends at (HH:MM)',
            'help' => 'The last time shown in the staff calendar.',
        ],
        'services.reminder_hours' => [
            'type' => 'int', 'default' => 24, 'min' => 0, 'max' => 72, 'group' => 'Services',
            'label' => 'Text an appointment reminder this many hours before (0 = never)',
            'help' => 'Sent by the SMS gateway below to customers whose phone number is on the appointment.',
        ],
        'services.sms_webhook_url' => [
            'type' => 'string', 'who' => 'technical', 'default' => '', 'max' => 255, 'group' => 'Services',
            'label' => 'SMS gateway address for appointment messages',
            'help' => 'Leave empty to use the restaurant one. The address of your SMS provider (or a small bridge to it) that accepts {"to", "message", "reference"}.',
        ],
        'services.sms_confirmations' => [
            'type' => 'bool', 'default' => true, 'group' => 'Services',
            'label' => 'Text a confirmation when an appointment is booked',
            'help' => 'Only when an SMS gateway is set and the appointment has a phone number.',
        ],
        'receipt.footer' => [
            'type' => 'string', 'default' => 'Thank you for shopping with us.', 'max' => 200, 'group' => 'Receipts', 'rows' => 3,
            'label' => 'Message at the bottom of receipts',
            'help' => 'Printed on every till receipt, e.g. a thank-you line and the returns policy. Each line here, and each sentence, prints on its own line.',
        ],
        'security.device_enrollment_hours' => [
            'type' => 'int', 'who' => 'technical', 'default' => 24, 'min' => 1, 'max' => 168, 'group' => 'Devices',
            'label' => 'Device enrolment code valid for (hours)',
            'help' => 'A new till must be enrolled with its one-time code within this time, or the code must be re-issued.',
        ],
    ];

    /** @var array<string, array<string, mixed>> */
    private array $cache = [];

    public function __construct(private readonly Recorder $recorder) {}

    /** Who may change a setting: 'business', 'technical' or 'superadmin'. */
    public static function who(string $key): string
    {
        return self::DEFINITIONS[$key]['who'] ?? 'business';
    }

    /** May this person change the setting (see 'who' above)? */
    public static function mayChange(string $key, User $user): bool
    {
        $authz = app(Authorizer::class);

        return match (self::who($key)) {
            'superadmin' => $user->isSupport(),
            'technical' => $authz->allows($user, 'admin.settings.manage'),
            default => $authz->allows($user, 'settings.business'),
        };
    }

    public function get(string $key, ?string $tenantId): mixed
    {
        $def = self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}]");
        if (! $tenantId) {
            return $def['default'];
        }
        $this->cache[$tenantId] ??= Setting::withoutGlobalScopes()->where('tenant_id', $tenantId)->pluck('value', 'key')->all();

        return $this->cache[$tenantId][$key] ?? $def['default'];
    }

    /** A setting a branch may set for itself ('branch' => true): the branch's value, else the company's. */
    public function forBranch(string $key, Branch|string|null $branch, ?string $tenantId): mixed
    {
        $def = self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}]");
        $branch = is_string($branch) ? Branch::withoutGlobalScopes()->find($branch) : $branch;
        $own = ! empty($def['branch']) ? ($branch?->settings[$key] ?? null) : null;

        return $own ?? $this->get($key, $tenantId ?? $branch?->tenant_id);
    }

    /** @return list<string> settings a branch may set for itself */
    public static function branchKeys(?string $prefix = null): array
    {
        return array_keys(array_filter(self::DEFINITIONS, fn ($d, $k) => ! empty($d['branch']) && ($prefix === null || str_starts_with($k, $prefix)), ARRAY_FILTER_USE_BOTH));
    }

    /** A value checked against the setting's definition (type, range, options). */
    public static function valid(string $key, mixed $value): mixed
    {
        $def = self::DEFINITIONS[$key] ?? throw new InvalidArgumentException("Unknown setting [{$key}]");
        if ($def['type'] === 'int') {
            $value = (int) $value;
            if ($value < $def['min'] || $value > $def['max']) {
                throw new DomainException("{$def['label']} must be between {$def['min']} and {$def['max']}.");
            }
        } elseif ($def['type'] === 'choice') {
            $value = (string) $value;
            if (! array_key_exists($value, $def['options'])) {
                throw new DomainException("{$def['label']}: choose one of the options.");
            }
        } elseif ($def['type'] === 'bool') {
            $value = (bool) $value;
        } elseif ($def['type'] === 'string') {
            $value = trim((string) $value);
            if (mb_strlen($value) > $def['max']) {
                throw new DomainException("{$def['label']} can be at most {$def['max']} characters.");
            }
        }

        return $value;
    }

    public function set(Actor $actor, string $key, mixed $value, ?string $reason = null): void
    {
        $value = self::valid($key, $value);

        $setting = Setting::withoutGlobalScopes()->firstOrNew(['tenant_id' => $actor->tenantId, 'key' => $key]);
        $setting->tenant_id = $actor->tenantId;
        $setting->value = $value;
        $this->recorder->save($actor, $setting, 'setting.changed', $reason);
        unset($this->cache[$actor->tenantId]);
        if ($key === 'finance.separate_books') {
            app(IndustryService::class)->applyBooksChoice($actor, (bool) $value); // give each industry its company, or bring them back to one set of books
        }
    }
}
